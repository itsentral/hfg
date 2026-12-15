<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Acc_kas_bank_controller.php';

/*
 * Uang Keluar (Bukti Uang Keluar / BUK), adopsi jurnal/dana_keluar gl_metalsindo.
 * Tabel: acc_japh (header), acc_jurnal (detail tipe BUK). Logika di Acc_kas_bank_controller / Acc_kas_bank_model.
 */
class Kas_keluar extends Acc_kas_bank_controller
{
	protected $model_name = 'acc_kas_keluar_model';
	protected $cfg = array(
		'kode'         => 'BUK',
		'judul'        => 'Bukti Uang Keluar',
		'menu'         => 'Uang Keluar',
		'route'        => 'accounting/kas_keluar',
		'icon'         => 'fa fa-arrow-up',
		'color'        => 'red',
		'bank_label'   => 'Keluar Dari',
		'party_label'  => 'Bayar Kepada',
		'detail_title' => 'Detail Pengeluaran (Debet)',
		'total_label'  => 'Total (kredit dari Keluar Dari)',
	);
}
