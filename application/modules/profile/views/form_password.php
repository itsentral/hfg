<?= form_open('profile/password', ['id' => 'frm_password']) ?>
	<div class="mb-3">
		<label for="password_lama" class="form-label fw-semibold">Password Sekarang</label>
		<input type="password" class="form-control" id="password_lama" name="password_lama" autocomplete="current-password" required>
	</div>
	<div class="mb-3">
		<label for="password_baru" class="form-label fw-semibold">Password Baru</label>
		<input type="password" class="form-control" id="password_baru" name="password_baru" maxlength="72" autocomplete="new-password" aria-describedby="syarat_password" required>
		<ul class="list-unstyled row g-1 small mt-2 mb-0" id="syarat_password">
			<?php foreach (password_syarat() as $s) : ?>
				<li class="col-sm-6 text-muted" data-pola="<?= html_escape($s[1]) ?>"><i class="ti ti-circle"></i> <?= html_escape($s[0]) ?></li>
			<?php endforeach; ?>
		</ul>
	</div>
	<div class="mb-3">
		<label for="password_ulang" class="form-label fw-semibold">Ulangi Password Baru</label>
		<input type="password" class="form-control" id="password_ulang" name="password_ulang" maxlength="72" autocomplete="new-password" required>
		<div class="text-danger small mt-1" id="ulang_beda" style="display:none">Belum sama dengan password baru.</div>
	</div>
	<div class="form-check mb-3">
		<input type="checkbox" class="form-check-input" id="lihat_password">
		<label class="form-check-label" for="lihat_password">Tampilkan password</label>
	</div>
	<div class="alert alert-warning py-2" id="password_belum" role="alert" style="display:none">Lengkapi syarat password dan pastikan ulangannya sama.</div>
	<button type="submit" class="btn btn-primary"><i class="ti ti-lock"></i> Ganti Password</button>
<?= form_close() ?>
<script>
	$(function() {
		function cek() {
			var v = $('#password_baru').val(), u = $('#password_ulang').val(), semua = true;
			$('#syarat_password li').each(function() {
				var ok = new RegExp($(this).data('pola')).test(v);
				semua = semua && ok;
				$(this).toggleClass('text-success', ok).toggleClass('text-muted', !ok)
					.find('i').attr('class', 'ti ' + (ok ? 'ti-circle-check' : 'ti-circle'));
			});
			$('#ulang_beda').toggle(u !== '' && u !== v);
			if (semua && u === v) $('#password_belum').hide();
			return semua && u === v;
		}
		$('#password_baru, #password_ulang').on('input', cek);
		$('#lihat_password').on('change', function() {
			$('#frm_password input[name^=password]').attr('type', this.checked ? 'text' : 'password');
		});
		$('#frm_password').on('submit', function(e) {
			if (!cek()) {
				e.preventDefault();
				$('#password_belum').show();
			}
		});
	});
</script>
