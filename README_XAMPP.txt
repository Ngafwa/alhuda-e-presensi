=========================================================================
PANDUAN INSTALASI LOKAL (XAMPP / LARAGON)
AL-HUDA E-PRESENSI & SPK DCMSORT (HTML, CSS, JAVASCRIPT, PHP, MYSQL)
MTs Ma'arif Al-Huda Wonoroto Magelang
=========================================================================

TEKNOLOGI YANG DIGUNAKAN:
- Frontend : HTML5, CSS3, JavaScript (Vanilla JS)
- Backend  : PHP 8.0+ (PDO + Session + HMAC-SHA256 + Algoritma SPK DCMSort)
- Database : MySQL 8.0+ / MariaDB 10.4+ (InnoDB, 7 Tabel Relasional)

LANGKAH INSTALASI DI XAMPP:
1. Ekstrak folder ini ke:
   C:\xampp\htdocs\alhuda-epresensi
2. Buka XAMPP Control Panel lalu jalankan Apache dan MySQL.
3. Buka browser dan kunjungi http://localhost/phpmyadmin
4. Klik menu "Import" -> pilih file:
   database/alhuda_epresensi.sql
   lalu klik "Go" / "Import".
   (Database `alhuda_epresensi` beserta 7 tabel dan data awal akan dibuat otomatis).
5. Jika MySQL Anda memakai kata sandi root selain kosong, ubah nilai DB_PASS di:
   config/database.php
6. Buka browser dan akses:
   http://localhost/alhuda-epresensi

AKUN DEFAULT (SUDAH TERISI OTOMATIS DI FORM LOGIN):
- Admin          : username `admin`          | sandi `19259402`
- Guru           : username `guru.hendra`    | sandi `19259402`
- Kepala Sekolah : username `kepsek.bambang` | sandi `19259402`
- Siswa (contoh) : username `20260103`       | sandi `19259402`

STRUKTUR FOLDER:
- index.html                   : Antarmuka utama HTML5
- assets/css/style.css         : Desain antarmuka CSS3
- assets/js/app.js             : Logika frontend JavaScript (Fetch API)
- config/database.php          : Koneksi PDO MySQL & helper JSON
- services/DcmSortService.php  : Implementasi algoritma SPK DCMSort di backend PHP
- services/QrCryptoService.php : Kriptografi Dynamic QR HMAC-SHA256
- services/AuthService.php     : Autentikasi session bcrypt & audit log
- api/auth.php                 : Endpoint login, logout, dan cek sesi
- api/dashboard.php            : Endpoint agregasi MySQL + klasifikasi DCMSort
- api/sessions.php             : Endpoint sesi presensi, QR rotasi 30 detik, scan NIS
- api/admin.php                : Endpoint CRUD pengguna MySQL
- api/export.php               : Ekspor laporan CSV/Excel hasil SPK DCMSort
- database/alhuda_epresensi.sql: Skema MySQL InnoDB + data awal lengkap
