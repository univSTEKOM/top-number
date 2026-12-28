# Audit panel Asisten Marketing

Audit dilakukan terhadap implementasi Blade sebelum migrasi Filament.

| Fitur lama | Route | Controller/service | View lama | Implementasi Filament |
|---|---|---|---|---|
| Dashboard pribadi, total keseluruhan dan bulan berjalan, grafik input dan target tujuh hari | `GET /dashboard` | `DashboardController`, `DashboardRecapService` | `dashboard.blade.php` cabang `isSubLeader()` | Dashboard dan widget Filament |
| Daftar input periode aktif dan channel akun, 20 per halaman | `GET /sub-leader/contacts` | `SubLeader/ContactController::index`, `Contact` | `subleader/contacts/index.blade.php` | Tabel Input Nomor |
| Input satuan, input teks massal dan paste | `POST /sub-leader/contacts` | `SubLeader/ContactController::store`, `ContactImportService` untuk Topmatch, `City`, `PhoneNumber`, `SystemAuditService` | `subleader/contacts/index.blade.php` | Aksi formulir Filament pada Input Nomor |
| Import CSV, TXT, XLSX dan XLS hingga 20 MB | `POST /sub-leader/contacts/import` | `SubLeader/ContactController::import`, `ContactImportService`, PhpSpreadsheet, `SystemAuditService` | `subleader/contacts/index.blade.php` | Form unggah multipart di Input Nomor menuju endpoint yang sama |
| Arsip pribadi, pencarian nama/nomor, periode arsip, pilihan 10/20/50/100 per halaman, status dan bukti aktivitas | `GET /sub-leader/history` | `SubLeader/ContactHistoryController::index`, `ContactHistory::withSharedStatus()`, `MarketingActivity` | `subleader/contact-histories/index.blade.php` | Tabel baca-saja dan modal bukti aktivitas |
| Edit nama/email, ubah kata sandi, hapus akun dengan kata sandi | `GET /profile`, `PATCH /profile`, `PUT /password`, `DELETE /profile` | Breeze `ProfileController`, `ProfileUpdateRequest`, `Auth/PasswordController` | `profile/edit.blade.php` dan `profile/partials/*` | Profil Filament dengan form ke controller Breeze yang sama |
| Login, logout dan pemulihan kata sandi | `GET/POST /login`, `POST /logout`, route pemulihan Breeze | `Auth/AuthenticatedSessionController`, `Auth/LoginRequest`, controller reset Breeze | `auth/*`, `layouts/navigation.blade.php` | Login/pemulihan Breeze, menu akun dan logout Filament |

## Akses dan penyimpanan

- Route lama memakai `auth`, `role:sub_leader` dan `EnsureMarketingAssignment`. Penugasan Asisten menerima Toploker, Topmatch, serta channel `null` yang diperlakukan sebagai Toploker. Channel Kerja Malam hanya berlaku untuk Marketing Utama.
- `User::inputTeamIds()` membaca `team_user` menurut ID tim. `users.team_id` dipakai jika pivot kosong. Penyimpanan mendistribusikan baris yang lolos validasi dan dedup secara bergiliran. Audit tidak menemukan pemilihan tim aktif atau tim tujuan oleh pengguna.
- Toploker memakai `Nama Perusahaan, Nomor HP, Kota`; parser memisahkan kota dan nomor dari akhir baris sehingga nama dapat mengandung koma. Topmatch memakai `Nama Perusahaan, Nomor HP`. Parser menerima koma, titik koma, dan pipa. Paste memakai textarea biasa. Alpine hanya mengganti mode form dan mengelola dropdown arsip. Kontak dikirim via HTTP form dan grafik lama dirender dengan Chart.js.
- `Contact::recentPhoneReservations()` memakai awal hari enam tanggal sebelumnya, mencakup hari berjalan dan enam hari kalender sebelumnya. `contact_phone_reservations` dan trigger database melindungi dedup global saat penyimpanan. `ArchiveMonthlyContacts` memindahkan atribusi penginput, tim, channel, serta status ke arsip. `MarketingActivity` dan `AuditLog` menyediakan snapshot aktor pada bukti aktivitas dan audit sistem.
- Dashboard dan arsip lama memfilter menurut `COALESCE(input_by, sub_leader_id)`. Daftar aktif juga memfilter periode dan channel akun. Ketiganya sebelumnya tidak memfilter tim aktif pengguna. Relasi bukti lama memakai ID kontak asli tanpa memeriksa tim pada baris bukti, sehingga perpindahan stok dapat mengaitkan bukti tim berbeda.
- Riwayat memakai periode arsip bulanan, tanpa filter hari, tim atau channel. Audit tidak menemukan export, tindakan copy, stok tim, permintaan nomor, perubahan status manual, atau halaman aktivitas terpisah yang dapat diakses oleh Asisten.
- Input lama menyimpan setiap baris yang lolos dan mencatat audit setelah insert. Error database atau audit yang tidak terduga dapat meninggalkan hasil sebagian karena belum ada transaksi pembungkus. Baris invalid atau duplikat merupakan kegagalan sebagian yang disengaja dan dilaporkan lewat ringkasan.
- Baseline PHPUnit dengan SQLite in-memory pada PHP 8.4.20 lulus dengan 169 test dan 1.869 assertion.

## Implementasi

- Login Breeze mengarahkan Asisten dengan penugasan valid ke `/asisten-marketing`. Dashboard, Input Nomor, Riwayat Nomor Saya dan Profil memakai guard `web`. `AuthenticateAssistant` memakai `User::canAccessPanel()` pada halaman dan dipasang sebagai middleware persisten Livewire. Form HTTP untuk import dan profil memakai pemeriksaan role, status dan penugasan yang sama dengan route Asisten lama. Logout memakai Breeze.
- `AssistantContactInput` dipakai oleh aksi Livewire serta controller Blade. `ContactImportService` menangani normalisasi, dedup global dan putaran pembagian ke tim. Validasi dan parsing mempertahankan format masing-masing channel. Kontak, reservasi dedup, dan pencatatan audit masuk dalam satu transaksi. Kegagalan validasi dan duplikat per baris dilaporkan dalam ringkasan hasil.
- Daftar aktif, arsip dan rekap dashboard mengambil data pribadi dalam cakupan tim penugasan saat ini. Rekap dan arsip tetap mencakup channel asal yang berbeda dari channel akun saat ini. Bukti aktivitas harus sesuai dengan tim dari snapshot arsip. Perubahan penugasan dapat mengubah visibilitas, sementara atribusi yang tersimpan tetap mengacu pada data historis.
- Form import multipart memakai endpoint HTTP lama dan batas unggahan lama sehingga batas file tidak bergantung pada aturan unggahan sementara Livewire. Form profil memanggil controller Breeze yang sama, termasuk verifikasi kata sandi saat menghapus akun dari profil lama.
- Fallback Blade tersedia di `/sub-leader/dashboard-blade`, `/sub-leader/contacts`, `/sub-leader/history`, dan `/profile`. Route, view, serta penanganan stok dan clipboard panel lain tetap tersedia. Migrasi aplikasi ini tidak memerlukan perubahan schema.

## Cakupan verifikasi lokal

- PHPUnit memakai SQLite in-memory sesuai pengaman `Tests\TestCase`. Suite menggunakan PHP 8.4.20 dan `memory_limit=256M` untuk menjalankan suite lengkap beserta fixture XLSX. `tests/Feature/SubLeader/AssistantPanelTest.php` dan `AssistantPanelInputTest.php` mencakup HTTP, Livewire, akses dan penugasan, parsing, dedup, rollback, profil, arsip dan atribusi.
- Smoke test terpisah memakai instance MySQL 8.0.46 lokal pada loopback dengan schema fixture. Pemeriksaan mencakup migration yang sudah ada, input massal parsial, penugasan pivot dan fallback, dedup global di sekitar tengah malam, import XLSX, rollback kontak dan reservasi, serta arsip dan cakupan dashboard setelah perpindahan tim.
- Chrome headless memeriksa login, grafik, aksi input satuan dan massal, validasi kota, upload XLSX, arsip dan profil pada lebar 390 piksel. Browser tidak mencatat exception JavaScript atau permintaan HTTP yang gagal dalam alur tersebut.
- PHP 8.3, MariaDB, perangkat fisik, browser lain, file mendekati 20 MB dan beban serentak pada MySQL belum diverifikasi. Snapshot arsip dan audit diuji setelah penghapusan akun. Kontak aktif masih memakai FK yang sudah ada, termasuk `contacts.input_by` dengan `nullOnDelete()`.

| Pemeriksaan | Hasil |
|---|---:|
| PHPUnit lengkap | 184 test, 2.184 assertion lulus |
| Tes baru autentikasi, authorization, Livewire dan profil | 4 test, 130 assertion lulus |
| Tes baru input dan visibilitas multi-team | 2 test, 43 assertion lulus |
| Tes baru validasi, paste, import, dedup dan rollback | 6 test, 114 assertion lulus |
| Tes baru arsip, pagination, snapshot dan atribusi | 3 test, 28 assertion lulus |
| Owner Panel | 8 test, 291 assertion lulus |
| Superadmin Panel, import dan reset password | 10 test, 204 assertion lulus |
| Marketing Utama, stok/copy, status dan NumberRequest | 56 test, 706 assertion lulus |
| Smoke test MySQL 8.0.46 | 11 pemeriksaan lulus |
| Regresi JavaScript clipboard | 24 test lulus |

Output lokal tersedia di `storage/framework/assistant-all.log`, `assistant-all.junit.log`, `assistant-mysql-smoke.log`, `assistant-browser.log` dan `assistant-frontend.log`.
