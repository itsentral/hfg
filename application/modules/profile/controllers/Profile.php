<?php defined('BASEPATH') or exit('No direct script access allowed');

/** Profile milik user yang sedang login: data diri, foto, username login, dan password. */
class Profile extends Admin_Controller
{
	const FOLDER_FOTO = 'uploads/profile/';

	public function __construct()
	{
		parent::__construct();
		$this->load->model('users/users_model');
		$this->template->page_icon('ti ti-user');
		$this->template->title('Profile');
	}

	public function index()
	{
		$this->_tampil('data');
	}

	public function simpan_data()
	{
		$this->_wajib_post();

		$this->form_validation->set_rules('email', 'Email', 'trim|required|max_length[100]|valid_email');
		$this->form_validation->set_rules('hp', 'No. HP', 'trim|required|regex_match[/^\+?[0-9][0-9 \-]{7,18}$/]', ['regex_match' => 'No. HP harus 8 sampai 20 angka, boleh diawali +.']);
		$this->form_validation->set_rules('alamat', 'Alamat', 'trim|required|max_length[255]');
		$this->form_validation->set_rules('kota', 'Kota', 'trim|required|max_length[20]');
		$this->form_validation->set_message(['required' => '{field} wajib diisi.', 'valid_email' => 'Format {field} tidak benar.', 'max_length' => '{field} maksimal {param} karakter.']);

		if (!$this->form_validation->run($this)) {
			return $this->_gagal(validation_errors(), 'data');
		}

		// Hanya kolom ini yang diterima; kolom lain di request diabaikan.
		$data = [];
		foreach (['email', 'hp', 'alamat', 'kota'] as $kolom) {
			$data[$kolom] = $this->input->post($kolom);
		}
		if ($this->users_model->email_terpakai($data['email'], $this->auth->user_id())) {
			return $this->_gagal('Email sudah dipakai user lain.', 'data');
		}

		$foto_lama = (string) $this->user_data->photo;
		if (!empty($_FILES['foto']['name'])) {
			list($foto, $error) = $this->_simpan_foto($_FILES['foto']);
			if ($error) {
				return $this->_gagal($error, 'data');
			}
			$data['photo'] = $foto;
		}

		if (!$this->users_model->update($this->auth->user_id(), $data)) {
			if (isset($data['photo'])) {
				@unlink(FCPATH . self::FOLDER_FOTO . $data['photo']);
			}
			return $this->_gagal('Data gagal disimpan. Silakan coba lagi.', 'data');
		}
		// Hanya hapus foto lama yang dibuat halaman ini.
		if (isset($data['photo']) && preg_match('/^user_' . (int) $this->auth->user_id() . '_[0-9a-f]+\.jpg$/', $foto_lama)) {
			@unlink(FCPATH . self::FOLDER_FOTO . $foto_lama);
		}
		$this->_catat('Ubah data profile', $data);
		$this->_segarkan_session($data);
		$this->_selesai('Data profile berhasil disimpan.');
	}

	public function simpan_username()
	{
		$this->_wajib_post();
		$nama = trim((string) $this->input->post('login_name'));

		if (!property_exists($this->user_data, 'login_name')) {
			return $this->_gagal('Username belum bisa diganti. Hubungi admin.', 'username');
		}
		if (!preg_match('/^[A-Za-z0-9._-]{3,45}$/', $nama)) {
			return $this->_gagal('Username harus 3 sampai 45 karakter: huruf, angka, titik, garis bawah, atau strip, tanpa spasi.', 'username');
		}
		if (!password_verify((string) $this->input->post('password_konfirmasi'), (string) $this->user_data->password)) {
			return $this->_gagal('Password yang Anda masukkan salah.', 'username');
		}
		if ($nama === $this->user_data->login_name) {
			return $this->_gagal('Username baru sama dengan username sekarang.', 'username');
		}
		if ($this->users_model->username_terpakai($nama, $this->auth->user_id())) {
			return $this->_gagal('Username sudah dipakai user lain.', 'username');
		}
		if (!$this->users_model->update($this->auth->user_id(), ['login_name' => $nama])) {
			return $this->_gagal('Username gagal disimpan. Silakan coba lagi.', 'username');
		}
		$this->_catat('Ganti username login', ['login_name' => $nama]);
		$this->_segarkan_session(['login_name' => $nama]);
		$this->_selesai('Username berhasil diganti. Gunakan "' . $nama . '" saat login berikutnya.');
	}

	/** Halaman ganti password. Satu-satunya halaman yang terbuka selama password masih bawaan. */
	public function password()
	{
		$wajib = password_wajib_ganti($this->user_data);
		$pesan = '';
		if ($this->input->method() === 'post') {
			$pesan = $this->_ganti_password();
			if ($pesan === '') {
				$this->session->set_flashdata('password_berhasil', 1);
				redirect($wajib ? 'dashboard' : 'profile');
			}
		}
		if (!$wajib) {
			return $pesan === '' ? $this->_tampil('password') : $this->_gagal($pesan, 'password');
		}
		// Pesan tampil di dalam modal karena halaman di belakangnya tertutup.
		$this->template->title('Ganti Password');
		$this->template->set('pesan', $pesan);
		$this->template->render('modal_password');
		$this->_jangan_cache();
	}

	/** Mengembalikan pesan kesalahan, atau '' bila berhasil. */
	private function _ganti_password()
	{
		$baru = (string) $this->input->post('password_baru');
		$user = $this->user_data;

		if (!password_verify((string) $this->input->post('password_lama'), (string) $user->password)) {
			return 'Password sekarang salah.';
		}
		if ($masalah = password_masalah($baru, [username_login($user), $user->username])) {
			return $masalah;
		}
		if ($baru !== (string) $this->input->post('password_ulang')) {
			return 'Ulangi password tidak sama dengan password baru.';
		}
		if ($this->users_model->password_pernah_dipakai($user, $baru)) {
			return 'Password baru tidak boleh sama dengan 3 password terakhir.';
		}
		if (!$this->users_model->ganti_password($user->id_user, $baru)) {
			return 'Password gagal disimpan. Silakan coba lagi.';
		}
		$baris = (array) $this->users_model->find($user->id_user);
		$this->_segarkan_session(array_intersect_key($baris, ['password' => 1, 'password_changed_at' => 1]));
		write_log('Profile', 'Ganti Password', 'User "' . $user->username . '" mengganti password sendiri', null, '', 1);
		return '';
	}

	/** Foto digambar ulang jadi JPG 400x400, sehingga isi file selain gambar tidak ikut tersimpan. */
	private function _simpan_foto($file)
	{
		if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > 2 * 1024 * 1024) {
			return [null, 'Ukuran foto maksimal 2 MB.'];
		}
		if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
			return [null, 'Foto gagal diunggah. Silakan coba lagi.'];
		}
		$info = @getimagesize($file['tmp_name']);
		if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
			return [null, 'Foto harus berupa gambar JPG atau PNG.'];
		}
		if ($info[0] * $info[1] > 20000000) { // sekitar 80 MB memori saat dibuka
			return [null, 'Dimensi foto terlalu besar, maksimal 20 megapiksel.'];
		}
		$asal = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($file['tmp_name']) : @imagecreatefrompng($file['tmp_name']);
		if (!$asal) {
			return [null, 'Foto rusak atau tidak bisa dibaca.'];
		}
		$sisi  = min(imagesx($asal), imagesy($asal));
		$hasil = imagecreatetruecolor(400, 400);
		imagefill($hasil, 0, 0, imagecolorallocate($hasil, 255, 255, 255));
		imagecopyresampled($hasil, $asal, 0, 0, (int) ((imagesx($asal) - $sisi) / 2), (int) ((imagesy($asal) - $sisi) / 2), 400, 400, $sisi, $sisi);

		if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
			$exif  = @exif_read_data($file['tmp_name']);
			$putar = [3 => 180, 6 => -90, 8 => 90];
			if (isset($exif['Orientation'], $putar[$exif['Orientation']])) {
				$hasil = imagerotate($hasil, $putar[$exif['Orientation']], 0);
			}
		}

		$nama = 'user_' . (int) $this->auth->user_id() . '_' . bin2hex(random_bytes(8)) . '.jpg';
		if (!$this->_siapkan_folder() || !@imagejpeg($hasil, FCPATH . self::FOLDER_FOTO . $nama, 88)) {
			log_message('error', 'Profile: folder ' . self::FOLDER_FOTO . ' tidak bisa ditulis.');
			return [null, 'Foto gagal disimpan di server. Hubungi admin.'];
		}
		return [$nama, null];
	}

	/** Folder uploads tidak ikut Git, jadi folder dan pengamannya dibuat di sini. */
	private function _siapkan_folder()
	{
		$folder = FCPATH . self::FOLDER_FOTO;
		if (!is_dir($folder) && !@mkdir($folder, 0775, true)) {
			return false;
		}
		if (!is_file($folder . '.htaccess')) {
			@file_put_contents($folder . '.htaccess', "Options -Indexes\n<FilesMatch \"\\.(php[0-9]?|phtml|phar)$\">\n\tRequire all denied\n</FilesMatch>\n");
		}
		return is_writable($folder);
	}

	private function _tampil($tab)
	{
		$this->template->set('data', $this->user_data);
		$this->template->set('tab', $tab);
		$this->template->render('index');
		$this->_jangan_cache();
	}

	/** Dipanggil setelah render: header cache dari Template tidak memuat no-store, sehingga data lama bisa tampil lagi. */
	private function _jangan_cache()
	{
		$this->output->set_header('Cache-Control: no-store');
	}

	private function _gagal($pesan, $tab)
	{
		$this->template->set('pesan', $pesan);
		$this->_tampil($tab);
	}

	private function _selesai($pesan)
	{
		$this->template->set_message(html_escape($pesan), 'success');
		redirect('profile');
	}

	private function _wajib_post()
	{
		if ($this->input->method() !== 'post') {
			redirect('profile');
		}
	}

	private function _catat($pesan, array $baru)
	{
		$lama = array_intersect_key((array) $this->user_data, $baru);
		write_log('Profile', 'Edit', $pesan . ' success: ' . $this->user_data->username, ['old' => $lama, 'new' => array_merge($lama, $baru)], '', 1);
	}

	private function _segarkan_session(array $data)
	{
		$this->session->set_userdata('app_session', array_merge((array) $this->session->userdata('app_session'), $data));
	}
}
