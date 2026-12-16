-- MySQL 8. Jalankan sesudah 026 dan saat alur pack masih dijeda.
-- Prefix batch ditetapkan PCK-2612 sesuai kebutuhan data lama.
-- Ganti @hfg_pack_user_id jika penanggung jawab migrasi berbeda.
SET @hfg_pack_user_id = 123;

DROP PROCEDURE IF EXISTS hfg_backfill_ros_pack_027;
DELIMITER $$
CREATE PROCEDURE hfg_backfill_ros_pack_027()
BEGIN
    DECLARE last_sequence DECIMAL(42,0) DEFAULT 0;
    DECLARE inserted_packs BIGINT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        DROP TEMPORARY TABLE IF EXISTS tmp_hfg_ros_pack_plan_027;
        DROP TEMPORARY TABLE IF EXISTS tmp_hfg_ros_pack_target_027;
        RESIGNAL;
    END;

    DROP TEMPORARY TABLE IF EXISTS tmp_hfg_ros_pack_plan_027;
    DROP TEMPORARY TABLE IF EXISTS tmp_hfg_ros_pack_target_027;
    CREATE TEMPORARY TABLE tmp_hfg_ros_pack_target_027 (
        id_ros VARCHAR(50) PRIMARY KEY
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
    CREATE TEMPORARY TABLE tmp_hfg_ros_pack_plan_027 (
        coil_id INT PRIMARY KEY,
        material_id INT NOT NULL,
        id_ros VARCHAR(50) NOT NULL,
        pack_no INT NOT NULL,
        pack_code VARCHAR(50) NULL,
        existing_pack_id INT NULL,
        UNIQUE KEY (id_ros, pack_no)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

    START TRANSACTION;

    IF EXISTS (
        SELECT 1 FROM information_schema.tables
        WHERE table_schema = DATABASE() AND engine <> 'InnoDB'
          AND table_name IN ('tr_ros_pack', 'tr_ros_material', 'tr_ros_material_coil')
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tabel tujuan backfill pack harus memakai InnoDB.';
    END IF;

    INSERT INTO tmp_hfg_ros_pack_target_027 VALUES
        ('NROS-08-26-000001'), ('NROS-08-26-000002'), ('NROS-08-26-000003'), ('NROS-08-26-000004'),
        ('NROS-08-26-000005'), ('NROS-08-26-000006'), ('NROS-08-26-000007'), ('NROS-08-26-000008'),
        ('NROS-09-26-000001'), ('NROS-09-26-000002'), ('NROS-09-26-000003'), ('NROS-09-26-000004'),
        ('NROS-09-26-000005'), ('NROS-09-26-000006'), ('NROS-09-26-000007'), ('NROS-09-26-000008'),
        ('NROS-09-26-000009'), ('NROS-09-26-000010'), ('NROS-09-26-000011'), ('NROS-09-26-000012'),
        ('NROS-09-26-000013'), ('NROS-09-26-000014');

    IF NOT EXISTS (SELECT 1 FROM users WHERE id_user = @hfg_pack_user_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'User pelaksana backfill pack tidak ditemukan.';
    END IF;
    IF EXISTS (
        SELECT 1
        FROM tmp_hfg_ros_pack_target_027 AS t
        LEFT JOIN tr_ros_header AS h ON h.id = t.id_ros
        WHERE h.id IS NULL
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada ROS target yang tidak ditemukan.';
    END IF;
    IF EXISTS (
        SELECT 1
        FROM tmp_hfg_ros_pack_target_027 AS t
        LEFT JOIN tr_ros_material AS m ON m.id_ros = t.id_ros
        LEFT JOIN tr_ros_material_coil AS c ON c.id_ros_material = m.id
        WHERE c.id IS NULL OR (c.is_baby_coil = 0 AND c.qty_roll > 1)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada material tanpa coil atau mother coil virtual pada ROS target.';
    END IF;

    INSERT INTO tmp_hfg_ros_pack_plan_027 (coil_id, material_id, id_ros, pack_no, existing_pack_id)
    SELECT c.id, m.id, t.id_ros, ROW_NUMBER() OVER (PARTITION BY t.id_ros ORDER BY m.id, c.id), c.id_ros_pack
    FROM tmp_hfg_ros_pack_target_027 AS t
    JOIN tr_ros_material AS m ON m.id_ros = t.id_ros
    JOIN tr_ros_material_coil AS c ON c.id_ros_material = m.id;

    IF EXISTS (
        SELECT 1 FROM tmp_hfg_ros_pack_plan_027 AS plan
        JOIN tr_ros_header AS h ON h.id = plan.id_ros
        JOIN tr_ros_material AS m ON m.id = plan.material_id
        WHERE (plan.existing_pack_id IS NULL OR m.id_ros_pack IS NULL)
          AND (NOT (h.status <=> '1') OR NOT (h.status_incoming <=> 'submitted'))
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ROS yang masih perlu backfill harus berstatus submitted.';
    END IF;
    IF EXISTS (
        SELECT 1 FROM tmp_hfg_ros_pack_plan_027 AS plan
        JOIN tr_ros_material AS m ON m.id = plan.material_id
        WHERE (plan.existing_pack_id IS NULL OR m.id_ros_pack IS NULL)
          AND EXISTS (SELECT 1 FROM tr_incoming_header AS h WHERE CAST(h.no_ros AS BINARY) = CAST(plan.id_ros AS BINARY))
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada ROS target yang sudah tercatat di Incoming.';
    END IF;

    IF EXISTS (
        SELECT 1 FROM tmp_hfg_ros_pack_plan_027 AS plan
        LEFT JOIN tr_ros_pack AS p ON p.id = plan.existing_pack_id
        WHERE plan.existing_pack_id IS NOT NULL
          AND (p.id IS NULL OR p.id_ros <> plan.id_ros OR p.pack_no <> plan.pack_no OR p.pack_no IS NULL)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Pack existing pada target tidak cocok dengan urutan satu pack per coil.';
    END IF;
    IF EXISTS (
        SELECT 1 FROM tr_ros_pack AS p
        JOIN tmp_hfg_ros_pack_target_027 AS t ON t.id_ros = p.id_ros
        LEFT JOIN tmp_hfg_ros_pack_plan_027 AS plan ON plan.existing_pack_id = p.id
        WHERE plan.coil_id IS NULL
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada pack existing pada ROS target yang belum terhubung ke coil.';
    END IF;

    SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(pack_code, '-', -1) AS DECIMAL(42,0))), 0)
      INTO last_sequence
    FROM (
        SELECT pack_code FROM tr_ros_pack WHERE pack_code LIKE 'PCK-2612-%'
        UNION ALL
        SELECT pack_code FROM warehouse_pack WHERE pack_code LIKE 'PCK-2612-%'
    ) AS codes
    WHERE pack_code REGEXP '^PCK-2612-[0-9]+$';

    -- Assign global sequence once and insert in stable ROS/coil order.
    INSERT INTO tr_ros_pack (id_ros, pack_no, pack_code, created_by, created_on)
    SELECT id_ros, pack_no,
           CONCAT('PCK-2612-', LPAD(sequence_no, GREATEST(4, CHAR_LENGTH(sequence_no)), '0')),
           @hfg_pack_user_id, NOW()
    FROM (
        SELECT id_ros, pack_no, last_sequence + ROW_NUMBER() OVER (ORDER BY id_ros, pack_no) AS sequence_no
        FROM tmp_hfg_ros_pack_plan_027 WHERE existing_pack_id IS NULL
    ) AS numbered
    ORDER BY id_ros, pack_no;
    SET inserted_packs = ROW_COUNT();

    UPDATE tmp_hfg_ros_pack_plan_027 AS plan
    JOIN tr_ros_pack AS p ON p.id_ros = plan.id_ros AND p.pack_no = plan.pack_no
    SET plan.pack_code = p.pack_code;

    UPDATE tr_ros_material_coil AS c
    JOIN tmp_hfg_ros_pack_plan_027 AS plan ON plan.coil_id = c.id
    JOIN tr_ros_pack AS p ON p.pack_code = plan.pack_code AND p.id_ros = plan.id_ros
    SET c.id_ros_pack = p.id
    WHERE c.id_ros_pack IS NULL;

    IF EXISTS (
        SELECT 1 FROM tmp_hfg_ros_pack_plan_027 AS plan
        JOIN tr_ros_material_coil AS c ON c.id = plan.coil_id
        LEFT JOIN tr_ros_pack AS p ON p.id = c.id_ros_pack
        WHERE p.id IS NULL OR p.id_ros <> plan.id_ros OR p.pack_no <> plan.pack_no OR p.pack_no IS NULL
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada coil yang tidak tertaut ke pack sesuai rencana.';
    END IF;

    -- Use the first coil by ID in each material.
    UPDATE tr_ros_material AS m
    JOIN (SELECT material_id, MIN(coil_id) AS first_coil_id
          FROM tmp_hfg_ros_pack_plan_027 GROUP BY material_id) AS first_coil ON first_coil.material_id = m.id
    JOIN tr_ros_material_coil AS c ON c.id = first_coil.first_coil_id
    SET m.id_ros_pack = c.id_ros_pack
    WHERE m.id_ros_pack IS NULL;

    IF EXISTS (
        SELECT 1 FROM tr_ros_material AS m
        JOIN (SELECT material_id, MIN(coil_id) AS first_coil_id
              FROM tmp_hfg_ros_pack_plan_027 GROUP BY material_id) AS first_coil ON first_coil.material_id = m.id
        JOIN tr_ros_material_coil AS c ON c.id = first_coil.first_coil_id
        WHERE NOT (m.id_ros_pack <=> c.id_ros_pack)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Referensi pack material tidak sama dengan pack coil pertama.';
    END IF;

    COMMIT;

    SELECT inserted_packs AS pack_baru, last_sequence AS nomor_sebelum_backfill;
    SELECT plan.id_ros, COUNT(*) AS total_pack,
           MAX(CASE WHEN plan.pack_no = 1 THEN plan.pack_code END) AS pack_awal,
           SUBSTRING_INDEX(GROUP_CONCAT(plan.pack_code ORDER BY plan.pack_no DESC), ',', 1) AS pack_akhir
    FROM tmp_hfg_ros_pack_plan_027 AS plan
    GROUP BY plan.id_ros ORDER BY plan.id_ros;

    DROP TEMPORARY TABLE tmp_hfg_ros_pack_plan_027;
    DROP TEMPORARY TABLE tmp_hfg_ros_pack_target_027;
END$$
DELIMITER ;

CALL hfg_backfill_ros_pack_027();
DROP PROCEDURE hfg_backfill_ros_pack_027;
