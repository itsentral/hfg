-- Jalankan setelah 024_ros_bm_payment_components.sql.
-- Isi rincian untuk tagihan BM lama berdasarkan header ROS yang sudah ditutup.
-- Nilai NULL pada biaya diperlakukan sebagai nol, sesuai pembuatan tagihan BM.

START TRANSACTION;

INSERT INTO tr_ros_payment_component (id_ros_payment, component_code, nominal)
WITH tagihan_tunggal AS (
    SELECT MIN(id) AS id
    FROM tr_ros_payment
    WHERE payment_type = 'bm'
    GROUP BY id_ros_header
    HAVING COUNT(*) = 1
), sumber AS (
    SELECT
        p.id AS id_ros_payment,
        p.nominal AS total_tagihan,
        COALESCE(h.cost_bm, 0) AS cost_bm,
        COALESCE(h.cost_bm_kite, 0) AS cost_bm_kite,
        COALESCE(h.cost_bmt, 0) AS cost_bmt,
        COALESCE(h.cost_cukai, 0) AS cost_cukai,
        COALESCE(h.cost_ppn, 0) AS cost_ppn,
        COALESCE(h.cost_ppnbm, 0) AS cost_ppnbm,
        COALESCE(h.cost_pph_import, 0) AS cost_pph_import
    FROM tagihan_tunggal AS t
    JOIN tr_ros_payment AS p ON p.id = t.id
    JOIN tr_ros_header AS h ON CAST(h.id AS BINARY) = CAST(p.id_ros_header AS BINARY)
    WHERE h.status = '1'
      AND p.nominal > 0
      AND NOT EXISTS (
          SELECT 1
          FROM tr_ros_payment_component AS existing
          WHERE existing.id_ros_payment = p.id
      )
), kode AS (
    SELECT 'cost_bm' AS component_code
    UNION ALL SELECT 'cost_bm_kite'
    UNION ALL SELECT 'cost_bmt'
    UNION ALL SELECT 'cost_cukai'
    UNION ALL SELECT 'cost_ppn'
    UNION ALL SELECT 'cost_ppnbm'
    UNION ALL SELECT 'cost_pph_import'
)
SELECT
    s.id_ros_payment,
    k.component_code,
    CASE k.component_code
        WHEN 'cost_bm' THEN s.cost_bm
        WHEN 'cost_bm_kite' THEN s.cost_bm_kite
        WHEN 'cost_bmt' THEN s.cost_bmt
        WHEN 'cost_cukai' THEN s.cost_cukai
        WHEN 'cost_ppn' THEN s.cost_ppn
        WHEN 'cost_ppnbm' THEN s.cost_ppnbm
        WHEN 'cost_pph_import' THEN s.cost_pph_import
    END
FROM sumber AS s
CROSS JOIN kode AS k
WHERE s.total_tagihan = s.cost_bm + s.cost_bm_kite + s.cost_bmt + s.cost_cukai
                        + s.cost_ppn + s.cost_ppnbm + s.cost_pph_import
ORDER BY s.id_ros_payment, k.component_code;

SET @ros_bm_component_rows_added = ROW_COUNT();

COMMIT;

SELECT
    @ros_bm_component_rows_added DIV 7 AS tagihan_bm_diisi,
    @ros_bm_component_rows_added AS baris_komponen_ditambah;
