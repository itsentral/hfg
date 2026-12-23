-- ============================================================
-- 005: SPK Material identity + instance columns
-- Tujuan: nomor SPK boleh dipakai ulang (header baru), sementara
-- data anak tetap terpisah per instance melalui id_spk.
--
-- Prasyarat:
--   1. Migrasi 003 (notes) dan 004 (is_delete) sudah diterapkan.
--   2. Tidak ada dua header aktif dengan spk_no yang sama.
--   3. Jalankan hanya pada skema sebelum migrasi 005.
-- ============================================================

-- Lepas FK nomor lama terlebih dahulu berdasarkan metadata server.
SET @drop_fk := (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ')
    FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tr_spk_material_detail' AND COLUMN_NAME = 'spk_no'
      AND REFERENCED_TABLE_NAME IN ('tr_spk_material_header', 'tr_spk_production'));
SET @spk_ddl := IF(@drop_fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE tr_spk_material_detail ', @drop_fk));
PREPARE spk_stmt FROM @spk_ddl;
EXECUTE spk_stmt;
DEALLOCATE PREPARE spk_stmt;
SET @drop_fk := (SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', CONSTRAINT_NAME, '`') SEPARATOR ', ')
    FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tr_warehouse_request_header' AND COLUMN_NAME = 'spk_no'
      AND REFERENCED_TABLE_NAME IN ('tr_spk_material_header'));
SET @spk_ddl := IF(@drop_fk IS NULL, 'SELECT 1', CONCAT('ALTER TABLE tr_warehouse_request_header ', @drop_fk));
PREPARE spk_stmt FROM @spk_ddl;
EXECUTE spk_stmt;
DEALLOCATE PREPARE spk_stmt;

-- ------------------------------------------------------------
-- 1. Header: surrogate id + nomor aktif unik
-- ------------------------------------------------------------
ALTER TABLE `tr_spk_material_header`
    ADD COLUMN `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT FIRST,
    DROP PRIMARY KEY,
    ADD PRIMARY KEY (`id`),
    ADD INDEX `idx_spk_no` (`spk_no`),
    ADD COLUMN `active_spk_no` VARCHAR(30)
        GENERATED ALWAYS AS (
            CASE WHEN `is_delete` = 1 OR `status` = 'Cancelled' THEN NULL ELSE `spk_no` END
        ) STORED,
    ADD UNIQUE KEY `uq_active_spk_no` (`active_spk_no`);

-- ------------------------------------------------------------
-- 2. Detail: id_spk + unique per instance
-- ------------------------------------------------------------
ALTER TABLE `tr_spk_material_detail`
    ADD COLUMN `id_spk` BIGINT UNSIGNED NULL AFTER `spk_no`,
    ADD INDEX `idx_id_spk` (`id_spk`);

UPDATE `tr_spk_material_detail` d
JOIN `tr_spk_material_header` h ON h.`spk_no` = d.`spk_no` COLLATE utf8mb4_general_ci
SET d.`id_spk` = h.`id`
WHERE d.`id_spk` IS NULL AND d.`id_produk_fg` IS NOT NULL AND d.`id_produk_fg` <> '';

-- Baris produk SPK Material tidak memiliki nomor coil. Buat NULL agar
-- unique (id_spk, no_coil) tidak memblokir beberapa produk dalam satu SPK.
SET @has_coil := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'tr_spk_material_detail' AND COLUMN_NAME = 'no_coil');
SET @has_old_index := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'tr_spk_material_detail' AND INDEX_NAME = 'uk_spk_coil');
SET @spk_ddl := IF(@has_coil > 0, 'ALTER TABLE tr_spk_material_detail MODIFY COLUMN no_coil VARCHAR(100) NULL', 'SELECT 1');
PREPARE spk_stmt FROM @spk_ddl;
EXECUTE spk_stmt;
DEALLOCATE PREPARE spk_stmt;
SET @spk_ddl := IF(@has_coil > 0, 'UPDATE tr_spk_material_detail SET no_coil = NULL WHERE LENGTH(no_coil) = 0', 'SELECT 1');
PREPARE spk_stmt FROM @spk_ddl;
EXECUTE spk_stmt;
DEALLOCATE PREPARE spk_stmt;
SET @spk_ddl := IF(@has_old_index > 0, 'ALTER TABLE tr_spk_material_detail DROP INDEX uk_spk_coil', 'SELECT 1');
PREPARE spk_stmt FROM @spk_ddl;
EXECUTE spk_stmt;
DEALLOCATE PREPARE spk_stmt;
SET @spk_ddl := IF(@has_coil > 0, 'ALTER TABLE tr_spk_material_detail ADD UNIQUE KEY uk_spk_coil_instance (id_spk,no_coil)', 'SELECT 1');
PREPARE spk_stmt FROM @spk_ddl;
EXECUTE spk_stmt;
DEALLOCATE PREPARE spk_stmt;

ALTER TABLE `tr_spk_material_detail`
    ADD CONSTRAINT `fk_spk_detail_header`
        FOREIGN KEY (`id_spk`) REFERENCES `tr_spk_material_header` (`id`)
        ON DELETE CASCADE ON UPDATE RESTRICT;

-- ------------------------------------------------------------
-- 3. SPK Coil request header
-- ------------------------------------------------------------
ALTER TABLE `tr_warehouse_request_header`
    ADD COLUMN `id_spk` BIGINT UNSIGNED NULL AFTER `spk_no`,
    ADD INDEX `idx_id_spk` (`id_spk`);

UPDATE `tr_warehouse_request_header` wrh
JOIN `tr_spk_material_header` h ON h.`spk_no` = wrh.`spk_no` COLLATE utf8mb4_general_ci
SET wrh.`id_spk` = h.`id`
WHERE wrh.`id_spk` IS NULL;

ALTER TABLE `tr_warehouse_request_header`
    ADD CONSTRAINT `fk_wrh_spk_header`
        FOREIGN KEY (`id_spk`) REFERENCES `tr_spk_material_header` (`id`)
        ON DELETE SET NULL ON UPDATE RESTRICT;

-- ------------------------------------------------------------
-- 4. Scan log
-- ------------------------------------------------------------
ALTER TABLE `tr_spk_scan_log`
    ADD COLUMN `id_spk` BIGINT UNSIGNED NULL AFTER `spk_no`,
    ADD INDEX `idx_id_spk` (`id_spk`);

UPDATE `tr_spk_scan_log` sl
JOIN `tr_spk_material_header` h ON h.`spk_no` = sl.`spk_no` COLLATE utf8mb4_general_ci
SET sl.`id_spk` = h.`id`
WHERE sl.`id_spk` IS NULL AND sl.`status_scan` = 'success'
  AND sl.`keterangan` LIKE 'Scan Pack %PRO -> PRT%';

-- ------------------------------------------------------------
-- 5. Kartu pemakaian material
--    Backfill bertahap; jalankan per batch di server produksi.
-- ------------------------------------------------------------
ALTER TABLE `warehouse_coil_kartu_stok`
    ADD COLUMN `id_spk` BIGINT UNSIGNED NULL,
    ADD INDEX `idx_id_spk` (`id_spk`);

UPDATE warehouse_coil_kartu_stok ks
JOIN production_reports pr ON pr.id = ks.production_report_id
JOIN tr_spk_material_detail d ON d.id = pr.id_tr_spk_detail
SET ks.id_spk = d.id_spk
WHERE d.id_spk IS NOT NULL;

UPDATE warehouse_coil_kartu_stok ks
JOIN (SELECT spk_coil_no, MIN(id_spk) AS id_spk FROM tr_warehouse_request_header
      WHERE spk_coil_no IS NOT NULL GROUP BY spk_coil_no HAVING COUNT(*) = 1) wrh ON wrh.spk_coil_no = ks.no_trs
SET ks.id_spk = wrh.id_spk
WHERE ks.id_spk IS NULL AND ks.production_report_id IS NULL
  AND ks.ke = 'prod. 2' AND wrh.id_spk IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM tr_spk_material_header h0 WHERE h0.spk_no = ks.no_trs);

UPDATE warehouse_coil_kartu_stok ks
JOIN tr_spk_material_header h ON h.spk_no = ks.no_trs
SET ks.id_spk = h.id
WHERE ks.id_spk IS NULL AND ks.production_report_id IS NULL AND ks.ke = 'prod. 2'
  AND NOT EXISTS (SELECT 1 FROM tr_warehouse_request_header r0 WHERE r0.spk_coil_no = ks.no_trs);

-- ============================================================
-- Verifikasi
-- ============================================================
-- SELECT spk_no, COUNT(*) FROM tr_spk_material_header
--  WHERE is_delete = 0 AND status <> 'Cancelled'
--  GROUP BY spk_no HAVING COUNT(*) > 1;
-- SELECT COUNT(*) FROM tr_spk_material_detail WHERE id_spk IS NULL;
-- SELECT COUNT(*) FROM tr_warehouse_request_header WHERE id_spk IS NULL;
