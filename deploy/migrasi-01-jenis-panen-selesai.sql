-- Migrasi 01: Jenis panen (sekali / berulang) + tanaman selesai
-- Untuk database yang SUDAH ada (lokal maupun hosting). Data lama tidak hilang.
-- Jalankan SEKALI lewat phpMyAdmin: pilih database-nya, buka tab SQL (atau Import), lalu jalankan file ini.
-- Database baru dari database.sql / database_hosting.sql versi terbaru sudah berisi perubahan ini, tidak perlu migrasi.

-- 1. Pilihan jenis panen (dikelola admin)
CREATE TABLE IF NOT EXISTS jenis_panen (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama        VARCHAR(50) NOT NULL,
  berulang    TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = panen berulang (ikon 🔁, tidak otomatis selesai setelah tanggal panen)',
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_jenis_panen_nama (nama)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO jenis_panen (nama, berulang) VALUES ('Sekali panen', 0), ('Panen berulang', 1);

-- 2. Status bertipe "selesai"
ALTER TABLE status_tanaman
  MODIFY tipe ENUM('aktif','selesai','rencana') NOT NULL DEFAULT 'aktif'
  COMMENT 'aktif = Tabel pertumbuhan, selesai = kelompok Tanaman selesai, rencana = Rencana tanam';

INSERT INTO status_tanaman (nama, tipe)
  SELECT 'Tanaman selesai', 'selesai' FROM DUAL
  WHERE NOT EXISTS (SELECT 1 FROM status_tanaman WHERE tipe = 'selesai')
    AND NOT EXISTS (SELECT 1 FROM status_tanaman WHERE nama = 'Tanaman selesai');

-- 3. Kolom baru di tanaman (tanaman lama otomatis "Sekali panen")
ALTER TABLE tanaman
  ADD COLUMN jenis_panen_id INT UNSIGNED NULL AFTER status_id,
  ADD COLUMN tetap_aktif TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = tidak otomatis selesai walau tanggal panen lewat (tombol "Aktifkan lagi")' AFTER jenis_panen_id;

UPDATE tanaman SET jenis_panen_id = (SELECT MIN(id) FROM jenis_panen WHERE berulang = 0) WHERE jenis_panen_id IS NULL;

ALTER TABLE tanaman
  MODIFY jenis_panen_id INT UNSIGNED NOT NULL,
  ADD CONSTRAINT fk_tanaman_panen FOREIGN KEY (jenis_panen_id) REFERENCES jenis_panen(id) ON DELETE RESTRICT ON UPDATE CASCADE;
