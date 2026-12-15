<?php defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/Acc_kas_bank_model.php';

/*
 * Uang Keluar / Bukti Uang Keluar (BUK), adopsi jurnal/dana_keluar gl_metalsindo.
 * Header acc_japh (MyISAM), jurnal acc_jurnal tipe BUK: debet per baris detail, kredit kas/bank = total.
 * acc_japh punya kolom NOT NULL tanpa default (customer, valid), diisi '' saat insert.
 */
class Acc_kas_keluar_model extends Acc_kas_bank_model
{
	protected $table           = 'acc_japh';
	protected $tipe            = 'BUK';
	protected $party_field     = 'bayar_kepada';
	protected $jenis_field     = 'jenis_ap';
	protected $direction       = 'out';
	protected $header_defaults = array('customer' => '', 'valid' => '', 'bon' => '0');
	protected $bank_text       = 'Pembayaran';
	protected $label           = 'BUK';
	protected $kode            = 'BK';
	protected $bank_label      = 'Keluar dari';
	protected $party_label     = 'Bayar kepada';
}
