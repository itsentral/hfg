-- ============================================================
-- 006: status Cancelled pada SPK Coil request + pembersihan
-- Prasyarat: migrasi 005 sudah diterapkan.
-- ============================================================

ALTER TABLE `tr_warehouse_request_header`
    MODIFY COLUMN `status` ENUM('Pending','Material On Load','Material Confirmed','Rejected','Cancelled')
        DEFAULT 'Pending';

-- SPK Coil milik SPK yang sudah Cancelled/soft-deleted tidak boleh
-- menahan coil atau pack untuk SPK baru dengan nomor yang sama.
UPDATE `tr_warehouse_request_header` wrh
JOIN `tr_spk_material_header` h ON h.`id` = wrh.`id_spk`
SET wrh.`status` = 'Cancelled'
WHERE (h.`is_delete` = 1 OR h.`status` = 'Cancelled')
  AND wrh.`status` IN ('Pending', 'Material On Load');
