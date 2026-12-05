# Panduan Upload ke InfinityFree

Panduan memasang **KM Hidroponics** di hosting gratis [InfinityFree](https://www.infinityfree.com). Langkahnya juga berlaku untuk hosting PHP + MySQL lain, misalnya ByetHost atau AwardSpace.

> Tampilan dan nama menu di panel InfinityFree bisa sedikit berbeda dari yang ditulis di sini karena mereka sesekali memperbarui panelnya. Alurnya tetap sama.

---

## 0. Siapkan paket di komputer

Buka **PowerShell**, lalu jalankan:

```powershell
powershell -ExecutionPolicy Bypass -File C:\xampp\htdocs\hidroponics\deploy\buat-paket.ps1
```

Hasilnya ada di `deploy\paket\`:

| File / folder | Untuk apa |
|---|---|
| `htdocs\` | Isi folder ini yang di-upload ke folder `htdocs` di hosting |
| `kmhidroponics-htdocs.zip` | Isi yang sama dalam bentuk zip |
| `database_hosting.sql` | Di-import ke database hosting (berisi tabel kosong + pilihan bawaan + akun admin) |
| `migrasi-*.sql` | **Hanya** untuk database hosting yang sudah terisi, saat update (lihat bagian Update) |

Jalankan ulang skrip ini **setiap kali ada perubahan kode** sebelum upload.

---

## 1. Buat akun hosting

1. Daftar di https://www.infinityfree.com, lalu verifikasi email.
2. Klik **Create Account** (akun hosting).
3. Pilih **subdomain gratis**, misalnya `kmhidroponics.rf.gd`, atau pakai domain sendiri.
4. Tunggu sampai status akun **Active**. Biasanya beberapa menit, kadang sampai beberapa jam.
5. Buka **Account Details** dan catat:
   - **FTP Hostname**, **FTP Username**, **FTP Password**
   - Password akun ini juga dipakai sebagai **password MySQL**.

---

## 2. Buat database

1. Buka **Control Panel** akun hosting, lalu menu **MySQL Databases**.
2. Buat database baru, misalnya dengan nama `hidro`. Nama lengkapnya akan menjadi seperti `if0_37123456_hidro`.
3. Catat empat data ini:

| Di panel | Contoh |
|---|---|
| MySQL Host Name | `sql301.infinityfree.com` |
| MySQL DB Name | `if0_37123456_hidro` |
| MySQL User Name | `if0_37123456` |
| MySQL Password | password akun hosting (lihat Account Details) |

> Host database **bukan** `localhost`. Pakai host yang tertulis di panel.

---

## 3. Import database

1. Di halaman **MySQL Databases**, klik **Admin** / **phpMyAdmin** di sebelah database tadi.
2. Pilih database `if0_..._hidro` di panel kiri.
3. Buka menu **Import**, pilih file `deploy\paket\database_hosting.sql`, lalu klik **Go** / **Import**.
4. Pastikan muncul 10 tabel: `admin`, `catatan`, `jenis_tanaman`, `kategori`, `kebun`, `kondisi`, `status_tanaman`, `tanaman`, `tempat`, `users`.

> **Mau membawa data dari komputer (XAMPP)?** Lewati `database_hosting.sql`. Di phpMyAdmin lokal (http://localhost/phpmyadmin), pilih database `km_hidroponics`, buka **Export**, format **SQL**, lalu klik **Go**. Import file hasil export itu ke database hosting. Akun pengguna, kebun, dan akun admin lokal ikut terbawa.

---

## 4. Isi pengaturan database (`config.db.php`)

1. Di folder `deploy\paket\htdocs\`, **salin** `config.db.example.php` lalu ganti nama salinannya menjadi **`config.db.php`**.
2. Buka `config.db.php` dengan editor (VS Code / Notepad), lalu isi dengan data dari langkah 2:

```php
<?php
define('DB_HOST', 'sql301.infinityfree.com');
define('DB_NAME', 'if0_37123456_hidro');
define('DB_USER', 'if0_37123456');
define('DB_PASS', 'password-akun-hosting');
```

> `config.db.php` **tidak ikut** di zip dan tidak masuk git. Upload file ini sekali saja. Saat nanti upload versi baru, file ini tidak tertimpa.

---

## 5. Upload file

### Cara A: FileZilla (disarankan, paling andal)
1. Install [FileZilla](https://filezilla-project.org/).
2. Isi **Host**, **Username**, **Password** dengan data FTP (langkah 1), **Port** `21`, lalu klik **Quickconnect**.
3. Di panel kanan (server), buka folder **`htdocs`**.
4. **Hapus** file bawaan hosting di sana, misalnya `index2.html`.
5. Dari panel kiri, buka `C:\xampp\htdocs\hidroponics\deploy\paket\htdocs\`, pilih **semua isinya** (termasuk `.htaccess` dan `config.db.php`), lalu seret ke `htdocs` di kanan.

> Kalau `.htaccess` tidak terlihat di FileZilla, aktifkan menu **Server → Force showing hidden files**.

### Cara B: File Manager di browser
1. Di Control Panel, buka **Online File Manager**, lalu folder **`htdocs`**.
2. Hapus `index2.html`.
3. Upload `kmhidroponics-htdocs.zip`, lalu **Extract** di folder `htdocs`, dan hapus zip-nya setelah selesai.
4. Upload juga `config.db.php` ke `htdocs`.

> Kalau File Manager tidak bisa meng-extract zip, pakai Cara A.

Susunan akhir di hosting harus seperti ini:

```
htdocs/
├── .htaccess
├── index.php, kebun.php, profil.php, login.php, register.php, logout.php, api.php
├── config.php
├── config.db.php          <- berisi data database hosting
├── config.db.example.php
├── inc/  assets/  adminsakti/
```

---

## 6. Aktifkan HTTPS (SSL)

1. Di client area InfinityFree, buka **Free SSL Certificates**, lalu pasang sertifikat untuk domain Anda. Untuk sebagian subdomain gratis, SSL sudah aktif otomatis.
2. Setelah `https://domain-anda` bisa dibuka, paksa semua pengunjung memakai HTTPS. Edit `htdocs/.htaccess` lalu hapus tanda `#` di tiga baris paling bawah:

```apache
RewriteEngine On
RewriteCond %{HTTPS} off
RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

---

## 7. Cek setelah online

| Buka | Hasil yang benar |
|---|---|
| `https://domain-anda/` | Diarahkan ke halaman **Masuk** |
| Daftar akun lalu login | Muncul "Registrasi berhasil", lalu "Login berhasil" |
| `https://domain-anda/adminsakti/` | Halaman login **Panel Admin** |
| `https://domain-anda/inc/auth.php` | **403 Forbidden** |
| `https://domain-anda/config.db.php` | Halaman **kosong** (tidak menampilkan password) |

Kalau muncul *"Database belum siap..."*, cek lagi isi `config.db.php` (host, nama database, user, password) dan pastikan langkah 3 sudah dilakukan.

### Wajib segera setelah online
1. Masuk ke `/adminsakti` dengan `admin` / `admin12345`.
2. Buka menu **Akun admin**, lalu **ganti username dan password**.

---

## Update versi baru

1. Jalankan lagi `deploy\buat-paket.ps1`.
2. Upload isi `deploy\paket\htdocs\` ke `htdocs`, timpa file lama. `config.db.php` di server tetap aman karena tidak ada di paket.
3. **Jangan** import ulang `database_hosting.sql`, karena semua data di hosting akan terhapus.
4. Kalau ada file migrasi baru di `deploy\paket\` (`migrasi-01-...sql`, `migrasi-02-...sql`, dst.), jalankan yang **belum pernah** dijalankan, urut dari nomor terkecil: phpMyAdmin hosting → pilih database → **Import** → pilih file → **Go**. Data lama tetap aman.

| Migrasi | Isi |
|---|---|
| `migrasi-01-jenis-panen-selesai.sql` | Jenis panen (sekali/berulang) dan tanaman selesai |

> Database yang dibuat dari `database_hosting.sql` versi terbaru sudah berisi semua migrasi di atas, jadi tidak perlu dijalankan lagi.

---

## Batasan hosting gratis

- InfinityFree membatasi jumlah **hits per hari**. Dashboard kebun mengambil data terbaru dari server setiap 15 detik (±240 request per jam per tab yang terbuka), dan ini ikut dihitung. Untuk beberapa pengguna biasanya masih aman. Tutup tab dashboard yang tidak dipakai.
- InfinityFree memakai pemeriksaan keamanan berbasis JavaScript dan cookie di browser. Web ini dibuka lewat browser biasa, jadi tidak masalah, tapi API-nya tidak bisa dipanggil dari aplikasi lain di luar browser.
- Hosting gratis tidak menjamin cadangan. **Export database secara berkala** lewat phpMyAdmin hosting (menu **Export**).
