-- Database Km Hidroponics - Catatan Tumbuh Kembang Hidroponik Rumahan
-- Import lewat phpMyAdmin (menu Import) atau: mysql -u root < database.sql
-- PERHATIAN: import ulang akan menghapus semua data yang sudah ada.
--
-- Struktur:
--   admin (1 akun)                          -> panel /adminsakti
--   jenis_tanaman, jenis_panen, status_tanaman, kondisi -> pilihan tanaman (global, dikelola admin)
--   kategori                                -> pilihan catatan (global, dikelola admin)
--   users 1--n kebun 1--n (tempat, tanaman, catatan)
-- Data contoh kebun dibuat dari aplikasi saat menambah kebun (centang "Isi dengan data contoh").

CREATE DATABASE IF NOT EXISTS km_hidroponics CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE km_hidroponics;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS tanaman, catatan, tempat, kondisi, kategori, jenis_tanaman, jenis_panen, status_tanaman, kebun, users, admin;
SET FOREIGN_KEY_CHECKS = 1;

-- Akun admin (hanya 1 baris, id = 1). Login awal: admin / admin12345 -> segera ganti di panel admin.
CREATE TABLE admin (
  id             TINYINT UNSIGNED PRIMARY KEY,
  username       VARCHAR(50)  NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  pw_bawaan      TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '1 = masih password bawaan',
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pengguna aplikasi
CREATE TABLE users (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama           VARCHAR(100) NOT NULL,
  email          VARCHAR(150) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  tema           VARCHAR(20)  NOT NULL DEFAULT 'hijau' COMMENT 'warna tema: hijau, biru, toska, ungu, oranye, merah-muda',
  mode           ENUM('auto','light','dark') NOT NULL DEFAULT 'auto' COMMENT 'mode terang/gelap',
  dihapus_at     DATETIME NULL DEFAULT NULL COMMENT 'diisi = akun dihapus admin, data kebun disimpan',
  sesi_versi     INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'naik saat reset password/hapus -> sesi login lama tidak berlaku',
  created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kebun milik user (satu user bisa punya banyak kebun)
CREATE TABLE kebun (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id     INT UNSIGNED NOT NULL,
  nama        VARCHAR(100) NOT NULL,
  ikon        VARCHAR(16)  NOT NULL DEFAULT '🌱',
  deskripsi   VARCHAR(255) NOT NULL DEFAULT '',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_kebun_user (user_id),
  CONSTRAINT fk_kebun_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Pilihan global (dikelola di panel admin) =====
CREATE TABLE kondisi (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama             VARCHAR(50) NOT NULL,
  warna            CHAR(7) NOT NULL DEFAULT '#2a9086' COMMENT 'warna hex, contoh #2c8a4b',
  perlu_perhatian  TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = dihitung di statistik "Perlu perhatian atau sakit"',
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_kondisi_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kategori (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama        VARCHAR(60) NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_kategori_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jenis_tanaman (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama        VARCHAR(60) NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_jenis_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE status_tanaman (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama        VARCHAR(50) NOT NULL,
  tipe        ENUM('aktif','selesai','rencana') NOT NULL DEFAULT 'aktif' COMMENT 'aktif = Tabel pertumbuhan, selesai = kelompok Tanaman selesai, rencana = Rencana tanam',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_status_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE jenis_panen (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama        VARCHAR(50) NOT NULL,
  berulang    TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = panen berulang (ikon 🔁, tidak otomatis selesai setelah tanggal panen)',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_jenis_panen_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Isi kebun =====
-- Tempat tanam (Tower, Rak Kandilla, Rak growlight, Outdoor, ...)
CREATE TABLE tempat (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kebun_id    INT UNSIGNED NOT NULL,
  nama        VARCHAR(100) NOT NULL,
  ikon        VARCHAR(16)  NOT NULL DEFAULT '',
  keterangan  VARCHAR(255) NOT NULL DEFAULT '',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_tempat_kebun FOREIGN KEY (kebun_id) REFERENCES kebun(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tanaman aktif, selesai & rencana tanam
-- Otomatis selesai: status bertipe aktif + jenis panen sekali + tanggal panen sudah lewat + tetap_aktif = 0
CREATE TABLE tanaman (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kebun_id         INT UNSIGNED NOT NULL,
  nama             VARCHAR(100) NOT NULL,
  jenis_id         INT UNSIGNED NULL,
  tempat_id        INT UNSIGNED NULL,
  jumlah           INT UNSIGNED NULL COMMENT 'jumlah lubang/pot',
  pindah_ke        INT UNSIGNED NULL COMMENT 'tempat tujuan pindah nanti',
  status_id        INT UNSIGNED NOT NULL,
  jenis_panen_id   INT UNSIGNED NOT NULL,
  tetap_aktif      TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = tidak otomatis selesai walau tanggal panen lewat (tombol "Aktifkan lagi")',
  tgl_semai        DATE NULL,
  lama_semai       INT UNSIGNED NOT NULL DEFAULT 10 COMMENT 'hari',
  lama_panen       INT UNSIGNED NOT NULL DEFAULT 30 COMMENT 'hari, dihitung dari pindah tanam',
  tgl_pindah       DATE NULL COMMENT 'manual; kosong = semai + lama_semai',
  tgl_panen        DATE NULL COMMENT 'manual; kosong = pindah + lama_panen',
  kondisi_id       INT UNSIGNED NOT NULL,
  catatan_kondisi  VARCHAR(255) NOT NULL DEFAULT '',
  created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_tanaman_kebun_status (kebun_id, status_id),
  CONSTRAINT fk_tanaman_status    FOREIGN KEY (status_id)  REFERENCES status_tanaman(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_tanaman_kebun     FOREIGN KEY (kebun_id)   REFERENCES kebun(id)         ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_tanaman_jenis     FOREIGN KEY (jenis_id)   REFERENCES jenis_tanaman(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_tanaman_tempat    FOREIGN KEY (tempat_id)  REFERENCES tempat(id)        ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_tanaman_pindah_ke FOREIGN KEY (pindah_ke)  REFERENCES tempat(id)        ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_tanaman_panen     FOREIGN KEY (jenis_panen_id) REFERENCES jenis_panen(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_tanaman_kondisi   FOREIGN KEY (kondisi_id) REFERENCES kondisi(id)       ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catatan (hama, pestisida, penyakit, nutrisi, umum, ...)
CREATE TABLE catatan (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kebun_id     INT UNSIGNED NOT NULL,
  judul        VARCHAR(150) NOT NULL,
  kategori_id  INT UNSIGNED NOT NULL,
  isi          TEXT NOT NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_catatan_kebun    FOREIGN KEY (kebun_id)    REFERENCES kebun(id)    ON DELETE CASCADE  ON UPDATE CASCADE,
  CONSTRAINT fk_catatan_kategori FOREIGN KEY (kategori_id) REFERENCES kategori(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===== Data awal =====
-- password: admin12345
INSERT INTO admin (id, username, password_hash, pw_bawaan) VALUES
  (1, 'admin', '$2y$10$RTtsMRJ6c8RPHAKEYKBYPunD5VO1ZmbJmf5Wq2c7MSP8wDyL.Ses2', 1);

INSERT INTO kondisi (nama, warna, perlu_perhatian) VALUES
  ('Sehat',           '#2c8a4b', 0),
  ('OK',              '#2a9086', 0),
  ('Perlu perhatian', '#b9830f', 1),
  ('Sakit',           '#bf412d', 1);

INSERT INTO kategori (nama) VALUES
  ('Hama'), ('Pestisida & pengendalian'), ('Penyakit'), ('Nutrisi, pH & EC'), ('Umum');

INSERT INTO jenis_tanaman (nama) VALUES
  ('Sayuran daun'), ('Sayuran buah'), ('Herba'), ('Umbi');

INSERT INTO status_tanaman (nama, tipe) VALUES
  ('Sedang ditanam', 'aktif'), ('Tanaman selesai', 'selesai'), ('Rencana tanam', 'rencana');

INSERT INTO jenis_panen (nama, berulang) VALUES
  ('Sekali panen', 0), ('Panen berulang', 1);
