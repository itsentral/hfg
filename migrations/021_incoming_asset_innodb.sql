-- Untuk jalur Incoming Asset dan Incoming Departemen (asset).
-- Jalankan saat tidak ada penerimaan aset. Perubahan engine dapat mengunci tabel.
ALTER TABLE tran_po_header ENGINE=InnoDB;
ALTER TABLE tran_po_detail ENGINE=InnoDB;
ALTER TABLE tran_non_po_header ENGINE=InnoDB;
ALTER TABLE tran_non_po_detail ENGINE=InnoDB;
