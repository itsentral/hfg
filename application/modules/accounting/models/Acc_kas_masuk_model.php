<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Acc_kas_bank_model.php';

/*
 * Uang Masuk / Bukti Uang Masuk (BUM), adopsi jurnal/dana_masuk gl_metalsindo.
 * Header acc_jarh (InnoDB), jurnal acc_jurnal tipe BUM: debet kas/bank = total, kredit per baris detail.
 */
class Acc_kas_masuk_model extends Acc_kas_bank_model
{
	protected $table       = 'acc_jarh';
	protected $tipe        = 'BUM';
	protected $party_field = 'terima_dari';
	protected $jenis_field = 'jenis_ar';
	protected $direction   = 'in';
	protected $bank_text   = 'Penerimaan';
	protected $label       = 'BUM';
	protected $kode        = 'BM';
	protected $bank_label  = 'Setor ke';
	protected $party_label = 'Terima dari';
}
