-- ============================================================================
-- SIDBM — kolom `kode` pada semua tabel transaksi_<kecamatan_id>
-- ============================================================================
-- Kolom: `kode` VARCHAR(6) NULL (format: yy + 4 digit urutan tahunan, mis. 260001)
-- Index : non-unique pada `kode` (satu kode dipakai beberapa baris untuk satu
--         aksi bisnis, mis. angsuran pokok + jasa + denda).
--
-- Aplikasi sidbm tidak memakai migration untuk tabel tenant; script ini
-- idempoten dan dijalankan manual oleh Operator di KEDUA server/schema
-- database production:
--
--   1) server sidbm (luar Jawa Tengah + demo) -> schema `sidbm`
--      mysql -u <user> -p sidbm < database/sql/2026_12_21_add_kode_transaksi.sql
--
--   2) server siupk (kecamatan Jawa Tengah)   -> schema `siupk_sidbm`
--      mysql -u <user> -p siupk_sidbm < database/sql/2026_12_21_add_kode_transaksi.sql
--
-- Script menambah kolom+index hanya pada tabel `transaksi_<angka>` yang ada di
-- schema aktif (DATABASE()); aman dijalankan berulang. Data lama dibiarkan
-- NULL (tidak di-backfill). Script ini TIDAK dijalankan dari kartu Developer/QA.
-- Catatan: butuh hak CREATE ROUTINE/DROP ROUTINE sementara untuk prosedur di
-- bawah; prosedur langsung dihapus lagi di akhir script.
-- ----------------------------------------------------------------------------

DELIMITER $$

DROP PROCEDURE IF EXISTS `sidbm_add_kode_transaksi` $$

CREATE PROCEDURE `sidbm_add_kode_transaksi`()
BEGIN
  DECLARE done INT DEFAULT 0;
  DECLARE tbl VARCHAR(64);
  DECLARE cur CURSOR FOR
    SELECT TABLE_NAME
    FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_TYPE = 'BASE TABLE'
      AND TABLE_NAME REGEXP '^transaksi_[0-9]+$';
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = 1;

  OPEN cur;
  baca_tabel: LOOP
    FETCH cur INTO tbl;
    IF done THEN
      LEAVE baca_tabel;
    END IF;

    IF NOT EXISTS (
      SELECT 1
      FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = tbl
        AND COLUMN_NAME = 'kode'
    ) THEN
      SET @sql = CONCAT(
        'ALTER TABLE `', REPLACE(tbl, '`', '``'),
        '` ADD COLUMN `kode` VARCHAR(6) NULL DEFAULT NULL'
      );
      PREPARE stmt FROM @sql;
      EXECUTE stmt;
      DEALLOCATE PREPARE stmt;
    END IF;

    IF NOT EXISTS (
      SELECT 1
      FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = tbl
        AND COLUMN_NAME = 'kode'
        AND SEQ_IN_INDEX = 1
    ) THEN
      SET @sql = CONCAT(
        'ALTER TABLE `', REPLACE(tbl, '`', '``'),
        '` ADD INDEX `idx_transaksi_kode` (`kode`)'
      );
      PREPARE stmt FROM @sql;
      EXECUTE stmt;
      DEALLOCATE PREPARE stmt;
    END IF;
  END LOOP;
  CLOSE cur;
END $$

DELIMITER ;

CALL `sidbm_add_kode_transaksi`();
DROP PROCEDURE IF EXISTS `sidbm_add_kode_transaksi`;
