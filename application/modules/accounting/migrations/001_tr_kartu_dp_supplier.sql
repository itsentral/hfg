-- 001_tr_kartu_dp_supplier.sql
-- Kartu DP Supplier: buku pembantu akun Advance Purchase (1103-01-01 IDR / 1103-01-02 USD) per supplier per PO.
-- Tabel terpisah dari tr_kartu_hutang (tidak digabung). Kolom 1..18 sama persis dengan tr_kartu_hutang
-- (urutan, tipe, charset latin1_swedish_ci) supaya laporan bisa UNION; kolom DP ditambah di belakang.
--   debet  = DP masuk    (Receive Invoice DP JV009 / JV005, saldo awal)
--   kredit = DP terpakai (potong DP di incoming JV010, DP batal)
--   saldo DP per PO = SUM(debet) - SUM(kredit)
-- id_supplier / nama_supplier wajib (NOT NULL), sama dengan tr_kartu_hutang:
--   DP masuk  : tr_invoice_po.id_supplier / nm_supplier
--   DP pakai  : tr_purchase_order_non_material.id_suplier -> master_supplier.name_suplier
-- Target  : database aplikasi (metalsindo_dev / metalsindo_live). Dijalankan manual oleh programmer.
-- Tidak idempotent (CREATE TABLE gagal bila tabel sudah ada).
-- Rollback: 001_tr_kartu_dp_supplier.down.sql

CREATE TABLE `tr_kartu_dp_supplier` (
  `id`                 bigint(20)    NOT NULL AUTO_INCREMENT,
  `tipe`               char(3)       NOT NULL DEFAULT ''   COMMENT 'tipe jurnal: JV / BUK / BUM',
  `nomor`              varchar(25)   NOT NULL DEFAULT ''   COMMENT 'acc_javh.nomor; kosong untuk saldo awal tanpa jurnal',
  `tanggal`            date          DEFAULT NULL,
  `no_perkiraan`       varchar(10)   NOT NULL              COMMENT 'akun Advance Purchase',
  `keterangan`         varchar(150)  DEFAULT NULL,
  `jenis_trans`        varchar(20)   NOT NULL DEFAULT ''   COMMENT 'DP_MASUK / DP_PAKAI / DP_BATAL / SALDO_AWAL',
  `no_reff`            varchar(25)   NOT NULL DEFAULT ''   COMMENT 'tr_invoice_po.id (DP masuk/batal) / warehouse_adjustment.kode_trans (DP pakai)',
  `debet`              double        DEFAULT NULL          COMMENT 'rupiah',
  `kredit`             double        DEFAULT NULL          COMMENT 'rupiah',
  `nocust`             varchar(15)   DEFAULT NULL,
  `valid`              char(1)       DEFAULT NULL,
  `waktu_valid`        datetime      DEFAULT NULL,
  `stspos`             char(1)       NOT NULL DEFAULT '0',
  `jenis_jurnal`       varchar(255)  DEFAULT NULL          COMMENT 'kode template: JV009 / JV005 / JV010',
  `id_supplier`        varchar(255)  NOT NULL,
  `nama_supplier`      varchar(255)  NOT NULL,
  `no_request`         varchar(25)   DEFAULT NULL          COMMENT 'no. invoice supplier / no. dokumen sumber',
  `no_po`              varchar(100)  NOT NULL DEFAULT ''   COMMENT 'no_surat PO',
  `src`                varchar(5)    NOT NULL DEFAULT 'nm' COMMENT 'nm = non material, mat = material',
  `curr`               varchar(10)   NOT NULL DEFAULT 'IDR',
  `kurs`               decimal(20,2) NOT NULL DEFAULT 1.00,
  `nilai_valas_debet`  decimal(20,2) NOT NULL DEFAULT 0.00,
  `nilai_valas_kredit` decimal(20,2) NOT NULL DEFAULT 0.00,
  `created_by`         varchar(255)  DEFAULT NULL,
  `created_on`         datetime      DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_kdp_po` (`no_po`, `src`),
  KEY `idx_kdp_supplier` (`id_supplier`, `tanggal`),
  KEY `idx_kdp_reff` (`no_reff`, `jenis_trans`),
  KEY `idx_kdp_nomor` (`nomor`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci
  COMMENT='Kartu DP Supplier (buku pembantu Advance Purchase)';
