<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Jenis transaksi ERP untuk Master Jurnal (kolom acc_master_oto_jurnal_header.jenis_transaksi).
 * Kode disimpan di database, jangan diubah setelah dipakai. Label boleh diubah.
 * RECEIVE, PEMBAYARAN, INCOMING = nilai yang sudah ada dari gl_metalsindo.
 * Format: grup => array(kode => label (menu ERP)).
 */
$config['acc_jenis_transaksi'] = array(
	'Penjualan / Invoicing' => array(
		'INVOICE_DP'        => 'Invoice Uang Muka (wt_invoicing/spk_marketing)',
		'INVOICE'           => 'Invoice Pelunasan (wt_invoicing/delivery_order)',
		'PENERIMAAN'        => 'Penerimaan / BUM (penerimaan)',
		'REVENUE'           => 'Pengakuan Revenue (wt_revenue)',
		'DELIVERY_ORDER'    => 'Delivery Order (delivery_order)',
		'RETUR_PENJUALAN'   => 'Credit Note Retur Penjualan (retur_penjualan)',
		'INCOMING_RETUR'    => 'Incoming Retur Penjualan (retur_penjualan/incoming_retur)',
	),
	'Pembelian' => array(
		'INCOMING'          => 'Incoming Barang / Unbilled (incoming)',
		'INCOMING_STOK'     => 'Incoming Stok (incoming_stok)',
		'INCOMING_DEPT'     => 'Incoming Departemen (incoming_departemen)',
		'INCOMING_ASSET'    => 'Incoming Asset (incoming_asset)',
		'BIAYA_LOGISTIK'    => 'Biaya Logistik (incoming/index_logistik)',
		'RECEIVE'           => 'Receive Invoice (purchase_order_payment)',
		'PEMBAYARAN_UM'     => 'Pembayaran Uang Muka (pembayaran/index_uang_muka)',
		'PEMBAYARAN'        => 'Pembayaran AP (pembayaran)',
		'PEMBAYARAN_PIB'    => 'Pembayaran PIB (pembayaran/pembayaran_pib)',
		'RETUR_PEMBELIAN'   => 'Retur Pembelian (retur_pembelian)',
		'RETUR_DEBIT_NOTE'  => 'Retur Debit Note (retur_pmb_cn)',
	),
	'Kas & Biaya' => array(
		'REQUEST_PAYMENT'   => 'Payment Jurnal / Request Payment (request_payment)',
		'EXPENSE'           => 'Expense (expense)',
		'PETTYCASH'         => 'Expense Petty Cash (expense/petty_cash)',
		'KASBON'            => 'Kasbon (expense/kasbon)',
		'TRANSPORTASI'      => 'Transportasi (expense/transport)',
		'PENGAJUAN_RUTIN'   => 'Pembayaran Periodik (pengajuan_rutin)',
	),
	'Persediaan & Produksi' => array(
		'ADJUSTMENT_STOCK'  => 'Adjustment Stock (adjustmentstock / adjustment_stock)',
		'MATERIAL_REQUEST'  => 'Material Request ke WIP (warehouse_material/wip)',
		'PRODUKSI'          => 'Laporan Harian Produksi (spk_aktual)',
		'OUTGOING_STOK'     => 'Outgoing Indirect / Sparepart / ATK (outgoing_stok)',
	),
	'Aset' => array(
		'DEPRESIASI'        => 'Depreciation (assets_depreciation)',
	),
);
