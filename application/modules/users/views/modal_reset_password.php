<div class="modal fade" id="modal_reset" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="mr_judul" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
		<div class="modal-content border-0 rounded-4 shadow-lg">
			<div class="modal-body text-center p-4">
				<div class="mx-auto mb-3 rounded-circle d-flex align-items-center justify-content-center" style="width:56px;height:56px;font-size:26px;background:#e3f2fd;color:#1a4f8b"><i class="ti ti-key"></i></div>
				<h4 id="mr_judul"></h4>
				<p class="text-break"><b id="mr_nama"></b> (<span id="mr_username"></span>)</p>
				<div id="mr_tanya">
					<p>Password sekarang tidak akan berlaku lagi. Sistem membuat password sementara, dan user wajib menggantinya saat login.</p>
					<div class="alert alert-danger" id="mr_gagal" role="alert" style="display:none"></div>
					<div class="d-flex justify-content-center gap-2 mt-4">
						<button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
						<button type="button" class="btn btn-primary" id="mr_ya">Reset Password</button>
					</div>
				</div>
				<div id="mr_hasil" style="display:none">
					<div class="input-group my-3">
						<input type="text" class="form-control text-center fw-bold font-monospace fs-5" id="mr_password" readonly aria-label="Password sementara">
						<button type="button" class="btn btn-primary" id="mr_salin"><i class="ti ti-copy"></i> <span>Salin</span></button>
					</div>
					<p class="text-muted">Password ini hanya tampil sekali. Salin dan berikan langsung ke user yang bersangkutan.</p>
					<button type="button" class="btn btn-light" data-bs-dismiss="modal">Selesai</button>
				</div>
			</div>
		</div>
	</div>
</div>
<script>
	$(function() {
		var el = document.getElementById('modal_reset'), id;
		document.body.appendChild(el);
		// Tidak bisa tertutup karena salah klik, supaya password sementara tidak hilang.
		var modal = new bootstrap.Modal(el);
		$(document).on('click', '.reset-password', function() {
			id = $(this).data('id');
			$('#mr_judul').text('Reset password user ini?');
			$('#mr_nama').text($(this).data('nama'));
			$('#mr_username').text($(this).data('username'));
			$('#mr_gagal, #mr_hasil').hide();
			$('#mr_tanya').show();
			$('#mr_ya').prop('disabled', false).text('Reset Password');
			modal.show();
		});
		$('#mr_ya').on('click', function() {
			var $b = $(this).prop('disabled', true).text('Memproses...');
			$('#mr_gagal').hide();
			function gagal(pesan) {
				$('#mr_gagal').text(pesan).show();
				$b.prop('disabled', false).text('Reset Password');
			}
			$.ajax({ url: '<?= site_url('users/setting/reset_password') ?>', type: 'POST', dataType: 'json', data: { id_user: id } })
				.done(function(r) {
					if (!r.sukses) return gagal(r.pesan);
					$('#mr_judul').text('Password berhasil di-reset');
					$('#mr_password').val(r.password);
					$('#mr_salin span').text('Salin');
					$('#mr_tanya').hide();
					$('#mr_hasil').show();
				})
				.fail(function() { gagal('Reset gagal. Muat ulang halaman lalu coba lagi.'); });
		});
		$('#mr_salin').on('click', function() {
			var i = document.getElementById('mr_password');
			i.focus();
			i.select();
			// execCommand tetap berjalan di server HTTP, navigator.clipboard hanya di HTTPS.
			$('#mr_salin span').text(document.execCommand('copy') ? 'Tersalin' : 'Tekan Ctrl+C');
		});
		el.addEventListener('hidden.bs.modal', function() { $('#mr_password').val(''); });
	});
</script>
