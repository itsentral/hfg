<style>
	#modal_password .modal-dialog { max-width: 500px; }
	#modal_password .modal-content { border: 0; border-radius: 14px; overflow: hidden; box-shadow: 0 24px 60px rgba(15, 35, 60, .35); }
	#modal_password .mp-atas { background: linear-gradient(135deg, #1e88e5, #1a4f8b); color: #fff; padding: 26px 28px 22px; text-align: center; }
	#modal_password .mp-atas h3 { color: #fff; margin: 0 0 4px; }
	#modal_password .mp-ikon { width: 60px; height: 60px; margin: 0 auto 12px; border-radius: 50%; background: rgba(255, 255, 255, .18); font-size: 30px; display: flex; align-items: center; justify-content: center; }
	#modal_password .mp-isi { padding: 22px 28px 26px; }
	#modal_password .mp-alasan li { display: flex; gap: 12px; margin-bottom: 14px; }
	#modal_password .mp-alasan i { flex: 0 0 36px; height: 36px; border-radius: 9px; background: #e3f2fd; color: #1a4f8b; font-size: 18px; display: flex; align-items: center; justify-content: center; }
	#modal_password .mp-alasan b { display: block; }
	#modal_password .btn-primary { width: 100%; padding: 11px; font-weight: 600; }
	@media (max-width: 480px) {
		#modal_password .mp-atas, #modal_password .mp-isi { padding-left: 18px; padding-right: 18px; }
	}
</style>
<div class="modal fade" id="modal_password" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="mp_judul" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content">
			<div class="mp-atas">
				<div class="mp-ikon"><i class="ti ti-shield-lock"></i></div>
				<h3 id="mp_judul">Lindungi akun Anda</h3>
				<p class="mb-0">Halo, <?= html_escape(ucwords((string) $userData->nm_lengkap)) ?></p>
			</div>
			<div class="mp-isi">
				<div id="mp_notice"<?= $pesan !== '' ? ' style="display:none"' : '' ?>>
					<p>Untuk menjaga keamanan sistem dan data perusahaan, password bawaan akun Anda perlu diganti sebelum melanjutkan.</p>
					<ul class="mp-alasan list-unstyled my-3">
						<li><i class="ti ti-key"></i><div><b>Password bawaan mudah ditebak</b>Password awal bisa diketahui orang lain, jadi tidak aman dipakai terus.</div></li>
						<li><i class="ti ti-user-check"></i><div><b>Aktivitas tercatat atas nama Anda</b>Transaksi dan persetujuan dari akun ini dianggap dilakukan oleh Anda.</div></li>
						<li><i class="ti ti-database"></i><div><b>Data perusahaan ikut terlindungi</b>Password yang kuat membantu mencegah akses oleh orang yang tidak berhak.</div></li>
					</ul>
					<button type="button" class="btn btn-primary" id="mp_lanjut">Buat Password Baru</button>
				</div>
				<div id="mp_form"<?= $pesan === '' ? ' style="display:none"' : '' ?>>
					<?php if ($pesan !== '') : ?>
						<div class="alert alert-danger" id="mp_pesan" role="alert"><?= $pesan ?></div>
					<?php endif; ?>
					<?php $this->load->view('profile/form_password'); ?>
					<div class="text-center mt-2"><button type="button" class="btn btn-link p-0" id="mp_kembali">Kembali</button></div>
				</div>
				<div class="text-center mt-3"><a href="<?= site_url('users/logout') ?>" class="text-muted">Keluar dari akun</a></div>
			</div>
		</div>
	</div>
</div>
<script>
	$(function() {
		var el = document.getElementById('modal_password');
		document.body.appendChild(el);
		el.addEventListener('shown.bs.modal', function() {
			$('#mp_lanjut:visible, #password_lama:visible').first().focus();
		});
		new bootstrap.Modal(el).show();
		$('#mp_lanjut').on('click', function() {
			$('#mp_notice').hide();
			$('#mp_form').show();
			$('#password_lama').focus();
		});
		$('#mp_kembali').on('click', function() {
			$('#mp_form').hide();
			$('#mp_notice').show();
			$('#mp_lanjut').focus();
		});
	});
</script>
