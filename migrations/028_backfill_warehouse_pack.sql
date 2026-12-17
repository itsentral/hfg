-- MySQL 8. Jalankan setelah 026 dan 027, ketika proses pack/incoming/warehouse dijeda.
-- Cakupan: enam ROS Juni yang sudah closed dan batch opening stock 2025-12-01 10:36:00.
-- Satu pack per coil. Tidak memposting ulang transaksi atau mengubah jumlah/nilai/status stok.
-- Catatan 029: skrip ini tidak membaca/menulis warehouse_stock.id_pack (alias s = warehouse_stock_coil / summary), sehingga aman dijalankan sebelum maupun sesudah 029.
SET @hfg_pack_user_id = 123;

DROP PROCEDURE IF EXISTS hfg_backfill_warehouse_pack_028;
DELIMITER $$
CREATE PROCEDURE hfg_backfill_warehouse_pack_028()
main: BEGIN
    DECLARE last_sequence DECIMAL(42,0) DEFAULT 0;
    DECLARE planned_count INT DEFAULT 0;
    DECLARE ros_count INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        DROP TEMPORARY TABLE IF EXISTS tmp_hfg_warehouse_pack_028;
        RESIGNAL;
    END;

    DROP TEMPORARY TABLE IF EXISTS tmp_hfg_warehouse_pack_028;
    CREATE TEMPORARY TABLE tmp_hfg_warehouse_pack_028 (
        stock_id INT PRIMARY KEY,
        no_coil VARCHAR(100) NOT NULL,
        id_material VARCHAR(50) NOT NULL,
        id_gudang VARCHAR(50) NOT NULL,
        kd_gudang VARCHAR(20) NOT NULL,
        no_ros VARCHAR(100) NULL,
        ref_number VARCHAR(100) NULL,
        no_po VARCHAR(100) NULL,
        pack_code VARCHAR(50) NOT NULL UNIQUE,
        ros_coil_id INT NULL,
        ros_material_id INT NULL,
        pack_no INT NULL,
        ros_pack_id INT NULL,
        warehouse_pack_id INT NULL,
        incoming_detail_id INT UNSIGNED NULL,
        snapshot_id BIGINT UNSIGNED NULL,
        transaction_detail_id INT UNSIGNED NULL,
        UNIQUE KEY (no_coil),
        UNIQUE KEY (ros_coil_id),
        UNIQUE KEY (incoming_detail_id),
        UNIQUE KEY (snapshot_id),
        UNIQUE KEY (transaction_detail_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

    START TRANSACTION;

    IF EXISTS (
        SELECT 1 FROM information_schema.tables
        WHERE table_schema = DATABASE() AND engine <> 'InnoDB'
          AND table_name IN ('warehouse_stock_coil','warehouse_pack','tr_ros_pack','tr_ros_material',
              'tr_ros_material_coil','tr_incoming_detail','warehouse_coil_per_day',
              'warehouse_stock_transaction_detail','warehouse_stock_transaction_summary')
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tabel backfill harus memakai InnoDB.';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM users WHERE id_user = @hfg_pack_user_id) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'User pelaksana tidak ditemukan.';
    END IF;

    SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(pack_code,'-',-1) AS DECIMAL(42,0))),0)
    INTO last_sequence
    FROM (
        SELECT pack_code FROM tr_ros_pack WHERE pack_code LIKE 'PCK-2612-%'
        UNION ALL
        SELECT pack_code FROM warehouse_pack WHERE pack_code LIKE 'PCK-2612-%'
    ) AS codes WHERE pack_code REGEXP '^PCK-2612-[0-9]+$';

    -- Hanya sumber yang sudah diidentifikasi pada audit.
    -- Nomor global didahulukan untuk coil dari ROS, lalu opening stock.
    INSERT INTO tmp_hfg_warehouse_pack_028
        (stock_id,no_coil,id_material,id_gudang,kd_gudang,no_ros,ref_number,no_po,pack_code)
    SELECT id,no_coil,id_material,id_gudang,kd_gudang,ros_ref,no_ipp,no_po,
           CONCAT('PCK-2612-',LPAD(seq,GREATEST(4,CHAR_LENGTH(seq)),'0'))
    FROM (
        SELECT s.*, NULLIF(TRIM(s.no_ros),'') AS ros_ref,
               last_sequence + ROW_NUMBER() OVER (
                   ORDER BY (NULLIF(TRIM(s.no_ros),'') IS NULL), s.no_ros, s.id
               ) AS seq
        FROM warehouse_stock_coil AS s
        WHERE (s.id_pack IS NULL OR s.id_pack = 0)
          AND (
            s.no_ros IN ('NROS-06-26-000001','NROS-06-26-000002','NROS-06-26-000003',
                         'NROS-06-26-000004','NROS-06-26-000005','NROS-06-26-000006')
            OR (
                NULLIF(TRIM(s.no_ros),'') IS NULL
                AND NULLIF(TRIM(s.no_ipp),'') IS NULL
                AND NULLIF(TRIM(s.no_po),'') IS NULL
                AND s.created_on = '2025-12-01 10:36:00'
            )
          )
    ) AS candidate;

    SET planned_count = ROW_COUNT();

    IF planned_count = 0 THEN
        COMMIT;
        DROP TEMPORARY TABLE tmp_hfg_warehouse_pack_028;
        SELECT 0 AS pack_baru;
        LEAVE main;
    END IF;

    IF EXISTS (
        SELECT 1 FROM tmp_hfg_warehouse_pack_028 AS plan
        JOIN warehouse_stock_coil AS s ON s.id = plan.stock_id
        LEFT JOIN warehouse AS w ON CAST(w.id AS BINARY) = CAST(plan.id_gudang AS BINARY)
                              AND CAST(w.kd_gudang AS BINARY) = CAST(plan.kd_gudang AS BINARY)
        WHERE w.id IS NULL OR plan.kd_gudang NOT IN ('PRO','SLI')
           OR NOT (s.status <=> 1)
           OR (s.status_proses IS NOT NULL AND s.status_proses <> 'in_warehouse')
           OR NOT (s.qty_roll <=> 1) OR NOT (s.is_baby_coil <=> 0)
           OR COALESCE(s.net_weight,0) <= 0 OR TRIM(plan.no_coil) = ''
           OR EXISTS (
               SELECT 1 FROM warehouse_stock_coil AS other
               WHERE other.id <> s.id AND CAST(other.no_coil AS BINARY)=CAST(s.no_coil AS BINARY)
           )
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ada coil target yang tidak aktif, tidak fisik, ganda atau tidak berada di gudang asal.';
    END IF;

    -- Source ROS harus ditemukan tepat satu. Subquery scalar menolak hasil ganda.
    UPDATE tmp_hfg_warehouse_pack_028 AS plan
    SET ros_coil_id = (
        SELECT c.id FROM tr_ros_material_coil AS c
        JOIN tr_ros_material AS m ON m.id = c.id_ros_material
        WHERE CAST(m.id_ros AS BINARY)=CAST(plan.no_ros AS BINARY)
          AND CAST(m.id_barang AS BINARY)=CAST(plan.id_material AS BINARY)
          AND CAST(c.no_coil AS BINARY)=CAST(plan.no_coil AS BINARY)
    ) WHERE plan.no_ros IS NOT NULL;

    IF EXISTS (
        SELECT 1 FROM tmp_hfg_warehouse_pack_028 AS plan
        LEFT JOIN tr_ros_header AS h ON CAST(h.id AS BINARY)=CAST(plan.no_ros AS BINARY)
        LEFT JOIN tr_ros_material_coil AS c ON c.id = plan.ros_coil_id
        LEFT JOIN tr_ros_material AS m ON m.id = c.id_ros_material
        WHERE plan.no_ros IS NOT NULL AND (
            h.id IS NULL OR NOT (h.status <=> '1') OR NOT (h.status_incoming <=> 'closed')
            OR c.id IS NULL OR c.id_ros_pack IS NOT NULL OR m.id_ros_pack IS NOT NULL
            OR NOT (c.qty_roll <=> 1) OR NOT (c.is_baby_coil <=> 0)
            OR EXISTS(SELECT 1 FROM tr_ros_pack AS p WHERE p.id_ros=m.id_ros)
        )
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ROS closed tidak cocok atau sudah memiliki sebagian pack. Periksa sebelum backfill.';
    END IF;

    IF EXISTS (
        SELECT 1 FROM tr_ros_material AS m
        JOIN tr_ros_material_coil AS c ON c.id_ros_material = m.id
        JOIN (SELECT DISTINCT no_ros FROM tmp_hfg_warehouse_pack_028 WHERE no_ros IS NOT NULL) AS target
          ON CAST(target.no_ros AS BINARY)=CAST(m.id_ros AS BINARY)
        WHERE NOT EXISTS (
            SELECT 1 FROM warehouse_stock_coil AS s
            WHERE CAST(s.no_ros AS BINARY)=CAST(m.id_ros AS BINARY)
              AND CAST(s.id_material AS BINARY)=CAST(m.id_barang AS BINARY)
              AND CAST(s.no_coil AS BINARY)=CAST(c.no_coil AS BINARY)
              AND (s.id_pack IS NULL OR s.id_pack = 0)
        )
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tidak semua coil ROS closed memiliki pasangan coil warehouse yang belum dipack.';
    END IF;

    UPDATE tmp_hfg_warehouse_pack_028 AS plan
    JOIN tr_ros_material_coil AS c ON c.id=plan.ros_coil_id
    JOIN tr_ros_material AS m ON m.id=c.id_ros_material
    SET plan.ros_material_id=m.id,
        plan.pack_no=(
            SELECT COUNT(*) FROM tr_ros_material AS m2
            JOIN tr_ros_material_coil AS c2 ON c2.id_ros_material=m2.id
            WHERE m2.id_ros=m.id_ros AND (m2.id<m.id OR (m2.id=m.id AND c2.id<=c.id))
        );

    -- Hubungkan secara eksplisit ke detail Incoming asli berdasarkan ID coil ROS dan transaksi.
    UPDATE tmp_hfg_warehouse_pack_028 AS plan
    SET incoming_detail_id=(
        SELECT d.id FROM tr_incoming_detail AS d
        JOIN tr_incoming_header AS h ON h.kode_trans=d.kode_trans
        WHERE d.id_ros_material_coil=plan.ros_coil_id AND d.id_ros_material=plan.ros_material_id
          AND CAST(h.no_ros AS BINARY)=CAST(plan.no_ros AS BINARY)
          AND CAST(d.kode_trans AS BINARY)=CAST(plan.ref_number AS BINARY)
          AND CAST(d.no_coil AS BINARY)=CAST(plan.no_coil AS BINARY)
          AND CAST(d.id_material AS BINARY)=CAST(plan.id_material AS BINARY)
    ) WHERE plan.no_ros IS NOT NULL;

    -- Snapshot untuk seluruh coil. History transaksi hanya ada pada coil dari ROS.
    UPDATE tmp_hfg_warehouse_pack_028 AS plan
    SET snapshot_id=(
        SELECT d.id FROM warehouse_coil_per_day AS d
        WHERE CAST(d.no_coil AS BINARY)=CAST(plan.no_coil AS BINARY)
          AND CAST(d.id_material AS BINARY)=CAST(plan.id_material AS BINARY)
          AND CAST(d.id_gudang AS BINARY)=CAST(plan.id_gudang AS BINARY)
          AND CAST(d.kd_gudang AS BINARY)=CAST(plan.kd_gudang AS BINARY)
    );
    UPDATE tmp_hfg_warehouse_pack_028 AS plan
    SET transaction_detail_id=(
        SELECT d.id FROM warehouse_stock_transaction_detail AS d
        WHERE CAST(d.no_coil AS BINARY)=CAST(plan.no_coil AS BINARY)
          AND CAST(d.id_material AS BINARY)=CAST(plan.id_material AS BINARY)
          AND CAST(d.id_gudang AS BINARY)=CAST(plan.id_gudang AS BINARY)
          AND CAST(d.kd_gudang AS BINARY)=CAST(plan.kd_gudang AS BINARY)
          AND CAST(d.kode_trans AS BINARY)=CAST(plan.ref_number AS BINARY)
    ) WHERE plan.no_ros IS NOT NULL;

    IF EXISTS (
        SELECT 1 FROM tmp_hfg_warehouse_pack_028 AS plan
        LEFT JOIN warehouse_coil_per_day AS snap ON snap.id=plan.snapshot_id
        LEFT JOIN tr_incoming_detail AS incoming ON incoming.id=plan.incoming_detail_id
        LEFT JOIN warehouse_stock_transaction_detail AS detail ON detail.id=plan.transaction_detail_id
        WHERE snap.id IS NULL OR COALESCE(snap.id_pack,0)<>0 OR COALESCE(snap.pack_code,'')<>''
           OR (plan.no_ros IS NOT NULL AND (
                incoming.id IS NULL OR detail.id IS NULL
                OR COALESCE(incoming.id_ros_pack,0)<>0 OR COALESCE(incoming.pack_code,'')<>''
                OR COALESCE(detail.id_pack,0)<>0 OR COALESCE(detail.pack_code,'')<>''
           ))
           OR (plan.no_ros IS NULL AND EXISTS(
                SELECT 1 FROM warehouse_stock_transaction_detail AS d
                WHERE CAST(d.no_coil AS BINARY)=CAST(plan.no_coil AS BINARY)
           ))
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Snapshot atau detail historis tidak cocok dengan kondisi backfill yang diaudit.';
    END IF;

    SELECT COUNT(*) INTO ros_count FROM tmp_hfg_warehouse_pack_028 WHERE no_ros IS NOT NULL;

    -- Satu kode yang sama dipakai oleh pack ROS dan warehouse, ID masing-masing berbeda.
    INSERT INTO tr_ros_pack (id_ros,pack_no,pack_code,created_by,created_on)
    SELECT no_ros,pack_no,pack_code,@hfg_pack_user_id,NOW()
    FROM tmp_hfg_warehouse_pack_028 WHERE no_ros IS NOT NULL ORDER BY no_ros,pack_no;

    UPDATE tmp_hfg_warehouse_pack_028 AS plan
    JOIN tr_ros_pack AS p ON p.pack_code=plan.pack_code AND p.id_ros=plan.no_ros
    SET plan.ros_pack_id=p.id WHERE plan.no_ros IS NOT NULL;

    INSERT INTO warehouse_pack (pack_code,ref_number,no_po,id_gudang,kd_gudang,status,created_by,created_on)
    SELECT pack_code,ref_number,no_po,id_gudang,kd_gudang,1,@hfg_pack_user_id,NOW()
    FROM tmp_hfg_warehouse_pack_028 ORDER BY stock_id;

    UPDATE tmp_hfg_warehouse_pack_028 AS plan
    JOIN warehouse_pack AS p ON p.pack_code=plan.pack_code
    SET plan.warehouse_pack_id=p.id;

    UPDATE tr_ros_material_coil AS c
    JOIN tmp_hfg_warehouse_pack_028 AS plan ON plan.ros_coil_id=c.id
    SET c.id_ros_pack=plan.ros_pack_id;

    UPDATE tr_ros_material AS m
    JOIN (SELECT id_ros_material,MIN(id) AS first_coil FROM tr_ros_material_coil GROUP BY id_ros_material) AS first
      ON first.id_ros_material=m.id
    JOIN tmp_hfg_warehouse_pack_028 AS plan ON plan.ros_coil_id=first.first_coil
    SET m.id_ros_pack=plan.ros_pack_id;

    UPDATE tr_incoming_detail AS d
    JOIN tmp_hfg_warehouse_pack_028 AS plan ON plan.incoming_detail_id=d.id
    SET d.id_ros_pack=plan.ros_pack_id,d.pack_code=plan.pack_code;

    UPDATE warehouse_stock_coil AS s
    JOIN tmp_hfg_warehouse_pack_028 AS plan ON plan.stock_id=s.id
    SET s.id_pack=plan.warehouse_pack_id;

    UPDATE warehouse_coil_per_day AS d
    JOIN tmp_hfg_warehouse_pack_028 AS plan ON plan.snapshot_id=d.id
    SET d.id_pack=plan.warehouse_pack_id,d.pack_code=plan.pack_code;

    UPDATE warehouse_stock_transaction_detail AS d
    JOIN tmp_hfg_warehouse_pack_028 AS plan ON plan.transaction_detail_id=d.id
    SET d.id_pack=plan.warehouse_pack_id,d.pack_code=plan.pack_code;

    -- Summary dengan banyak coil tetap agregat. Isi hanya summary tunggal yang
    -- cocok pada transaksi/material/gudang dan benar-benar mempunyai satu detail.
    UPDATE warehouse_stock_transaction_summary AS s
    JOIN (
        SELECT kode_trans,id_material,id_gudang,MIN(id) AS detail_id
        FROM warehouse_stock_transaction_detail
        GROUP BY kode_trans,id_material,id_gudang HAVING COUNT(*)=1
    ) AS only_detail ON only_detail.kode_trans=s.kode_trans
        AND only_detail.id_material=s.id_material AND only_detail.id_gudang=s.id_gudang
    JOIN tmp_hfg_warehouse_pack_028 AS plan ON plan.transaction_detail_id=only_detail.detail_id
    SET s.id_pack=plan.warehouse_pack_id,s.pack_code=plan.pack_code
    WHERE s.jumlah_coil=1 AND COALESCE(s.id_pack,0)=0 AND COALESCE(s.pack_code,'')='';

    IF EXISTS (
        SELECT 1 FROM tmp_hfg_warehouse_pack_028 AS plan
        JOIN warehouse_stock_coil AS s ON s.id=plan.stock_id
        LEFT JOIN warehouse_pack AS p ON p.id=s.id_pack
        LEFT JOIN warehouse_coil_per_day AS snap ON snap.id=plan.snapshot_id
        LEFT JOIN tr_ros_material_coil AS c ON c.id=plan.ros_coil_id
        LEFT JOIN tr_ros_pack AS rp ON rp.id=c.id_ros_pack
        LEFT JOIN tr_incoming_detail AS incoming ON incoming.id=plan.incoming_detail_id
        LEFT JOIN warehouse_stock_transaction_detail AS detail ON detail.id=plan.transaction_detail_id
        WHERE p.id IS NULL OR NOT (s.id_pack <=> plan.warehouse_pack_id) OR NOT (CAST(p.pack_code AS BINARY) <=> CAST(plan.pack_code AS BINARY))
           OR NOT (snap.id_pack <=> plan.warehouse_pack_id) OR NOT (CAST(snap.pack_code AS BINARY) <=> CAST(plan.pack_code AS BINARY))
           OR (plan.no_ros IS NOT NULL AND (
                rp.id IS NULL OR NOT (CAST(rp.pack_code AS BINARY) <=> CAST(plan.pack_code AS BINARY))
                OR NOT (c.id_ros_pack <=> plan.ros_pack_id)
                OR NOT (incoming.id_ros_pack <=> plan.ros_pack_id) OR NOT (CAST(incoming.pack_code AS BINARY) <=> CAST(plan.pack_code AS BINARY))
                OR NOT (detail.id_pack <=> plan.warehouse_pack_id) OR NOT (CAST(detail.pack_code AS BINARY) <=> CAST(plan.pack_code AS BINARY))
           ))
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Verifikasi tautan pack gagal. Backfill dibatalkan.';
    END IF;

    IF EXISTS (
        SELECT 1 FROM tr_ros_material AS m
        JOIN (SELECT id_ros_material,MIN(id) AS first_coil FROM tr_ros_material_coil GROUP BY id_ros_material) AS first
          ON first.id_ros_material=m.id
        JOIN tmp_hfg_warehouse_pack_028 AS plan ON plan.ros_coil_id=first.first_coil
        WHERE NOT (m.id_ros_pack <=> plan.ros_pack_id)
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Referensi pack material tidak cocok dengan coil pertama.';
    END IF;

    COMMIT;

    SELECT planned_count AS warehouse_pack_baru, ros_count AS ros_pack_baru,
           planned_count-ros_count AS opening_stock_pack_baru,last_sequence AS nomor_sebelumnya;
    SELECT COALESCE(no_ros,'Opening stock') AS sumber,kd_gudang,COUNT(*) AS jumlah_pack
    FROM tmp_hfg_warehouse_pack_028 GROUP BY no_ros,kd_gudang ORDER BY sumber,kd_gudang;
    DROP TEMPORARY TABLE tmp_hfg_warehouse_pack_028;
END$$
DELIMITER ;

CALL hfg_backfill_warehouse_pack_028();
DROP PROCEDURE hfg_backfill_warehouse_pack_028;
