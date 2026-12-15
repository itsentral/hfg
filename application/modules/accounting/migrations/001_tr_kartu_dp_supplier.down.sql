-- 001_tr_kartu_dp_supplier.down.sql
-- Rollback 001: hapus tabel kartu DP. Jurnal di acc_javh / acc_jurnal dan tr_invoice_po tidak tersentuh.
-- Kembalikan dulu kode yang menulis ke tabel ini, kalau tidak simpan Receive Invoice DP / incoming gagal.
DROP TABLE IF EXISTS `tr_kartu_dp_supplier`;
