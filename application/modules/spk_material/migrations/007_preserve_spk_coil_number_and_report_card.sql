-- Jalankan setelah 005 dan 006, termasuk pada database yang sudah menjalankan keduanya.
-- Preflight: jika ada hasil duplikat nomor SPK Coil, tinjau dokumen tersebut
-- sebelum menjalankan ALTER. Tidak boleh menghapus dokumen historis secara otomatis.
SELECT spk_coil_no, COUNT(*) AS total
FROM tr_warehouse_request_header
WHERE spk_coil_no IS NOT NULL AND spk_coil_no <> ''
GROUP BY spk_coil_no HAVING COUNT(*) > 1;

-- Nomor manual maksimal 30 karakter ditambah /TRS- dan counter.
-- Nomor SPK Coil terbit harus tetap unik setelah SPK induk diganti nomornya.
UPDATE tr_warehouse_request_header SET spk_coil_no = NULL WHERE spk_coil_no = '';
ALTER TABLE tr_warehouse_request_header
    MODIFY COLUMN spk_coil_no VARCHAR(50) NULL,
    ADD UNIQUE KEY uq_spk_coil_no (spk_coil_no);

START TRANSACTION;

-- Lepas reservasi milik header yang tidak aktif, pertahankan request yang telah dikonfirmasi.
UPDATE tr_warehouse_request_header r
JOIN tr_spk_material_header h ON h.id = r.id_spk
SET r.status = 'Cancelled'
WHERE (h.is_delete = 1 OR h.status = 'Cancelled') AND r.status IN ('Pending','Material On Load');

-- Relasi paling spesifik tersedia dari laporan dan detailnya, termasuk histori final.
UPDATE warehouse_coil_kartu_stok k
JOIN production_reports pr ON pr.id = k.production_report_id
JOIN tr_spk_material_detail d ON d.id = pr.id_tr_spk_detail
SET k.id_spk = d.id_spk
WHERE d.id_spk IS NOT NULL AND NOT (k.id_spk <=> d.id_spk);

-- Nomor surat SPK Coil yang persis sama dapat dipetakan tanpa menebak prefix.
UPDATE warehouse_coil_kartu_stok k
JOIN tr_warehouse_request_header r ON r.spk_coil_no = k.no_trs
SET k.id_spk = r.id_spk
WHERE k.production_report_id IS NULL AND k.ke = 'prod. 2'
  AND r.id_spk IS NOT NULL AND k.id_spk IS NULL
  AND NOT EXISTS (SELECT 1 FROM tr_spk_material_header h0 WHERE h0.spk_no = k.no_trs);

COMMIT;

-- Verifikasi laporan kartu yang masih belum dapat dihubungkan.
SELECT k.id, k.no_trs, k.production_report_id
FROM warehouse_coil_kartu_stok k
JOIN production_reports pr ON pr.id = k.production_report_id
JOIN tr_spk_material_detail d ON d.id = pr.id_tr_spk_detail
WHERE d.id_spk IS NOT NULL AND NOT (k.id_spk <=> d.id_spk);
