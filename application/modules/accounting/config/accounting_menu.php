<?php defined('BASEPATH') || exit('No direct script access allowed');

/*
 * Navbar atas modul Accounting.
 * - Item tanpa 'children' = link langsung.
 * - Item dengan 'children' = dropdown. Child berisi 'header' = judul grup di dalam dropdown.
 * - Link yang controller/method-nya belum ada akan tampil halaman "Segera Hadir".
 */
$config['acc_navbar'] = array(
	array(
		'title' => 'Dashboard',
		'icon'  => 'fa fa-dashboard',
		'link'  => 'accounting',
	),
	array(
		'title'    => 'Master Data',
		'icon'     => 'fa fa-database',
		'children' => array(
			array('header' => 'Akun'),
			array('title' => 'Chart of Account', 'link' => 'accounting/coa', 'icon' => 'fa fa-sitemap'),
			array('header' => 'Jurnal'),
			array('title' => 'Master Jurnal', 'link' => 'accounting/master_jurnal', 'icon' => 'fa fa-book'),
			array('header' => 'Periode'),
			array('title' => 'Periode Akuntansi', 'link' => 'accounting/periode', 'icon' => 'fa fa-calendar'),
			array('title' => 'Saldo Awal', 'link' => 'accounting/saldo_awal', 'icon' => 'fa fa-balance-scale'),
		),
	),
	array(
		'title'    => 'Transaksi',
		'icon'     => 'fa fa-exchange',
		'children' => array(
			array('header' => 'Jurnal'),
			array('title' => 'Jurnal Umum', 'link' => 'accounting/jurnal_umum', 'icon' => 'fa fa-book'),
			array('title' => 'Posting Jurnal', 'link' => 'accounting/posting_jurnal', 'icon' => 'fa fa-check-square-o'),
			array('header' => 'Kas & Bank'),
			array('title' => 'Uang Masuk', 'link' => 'accounting/kas_masuk', 'icon' => 'fa fa-arrow-down'),
			array('title' => 'Uang Keluar', 'link' => 'accounting/kas_keluar', 'icon' => 'fa fa-arrow-up'),
			array('header' => 'Tutup Buku'),
			array('title' => 'Periode End', 'link' => 'accounting/periode_end', 'icon' => 'fa fa-money'),
			array('title' => 'Tutup Bulan', 'link' => 'accounting/tutup_bulan', 'icon' => 'fa fa-lock'),
			array('title' => 'Tutup Tahun', 'link' => 'accounting/tutup_tahun', 'icon' => 'fa fa-calendar-check-o'),
			array('title' => 'Buka Periode', 'link' => 'accounting/buka_periode', 'icon' => 'fa fa-unlock'),
		),
	),
	array(
		'title'    => 'Report',
		'icon'     => 'fa fa-bar-chart',
		'children' => array(
			array('header' => 'Buku'),
			array('title' => 'Ledger', 'link' => 'accounting/buku_besar', 'icon' => 'fa fa-book'),
			array('title' => 'Neraca Saldo', 'link' => 'accounting/neraca_saldo', 'icon' => 'fa fa-list-alt'),
			array('header' => 'Laporan Keuangan'),
			array('title' => 'Laba Rugi', 'link' => 'accounting/laba_rugi', 'icon' => 'fa fa-line-chart'),
			array('title' => 'Neraca', 'link' => 'accounting/neraca', 'icon' => 'fa fa-balance-scale'),
			array('title' => 'Arus Kas', 'link' => 'accounting/arus_kas', 'icon' => 'fa fa-money'),
		),
	),
);
