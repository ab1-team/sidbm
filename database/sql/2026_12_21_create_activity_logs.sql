-- ============================================================================
-- SIDBM — tabel activity_logs (pencatatan semua aktivitas create/update/delete)
-- ============================================================================
-- Aplikasi sidbm tidak memakai migration; script ini idempoten
-- (CREATE TABLE IF NOT EXISTS) dan dijalankan manual oleh Operator di KEDUA
-- server/schema database production:
--
--   1) server sidbm (luar Jawa Tengah + demo) -> schema `sidbm`
--      mysql -u <user> -p sidbm < database/sql/2026_12_21_create_activity_logs.sql
--
--   2) server siupk (kecamatan Jawa Tengah)   -> schema `siupk_sidbm`
--      mysql -u <user> -p siupk_sidbm < database/sql/2026_12_21_create_activity_logs.sql
--
-- Aman dijalankan berulang. Script ini TIDAK dijalankan dari kartu Developer/QA.
-- Catatan kompatibilitas: tipe JSON didukung MySQL 5.7+ / MariaDB 10.2.7+.
-- Jika server production memakai versi lebih lama, ganti `JSON` pada kolom
-- data_lama, data_baru, kondisi dengan `LONGTEXT`.
-- ----------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kecamatan_id` INT NULL,
  `wilayah_nama` VARCHAR(150) NULL,
  `aktor_id` INT NULL,
  `aktor_nama` VARCHAR(150) NULL,
  `aktor_username` VARCHAR(100) NULL,
  `aktor_guard` VARCHAR(20) NULL,
  `aksi` VARCHAR(10) NOT NULL,
  `metode` VARCHAR(20) NULL,
  `tabel` VARCHAR(100) NOT NULL,
  `entitas` VARCHAR(100) NULL,
  `record_id` VARCHAR(100) NULL,
  `data_lama` JSON NULL,
  `data_baru` JSON NULL,
  `kondisi` JSON NULL,
  `ip_address` VARCHAR(45) NULL,
  `user_agent` VARCHAR(255) NULL,
  `method` VARCHAR(10) NULL,
  `route` VARCHAR(255) NULL,
  `url` VARCHAR(500) NULL,
  `koneksi` VARCHAR(50) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activity_logs_kecamatan_created` (`kecamatan_id`,`created_at`),
  KEY `idx_activity_logs_tabel_record` (`tabel`,`record_id`),
  KEY `idx_activity_logs_aktor_created` (`aktor_id`,`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
