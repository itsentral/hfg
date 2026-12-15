-- Jalankan pada database HFG setelah tabel acc_* tersedia.
-- Engine transaksi diperlukan untuk posting jurnal ERP dan perubahan saldo periode.
ALTER TABLE acc_javh ENGINE=InnoDB;
ALTER TABLE acc_japh ENGINE=InnoDB;
ALTER TABLE acc_jarh ENGINE=InnoDB;
ALTER TABLE acc_jurnal ENGINE=InnoDB;
ALTER TABLE acc_coa ENGINE=InnoDB;
ALTER TABLE acc_periode ENGINE=InnoDB;
ALTER TABLE tr_kartu_hutang ENGINE=InnoDB;
ALTER TABLE jurnaltras ENGINE=InnoDB;
ALTER TABLE tr_kartu_piutang ENGINE=InnoDB;
