<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'modules/accounting/core/Acc_kas_bank_controller.php';

/*
 * Uang Masuk (Bukti Uang Masuk / BUM), adopsi jurnal/dana_masuk gl_metalsindo.
 * Tabel: acc_jarh (header), acc_jurnal (detail tipe BUM). Logika di Acc_kas_bank_controller / Acc_kas_bank_model.
 */
class Kas_masuk extends Acc_kas_bank_controller
{
	protected $model_name = 'acc_kas_masuk_model';
	protected $cfg = array(
		'kode'         => 'BUM',
		'judul'        => 'Bukti Uang Masuk',
		'menu'         => 'Uang Masuk',
		'route'        => 'accounting/kas_masuk',
		'icon'         => 'fa fa-arrow-down',
		'color'        => 'green',
		'bank_label'   => 'Setor Ke',
		'party_label'  => 'Terima Dari',
		'detail_title' => 'Detail Penerimaan (Kredit)',
		'total_label'  => 'Total (debet ke Setor Ke)',
	);
}
