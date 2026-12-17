-- MySQL 8. Jalankan SETELAH 028 dan SETELAH kode Finalize Incoming terbaru ter-deploy
-- (kode lama masih menulis warehouse_stock.id_pack dan akan error setelah kolom dihapus).
-- Tujuan: warehouse_stock = saldo agregat per material + gudang, tanpa id_pack.
-- Relasi pack tetap ada di warehouse_stock_coil, warehouse_coil_per_day,
-- warehouse_stock_transaction_detail, dan (hanya bila 1 pack) warehouse_stock_transaction_summary.
-- Tidak mengubah qty_stock, qty_booking, qty_free, harga_beli, total_nilai, maupun data lain.
-- Pengaman: berhenti bila ada view/trigger/routine yang memakai kolom ini atau index multi-kolom.
-- Cadangan nilai lama: tabel backup_warehouse_stock_id_pack_029 (rollback: 029_drop_warehouse_stock_id_pack.down.sql).
-- DDL MySQL commit otomatis, jadi skrip ini tidak memakai transaksi. Jalankan saat sistem sepi.
DROP PROCEDURE IF EXISTS hfg_drop_warehouse_stock_id_pack_029;
DELIMITER $$
CREATE PROCEDURE hfg_drop_warehouse_stock_id_pack_029()
main: BEGIN
    DECLARE obj_name VARCHAR(255) DEFAULT NULL;
    DECLARE dep_count INT DEFAULT 0;

    -- Idempotent: kolom sudah tidak ada.
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'warehouse_stock' AND column_name = 'id_pack'
    ) THEN
        SELECT 'SKIP: warehouse_stock.id_pack sudah tidak ada.' AS info;
        LEAVE main;
    END IF;

    -- 1. View yang memakai warehouse_stock (bukan warehouse_stock_*) dan id_pack.
    SELECT COUNT(*) INTO dep_count FROM information_schema.views
    WHERE table_schema = DATABASE()
      AND view_definition REGEXP 'warehouse_stock([^_a-zA-Z0-9]|$)' AND view_definition LIKE '%id_pack%';
    IF dep_count > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada VIEW yang memakai warehouse_stock dan id_pack. Periksa manual.';
    END IF;

    -- 2. Trigger.
    SELECT COUNT(*) INTO dep_count FROM information_schema.triggers
    WHERE trigger_schema = DATABASE()
      AND (event_object_table = 'warehouse_stock'
           OR (action_statement REGEXP 'warehouse_stock([^_a-zA-Z0-9]|$)' AND action_statement LIKE '%id_pack%'));
    IF dep_count > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada TRIGGER pada/terkait warehouse_stock. Periksa manual.';
    END IF;

    -- 3. Stored procedure/function lain.
    SELECT COUNT(*) INTO dep_count FROM information_schema.routines
    WHERE routine_schema = DATABASE() AND routine_name <> 'hfg_drop_warehouse_stock_id_pack_029'
      AND routine_definition REGEXP 'warehouse_stock([^_a-zA-Z0-9]|$)' AND routine_definition LIKE '%id_pack%';
    IF dep_count > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada ROUTINE yang memakai warehouse_stock dan id_pack. Periksa manual.';
    END IF;

    -- 4. Foreign key lain yang mereferensi warehouse_stock.id_pack.
    SELECT COUNT(*) INTO dep_count FROM information_schema.key_column_usage
    WHERE referenced_table_schema = DATABASE() AND referenced_table_name = 'warehouse_stock'
      AND referenced_column_name = 'id_pack';
    IF dep_count > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada tabel lain yang mereferensi warehouse_stock.id_pack lewat FK. Periksa manual.';
    END IF;

    -- 5. Index multi-kolom yang memuat id_pack (tidak dihapus otomatis).
    SELECT COUNT(*) INTO dep_count FROM (
        SELECT index_name FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'warehouse_stock'
          AND index_name IN (SELECT index_name FROM information_schema.statistics
                             WHERE table_schema = DATABASE() AND table_name = 'warehouse_stock' AND column_name = 'id_pack')
        GROUP BY index_name HAVING COUNT(*) > 1
    ) AS multi;
    IF dep_count > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada INDEX multi-kolom yang memuat id_pack di warehouse_stock. Periksa manual.';
    END IF;

    -- 6. Cadangan nilai lama.
    CREATE TABLE IF NOT EXISTS backup_warehouse_stock_id_pack_029 AS
        SELECT id, code_lv4, id_gudang, id_pack FROM warehouse_stock;

    -- 7. Hapus foreign key milik warehouse_stock pada kolom id_pack.
    fk_loop: LOOP
        SET obj_name = NULL;
        SELECT constraint_name INTO obj_name FROM information_schema.key_column_usage
        WHERE table_schema = DATABASE() AND table_name = 'warehouse_stock'
          AND column_name = 'id_pack' AND referenced_table_name IS NOT NULL LIMIT 1;
        IF obj_name IS NULL THEN LEAVE fk_loop; END IF;
        SET @hfg_sql = CONCAT('ALTER TABLE warehouse_stock DROP FOREIGN KEY `', obj_name, '`');
        PREPARE hfg_stmt FROM @hfg_sql; EXECUTE hfg_stmt; DEALLOCATE PREPARE hfg_stmt;
    END LOOP;

    -- 8. Hapus index satu-kolom pada id_pack.
    idx_loop: LOOP
        SET obj_name = NULL;
        SELECT index_name INTO obj_name FROM information_schema.statistics
        WHERE table_schema = DATABASE() AND table_name = 'warehouse_stock'
          AND column_name = 'id_pack' AND index_name <> 'PRIMARY' LIMIT 1;
        IF obj_name IS NULL THEN LEAVE idx_loop; END IF;
        SET @hfg_sql = CONCAT('ALTER TABLE warehouse_stock DROP INDEX `', obj_name, '`');
        PREPARE hfg_stmt FROM @hfg_sql; EXECUTE hfg_stmt; DEALLOCATE PREPARE hfg_stmt;
    END LOOP;

    -- 9. Hapus kolom.
    ALTER TABLE warehouse_stock DROP COLUMN id_pack;

    SELECT 'OK: warehouse_stock.id_pack dihapus. Cadangan: backup_warehouse_stock_id_pack_029.' AS info;
END$$
DELIMITER ;
CALL hfg_drop_warehouse_stock_id_pack_029();
DROP PROCEDURE hfg_drop_warehouse_stock_id_pack_029;
