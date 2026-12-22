-- Rollback hanya berhasil apabila tidak ada lebih dari satu header per id_produk.
-- MySQL akan menolak ALTER secara atomik jika terdapat riwayat duplikat.
ALTER TABLE ms_bom_header
    DROP INDEX uk_produk_aktif,
    DROP INDEX idx_produk,
    ADD UNIQUE INDEX uk_produk (id_produk);
