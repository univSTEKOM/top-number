# Migrasi Panel Marketing Utama ke Filament

## Audit sebelum perubahan

Pemetaan mengikuti `routes/web.php`, controller, view, dan tes yang aktif. [Dokumentasi Tahap 1 dan 2](MARKETING_CHANNEL_IMPLEMENTATION.md) memperbarui aturan kanal khusus dalam audit lama.

| Fitur | Route existing | Controller | Blade | Status migrasi |
|---|---|---|---|---|
| Dashboard, target, tren 7 hari, input tim/perbandingan | GET `/dashboard` | `DashboardController` → `DashboardRecapService` | `dashboard` cabang Leader | `LeaderDashboard` |
| Stok, pencarian, asisten, kota, status, tanggal, pagination, rekap bulanan | GET `/leader/contacts` | `Leader\ContactController@index` | `leader.contacts.index` | `LeaderStock`, termasuk pemilihan per halaman |
| Ekspor stok tersamar dengan filter | GET `/leader/contacts/export` | `Leader\ContactController@export` | Tautan stok | Tautan di `LeaderStock` |
| Reservasi, konfirmasi dan recovery | POST `/leader/contacts/copy/prepare`, GET `/leader/contacts/copy/{batch}/state`, POST `…/{batch}/attempts/start`, `…/attempts/failed`, `…/complete`, `…/cancel` | `Leader\ContactCopyController` → `ContactCopyService`, `CopyAuditService` | `leader.contacts.index` + `contact-copy.js` | Aksi tabel memakai modul dan endpoint yang sama |
| WhatsApp sesudah konfirmasi | GET `/leader/contacts/{contact}/whatsapp` | `Leader\ContactController@whatsapp` | Endpoint, tanpa tombol di Blade stok | Tautan `whatsapp` untuk kontak yang disalin oleh Leader tersebut |
| Status manual tunggal dan bulk | PATCH `/leader/contacts/{contact}/status`, `/leader/contacts/bulk-status` | `Leader\ContactController@updateStatus/bulkUpdateStatus` | Tanpa aksi, endpoint menolak mutasi | Endpoint kompatibilitas tetap menolak mutasi |
| Arsip stok dan bukti aktivitas | GET `/leader/history` | `Leader\ContactHistoryController@index` | `leader.contact-histories.index` | `LeaderArchive` |
| Aktivitas historis, agregasi snapshot, dan ekspor | GET `/leader/activities`, `/leader/activities/export` | `MarketingActivityController` → `ActivitySummaryService` | `activities.index` | `LeaderActivities`, termasuk detail batch milik sendiri dan rekap harian |
| Permintaan stok, daftar tujuan, ketersediaan, riwayat dan log | GET/POST `/leader/requests` | `Leader\NumberRequestController@index/store` | `leader.requests.index` | `LeaderNumberRequests` |
| Setujui/tolak permintaan masuk | PATCH `/leader/requests/{numberRequest}/approve`, `…/reject` | `Leader\NumberRequestController@approve/reject` | `leader.requests.index` | Modal Filament mengirim ke endpoint existing |
| Anggota team dan ringkasan stok | GET `/dashboard`, GET `/leader/contacts` | `DashboardController`, `Leader\ContactController@index` | Dashboard dan stok | `LeaderTeam` |
| Sesi dan profil bersama | `/login`, `/logout`, `/profile`, `/password`, pemulihan sandi | Controller Auth dan `ProfileController` | `auth.*`, `profile.*` | `LeaderProfile`, autentikasi bersama tetap dipakai |

- Semua route operasional Leader memakai guard web, role `leader`, akun aktif, dan penugasan valid. `User::stockTeamId()` memakai `users.team_id`. `team_user` menampung penugasan asisten, dengan fallback ke tim utama jika pivot kosong. Channel legacy null berlaku sebagai Toploker.
- `Contact::activeTeamStock()` membatasi periode aktif dan tim. `availableForCopy()` memeriksa status bersama, bukti lama, format nomor, klaim level nomor dan reservasi. Blade memilih nomor tersedia di halaman saat ini, sampai 100. Filter dan ekspor menggunakan query yang sama.
- `ContactCopyBatch`, item, attempt, event, dan klaim basis data menyimpan jejak reservasi. Outbox browser berisi ID serta bukti percobaan di localStorage. `MarketingActivity` menyimpan snapshot per nomor. Arsip menghubungkan bukti dengan ID kontak asal. Hasil belum pasti tetap tertahan dan tinjauan administratif khusus Superadmin.
- Dashboard dipakai bersama Superadmin dan Asisten Marketing. Aktivitas dan format ekspornya dipakai bersama Superadmin, dengan cakupan tim dan masking bagi Leader. Laporan individu menghitung salinan terkonfirmasi berdasarkan pelaku, tim, channel historis dan tanggal. Rekap tim tetap memisahkan salinan terkonfirmasi dan bukti lama.
- Permintaan stok tetap menggunakan transaksi dan log pada controller Leader. Stok yang tersedia menghalangi pengajuan. Persetujuan hanya oleh Leader tim penerima dan hanya memindahkan stok siap copy.
- Panel Filament Owner (`/owner`) dan Superadmin (`/admin`) punya provider, middleware, serta kebijakan masing-masing. Resource administratif dan tinjauan reservasi tidak dipakai oleh panel Leader.

## Panel, route, dan transisi

`LeaderPanelProvider` memakai guard `web`. `AuthenticateLeader` menjalankan pemeriksaan panel pada request halaman dan update Livewire. `User::canAccessPanel()` mensyaratkan role Leader, akun aktif, tim yang ada, dan channel valid termasuk fallback null. Profil hanya mengirim nama, email, dan formulir sandi yang sudah didukung. Percobaan mengirim field role, team, dan channel ke endpoint profil diuji.

| Route Filament | Page | Aksi utama |
|---|---|---|
| GET `/marketing-utama` | `LeaderDashboard` | `openStock`, tautan aktivitas |
| GET `/marketing-utama/stok` | `LeaderStock` | `copyNumber`, `copySelected`, `whatsapp`, ekspor CSV |
| GET `/marketing-utama/aktivitas` | `LeaderActivities` | `batchDetails`, ekspor aktivitas CSV |
| GET `/marketing-utama/aktivitas/input-asisten` | `LeaderAssistantInputs` | Riwayat input Asisten Marketing, pencarian dan filter |
| GET `/marketing-utama/arsip` | `LeaderArchive` | `evidence` |
| GET `/marketing-utama/tim` | `LeaderTeam` | Tautan stok tim |
| GET `/marketing-utama/permintaan` | `LeaderNumberRequests` | Form pengajuan, `requestDetails`, `approve`, `reject` |
| GET `/marketing-utama/profil` | `LeaderProfile` | Ubah profil, ubah sandi, konfirmasi hapus akun |

Widget dashboard terdiri dari `LeaderOverview`, `LeaderActivityChart` dan `LeaderTeamChart`. Ringkasan menampilkan Copy hari ini, Stok siap copy, dan tiga aktivitas copy terbaru dengan tautan ke riwayat. Bagian Grafik aktivitas memuat tren mingguan dengan angka harian dan garis acuan, serta perbandingan harian dengan batang horizontal. Halaman operasional memakai tabel lokal dengan query sesuai kewenangan. Jumlah Resource baru adalah 0. Panel mendaftarkan `POST /marketing-utama/logout` sebagai route Filament standar dan menu logout menggunakan `POST /logout` bersama.

Login Leader tanpa URL tujuan dan `GET /dashboard` untuk Leader mengarah ke panel Filament. Fallback dashboard tersedia pada `GET /leader/dashboard-blade`. Halaman Blade stok, aktivitas, arsip, dan permintaan masih tersedia di URL lama untuk perbandingan. Blade dashboard dan aktivitas tetap dipakai role lain, seperti autentikasi serta profil bersama. Navigasi Leader, termasuk tautan dari fallback Blade, mengarah ke Filament.

Endpoint AJAX clipboard, endpoint transaksi permintaan, WhatsApp, ekspor, dan penolakan status manual tetap tersedia di `/leader/*`. Blade login dan pemulihan akun bersama berada di luar panel operasional. Tinjauan administratif tetap tersedia di panel Superadmin. Seluruh fitur operasional Leader memiliki pengganti Filament.

## Clipboard dan laporan

- Aksi tabel mengirim ID ke `resources/js/contact-copy.js`. Pemilihan semua berlaku untuk nomor siap copy pada halaman yang sedang tampil, dengan pilihan 10, 20, 50, atau 100 baris. Bulk mengirim subset yang dipilih. Tabel dan CSV menampilkan nomor tersamar seperti Blade.
- Blade dan Filament memakai konfigurasi endpoint, kunci localStorage per akun, serta daftar batch tertahan yang sama. Area pemulihan dipertahankan ketika tabel diperbarui oleh Livewire. Protokol existing menentukan kapan browser boleh menyentuh clipboard dan bagaimana kegagalan pasti, pending, unknown outcome, retry, atau tinjauan administratif diproses.
- Retry untuk fase `copied` meneruskan UUID batch, attempt, dan timestamp yang tersimpan. Jika clipboard berhasil dan respons `complete` hilang, retry menyelesaikan pencatatan secara idempotent. Backend menerima laporan browser sebagai bukti clipboard sesuai protokol Tahap 1.
- Dashboard dan performa pribadi memakai `DashboardRecapService`. Target 300/200/200, jumlah copy terkonfirmasi, sisa dan progres bersumber dari backend. Filter channel pada laporan dapat menampilkan capaian pribadi historis dalam tim yang boleh dilihat. Dashboard selalu memakai tim dan channel penugasan efektif saat ini.
- Riwayat dan CSV memakai snapshot identitas, tim, channel dan waktu. Riwayat tim boleh menyertakan snapshot pelaku lain dengan nomor tersamar sesuai izin existing. Detail batch hanya tersedia bagi pemilik di tim yang sama. Detail bukti arsip juga memakai team ID snapshot sehingga perpindahan kontak tidak membuka bukti milik tim lain.
- Tab Input Asisten Marketing menampilkan kontak stok dan arsip yang dapat diatribusikan kepada asisten, dengan waktu input asli, channel input, dan nomor tersamar. Cakupan mengikuti tim pemilik stok dan tim yang tercatat pada arsip. Log agregat impor lintas tim tidak dipakai karena tidak menyimpan jumlah per tim. Input asisten tidak memberi kredit target copy.
- Permintaan tim memakai validasi dan transaksi existing. Form pengajuan menunjukkan ketersediaan dari scope stok. Modal persetujuan dan penolakan menyerahkan validasi dan mutasi ke controller yang sama. Kontak invalid, klaim dan reservasi mengikuti definisi model pada panel maupun ekspor.

## Berkas diubah

| Area | Berkas |
|---|---|
| Panel dan akses | `bootstrap/providers.php`, `routes/web.php`, `app/Providers/Filament/LeaderPanelProvider.php`, `app/Http/Middleware/AuthenticateLeader.php`, `app/Models/User.php` |
| Pages | `app/Filament/Leader/Pages/Leader{Page,Dashboard,Stock,Activities,AssistantInputs,Archive,Team,NumberRequests,Profile}.php` |
| Widgets | `app/Filament/Leader/Widgets/Leader{Overview,ActivityChart,TeamChart}.php` |
| Controller | `app/Http/Controllers/Auth/AuthenticatedSessionController.php`, `app/Http/Controllers/{Dashboard,MarketingActivity,Profile}Controller.php`, `app/Http/Controllers/Leader/{Contact,ContactHistory,NumberRequest}Controller.php` |
| Model dan query bersama | `app/Models/{Contact,ContactCopyBatch,MarketingActivity,NumberRequest,Team}.php`, `app/Services/{ActivitySummaryService,ContactFilter,DashboardRecapService}.php` |
| Clipboard dan transisi Blade | `resources/js/contact-copy.js`, `resources/views/dashboard.blade.php`, `resources/views/layouts/navigation.blade.php`, `resources/views/leader/contacts/{index,copy-config}.blade.php` |
| View Filament | `resources/views/filament/leader/pages/{activities,assistant-inputs,archive,dashboard,profile,requests,stock,team}.blade.php`, `resources/views/filament/leader/partials/{activity-tabs,archive-evidence,batch-details,daily-trend,date-fields,messages,request-details,request-response}.blade.php`, `resources/views/filament/leader/widgets/{activity-chart,overview,team-chart}.blade.php`, `resources/views/filament/leader/styles.blade.php` |
| Tes | `tests/Feature/Leader/{LeaderPanelTest,NumberRequestTest,TeamContactCopyTest}.php`, `tests/Feature/{ChannelAccountStageOneTest,ChannelTeamInputTest,CopyReservationStageOneTest,MarketingStageTwoTest}.php` |
| Dokumentasi | `docs/LEADER_FILAMENT_MIGRATION.md` |

Migration baru berjumlah 0. Verifikasi memakai SQLite in-memory untuk PHPUnit dan satu database SQLite lokal khusus pengujian Chromium.

## Verifikasi dan perbandingan

| Pemeriksaan | Hasil |
|---|---|
| PHPUnit, seluruh suite | **169 tes lulus, 1.867 assertion**, termasuk riwayat input asisten serta regresi Owner dan Superadmin. |
| JavaScript clipboard | **24 tes lulus** dengan `node --test --test-isolation=none tests/Frontend/contact-copy.test.mjs`. Mode satu proses dipakai karena subprocess Node ditolak di sandbox. |
| Chromium dengan Clipboard API pada server lokal | Lulus untuk copy tunggal dan subset bulk. Select all pada halaman kedua hanya menyalin ID halaman kedua. Pengujian memakai isi clipboard yang dibaca balik dari browser. |
| Chromium, pemulihan dan gagal izin | Lulus untuk izin tulis yang ditolak, respons start yang diperlambat, respons complete yang sengaja dihilangkan setelah commit, refresh, dan buka tab baru setelah tab asal ditutup. Retry memakai UUID, attempt dan timestamp yang sama, tanpa menulis clipboard lagi. |
| Chromium, tampilan dan permintaan | Lulus untuk modal detail batch, modal persetujuan yang memanggil controller existing, tabel dalam area scroll pada viewport 390 px, serta ringkasan dan grafik dashboard pada desktop dan lebar 390 px. |
| Build dan pemeriksaan statis | Vite production build, Laravel Pint pada PHP yang disentuh, kompilasi Blade, daftar route dan `git diff --check` lulus. |

Dalam skenario Chromium yang sama, urutan ID dan status stok halaman pertama cocok antara Blade dan Filament. Target, 5 nomor terkonfirmasi, persentase, dan sisa target juga cocok. Uji HTTP dan Livewire menutup akses role lain, akun nonaktif, serta penugasan yang menjadi invalid setelah halaman dirender. Suite yang sama mencakup stok antartim, klaim paralel, arsip, snapshot pengguna terhapus, perubahan channel dan tim, pergantian tanggal, idempotensi, dan regresi Owner serta Superadmin.

Verifikasi browser langsung mencakup Chromium headless di Windows. Browser dan perangkat operasional lain serta MySQL/MariaDB belum diuji. Jalur hasil clipboard tidak pasti dan tinjauan administratif juga dicakup oleh tes state machine serta endpoint existing. Pekerjaan operasional berhenti pada verifikasi lokal dan penyerahan laporan.
