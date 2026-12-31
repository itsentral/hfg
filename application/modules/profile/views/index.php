<?php if ($this->session->flashdata('password_berhasil')) echo $this->template->load_view('password_berhasil'); ?>
<?php
$login   = username_login($data);
$tab_isi = ['data' => 'Data Diri', 'username' => 'Username', 'password' => 'Password'];
if (!property_exists($data, 'login_name')) {
	unset($tab_isi['username']); // kolomnya belum dipasang di database
}
$diganti = !empty($data->password_changed_at) ? date('d-m-Y H:i', strtotime($data->password_changed_at)) : '-';
$pesan   = $pesan ?? '';
$isi     = function ($kolom) use ($data) {
	$post = $this->input->post($kolom);
	return html_escape(is_string($post) ? $post : (string) $data->$kolom);
};
?>
<div class="row">
	<div class="col-lg-4">
		<div class="card">
			<div class="card-body text-center">
				<img id="foto_tampil" src="<?= foto_user($data) ?>" alt="Foto profile" class="rounded-circle mb-3" style="width:120px;height:120px;object-fit:cover">
				<h4 class="mb-1"><?= html_escape($data->nm_lengkap) ?></h4>
				<p class="text-muted"><?= html_escape($data->groups) ?></p>
				<ul class="list-group list-group-flush text-start">
					<li class="list-group-item px-0"><small class="text-muted d-block">Username</small><span class="text-break" id="info_username"><?= html_escape($login) ?></span></li>
					<li class="list-group-item px-0"><small class="text-muted d-block">Email</small><span class="text-break"><?= html_escape($data->email) ?></span></li>
					<li class="list-group-item px-0"><small class="text-muted d-block">Password terakhir diganti</small><?= $diganti ?></li>
				</ul>
				<p class="text-muted small text-start mt-3 mb-0">Nama lengkap, grup, status, cabang, dan departemen hanya bisa diubah oleh admin.</p>
			</div>
		</div>
	</div>
	<div class="col-lg-8">
		<div class="card">
			<div class="card-body">
				<ul class="nav nav-tabs mb-4" role="tablist">
					<?php foreach ($tab_isi as $kode => $judul) : ?>
						<li class="nav-item" role="presentation"><button type="button" class="nav-link <?= $tab === $kode ? 'active' : '' ?>" data-bs-toggle="tab" data-bs-target="#tab_<?= $kode ?>" role="tab"><?= $judul ?></button></li>
					<?php endforeach; ?>
				</ul>
				<?php if ($pesan !== '') : ?>
					<div class="alert alert-danger" id="profile_pesan" role="alert"><?= $pesan ?></div>
				<?php endif; ?>
				<div class="tab-content">
					<div class="tab-pane <?= $tab === 'data' ? 'show active' : '' ?>" id="tab_data" role="tabpanel">
						<?= form_open_multipart('profile/simpan_data', ['id' => 'frm_data']) ?>
							<div class="row g-3">
								<div class="col-md-6">
									<label for="email" class="form-label fw-semibold">Email</label>
									<input type="email" class="form-control" id="email" name="email" maxlength="100" value="<?= $isi('email') ?>" required>
								</div>
								<div class="col-md-6">
									<label for="hp" class="form-label fw-semibold">No. HP</label>
									<input type="tel" class="form-control" id="hp" name="hp" maxlength="20" value="<?= $isi('hp') ?>" required>
								</div>
								<div class="col-12">
									<label for="alamat" class="form-label fw-semibold">Alamat</label>
									<textarea class="form-control" id="alamat" name="alamat" maxlength="255" rows="3" required><?= $isi('alamat') ?></textarea>
								</div>
								<div class="col-md-6">
									<label for="kota" class="form-label fw-semibold">Kota</label>
									<input type="text" class="form-control" id="kota" name="kota" maxlength="20" value="<?= $isi('kota') ?>" required>
								</div>
								<div class="col-md-6">
									<label for="foto" class="form-label fw-semibold">Foto</label>
									<input type="file" class="form-control" id="foto" name="foto" accept="image/jpeg,image/png">
									<div class="form-text" id="foto_info">JPG atau PNG, maksimal 2 MB. Kosongkan bila tidak diganti.</div>
								</div>
							</div>
							<button type="submit" class="btn btn-primary mt-4"><i class="ti ti-device-floppy"></i> Simpan</button>
						<?= form_close() ?>
					</div>
					<?php if (isset($tab_isi['username'])) : ?>
						<div class="tab-pane <?= $tab === 'username' ? 'show active' : '' ?>" id="tab_username" role="tabpanel">
							<?= form_open('profile/simpan_username', ['id' => 'frm_username', 'autocomplete' => 'off']) ?>
								<p class="text-muted">Username ini dipakai untuk login. Dokumen dan riwayat transaksi tetap memakai username awal (<b><?= html_escape($data->username) ?></b>).</p>
								<div class="mb-3">
									<label for="login_name" class="form-label fw-semibold">Username Baru</label>
									<input type="text" class="form-control" id="login_name" name="login_name" maxlength="45" value="<?= html_escape(is_string($this->input->post('login_name')) ? $this->input->post('login_name') : $login) ?>" required>
									<div class="form-text">3 sampai 45 karakter: huruf, angka, titik, garis bawah, atau strip. Tanpa spasi.</div>
								</div>
								<div class="mb-3">
									<label for="password_konfirmasi" class="form-label fw-semibold">Password Anda</label>
									<input type="password" class="form-control" id="password_konfirmasi" name="password_konfirmasi" autocomplete="current-password" required>
								</div>
								<button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy"></i> Ganti Username</button>
							<?= form_close() ?>
						</div>
					<?php endif; ?>
					<div class="tab-pane <?= $tab === 'password' ? 'show active' : '' ?>" id="tab_password" role="tabpanel">
						<?php $this->load->view('profile/form_password'); ?>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>
<script>
	$(function() {
		var info = $('#foto_info').text();
		$('#foto').on('change', function() {
			var f = this.files[0];
			var salah = f && (['image/jpeg', 'image/png'].indexOf(f.type) < 0 || f.size > 2 * 1024 * 1024);
			$('#foto_info').text(salah ? 'Foto ditolak: harus JPG atau PNG, maksimal 2 MB.' : info).toggleClass('text-danger', !!salah);
			if (salah) {
				this.value = '';
			} else if (f) {
				$('#foto_tampil').attr('src', URL.createObjectURL(f));
			}
		});
		// Pesan lama tidak berlaku untuk tab lain.
		$('[data-bs-toggle="tab"]').on('click', function() { $('#profile_pesan').hide(); });
	});
</script>
