-- MySQL 8. Jalankan di database HFG saat seluruh alur pack dijeda.
-- Simpan cadangan database. Skrip menormalkan kode PCK pada semua kolom pack_code.
-- ID pack dan relasi yang memakai ID tetap dipertahankan.

DROP PROCEDURE IF EXISTS hfg_normalize_pack_codes_026;
DELIMITER $$
CREATE PROCEDURE hfg_normalize_pack_codes_026()
BEGIN
    DECLARE done BOOLEAN DEFAULT FALSE;
    DECLARE table_name_to_update VARCHAR(64);
    DECLARE updated_rows BIGINT DEFAULT 0;
    DECLARE normalized_codes BIGINT DEFAULT 0;
    DECLARE pack_tables CURSOR FOR
        SELECT c.table_name
        FROM information_schema.columns AS c
        JOIN information_schema.tables AS t
          ON t.table_schema = c.table_schema AND t.table_name = c.table_name
        WHERE c.table_schema = DATABASE() AND c.column_name = 'pack_code'
          AND t.table_type = 'BASE TABLE'
        ORDER BY c.table_name;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        DROP TEMPORARY TABLE IF EXISTS tmp_hfg_pack_normalization_026;
        RESIGNAL;
    END;

    DROP TEMPORARY TABLE IF EXISTS tmp_hfg_pack_normalization_026;
    CREATE TEMPORARY TABLE tmp_hfg_pack_normalization_026 (
        old_code VARBINARY(200) PRIMARY KEY,
        new_code VARCHAR(50) CHARACTER SET ascii COLLATE ascii_bin NULL
    ) ENGINE=InnoDB;

    START TRANSACTION;
    IF EXISTS (
        SELECT 1
        FROM information_schema.columns AS c
        JOIN information_schema.tables AS t
          ON t.table_schema = c.table_schema AND t.table_name = c.table_name
        WHERE c.table_schema = DATABASE() AND c.column_name = 'pack_code'
          AND t.table_type = 'BASE TABLE' AND t.engine <> 'InnoDB'
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada tabel pack_code yang tidak mendukung rollback InnoDB.';
    END IF;

    OPEN pack_tables;
    collect_codes: LOOP
        FETCH pack_tables INTO table_name_to_update;
        IF done THEN LEAVE collect_codes; END IF;
        SET @hfg_pack_sql = CONCAT(
            'INSERT IGNORE INTO tmp_hfg_pack_normalization_026 (old_code) ',
            'SELECT DISTINCT CAST(pack_code AS BINARY) FROM `',
            REPLACE(table_name_to_update, '`', '``'), '` ',
            'WHERE REGEXP_LIKE(pack_code, ''^PCK-[0-9]{4}-[0-9]+$'', ''i'')'
        );
        PREPARE hfg_pack_stmt FROM @hfg_pack_sql;
        EXECUTE hfg_pack_stmt;
        DEALLOCATE PREPARE hfg_pack_stmt;
    END LOOP;
    CLOSE pack_tables;

    UPDATE tmp_hfg_pack_normalization_026
    SET new_code = CONCAT(
        UPPER(SUBSTRING_INDEX(CONVERT(old_code USING ascii), '-', 2)), '-',
        LPAD(
            COALESCE(NULLIF(TRIM(LEADING '0' FROM SUBSTRING_INDEX(CONVERT(old_code USING ascii), '-', -1)), ''), '0'),
            GREATEST(4, CHAR_LENGTH(TRIM(LEADING '0' FROM SUBSTRING_INDEX(CONVERT(old_code USING ascii), '-', -1)))),
            '0'
        )
    );

    IF EXISTS (
        SELECT new_code FROM tmp_hfg_pack_normalization_026
        GROUP BY new_code HAVING COUNT(*) > 1
    ) THEN
        SELECT new_code, GROUP_CONCAT(CONVERT(old_code USING ascii) ORDER BY old_code) AS kode_yang_bentrok
        FROM tmp_hfg_pack_normalization_026 GROUP BY new_code HAVING COUNT(*) > 1;
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Benturan kode pack setelah normalisasi. Tidak ada data yang diubah.';
    END IF;

    DELETE FROM tmp_hfg_pack_normalization_026 WHERE old_code = CAST(new_code AS BINARY);
    SET normalized_codes = ROW_COUNT();
    SET done = FALSE;
    OPEN pack_tables;
    update_codes: LOOP
        FETCH pack_tables INTO table_name_to_update;
        IF done THEN LEAVE update_codes; END IF;
        SET @hfg_pack_sql = CONCAT(
            'UPDATE `', REPLACE(table_name_to_update, '`', '``'), '` AS t ',
            'JOIN tmp_hfg_pack_normalization_026 AS m ON CAST(t.pack_code AS BINARY) = m.old_code ',
            'SET t.pack_code = m.new_code'
        );
        PREPARE hfg_pack_stmt FROM @hfg_pack_sql;
        EXECUTE hfg_pack_stmt;
        SET updated_rows = updated_rows + ROW_COUNT();
        DEALLOCATE PREPARE hfg_pack_stmt;
    END LOOP;
    CLOSE pack_tables;

    COMMIT;
    DROP TEMPORARY TABLE tmp_hfg_pack_normalization_026;
    SELECT normalized_codes AS kode_pack_dinormalisasi, updated_rows AS jumlah_baris_diubah;
END$$
DELIMITER ;

CALL hfg_normalize_pack_codes_026();
DROP PROCEDURE hfg_normalize_pack_codes_026;
