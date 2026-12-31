<?php defined('BASEPATH') or exit('No direct script access allowed');

if (!function_exists('password_syarat')) {
	/** Syarat password: kode => [keterangan, pola]. Dipakai server dan tampilan. */
	function password_syarat()
	{
		return [
			'panjang' => ['Minimal 8 karakter', '.{8,}'],
			'besar'   => ['Ada huruf besar (A-Z)', '[A-Z]'],
			'kecil'   => ['Ada huruf kecil (a-z)', '[a-z]'],
			'angka'   => ['Ada angka (0-9)', '[0-9]'],
			'simbol'  => ['Ada simbol, contoh ! @ # $ %', '[^A-Za-z0-9\\s]'],
		];
	}
}

if (!function_exists('password_kurang')) {
	/** Daftar syarat yang belum terpenuhi. */
	function password_kurang($password)
	{
		$kurang = [];
		foreach (password_syarat() as $syarat) {
			if (!preg_match('/' . $syarat[1] . '/', (string) $password)) {
				$kurang[] = $syarat[0];
			}
		}
		return $kurang;
	}
}

if (!function_exists('password_masalah')) {
	/** Pesan kesalahan untuk password baru, atau '' bila memenuhi syarat. $nama: username yang tidak boleh sama. */
	function password_masalah($password, array $nama)
	{
		if ($kurang = password_kurang($password)) {
			return 'Password baru belum memenuhi syarat: ' . html_escape(implode('; ', $kurang)) . '.';
		}
		if (strlen($password) > 72) { // batas bcrypt
			return 'Password baru maksimal 72 karakter.';
		}
		foreach ($nama as $n) {
			if (strcasecmp($password, (string) $n) === 0) {
				return 'Password tidak boleh sama dengan username.';
			}
		}
		return '';
	}
}

if (!function_exists('password_dikecualikan')) {
	/** Akun utama: tidak wajib ganti password dan tidak diingatkan. Dicek dari username awal, bukan username login. */
	function password_dikecualikan($user)
	{
		return is_object($user) && strtolower((string) $user->username) === 'admin';
	}
}

if (!function_exists('password_wajib_ganti')) {
	/** Password bawaan atau hasil reset admin. FALSE bila kolomnya belum dipasang di database. */
	function password_wajib_ganti($user)
	{
		return is_object($user) && property_exists($user, 'password_changed_at')
			&& empty($user->password_changed_at) && !password_dikecualikan($user);
	}
}

if (!function_exists('password_perlu_diingatkan')) {
	/** Sudah 3 bulan atau lebih sejak password terakhir diganti (hanya pengingat). */
	function password_perlu_diingatkan($user)
	{
		return is_object($user) && !empty($user->password_changed_at) && !password_dikecualikan($user)
			&& strtotime($user->password_changed_at . ' +3 months') <= time();
	}
}

if (!function_exists('username_login')) {
	function username_login($user)
	{
		return !empty($user->login_name) ? $user->login_name : $user->username;
	}
}

if (!function_exists('foto_user')) {
	function foto_user($user)
	{
		$foto = is_object($user) && !empty($user->photo) ? basename($user->photo) : '';
		if ($foto !== '' && is_file(FCPATH . 'uploads/profile/' . $foto)) {
			return base_url('uploads/profile/' . rawurlencode($foto));
		}
		return base_url('assets/images/male-def.png');
	}
}
