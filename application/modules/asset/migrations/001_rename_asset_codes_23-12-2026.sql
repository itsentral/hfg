-- Pilih database perusahaan tujuan. Jalankan seluruh file dalam satu koneksi.
-- Scope: kode ORI-YYMM###### yang dibuat pada 23 Desember 2026.
-- asset_nilai adalah view dari asset_generate. Foto dan ID aset tetap digunakan.
-- Jalankan saat tidak ada penambahan atau perubahan data aset.
SET @asset_created_from = '2026-12-23';
SET @asset_created_until = DATE_ADD(@asset_created_from, INTERVAL 1 DAY);
SET @asset_company_code = (
    SELECT UPPER(TRIM(kode)) FROM identitas
    ORDER BY (ididentitas = 1) DESC, ididentitas ASC LIMIT 1
);
SET @asset_company_code_valid = COALESCE(@asset_company_code REGEXP '^[A-Z0-9_-]{1,14}$', 0);

DROP TEMPORARY TABLE IF EXISTS hfg_asset_code_map;
START TRANSACTION;

CREATE TEMPORARY TABLE hfg_asset_code_map AS
SELECT id, nm_asset, kd_asset AS old_code,
       CONCAT(CONVERT(@asset_company_code USING latin1), '-', SUBSTRING(kd_asset, 5)) AS new_code
FROM asset
WHERE created_date >= @asset_created_from
  AND created_date < @asset_created_until
  AND kd_asset REGEXP '^ORI-[0-9]{10}$'
  AND @asset_company_code_valid = 1
  AND @asset_company_code <> 'ORI';

SELECT id, nm_asset, old_code, new_code FROM hfg_asset_code_map ORDER BY id;

-- Abaikan seluruh perubahan jika ada kode asal duplikat atau kode tujuan sudah dipakai.
SELECT COUNT(*) INTO @asset_code_conflicts
FROM hfg_asset_code_map AS conversion
WHERE EXISTS (
    SELECT 1 FROM asset AS other_asset
    WHERE other_asset.kd_asset = conversion.new_code
       OR (other_asset.kd_asset = conversion.old_code AND other_asset.id <> conversion.id)
) OR EXISTS (
    SELECT 1 FROM asset_generate AS schedule WHERE schedule.kd_asset = conversion.new_code
);

-- Satu pernyataan atomik pada tabel InnoDB, termasuk untuk aset tanpa jadwal.
UPDATE asset AS a
JOIN hfg_asset_code_map AS conversion ON conversion.id = a.id AND conversion.old_code = a.kd_asset
LEFT JOIN asset_generate AS schedule ON schedule.kd_asset = conversion.old_code
SET a.kd_asset = conversion.new_code,
    schedule.kd_asset = conversion.new_code
WHERE @asset_code_conflicts = 0;

COMMIT;

SELECT @asset_company_code AS kode_perusahaan,
       COUNT(*) AS aset_dalam_cakupan,
       @asset_code_conflicts AS bentrok,
       COUNT(a.id) AS aset_terkonversi,
       CASE WHEN @asset_company_code_valid = 0 THEN 'DIBATALKAN: identitas.kode tidak valid'
            WHEN @asset_company_code = 'ORI' THEN 'PREFIX SUDAH SESUAI IDENTITAS'
            WHEN @asset_code_conflicts > 0 THEN 'DIBATALKAN: kode aset bentrok'
            WHEN COUNT(*) = 0 THEN 'TIDAK ADA KODE ORI DALAM CAKUPAN'
            ELSE 'SELESAI' END AS hasil
FROM hfg_asset_code_map AS conversion
LEFT JOIN asset AS a ON a.id = conversion.id AND a.kd_asset = conversion.new_code;

DROP TEMPORARY TABLE hfg_asset_code_map;
