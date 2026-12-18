# Penyesuaian marketing channel — implementasi dan audit tahap 1–2

Dokumen ini mencatat implementasi awal, perbaikan H-01–H-04/M-05 pada Tahap 1,
dan M-01–M-04/M-06/M-07/L-01 pada Tahap 2. Bagian Tahap 2 di bawah memperbarui
perilaku teknis yang berubah setelah laporan Tahap 1. Tidak ada migration/deployment production,
perubahan data operasional, target, atau aturan deduplikasi global. Angka database pada bagian verifikasi awal
merupakan hasil pemeriksaan terdahulu, bukan hasil pemeriksaan ulang tahap 1.

## Verifikasi awal dan batas pekerjaan

Kode awal diverifikasi pada commit `4de905687371309b386e721b170292c34c9d4bd5`.
Implementasi lama membatasi Toploker pada tim/channel sumber, sedangkan Topmatch
dan Kerja Malam menggunakan pool lintas tim. Status, target, laporan, dan arsip
menggunakan sumber yang berbeda. Jalur single-status lebih longgar daripada list;
bulk copy lama menandai semua baris halaman dan dapat memindahkan kredit pelaku.

Database yang terhubung diperiksa dengan query read-only sebelum perubahan skema:

| Pemeriksaan | Hasil |
|---|---|
| Pengguna / Marketing Utama | 8 / 5; seluruh Marketing Utama aktual berchannel Toploker |
| Tim | JB, JJ, SSR |
| Kontak aktif / arsip | 804 / 0 |
| Riwayat channel | 450; semuanya Toploker, berstatus sudah dihubungi |
| Kontak tanpa tim | 4 |
| Nomor dengan format lama tidak valid | 4 |
| Konflik flag/text/waktu status | 0 |
| Konflik status kontak/channel | 0 |
| Satu kontak pernah ditandai beberapa channel | 0 |
| Migrasi deduplikasi global 2026-12-15 | Belum diterapkan pada database terhubung |

Tidak ada pemetaan otomatis JB/JJ/SSR ke nama tim acuan. Tidak ada akun, channel,
keanggotaan, kepemilikan, konfigurasi deployment, atau data operasional yang diubah.
Seluruh migrasi yang dijalankan selama pengembangan hanya pada database pengujian.

Nama akun/tim contoh bukan syarat aktivasi channel. Akun, tim, dan channel
dikelola secara dinamis melalui Superadmin. Data tanpa tim/nomor tidak valid
tetap memerlukan tinjauan tanpa pemetaan otomatis. Command berikut hanya membaca
penugasan dan integritas aktual:

```text
php artisan contacts:channel-preflight
```

Exit code 1 berarti terdapat hasil yang memerlukan verifikasi manual, bukan izin
untuk melakukan rekonsiliasi otomatis.

## Arsitektur dan rencana yang diterapkan

1. **Stok tim tunggal untuk Marketing Utama.** `users.team_id` merupakan tim
   pemilik stok bagi role `leader`. `team_user` tetap digunakan untuk penugasan
   input multi-tim bagi asisten; pivot asisten tidak diabaikan. Primary team lama
   hanya menjadi fallback jika asisten sama sekali belum mempunyai pivot.
2. **Scope bersama.** List, export stok, akses WhatsApp, legacy status URL,
   reservasi, dan transfer menggunakan batas tim/periode yang sama. Channel
   sumber, penginput, serta `leader_id` tidak membatasi stok tim.
3. **Reservasi sebelum clipboard.** Transaksi mengunci pelaku dan tim, kemudian
   kontak terpilih. Constraint unik `(team_id, normalized_phone)` mencegah klaim
   nomor yang sama melalui baris/channel lain dalam tim tersebut.
4. **Bukti copy permanen.** Aktivitas baru ditulis sekali setelah konfirmasi
   keberhasilan clipboard. Snapshot menyimpan ID/nama pelaku, channel, tim,
   nomor, waktu, dan batch. Penghapusan akun tidak menghapus identitas snapshot.
5. **Target dari aktivitas copy.** Toploker 300, Topmatch 200, Kerja Malam 200 per
   hari. Pengelompokan memakai pelaku/channel/waktu pada aktivitas, bukan channel
   sumber kontak atau status terakhir yang dapat dipindahkan pengguna lain.
6. **Bukti lama dipisahkan.** Status lama disimpan sebagai `legacy_status`, bukan
   dipromosikan menjadi bukti clipboard. Target baru tidak menghitungnya sebagai
   copy terkonfirmasi; riwayat dan rekap lama tetap tersedia terpisah.

## Protokol copy dan kegagalan

```mermaid
sequenceDiagram
    participant U as Browser Marketing
    participant S as Laravel
    participant D as Database
    U->>S: Prepare UUID + ID terpilih
    S->>D: Lock tim/kontak; reservasi nomor unik
    D-->>S: Reservasi berhasil
    S-->>U: Payload hanya nomor yang direservasi
    U->>S: Start attempt UUID (recovery bila hasil lama tidak pasti)
    S->>D: Simpan percobaan sebelum OS clipboard diakses
    S-->>U: Attempt + izin satu percobaan
    U->>U: Simpan fase copying; tulis clipboard
    alt Clipboard berhasil
        U->>S: Complete batch UUID + attempt UUID + waktu sukses tetap
        S->>D: Aktivitas unik + status bersama + batch completed
        S-->>U: Konfirmasi idempoten
    else Clipboard gagal secara pasti
        U->>S: Laporkan failed untuk attempt tersebut
        alt Tidak ada hasil sebelumnya yang tidak pasti
            S->>D: Batalkan aman atau tahan bila pola mencurigakan
        else Ada hasil sebelumnya yang tidak pasti
            S->>D: Tetap tahan reservasi; tidak menambah target
        end
    end
```

- Tombol satuan hanya mengirim satu ID. Bulk hanya mengirim checkbox terpilih;
  memilih seluruh halaman memerlukan tindakan select-all secara eksplisit.
- UUID yang sama mengembalikan hasil yang sama. Pengulangan complete tidak
  mengubah waktu, pelaku, channel, atau menambah target lagi.
- Payload batch yang berisi nomor sudah dihubungi, direservasi, di luar tim,
  atau tidak valid ditolak secara atomik. Tidak ada keberhasilan parsial yang
  berbeda dengan isi clipboard.
- Outbox browser hanya menyimpan ID, fase, dan waktu; tidak menyimpan nomor.
- Clipboard gagal: backend menerima laporan `failed`, bukan cancel otomatis.
  Laporan gagal yang belum tersampaikan dicoba ulang dengan attempt yang sama.
  Hasil `unknown` tidak berubah menjadi kegagalan pasti karena retry gagal.
- Clipboard berhasil tetapi server/response gagal: fase `copied` tetap disimpan;
  tombol **Coba pencatatan lagi** mengirim complete dengan UUID/waktu yang sama
  tanpa menulis clipboard lagi.
- Browser/tab mati pada fase yang tidak pasti: reservasi backend tetap tersedia
  untuk pemulihan. UI menawarkan melanjutkan batch yang sama, tanpa otomatis
  menyatakan clipboard berhasil. Tidak ada expiry otomatis yang dapat melepas
  nomor yang mungkin sudah disalin.
- Browser yang memerlukan user activation setelah request jaringan mendapat
  tombol **Salin sekarang**; jika tetap gagal, tidak ada aktivitas sukses.
- Waktu copy ditambatkan pada waktu server ditambah durasi monotonic clipboard,
  bukan jam perangkat. Retry setelah tengah malam mempertahankan tanggal sukses.
- Backend tidak dapat mengamati clipboard OS secara langsung. Konfirmasi adalah
  laporan browser setelah Promise Clipboard API berhasil; endpoint tidak dapat
  membuktikan perilaku klien yang sengaja dimodifikasi.

Nomor lengkap diberikan setelah reservasi. List dan CSV stok menyamarkan nomor
agar tidak menjadi jalur copy tanpa pencatatan. CSV aktivitas memberikan nomor
lengkap kepada pelaku copy sendiri dan Superadmin; anggota tim lain memperoleh
nomor tersamarkan. Endpoint WhatsApp memerlukan aktivitas copy milik pemohon dan
tetap memeriksa tim/periode.

## Database dan pemeliharaan data lama

Migrasi awal: `2026_12_16_000001_create_contact_copy_records.php`.
Migrasi tambahan tahap 1: `2026_12_17_000001_add_copy_attempts_and_review.php`.

| Struktur | Kegunaan |
|---|---|
| `contact_copy_batches` | UUID idempoten, pelaku/tim/channel snapshot; prepared/review/completed/cancelled/consumed, flag ketidakpastian, waktu retry/attempt |
| `contact_copy_attempts` | UUID percobaan, batch, started/unknown/failed/copied, waktu dan alasan gagal |
| `copy_batch_events` | Audit append-only pelaku/administrator, snapshot identitas, tim/channel, fase, alasan, waktu dan metadata request |
| `contact_copy_items` | Snapshot tepat dari kontak dalam payload clipboard |
| `team_contact_claims` | Reservasi/klaim unik per tim dan nomor ternormalisasi |
| `marketing_activities` | Bukti copy baru dan snapshot status lama, dengan key unik dan waktu aktivitas |
| `contacts.pending_copy_batch_id` | Pointer reservasi untuk perlindungan arsip/transfer |
| Kolom original ID pada `contact_channel_histories` | Menjaga identitas asli saat live contact/user dihapus |

Migrasi menyimpan bukti channel lama, termasuk flag false dan konflik, tanpa
mengubah status, pemilik kontak, atau akun. `legacy_evidence` mempertahankan
snapshot mentah; `review_required` menandai bukti yang bertentangan. Kolom
`actor_id` menyimpan ID asli meskipun foreign key `user_id` kemudian menjadi null.
Tim pada bukti legacy adalah snapshot kepemilikan kontak saat preservasi, bukan
bukti bahwa pelaku berada pada tim tersebut pada tanggal aktivitas. Sistem lama
tidak menyimpan semua perpindahan keanggotaan; riwayat tersebut tetap tidak
terverifikasi dan tidak digunakan untuk menetapkan ulang akun atau stok.

Kontak tanpa tim tidak ditawarkan kepada Marketing Utama. Konflik status dan
format nomor yang tidak valid ditahan dari proses copy; tidak diputuskan otomatis
sebagai stok bebas. Bukti ditampilkan untuk tinjauan Superadmin. Tidak ada endpoint
yang secara otomatis menetapkan tim atau menyelesaikan konflik tersebut.

Aturan pendaftaran global tujuh tanggal kalender tidak diubah. Pendaftaran ulang
setelah jendela tersebut tetap diizinkan oleh aturan deduplikasi. Klaim adalah
aturan terpisah: pendaftaran ulang tidak membuka kembali nomor yang sudah diklaim
dalam tim yang sama. Tim lain tetap hanya melihat stok yang dimilikinya.

Arsip melewatkan reservasi yang belum selesai, mengunci kontak yang diarsipkan,
menyimpan bukti lama sebelum penghapusan live contact, dan hanya menghapus ID yang
benar-benar telah disalin ke arsip. Baris `contact_channel_histories` tetap
dipertahankan dengan FK live yang menjadi null; aktivitas/snapshot tidak dihapus.
Riwayat channel yang telah hilang akibat arsip sebelum perubahan ini tidak dapat
direkonstruksi dari sumber data yang sudah tidak ada.

Rollback ditolak jika sudah ada batch atau aktivitas agar migrasi tidak menghapus
bukti. Penambahan pointer pada tabel contacts tidak menggunakan rebuild SQLite,
sehingga trigger deduplikasi tetap ada. Perubahan FK dilakukan pada tabel child.

## Transfer, input, dan pengelolaan akun

- Semua channel memakai proses permintaan tim yang sama; hanya pihak tim sumber
  yang berwenang dapat menanggapi. Transfer resmi mengubah pemilik stok, bukan
  memberi akses langsung ke stok tim lain.
- Hanya nomor belum dihubungi, tidak ditahan, dan tidak direservasi yang dapat
  ditransfer. Source channel tidak lagi menjadi filter.
- Asal input (`input_by`, `sub_leader_id`) tetap dipertahankan setelah transfer.
- Semua Marketing Utama baru wajib memiliki satu tim. Asisten Topmatch juga
  wajib mempunyai penugasan tim untuk input/import; tidak ada input ke pool global.
- Input multi-tim tetap round-robin per pengiriman, sesuai perilaku awal.
- Pergantian tim/channel atau penghapusan akun ditolak selama batch `prepared`
  maupun `review` masih ada. Penguncian akun dilakukan di dalam transaksi yang
  juga digunakan prepare, sehingga perubahan penugasan tidak mendahului reservasi.
- Form pembuatan dan tiga kelompok form akun existing memakai enum channel yang
  sama; validasi backend create/edit menggunakan aturan penugasan bersama.
- Tidak ada seed, daftar nama, atau command yang otomatis menetapkan akun.

## File utama yang terdampak

- `Contact`, `User`, `ContactHistory`, `ContactChannelHistory`, `NumberRequest`:
  scope stok, status bersama, relasi asisten, dan preservasi identitas.
- `ContactCopyService`, `ContactCopyController`, `resources/js/contact-copy.js`:
  reservasi, clipboard, complete/cancel, retry, dan locking.
- Controller kontak/history/input/import serta user management: scope konsisten,
  ownership, validasi tim, dan penutupan bypass status lama.
- `DashboardRecapService`, `LeaderSummaryService`, `MarketingActivityController`:
  target, laporan, export, snapshot historis dan atribusi channel.
- `ArchiveMonthlyContacts`, `LegacyActivityPreserver`: snapshot dan arsip tanpa
  kehilangan bukti aktivitas.
- View kontak, dashboard, manajemen akun, riwayat, dan navigasi: pilihan copy,
  status bersama, laporan legacy terpisah, penugasan tim semua channel.

## Perbaikan audit tahap 1: reproduksi dan perubahan

Sebelum perbaikan, empat tes reproduksi gagal pada perubahan channel existing,
halaman pengelolaan reservasi, penyimpanan audit/attempt, dan preflight dengan
akun/tim sah di luar daftar contoh. Reproduksi JavaScript untuk recovery
`unknown` dengan clipboard gagal menghasilkan urutan `prepare, cancel` pada
implementasi lama. Tes reproduksi tersebut sekarang lulus. H-04 juga diperiksa
melalui request langsung: backend memang hanya menerima laporan klien, bukan
bukti dari clipboard OS. Perbaikan mempersempit penyalahgunaan dan menambah
pengawasan; tidak mengubah batas kepercayaan tersebut.

### H-01 — state machine dan pemulihan

Fase outbox: `preparing → attempting → copying → copied`. Fase `copied` baru
ditetapkan setelah Promise clipboard resolve. Kegagalan pasti memakai fase
`failed` dan endpoint laporan kegagalan. Fase `unknown`, termasuk state lama
`cancel`, selalu dianggap mungkin sudah tersalin.

Backend menyimpan attempt sebelum browser menulis clipboard. Attempt UUID yang
diulang tidak mendapat izin melakukan OS write kedua. Percobaan recovery baru
mengubah attempt terbuka sebelumnya menjadi `unknown` dan mengaktifkan flag
`clipboard_uncertain` yang tidak dibersihkan oleh kegagalan retry. Tidak ada
cancel otomatis untuk hasil tidak pasti, termasuk bila outbox hilang atau gagal
disimpan. Backend juga menolak UUID baru selama pelaku masih memiliki batch
`prepared/review`, serta menolak ID kontak berbeda pada UUID yang sama.

Jika outbox gagal setelah OS write berhasil, flow tetap mencoba complete dan
mempertahankan attempt/waktu sukses di RAM. Bila tab mati sebelum bukti sukses
tersimpan, pemulihan menjadi unknown dan stok tetap tertahan. Bila outbox sukses
tersimpan, retry complete memakai batch UUID, attempt UUID, dan waktu sukses
yang sama tanpa clipboard ulang. Respons complete yang hilang tidak menggandakan
aktivitas. Setelah keputusan administratif, pemulihan membaca status terminal
otoritatif dan membersihkan outbox. Endpoint status tidak mengembalikan nomor
dan hanya dapat dibaca pemilik batch; status terminal tetap dapat dipulihkan
setelah channel/tim akun berubah.

### H-02 — channel akun existing

Superadmin dapat mengubah tim dan channel melalui komponen
`resources/views/components/leader-assignment-form.blade.php`, yang digunakan
di ketiga kelompok Marketing Utama pada halaman manajemen pengguna. Enum
`User::allMarketingChannels()` menjadi sumber pilihan dan validasi create/edit.
Request non-Superadmin ditolak middleware backend. Client lama yang mengirim
perubahan tim saja tetap mempertahankan channel akun saat ini.

`UserManagementController::assignTeam` mengunci akun dan menolak perubahan saat
ada batch `prepared/review`. Penghapusan akun melalui Superadmin maupun profil
juga memeriksa kedua status tersebut. Riwayat, batch lama, channel sumber kontak,
dan pemilik kontak tidak ditulis ulang. Copy berikutnya menggunakan snapshot
penugasan baru; target harian tetap 300/200/200.

### H-03 — pengelolaan reservasi tertahan

Superadmin mendapat menu **Reservasi Copy** (`/superadmin/copy-batches`), dengan
filter status, ID snapshot pelaku, tim, dan kebutuhan tinjauan. List/detail
menampilkan ID/nama pelaku snapshot, tim/channel, waktu/umur, jumlah/daftar item,
attempt, retry terakhir, dan audit trail. Nomor lengkap hanya ditampilkan pada
detail yang dilindungi role Superadmin.

| Keputusan per batch | Dampak |
|---|---|
| `hold` | Status `review`; stok tetap terkunci, pelaku tidak dapat melakukan complete sampai diizinkan lanjut |
| `resume` | Review menjadi prepared; hanya pelaku melanjutkan batch yang sama, ketidakpastian tidak dihapus |
| `cancel` | Hanya jika tidak ada uncertainty dan semua attempt gagal atau belum ada attempt; klaim pending dilepas |
| `consume` | Penutupan konservatif menjadi consumed; nomor tetap dikunci sebagai sudah dihubungi, tanpa kredit target clipboard |

Semua keputusan wajib alasan minimal 10 karakter dan acknowledgement, dicatat
bersama identitas administrator, waktu, fase, dan batch. Tidak ada pelepasan
massal atau expiry otomatis. Cancel untuk attempt started/unknown, batch
completed/consumed, atau hasil tidak pasti ditolak backend meskipun request
dibuat sendiri. Consume tidak mengarang waktu clipboard atau aktivitas
`clipboard_copy`: bukti dicatat sebagai `administrative_hold` dengan penanda
`clipboard_success_verified=false`, alasan, dan ID pelaku awal. Bukti tersebut
tersedia pada laporan aktivitas, dipertahankan saat arsip, dan tidak dipromosikan
menjadi status legacy atau kredit target baru.

### H-04 — penguatan dan batas keamanan

- Authorization dan locking tetap menggunakan akun → tim → batch → kontak.
  Kepemilikan batch diperiksa pada setiap mutasi; admin tidak mendapat endpoint
  untuk mengarang complete atas nama Marketing Utama.
- Complete membutuhkan attempt sah yang terkait dengan batch, status aktif,
  serta waktu yang tidak lebih awal dari start attempt minus 5 detik dan tidak
  lebih akhir dari waktu server plus 5 detik. Retry completed harus memakai
  attempt/waktu sukses semula. Snapshot dan constraint aktivitas tetap unik.
- Prepare, start, complete, failed/cancel, dan keputusan admin dibatasi per
  pengguna melalui Laravel rate limiter: masing-masing 10, 30, 120, 30, 30
  request/menit. Nilai berada di `config/contact_copy.php`; bucket failed/cancel
  digunakan bersama, demikian juga complete/status. Penyimpanan limiter mengikuti
  cache aplikasi yang sudah ada; efektivitas lintas node perlu diuji staging.
- Prepare/replay, attempt, sukses/gagal, cancel, keputusan administratif, request
  ditolak, dan throttling mempunyai audit event. Metadata HTTP mencatat route,
  IP, dan user-agent terbatas; tidak mencatat payload nomor ke log event.
- Dua cancel dapat dilepas dalam jendela 60 menit; pembatalan ketiga masuk
  `review` dan tetap mengunci stok. Prepare baru setelah ambang tercapai juga
  masuk review. Retry cancel pada batch terminal tidak menambah hitungan cancel.
  Dashboard reservasi menampilkan jumlah prepare/complete/replay/gagal dan sinyal
  penolakan/pembatalan untuk ditinjau, bukan vonis penyalahgunaan. Keputusan admin
  dicatat terpisah dan tidak dianggap pelaku melakukan cancel sendiri.

**Risiko tersisa yang memerlukan penerimaan pemilik sistem:** prepare tetap
mengembalikan nomor plaintext yang sah di dalam tim. Pengguna berizin dapat
membaca payload itu, menyimpannya di luar aplikasi, lalu mengaku belum copy.
Cancel sebelum attempt atau laporan failure palsu masih mungkin dibuat oleh
klien yang sengaja dimodifikasi, meskipun berulang akan ditahan untuk review.
Klien juga dapat mengikuti prepare/start/complete tanpa Clipboard API; backend
tidak bisa membuktikan OS clipboard secara absolut. UUID, attempt, CSRF, rate
limit, dan audit membatasi akses/replay, bukan menghilangkan kepercayaan pada
browser. Waktu aktivitas tetap laporan klien dalam rentang start/server; attempt
tertahan lama tidak dapat membuktikan hari OS write sebenarnya. Tidak ada klaim
attestation OS atau deteksi penyalahgunaan yang sempurna. Monitoring tahap ini
berupa halaman admin dan penahanan pola cancel; belum ada notifikasi eksternal
atau penilaian fraud otomatis. Tidak ada pesan yang dikirim ke pihak lain.

### M-05 — preflight aktual, read-only

Command tidak lagi memiliki daftar nama Marketing Utama/tim atau kombinasi
penugasan contoh. Pemeriksaan meliputi struktur/kolom, catatan tiga migration
yang dibutuhkan, trigger deduplikasi global, validitas tim/channel Marketing
Utama, pivot asisten atau fallback primary, orphan/duplikasi pivot, kontak/arsip
tanpa tim, nomor aktif tidak valid, konflik status, unique constraint klaim,
pointer reservasi, dan konsistensi item/klaim batch unresolved. Batch tertahan
dilaporkan tanpa dilepas. Tes membandingkan snapshot data sebelum/sesudah command
untuk membuktikan tidak ada pemetaan atau perbaikan otomatis. Command tidak
dijalankan pada database operasional dalam tahap ini.

### Migration tambahan dan preservasi

Migration `2026_12_17_000001_add_copy_attempts_and_review.php` bergantung pada
struktur copy 16 Desember, yang berada setelah deduplikasi global 15 Desember.
Migration menambah kolom fase/uncertainty/retry pada batch, tabel attempts, dan
tabel audit. Snapshot audit ID/nama pelaku tidak menggunakan FK pengguna/tim
agar tetap tersedia setelah akun dihapus. FK batch membatasi penghapusan bukti.

Batch prepared versi lama ditandai uncertain/needs_review dengan event
`legacy_batch_held`, tanpa mengubah pemilik, kontak, klaim, aktivitas, atau target.
Batch completed lama tidak dimodifikasi menjadi bukti attempt baru. Trigger
deduplikasi tidak disentuh. Rollback ditolak jika attempt/audit sudah berisi
bukti; pemulihan harus menggunakan roll-forward yang ditinjau.

DDL MySQL tetap tidak atomik. Pengujian upgrade salinan data, urutan migration,
durasi lock, failure di tengah DDL/backfill, dan pemeriksaan trigger wajib pada
staging MySQL/MariaDB; tes SQLite tidak membuktikan bagian ini. Migration belum
dijalankan pada database operasional. Perubahan frontend/backend perlu diterapkan
dengan skema baru dan build yang sejalan; tidak ada perubahan konfigurasi
deployment yang dilakukan dalam tahap ini.

### File tahap 1

| Area | File |
|---|---|
| Copy | `app/Services/ContactCopyService.php`, `app/Http/Controllers/Leader/ContactCopyController.php`, `resources/js/contact-copy.js`, `routes/web.php` |
| Audit dan pengawasan | `app/Services/CopyAuditService.php`, `app/Models/CopyBatchEvent.php`, `app/Providers/AppServiceProvider.php`, `config/contact_copy.php` |
| Reservasi admin | `app/Services/CopyReservationReviewService.php`, `app/Http/Controllers/SuperAdmin/CopyReservationController.php`, `resources/views/superadmin/copy-batches/{index,show}.blade.php`, navigasi |
| Akun | `app/Http/Controllers/SuperAdmin/UserManagementController.php`, `app/Http/Controllers/ProfileController.php`, `resources/views/superadmin/users/index.blade.php`, komponen leader-assignment-form |
| Model/schema | `app/Models/ContactCopyBatch.php`, `app/Models/ContactCopyAttempt.php`, migration 17 Desember |
| Recovery dan preservasi | `app/Http/Controllers/Leader/ContactController.php`, `resources/views/leader/contacts/index.blade.php`, `app/Services/LegacyActivityPreserver.php`, `app/Http/Controllers/MarketingActivityController.php`, `resources/views/activities/index.blade.php` |
| Preflight | `app/Console/Commands/MarketingChannelPreflight.php` |
| Tes | `CopyStageOneReproductionTest`, `CopyReservationStageOneTest`, `ChannelAccountStageOneTest`, `ChannelPreflightStageOneTest`, `CopyAttemptMigrationStageOneTest`, penyesuaian `TeamContactCopyTest`/worker, `tests/Frontend/contact-copy.test.mjs` |

## Pengujian dan batas verifikasi

Backend menggunakan `phpunit.xml` yang memaksa SQLite `:memory:`.
`Tests\TestCase` menolak konfigurasi yang menunjuk database persisten. Tes dua
proses hanya membuka fixture SQLite khusus di `storage/framework/testing`, yang
dibuat dari database pengujian dan dihapus setelah tes.

```text
php -d sys_temp_dir=D:\TOPLOKER\rekap_nomor\storage\framework\testing vendor/phpunit/phpunit/phpunit
npm run test:clipboard
npm run build
```

Pengujian mencakup pool semua channel, batas tim/list/action/export/history,
ketepatan subset, shared lock, idempotensi, konflik dua proses independen, target
harian/channel/pelaku, retry lintas hari, input multi-tim, legacy conflict, arsip,
identitas setelah penghapusan akun, trigger deduplikasi, dan migrasi data lama.

Hasil implementasi awal (sebelum tahap 1; bukan hasil pengujian terbaru):

| Pemeriksaan | Hasil |
|---|---|
| Seluruh PHPUnit | 101 tes, 668 assertions, lulus |
| Clipboard/jaringan (Node test runner) | 11 tes, lulus |
| Dua proses PHP independen | Satu berhasil, satu HTTP 409; satu aktivitas dan satu klaim tersimpan |
| Migration upgrade dengan data legacy konflik/tanpa tim | Lulus; kolom lama tidak diubah dan trigger duplikasi tetap bekerja |
| Frontend production build | Lulus |
| Formatter PHP pada file yang diubah | Selesai |
| `git diff --check` | Lulus |

Belum diverifikasi pada browser/clipboard OS nyata dan database MySQL/MariaDB
staging. Tes Clipboard API memakai Promise dan jaringan tiruan; tes konkurensi
nyata memakai dua proses PHP dengan SQLite. Tidak ada pengujian mutasi terhadap
database operasional.

Hasil terbaru setelah perbaikan tahap 1:

| Pemeriksaan | Hasil aktual |
|---|---|
| Seluruh PHPUnit, SQLite terisolasi | **127 tes, 945 assertions, lulus** |
| JavaScript clipboard/recovery | **19 tes, lulus** |
| Konkurensi dua proses | Lulus di dalam suite; satu sukses, satu 409, satu aktivitas/klaim |
| Create/edit channel, authorization, prepared/review guard | Lulus, termasuk semua channel dan preservasi snapshot/source kontak |
| Admin hold/resume/cancel/consume dan rate limit | Lulus, alasan/acknowledgement wajib; unknown tidak dilepas; consume tanpa target dan bukti tetap diarsip |
| Upgrade migration attempt dengan prepared lama | Lulus di SQLite: klaim/kontak/snapshot tetap, batch ditahan, trigger tetap, rollback bukti ditolak |
| Preflight aktual | Lulus untuk tim/akun baru, pivot/fallback asisten, data bermasalah, catatan migration/trigger hilang, konflik reservasi, dan pemeriksaan tanpa write |
| Frontend production build | Lulus; peringatan Browserslist data lama tidak menghalangi build |
| Formatter PHP pada file tahap 1 | Lulus setelah format |
| `git diff --check` | Lulus; peringatan normalisasi CRLF/LF tidak menunjukkan whitespace error |

Kasus recovery yang diuji: OS Promise sukses lalu tab mati sebelum complete,
outbox gagal setelah sukses, kegagalan pasti pertama, unknown lalu retry gagal,
complete commit dengan respons hilang, retry berulang dengan UUID/waktu tetap,
tab dibuka ulang, payload berubah, serta batch yang ditutup administratif.
Tes backend mempertahankan cakupan input/import, multi-tim/round-robin, pool
ketiga channel, batas tim, list/export/dashboard, target, transfer, arsip,
deduplikasi global, dan Toploker dari suite sebelumnya.

Belum diverifikasi: perilaku Clipboard API/permission/user activation pada browser
operasional, crash browser sungguhan, cache rate limiter lintas node, locking
InnoDB dan race complete/cancel/admin/transfer/arsip pada MySQL/MariaDB, serta
upgrade/failure recovery DDL staging dengan salinan data. Test frontend memakai
Promise dan jaringan tiruan, bukan OS clipboard. Tidak ada migration, preflight,
seed, atau rekonsiliasi yang dijalankan pada database operasional tahap ini.

Pada penutupan Tahap 1, M-01–M-04 serta M-06–M-07
tidak dikerjakan; M-05 termasuk scope eksplisit. H-04 tetap memiliki risiko
kepercayaan klien yang dijelaskan di atas. Tidak ada klaim kesiapan production
sebelum staging dan penerimaan risiko oleh pemilik sistem.

## Tahap 2 — penyelesaian temuan tersisa, 17 Desember 2026

### Verifikasi kode dan batas

Referensi historis: `docs/SYSTEM_AUDIT.md` dan bagian implementasi/Tahap 1 di
dokumen ini. Audit sistem lama masih mendeskripsikan pool global khusus, status
per-channel, dan dedup ISO week; aturan tersebut sudah digantikan oleh instruksi
bisnis terbaru dan kode aktual. Tidak ada daftar nama/tim contoh yang dijadikan
syarat. Working tree sudah berisi implementasi sebelumnya; perubahan lama tidak
di-reset. Tidak ada koneksi/pemeriksaan mutasi pada database operasional tahap ini.

Kode yang diverifikasi menunjukkan: scope stok membaca team_id tanpa validasi
channel; JS menghitung server_time + elapsed setelah respons, tanpa koreksi
perjalanan respons; ranking top memilih akun dengan channel saat ini, grouping
harian memakai user_id nullable + nama; permintaan memakai sharedUncontacted,
berbeda dengan availableForCopy; team chart memakai uncontacted=0; CSV hanya
mendeteksi pending pointer baris sedangkan list juga mendeteksi reservasi nomor.
Migration memiliki CREATE/drop FK/add column tanpa pemeriksaan state parsial.

### Sebelum dan sesudah

| Temuan | Sebelum | Perilaku setelah Tahap 2 |
|---|---|---|
| M-01 | Channel invalid masih membaca beberapa endpoint | Middleware assignment pada dashboard/semua route Marketing Utama/asisten, guard service/scope, dan validasi ulang pelaku di transaksi |
| M-02 | Timestamp mengabaikan perjalanan respons dan kehilangan presisi anchor | Server ISO milidetik, clock monotonic dengan koreksi network RTT setelah mengurangi pemrosesan server; metadata uncertainty; retry mempertahankan instant semula |
| M-03 | Ranking berdasarkan akun/channel aktif dan nullable user_id/nama | Ranking/laporan menurut identitas snapshot actor, channel/tim aktivitas; akun terhapus tetap terpisah, nama sama tidak menyatukan pelaku |
| M-04 | Invalid/reservasi memblokir permintaan meskipun tidak siap copy | Pemeriksaan permintaan memakai scope availableForCopy yang sama dengan reservasi/transfer; UI menjelaskan jumlah siap dan belum siap |
| M-06 | Partial DDL sulit diulang | Lima migration terkait menjadi resumable untuk langkah dikenal, guard bukti/trigger/constraint, command repair gated dan runbook roll-forward |
| M-07 | Belum dihubungi statis, kohort input tercampur aktivitas | Status stok dihitung dari kohort input yang sama; copy aktivitas terpisah; rekap 12 bulan mengikuti bulan pilihan |
| L-01 | Export mengabaikan klaim/reservasi level nomor | Model stockStatusLabel yang sama untuk list Marketing Utama/Superadmin dan CSV stok |

### Akses dan kelayakan stok

`User::effectiveMarketingChannel` secara eksplisit mempertahankan legacy null
sebagai Toploker. String lain yang tidak sah tidak mendapat fallback. Akun
Marketing Utama membutuhkan role leader, satu team_id yang benar-benar ada dan
channel sah. Asisten membutuhkan channel input yang memang didukung sistem
(Toploker/Topmatch), pivot tim valid atau primary fallback hanya bila pivot kosong.
Pembacaan pivot tidak menyembunyikan orphan melalui join teams. Role tidak dikenal
ditolak. Profil/login tetap tersedia agar akun dapat dipulihkan; akses data
marketing diblokir dengan HTTP 403. Tes penolakan akun tanpa tim diperbarui dari
redirect/422/halaman kosong menjadi 403, dengan alur akun valid tetap diuji.

Guard baru tidak menggantikan batas tim/periode atau locking Tahap 1. Scope stok,
dashboard, laporan dan proses copy juga memeriksa assignment; approve/reject
memvalidasi pelaku terkini setelah lock. Team sumber request harus memiliki
Marketing Utama dengan channel valid (null legacy diterima). Superadmin tetap
dapat memperbaiki akun channel invalid melalui kelompok khusus di manajemen user,
memakai form/validasi assignment Tahap 1, termasuk larangan perubahan saat batch
prepared/review. Tidak ada pemetaan otomatis.

Scope availableForCopy tetap merupakan gabungan shared-uncontacted, format
kanonik, phone sama dengan normalized_phone (termasuk panjang byte yang sama
agar collation MySQL tidak mengabaikan spasi), tanpa pending reservation dan
tanpa klaim nomor tim. Backend prepare memakai validator kanonik model yang sama.
Input/import tidak dinormalisasi ulang oleh perubahan ini. List dapat tetap
menampilkan stok invalid/tertahan dengan status dan tombol disabled; angka
"siap dicopy" tidak menghitungnya. Dengan available=0, permintaan baru boleh
diajukan walaupun ada invalid/reservasi. Stok itu tetap tertahan dan tidak direset.

### Timestamp clipboard dan batas akurasi

Pada start attempt, server memberikan ISO waktu berpresisi milidetik dan durasi
pemrosesan request controller. Browser mengukur RTT dan elapsed clipboard dengan
performance.now, tanpa jam perangkat:

```text
networkRTT = max(0, measuredRTT - serverProcessing)
estimatedCopyTime = serverResponseTime + networkRTT/2 + monotonicElapsedAfterResponse
reportedUncertainty = networkRTT/2 + 1 ms
```

Koreksi midpoint memperbaiki kasus respons yang tiba setelah tengah malam dan
menghindari menganggap waktu lock/database sebagai perjalanan jaringan. Asumsi
simetri jaringan tetap estimasi; waktu sebelum controller, scheduling browser,
dan asimetri transport dapat menambah ketidakpastian. Metadata tidak diperlakukan
sebagai bukti terpercaya dari OS. Backend mempertahankan batas attempt start−5s
sampai server now+5s, memvalidasi format waktu berzona dan struktur/rentang timing.
Klien yang sengaja dimodifikasi tetap berada dalam batas kepercayaan H-04.

Hanya setelah Promise clipboard resolve, outbox menyimpan timestamp/attempt dan
metadata timing sebelum complete. Retry tidak menghitung waktu ulang, tidak
memanggil clipboard lagi, dan tidak mengubah aktivitas. Perbandingan retry memakai
instant laporan awal di audit event (termasuk pecahan detik), bukan hanya detik
yang disimpan DATETIME. Outbox lama tanpa timing tetap dapat mengonfirmasi attempt
valid, ditandai legacy_client_estimate; waktu lama tidak diperbaiki otomatis.

Jika rentang estimasi melintasi pergantian hari, complete mencatat aktivitas
dengan estimasi tersebut, metadata date_boundary_uncertain dan needs_review pada
batch completed. Daftar admin default `attention` mencakup unresolved maupun flag
tinjauan; detail menampilkan laporan waktu/uncertainty. Target mengikuti tanggal
estimasi yang tercatat dan tidak dipindahkan otomatis. Ini **tidak membuktikan
tanggal clipboard OS secara absolut**. Kebijakan untuk sengketa tanggal pada
rentang uncertainty memerlukan keputusan pemilik sistem; tidak ada kredit ganda,
tanggal palsu baru, atau koreksi historis otomatis untuk mengatasinya.

### Identitas dan agregasi historis

Identitas grouping adalah actor_id snapshot; fallback user_id hanya jika snapshot
ID belum tersedia dan FK tersebut masih ada. Jika keduanya hilang, setiap baris
memiliki identity activity:<id>, tidak digabung menjadi satu pelaku kosong atau
berdasarkan nama. Tidak ada tebakan identitas. Agregat menampilkan salah satu nama
snapshot tersimpan dan ID; rincian aktivitas mempertahankan masing-masing nama
aslinya. Akun berganti nama/channel/tim maupun dihapus tidak mengubah grouping
atau snapshot. Laporan/export menampilkan ID identitas historis secara eksplisit.

Ringkasan akun aktif pada halaman stok kini jelas hanya menghitung copy untuk
channel dan tim penugasan saat ini. Seluruh penugasan lama/akun terhapus tersedia
di agregat laporan aktivitas menurut snapshot dan filter tanggal copy, tim,
channel serta pelaku. Top performer tidak lagi di-join ke channel akun terkini.
Channel peer chart juga menggunakan copy snapshot, termasuk akun yang sudah
berpindah/dihapus. Jika actor_id maupun FK sudah hilang dari data sebelum
implementasi ini, identitas aslinya tidak dapat direkonstruksi otomatis.

### Metrik dashboard

- Channel comparison hanya menampilkan copy terkonfirmasi pada tanggal aktivitas,
  tanpa field belum dihubungi fiktif untuk aktivitas sukses.
- Team comparison memakai nomor menurut **bulan input** (live + arsip) dengan
  status bersama yang sama seperti sumber sebelumnya: total = contacted +
  uncontacted. Uncontacted termasuk nomor invalid/reservasi yang memang belum
  berstatus contacted; bukan klaim bahwa semua siap dicopy. Copy menurut bulan
  aktivitas ditampilkan sebagai seri terpisah. Tim historis/tanpa tim tidak
  dibuang hanya karena tidak ada di daftar tim aktif.
- Rekap 12 bulan berakhir pada bulan pilihan; input menghitung seluruh penginput,
  bukan hanya asisten. Source legacy/admin tidak menjadi target clipboard.
- Assistant comparison memakai kohort input tanggal yang sama untuk total dan
  status, bukan union input hari ini dengan update status hari lain. Progress
  harian asisten memakai input hari itu, bukan jumlah sebulan.
- Rata-rata/top akun asisten aktif memasukkan input aktif dan arsip mereka,
  tanpa memasukkan import admin ke pembilang rata-rata asisten. Grafik input tim
  mencakup seluruh input, dengan garis acuan satu asisten yang diberi label jelas,
  bukan target gabungan tim baru. Target Marketing Utama tetap 300/200/200.

### Migration dan prosedur pemulihan

**Tidak ada migration baru atau struktur bisnis baru pada Tahap 2.** Lima file
migration yang sudah ada diperkuat untuk resume/roll-forward; schema tujuan tidak
diubah. Migration yang sudah tercatat tidak dijalankan ulang otomatis oleh
Laravel. Perbaikan schema parsial yang diketahui tersedia melalui command khusus
dan prosedur [CHANNEL_MIGRATION_RECOVERY.md](CHANNEL_MIGRATION_RECOVERY.md).

Helper ResumableChannelSchema hanya menambah langkah dikenal, memastikan index/FK,
mempertahankan snapshot non-NULL, menolak key duplikat/orphan/definisi tidak
dikenal, dan tidak mengganti trigger berbeda. Trigger global tujuh hari tetap
identik; proteksi dipasang sebelum unique lama dilepas. Down ditolak jika akan
menghilangkan registry, snapshot request, approver, batch atau aktivitas terisi.
Preflight memeriksa catatan kelima migration, kolom request/copy, key unik,
perilaku FK serta engine InnoDB pada jalur MySQL/MariaDB yang terkait.

`contacts:channel-schema-repair` default hanya membaca. Opsi apply memerlukan
maintenance dan backup-confirmed, memakai advisory lock MySQL, menolak membuat
tabel bukti kosong untuk migration yang sudah recorded, dan tidak memalsukan
migration records. Command/apply/preflight tidak dijalankan pada database
operasional dalam pekerjaan ini. DDL MySQL tetap non-atomik; restore backup,
penghentian semua writers, serta fault injection tiap langkah wajib diuji staging.

### Daftar file Tahap 2

| Area | File berubah/baru |
|---|---|
| Validasi akses | `app/Http/Middleware/EnsureMarketingAssignment.php` (baru), `app/Models/User.php`, `routes/web.php`, `app/Models/NumberRequest.php` |
| Kelayakan/status stok | `app/Models/Contact.php`, `app/Http/Controllers/Leader/ContactController.php`, `app/Http/Controllers/Leader/NumberRequestController.php`, view leader contacts/requests dan superadmin contacts |
| Waktu/idempotensi | `app/Services/ContactCopyService.php`, `app/Http/Controllers/Leader/ContactCopyController.php`, `resources/js/contact-copy.js` |
| Histori/dashboard | `app/Models/MarketingActivity.php`, `app/Services/ActivitySummaryService.php` (baru), `app/Services/DashboardRecapService.php`, `app/Services/LeaderSummaryService.php`, `app/Http/Controllers/MarketingActivityController.php`, view activities dan dashboard |
| Akun bermasalah/review waktu | `app/Http/Controllers/SuperAdmin/UserManagementController.php`, `app/Http/Controllers/SuperAdmin/CopyReservationController.php`, view users dan copy-batches index/show |
| Schema/recovery | `app/Support/ResumableChannelSchema.php` (baru), `app/Console/Commands/RepairChannelSchema.php` (baru), `app/Console/Commands/MarketingChannelPreflight.php`, kelima migration 14/15/16/17 Desember yang disebut di runbook |
| Tes baru | `tests/Feature/MarketingStageTwoTest.php`, `tests/Feature/ChannelSchemaRecoveryTest.php` |
| Tes diperbarui | `tests/Frontend/contact-copy.test.mjs`, `tests/Feature/ChannelTeamInputTest.php`, `tests/Feature/ChannelPreflightStageOneTest.php`, `tests/Feature/CopyAttemptMigrationStageOneTest.php`, `tests/Feature/Leader/NumberRequestTest.php`, `tests/Feature/SubLeader/ContactStoreTest.php`, `tests/Feature/SubLeader/ContactImportTest.php` |
| Dokumentasi | Dokumen ini dan `docs/CHANNEL_MIGRATION_RECOVERY.md` (baru) |

### Hasil verifikasi Tahap 2

| Pemeriksaan akhir setelah formatter | Hasil aktual |
|---|---|
| PHPUnit lengkap, termasuk seluruh regresi Tahap 1 | **148 tes, 1.154 assertions, lulus** |
| JavaScript clipboard/state recovery dan clock | **22 tes, lulus** |
| Dua proses PHP independen mengambil nomor tim sama | Lulus di suite, satu sukses/satu 409; satu aktivitas/klaim |
| Preservasi/replay lima migration dan repair | Lulus SQLite; completed evidence, request/log, registry, trigger dan snapshot tidak berubah |
| Constraint/FK/trigger parsial, unknown schema, missing evidence table | Perbaikan langkah dikenal lulus; ketidaksesuaian berbahaya ditolak tanpa rekonsiliasi data |
| Frontend production build | Lulus; peringatan caniuse-lite/Browserslist lama tidak menghalangi build |
| Formatter PHP | Lulus pada file Tahap 2 |
| Dua script inline dashboard | Lulus parse melalui Node vm.Script, bukan pengujian browser/render Chart.js |
| `git diff --check` | Lulus |

Perintah test: PHPUnit dengan `-d sys_temp_dir=.../storage/framework/testing`,
`node --test tests/Frontend/contact-copy.test.mjs`, dan `npm run build`.
Tests\TestCase menolak selain environment testing dan SQLite :memory:; fixture
dua proses hanya membuka file testing bernama khusus. Mock maintenance untuk tes
command repair tidak mengaktifkan maintenance aplikasi operasional. Tidak ada
test, preflight, repair apply, seed, migration ataupun rekonsiliasi yang diarahkan
ke database operasional. Build tidak sama dengan deployment.

Temuan kode yang ditangani: M-01, M-02 (koreksi estimasi waktu, bukan attestation
OS), M-03, M-04, M-06, M-07, dan L-01. Mekanisme H-01–H-04/M-05 tetap diuji.
Tidak ada kegagalan automated test tersisa. Bagian yang belum dapat ditutup
sebagai verifikasi operasional adalah pengujian nyata di bawah; sengketa tanggal
clipboard dalam interval ketidakpastian juga tidak diputuskan otomatis.

Belum diverifikasi: browser/Clipboard API nyata, crash OS/tab sungguhan,
asimetri jaringan operasional, cache rate limiter multi-node, query/locking
InnoDB, advisory lock dan failure recovery DDL pada MySQL/MariaDB staging.
Kasus data yang tidak dapat dipastikan (orphan, key konflik, trigger berbeda,
identitas hilang) ditahan/dilaporkan, tidak diperbaiki secara otomatis. Tahap ini
tidak menyatakan siap production dan berhenti untuk pemeriksaan setelah laporan.

## Syarat sebelum penerapan operasional

1. Jalankan preflight read-only pada staging dan tinjau kondisi aktual penugasan,
   kontak tanpa tim, serta nomor tidak valid. Tidak ada daftar akun wajib dan
   tidak ada pemetaan nama/alias tim otomatis.
2. Tinjau migration deduplikasi global yang sudah ada tetapi masih tertunda;
   perubahan ini tidak menjalankannya dan tidak mengubah isinya.
3. Uji migrasi dan konkurensi pada salinan data/staging MySQL/MariaDB, termasuk
   pemeriksaan bukti sebelum/sesudah dan trigger pendaftaran.
4. Uji Clipboard API pada browser operasional, termasuk izin gagal, subset bulk,
   jaringan terputus setelah clipboard berhasil, dan pemulihan sesi.
5. Migrasi operasional memerlukan jendela penerapan terkontrol karena MySQL DDL
   tidak atomik dan backfill harus melihat data yang konsisten. Tidak ada perubahan
   deployment maupun eksekusi migration production yang dilakukan dalam pekerjaan ini.
