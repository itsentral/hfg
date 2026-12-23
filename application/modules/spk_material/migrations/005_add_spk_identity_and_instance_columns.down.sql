-- ============================================================
-- Down migration 005
-- PERINGATAN: hanya jalankan bila TIDAK ada spk_no duplikat.
-- Cek dulu:
--   SELECT spk_no, COUNT(*) FROM tr_spk_material_header
--    GROUP BY spk_no HAVING COUNT(*) > 1;
-- Jika ada duplikat, hapus/arsipkan header baru terlebih dahulu.
-- ============================================================

ALTER TABLE `warehouse_coil_kartu_stok`
    DROP INDEX `idx_id_spk`,
    DROP COLUMN `id_spk`;

ALTER TABLE `tr_spk_scan_log`
    DROP INDEX `idx_id_spk`,
    DROP COLUMN `id_spk`;

ALTER TABLE `tr_warehouse_request_header`
    DROP FOREIGN KEY `fk_wrh_spk_header`,
    DROP INDEX `idx_id_spk`,
    DROP COLUMN `id_spk`;

ALTER TABLE `tr_spk_material_detail`
    DROP FOREIGN KEY `fk_spk_detail_header`,
    DROP INDEX `uk_spk_coil_instance`,
    ADD UNIQUE KEY `uk_spk_coil` (`spk_no`, `no_coil`),
    DROP INDEX `idx_id_spk`,
    DROP COLUMN `id_spk`,
    ADD CONSTRAINT `tr_spk_material_detail_ibfk_1`
        FOREIGN KEY (`spk_no`) REFERENCES `tr_spk_production` (`spk_no`)
        ON DELETE CASCADE ON UPDATE RESTRICT;

ALTER TABLE `tr_spk_material_header`
    DROP INDEX `uq_active_spk_no`,
    DROP COLUMN `active_spk_no`,
    DROP INDEX `idx_spk_no`,
    DROP PRIMARY KEY,
    ADD PRIMARY KEY (`spk_no`),
    DROP COLUMN `id`;
