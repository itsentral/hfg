-- MySQL 8.0.13+. Satu BOM aktif per produk; riwayat soft delete tetap tersimpan.
-- Mendukung index lama uk_produk maupun uk_produk_varian. Aman dijalankan ulang.
-- Jika ada lebih dari satu BOM aktif per produk, ALTER akan ditolak secara atomik.
SET @bom_index_changes := CONCAT(
    IF(EXISTS(SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ms_bom_header' AND INDEX_NAME = 'uk_produk'),
        'DROP INDEX uk_produk, ', ''),
    IF(EXISTS(SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ms_bom_header' AND INDEX_NAME = 'uk_produk_varian'),
        'DROP INDEX uk_produk_varian, ', ''),
    IF(NOT EXISTS(SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ms_bom_header' AND INDEX_NAME = 'idx_produk'),
        'ADD INDEX idx_produk (id_produk), ', ''),
    IF(NOT EXISTS(SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ms_bom_header' AND INDEX_NAME = 'uk_produk_aktif'),
        'ADD UNIQUE INDEX uk_produk_aktif ((CASE WHEN is_delete = 0 THEN id_produk ELSE NULL END)), ', '')
);
SET @bom_index_sql := IF(@bom_index_changes = '',
    'SELECT ''BOM active product index is already configured'' AS result',
    CONCAT('ALTER TABLE ms_bom_header ', TRIM(TRAILING ', ' FROM @bom_index_changes)));
PREPARE bom_index_migration FROM @bom_index_sql;
EXECUTE bom_index_migration;
DEALLOCATE PREPARE bom_index_migration;
