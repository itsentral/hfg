-- Sesuaikan kapasitas jenis_transaksi dengan acc_master_oto_jurnal_header.
-- Tidak mengubah isi jurnal lama atau status posting.
ALTER TABLE gl_interface MODIFY COLUMN jenis_transaksi VARCHAR(100) NULL DEFAULT NULL;
