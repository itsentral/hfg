-- Rollback 029: mengembalikan kolom id_pack (tanpa index asli) dan isinya dari tabel cadangan.
-- Hanya perlu jika kode lama harus dijalankan kembali.
ALTER TABLE warehouse_stock ADD COLUMN id_pack INT NULL;
UPDATE warehouse_stock AS s JOIN backup_warehouse_stock_id_pack_029 AS b ON b.id = s.id SET s.id_pack = b.id_pack;
