# KM Hidroponics

Aplikasi web untuk mencatat tumbuh kembang tanaman hidroponik rumahan: tabel pertumbuhan, tempat tanam, kalender semai, pindah tanam, dan panen, serta catatan hama dan nutrisi. Setiap pengguna bisa punya beberapa kebun. Admin mengatur pilihan yang dipakai semua kebun.

Dibuat dengan PHP + MySQL/MariaDB (XAMPP), tanpa framework.

> `Kebun G5.html` adalah **desain acuan** (versi yang hanya menyimpan data di browser). File ini tidak dipakai aplikasi dan **jangan diubah**. Fitur baru di file ini diterapkan ke versi PHP.

---

## Akses penting

| Halaman | Alamat |
|---|---|
| Aplikasi (pengguna) | http://localhost/hidroponics/ |
| Panel admin | http://localhost/hidroponics/adminsakti/ |
| phpMyAdmin | http://localhost/phpmyadmin (database `km_hidroponics`) |

### Akun admin bawaan

| Username | Password |
|---|---|
| `admin` | `admin12345` |

**Segera ganti** di panel admin, menu **Akun admin**. Selama password bawaan belum diganti, panel admin menampilkan peringatan.

- Hanya ada **satu** akun admin. Username dan password-nya bisa diganti, tapi akun admin tidak bisa ditambah.
- Login admin terpisah dari login pengguna biasa.

### Lupa password admin

Jalankan perintah ini di phpMyAdmin (tab SQL, database `km_hidroponics`). Akun admin akan kembali ke `admin` / `admin12345`:

```sql
UPDATE admin
SET username = 'admin',
    password_hash = '$2y$10$RTtsMRJ6c8RPHAKEYKBYPunD5VO1ZmbJmf5Wq2c7MSP8wDyL.Ses2',
    pw_bawaan = 1
WHERE id = 1;
```

Setelah itu, masuk ke panel admin lalu ganti lagi password-nya.

---

## Instalasi

1. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
2. Letakkan folder proyek di `C:\xampp\htdocs\hidroponics`.
3. Buat database dengan salah satu cara berikut:
   - **phpMyAdmin**: menu **Import**, pilih `database.sql`, lalu klik **Go**.
   - **Terminal**: `C:\xampp\mysql\bin\mysql.exe -u root < database.sql`
4. Buka http://localhost/hidroponics/, klik **Daftar**, lalu buat kebun pertama. Centang "Isi dengan data contoh" kalau ingin langsung ada isinya.

> **Sudah punya database dari versi sebelumnya?** Jangan import ulang. Jalankan file `deploy\migrasi-*.sql` yang belum pernah dijalankan (tab **Import** di phpMyAdmin, database `km_hidroponics`). Data tetap aman.

> **Perhatian:** mengimpor ulang `database.sql` **menghapus semua data** (pengguna, kebun, dan akun admin kembali ke bawaan). Buat cadangan dulu (lihat [Cadangan data](#cadangan-data)).

### Konfigurasi

Semua pengaturan ada di [`config.php`](config.php):

| Konstanta | Bawaan | Keterangan |
|---|---|---|
| `APP_NAME` | `KM Hidroponics` | Nama aplikasi di halaman masuk dan bilah atas |
| `DB_HOST` | `localhost` | Host MySQL |
| `DB_NAME` | `km_hidroponics` | Nama database |
| `DB_USER` | `root` | User MySQL |
| `DB_PASS` | *(kosong)* | Password MySQL |

Zona waktu diatur ke `Asia/Jakarta`.

Di **hosting**, `config.php` tidak perlu diubah. Buat file `config.db.php` (salinan dari `config.db.example.php`) berisi data database hosting. File ini dibaca lebih dulu dan tidak ikut paket upload maupun git, jadi tidak tertimpa saat update.

---

## Hosting (InfinityFree)

Langkah lengkapnya ada di [`deploy/PANDUAN-INFINITYFREE.md`](deploy/PANDUAN-INFINITYFREE.md). Ringkasnya:

1. Jalankan `deploy\buat-paket.ps1`. Hasilnya di `deploy\paket\`: folder `htdocs\`, file zip, dan `database_hosting.sql`.
2. Buat database di panel hosting, lalu import `database_hosting.sql` lewat phpMyAdmin.
3. Isi `config.db.php` dengan data database hosting.
4. Upload isi `deploy\paket\htdocs\` beserta `config.db.php` ke folder `htdocs` di hosting.
5. Aktifkan SSL, lalu segera ganti password admin.

---

## Fitur

### Pengguna
- **Daftar / Masuk** dengan email dan password (minimal 8 karakter).
- **Kebun saya**: daftar kebun milik pengguna. Kebun bisa ditambah, diubah, dan dihapus. Klik sebuah kebun untuk membuka dashboard-nya.
- **Dashboard kebun** dengan empat menu:
  - **Tabel pertumbuhan**: filter, urutan, serta kondisi dan catatan kondisi yang bisa diubah langsung dari tabel. Tanaman yang sudah selesai dipisah ke kelompok merah **Tanaman Selesai** di bawah tabel (lihat [Tanaman selesai](#tanaman-selesai)).
  - **Tempat tanam** dan **Rencana tanam** (tombol "Mulai tanam"). Tanaman panen berulang ditandai 🔁.
  - **Kalender & jadwal**: timeline per tanaman dan agenda mendatang.
  - **Catatan tanaman**: catatan per kategori.
- **Profil**: ubah nama, email, dan password, pilih **warna tema** (6 pilihan), dan pilih **mode** Terang/Gelap/Ikuti perangkat.
- Setiap kali data disimpan, muncul notifikasi "Data berhasil ditambahkan/diubah/dihapus".
- Data tersinkron antarperangkat: dashboard mengambil data terbaru dari server setiap 15 detik. Kalau koneksi putus saat menyimpan, aplikasi mencoba lagi otomatis tiap 8 detik (maks. 5 kali).

#### Tanaman selesai
Tanaman dianggap **selesai** kalau:
- statusnya bertipe **Selesai** (misalnya lewat tombol **Selesai** di tabel), atau
- jenis panennya **sekali panen** dan tanggal panennya **sudah lewat**. Ini terjadi otomatis.

Tanaman **panen berulang** tidak pernah selesai otomatis.

Tombol **Aktifkan lagi** mengembalikan tanaman ke Tabel pertumbuhan. Setelah itu tanaman tersebut tidak lagi selesai otomatis walaupun tanggal panennya sudah lewat. Hal yang sama berlaku kalau statusnya diganti ke "Sedang ditanam" lewat form.

Tanaman selesai tidak dihitung di statistik Total/Semai/Siap panen/Perlu perhatian, dan tidak tampil di Tempat tanam maupun Timeline. Jumlahnya tampil di kotak **Tanaman selesai**.

### Admin (`/adminsakti`)
| Menu | Isi |
|---|---|
| **Ringkasan** | Jumlah pengguna, kebun, tanaman, dan catatan; semua pilihan; pengguna terbaru |
| **Pengguna** | Cari berdasarkan nama/email, filter status, **reset password**, **hapus akun** |
| **Tanaman** | Pilihan **Jenis**, **Jenis panen**, **Status**, dan **Kondisi** tanaman |
| **Catatan** | Pilihan **Kategori** catatan |
| **Akun admin** | Ganti username dan password admin |

#### Pilihan (jenis, jenis panen, status, kondisi, kategori)
- Berlaku untuk **semua kebun semua pengguna**.
- Pilihan yang **masih dipakai tidak bisa dihapus**, tapi namanya bisa diubah. Semua data otomatis ikut nama baru.
- **Status** punya *tipe*:
  - **Aktif**: tanaman tampil di Tabel pertumbuhan, kalender, dan statistik.
  - **Selesai**: tanaman tampil di kelompok Tanaman Selesai. Contoh status tambahan: "Gagal / mati".
  - **Rencana**: tanaman tampil di daftar Rencana tanam.

  Setiap tipe wajib punya minimal satu status.
  - "Mulai tanam" memindahkan tanaman ke status Aktif yang pertama.
  - Tombol "Selesai" memindahkan tanaman ke status Selesai yang pertama.
- **Jenis panen** punya tanda **panen berulang**:
  - **Tidak dicentang (sekali panen)**: tanaman otomatis selesai setelah tanggal panen lewat.
  - **Dicentang**: tanaman ditandai 🔁 dan tidak otomatis selesai.

  Bawaan: "Sekali panen" dan "Panen berulang". Minimal harus ada satu jenis panen.
- **Kondisi** punya warna label dan tanda "perlu perhatian". Kondisi yang bertanda ini dihitung di statistik "Perlu perhatian atau sakit".

#### Hapus akun pengguna
Ada dua pilihan:
1. **Hapus akun, simpan data kebun**: pengguna tidak bisa masuk lagi. Kalau ia **mendaftar lagi dengan email yang sama**, akun aktif kembali dan semua kebunnya muncul lagi. Akun seperti ini terlihat di filter "Dihapus, data disimpan" dan bisa dihapus permanen nanti.
2. **Hapus akun beserta semua data kebun**: akun, kebun, tempat, tanaman, dan catatan terhapus permanen.

Selama akun masih berstatus "dihapus, data disimpan", emailnya tetap terpakai. Email itu tidak bisa dipakai akun lain sampai admin menghapusnya permanen.

#### Reset password pengguna
Admin menentukan password baru (atau memakai tombol **Acak**), lalu memberikannya ke pengguna. Kalau pengguna itu sedang login, ia otomatis keluar.

---

## Struktur file

```
hidroponics/
├── Kebun G5.html       Desain acuan (JANGAN diubah, tidak dipakai aplikasi)
├── index.php           Dashboard satu kebun (index.php?k=ID)
├── kebun.php           Daftar kebun milik pengguna
├── profil.php          Profil, password, tema & mode
├── login.php           Masuk
├── register.php        Daftar (juga memulihkan akun yang dihapus dengan data disimpan)
├── logout.php          Keluar
├── api.php             API JSON untuk dashboard (wajib login + token CSRF)
├── config.php          Pengaturan aplikasi & koneksi database
├── config.db.example.php  Contoh config.db.php untuk hosting
├── .htaccess           Halaman utama index.php, blokir file .sql/.md, opsi paksa HTTPS
├── database.sql        Struktur database + data awal
├── deploy/
│   ├── buat-paket.ps1  Membuat paket siap upload (deploy\paket\)
│   ├── migrasi-*.sql   Perubahan struktur untuk database yang sudah ada
│   └── PANDUAN-INFINITYFREE.md
├── adminsakti/
│   └── index.php       Panel admin
├── inc/                (tidak bisa dibuka dari browser, diblokir .htaccess)
│   ├── auth.php        Sesi login pengguna, CSRF, pesan flash
│   ├── admin.php       Login admin
│   ├── data.php        Akses data kebun, data contoh, get_state()
│   └── layout.php      Kepala halaman, bilah atas, daftar tema
└── assets/
    ├── style.css       Gaya dasar (disalin dari Kebun G5.html)
    ├── theme.css       Warna tema, halaman login/kebun/profil/admin
    └── app.js          Logika dashboard kebun
```

---

## Database (`km_hidroponics`)

```
admin (1 akun)

users 1──n kebun 1──n tempat
                  1──n tanaman ──> jenis_tanaman, jenis_panen, status_tanaman, kondisi
                  1──n catatan ──> kategori
```

| Tabel | Isi |
|---|---|
| `admin` | Satu akun admin (`id = 1`). `pw_bawaan = 1` berarti password belum diganti |
| `users` | Pengguna. `dihapus_at` terisi = akun dihapus tapi data disimpan. `sesi_versi` naik saat reset/hapus sehingga login lama tidak berlaku |
| `kebun` | Kebun milik pengguna |
| `tempat` | Tempat tanam per kebun |
| `tanaman` | Tanaman per kebun (aktif, selesai, atau rencana, tergantung tipe statusnya). `tetap_aktif = 1` berarti tidak otomatis selesai (tombol "Aktifkan lagi") |
| `catatan` | Catatan per kebun |
| `jenis_tanaman`, `jenis_panen`, `status_tanaman`, `kondisi`, `kategori` | Pilihan global yang dikelola admin |

Aturan hapus:
- Menghapus **pengguna** (permanen) atau **kebun** ikut menghapus semua tempat, tanaman, dan catatan di dalamnya.
- Menghapus **tempat** membuat tanaman di tempat itu menjadi "tanpa tempat".
- **Pilihan** yang masih dipakai tidak bisa dihapus.

---

## Keamanan

- Password pengguna dan admin disimpan sebagai **hash** (`password_hash`), tidak pernah dalam bentuk teks biasa.
- Semua formulir dan API memakai **token CSRF**.
- Setiap pengguna hanya bisa membuka dan mengubah **kebun miliknya sendiri**.
- Login admin yang salah diperlambat untuk mempersulit tebakan password.
- Folder `inc/` diblokir dari browser lewat `inc/.htaccess`.
- Alamat panel admin `/adminsakti` sebaiknya tidak disebarkan. Kalau ingin mengganti alamatnya, ganti nama folder `adminsakti`; tidak ada kode lain yang perlu diubah.

**Sebelum dipasang di server publik (bukan localhost):**
1. Ganti username dan password admin.
2. Beri password pada user MySQL dan isi `DB_PASS` di `config.php`.
3. Gunakan HTTPS.

---

## Cadangan data

**phpMyAdmin:** pilih database `km_hidroponics`, buka menu **Export**, lalu klik **Go**.

**Terminal:**
```
C:\xampp\mysql\bin\mysqldump.exe -u root km_hidroponics > cadangan.sql
```

Untuk memulihkan, impor file cadangan tersebut lewat phpMyAdmin (menu **Import**) atau terminal:
```
C:\xampp\mysql\bin\mysql.exe -u root km_hidroponics < cadangan.sql
```
