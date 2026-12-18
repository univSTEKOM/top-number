# Pemulihan migration channel — roll-forward

Prosedur untuk operator yang berwenang, diuji otomatis pada SQLite terisolasi.
Belum merupakan bukti keberhasilan DDL MySQL/MariaDB. Tidak ada langkah pada
database operasional yang dijalankan selama pengerjaan Tahap 2.

## Urutan dan invariants

1. `2026_12_14_000001_add_team_ownership_to_number_requests`: kolom tim request
   nullable, tanpa backfill pemetaan dari penugasan akun saat ini.
2. `2026_12_15_000001_allow_team_number_requests`: recipient nullable, approver
   terpisah, FK SET NULL serta preservasi log saat rebuild SQLite.
3. `2026_12_15_000001_enforce_rolling_contact_duplicates`: registry global dan
   trigger tujuh tanggal kalender, termasuk backfill registrasi arsip.
4. `2026_12_16_000001_create_contact_copy_records`: batch/items/claims/activities,
   pointer stok, original IDs serta FK history SET NULL, snapshot legacy.
5. `2026_12_17_000001_add_copy_attempts_and_review`: attempts/audit dan uncertainty.

Kelimanya sekarang memeriksa struktur sebelum menambahkannya. Up yang diulang
memperbaiki langkah DDL dikenal yang belum selesai. Tidak ada reset tabel,
penghapusan kontak/aktivitas, pemetaan pemilik, atau penggantian snapshot yang
sudah terisi. Ini tidak membuat DDL MySQL atomik dan bukan migrator skema bebas.
Tabel dengan kolom tidak lengkap/tidak dikenal, FK tak sesuai, orphan atau key
duplikat ditolak untuk tinjauan. Jangan menambahkan nilai default tebakan ke bukti.

Definisi trigger deduplikasi **tidak berubah**. Trigger yang sama dipertahankan;
trigger hilang dapat dipasang ulang dari definisi yang sama. Trigger berbeda
ditolak dan tidak di-drop/replace. Unique mingguan lama baru dilepas setelah
trigger pendaftaran tersedia. Registry mempertahankan timestamp terbesar;
penambahan ulang tidak mengubah jendela menjadi kalender minggu.

Backfill original IDs hanya mengisi NULL dari relasi live yang tersedia.
Preservasi legacy memakai key unik dan tidak mengubah copy terkonfirmasi atau
administrative_hold. Batch prepared lama tanpa attempt maupun event ditahan
secara konservatif dan menerima satu event legacy_batch_held. Replay tidak
menandai batch protokol baru sebagai legacy atau mengubah keputusan admin.

## Persiapan wajib pada salinan/staging

- Catat versi kode, versi server, nama database dan daftar migration; jangan
  menampilkan kredensial. Simpan output pemeriksaan di luar database operasional.
- Buat backup database lengkap yang mencakup schema, rows, routines/triggers dan
  migration records. **Uji restore backup pada database terpisah terlebih dahulu.**
- Catat counts dan snapshot/hash per tabel: contacts, histories, channel
  histories, batch/items/attempts/events, claims, activities, registry dan users.
  Periksa orphan/duplikasi, pointers, trigger body, index serta FK aktual.
- Verifikasi semua tabel terkait memakai InnoDB. Repair tidak mengubah engine.
- Hentikan traffic mutasi, queue worker, scheduler, import, archive dan semua
  koneksi penulis lain. Maintenance web saja tidak menghentikan worker/scheduler.
  Jangan ada build frontend lama yang masih melakukan mutasi bersamaan.
- Perhitungkan waktu lock ALTER TABLE/FK/index/backfill dengan ukuran data nyata.
  Timeout/DDL privilege harus diuji pada versi MySQL dan MariaDB yang dipakai.

## Saat migration gagal di tengah proses

1. Tetap tahan maintenance/writers. Simpan error dan SQL/schema sesudah gagal.
   MySQL dapat meng-commit CREATE/ALTER sebelumnya meskipun migration belum
   tercatat. Jangan jalankan migrate:fresh, reset, down atau menghapus tabel/rows.
2. Periksa schema dan migration records secara read-only. Perintah berikut hanya
   membaca dan **tidak melakukan repair** tanpa opsi apply:

   ```text
   php artisan contacts:channel-schema-repair
   ```

3. Bila keadaan sesuai langkah additive yang dikenal, operator dapat melakukan
   roll-forward yang sudah diuji pada salinan yang sama:

   ```text
   php artisan contacts:channel-schema-repair --apply --backup-confirmed
   ```

   Command menolak apply tanpa maintenance dan konfirmasi backup, mengambil
   advisory lock MySQL agar dua repair tidak berjalan bersama, dan menjalankan
   urutan up yang dikenal. Command tidak menulis migration records secara manual.
   Maintenance, backup dan penghentian writers tetap tanggung jawab operator;
   opsi konfirmasi bukan bukti backup yang dapat diverifikasi aplikasi.

4. Jika migration sudah tercatat tetapi tabel bukti hilang, command menolak
   membuat tabel kosong: kasus tersebut memerlukan investigasi/restore bukti.
   Jika kolom, FK, trigger atau key konflik tidak dikenal, berhenti pada bagian
   tersebut. Jangan null-kan relasi, menghapus duplikat atau menebak snapshot.
5. Setelah langkah dikenal berhasil, jalankan pending migration melalui mekanisme
   Laravel normal pada staging/salinan dahulu. `migrate` akan melanjutkan up yang
   belum tercatat secara idempoten dan mencatatnya setelah berhasil. Jangan
   memasukkan/menghapus baris tabel migrations untuk melewati kegagalan.
6. Jalankan contacts:channel-preflight read-only; bandingkan bukti sebelum/sesudah.
   Perubahan yang diharapkan hanya struktur/registry, snapshot legacy yang belum
   ada, original ID NULL yang dapat dibuktikan dan flag hold batch lama.
   Status/kepemilikan kontak, atribusi copy dan target historis tidak berubah.
7. Uji duplicate global, concurrency, transfer/reservasi/arsip dan recovery semua
   channel sebelum mempertimbangkan membuka kembali traffic.

## Batas rollback dan restore

Migration copy dan attempt menolak rollback bila bukti sudah ada. Migration
request menolak pelepasan kolom berisi snapshot tim/approver; migration rolling
menolak pelepasan registry yang sudah berisi registrasi. Jangan memaksa
drop FK/tabel atau menghapus event agar down dapat berjalan. Rollback kode yang
tidak mengenali reservasi baru juga tidak aman ketika browser masih memiliki
outbox. Utamakan perbaikan maju dengan schema/bukti tetap tersedia.

Jika restore diperlukan, simpan salinan penuh keadaan gagal terlebih dahulu dan
rekonsiliasikan transaksi sejak backup; restore backup lama langsung ke produksi
dapat menghilangkan copy/claim yang sudah terjadi. Keputusan restore/reconciliation
di luar repair otomatis dan memerlukan persetujuan pemilik sistem.

## Pengujian MySQL/MariaDB yang masih wajib

- Upgrade dari schema/data lama, termasuk empat kontak tanpa tim/format invalid
  jika kondisi itu memang ditemukan pada salinan terkini; jangan mengubahnya.
- Putus proses setelah setiap CREATE/ALTER, setelah drop FK pertama, di tengah
  backfill, sesudah pemasangan trigger, dan sebelum catatan migration tersimpan.
  Ulangi up/repair; bandingkan semua bukti, constraints dan trigger.
- Uji DDL privilege hilang, orphan/duplicate key, trigger berbeda dan table
  berecord migration yang hilang: harus berhenti tanpa data fix otomatis.
- Uji duplikasi lintas channel/tim/arsip sebelum dan sesudah batas tujuh hari,
  semua race copy/transfer/archive, serta dua repair bersamaan (advisory lock).
