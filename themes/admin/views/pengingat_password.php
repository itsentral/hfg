<div class="alert alert-warning alert-dismissible fade show d-flex flex-wrap align-items-center gap-3" id="kartu_password" role="alert">
	<i class="ti ti-lock fs-2"></i>
	<div class="flex-grow-1" style="flex-basis: 260px;">
		<b>Saatnya ganti password</b><br>
		Password Anda terakhir diganti pada <?= date('d-m-Y', strtotime($userData->password_changed_at)) ?>, sudah 3 bulan atau lebih. Sebaiknya diganti agar akun tetap aman.
	</div>
	<a href="<?= site_url('profile/password') ?>" class="btn btn-warning btn-sm me-sm-5">Ganti Password</a>
	<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
</div>
