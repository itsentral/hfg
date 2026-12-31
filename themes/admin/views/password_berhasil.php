<?php
// Tampil sekali setelah ganti password. no-store supaya tidak muncul lagi saat tombol Back ditekan.
$this->output->set_header('Cache-Control: no-store');
?>
<style>
	#modal_berhasil .modal-dialog { max-width: 420px; }
	#modal_berhasil .modal-content { border: 0; border-radius: 14px; overflow: hidden; text-align: center; box-shadow: 0 24px 60px rgba(15, 35, 60, .35); }
	#modal_berhasil .mb-atas { background: linear-gradient(135deg, #43a047, #1b6e3c); padding: 30px 28px 26px; }
	#modal_berhasil .mb-atas svg { width: 84px; height: 84px; display: block; margin: 0 auto; }
	#modal_berhasil circle { fill: rgba(255, 255, 255, .18); }
	#modal_berhasil path { fill: none; stroke: #fff; stroke-width: 6; stroke-linecap: round; stroke-linejoin: round; stroke-dasharray: 60; animation: mb_centang .5s .25s ease-out backwards; }
	#modal_berhasil .mb-isi { padding: 24px 28px 28px; }
	#modal_berhasil .btn { width: 100%; padding: 11px; font-weight: 600; }
	@keyframes mb_centang { from { stroke-dashoffset: 60; } to { stroke-dashoffset: 0; } }
	@media (prefers-reduced-motion: reduce) { #modal_berhasil path { animation: none; } }
</style>
<div class="modal fade" id="modal_berhasil" tabindex="-1" aria-labelledby="mb_judul" aria-describedby="mb_teks" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content">
			<div class="mb-atas"><svg viewBox="0 0 84 84" aria-hidden="true"><circle cx="42" cy="42" r="42"/><path d="M26 43l11 11 21-23"/></svg></div>
			<div class="mb-isi">
				<h3 id="mb_judul" class="mb-2">Password berhasil diganti</h3>
				<p id="mb_teks" class="text-muted mb-4">Akun Anda sekarang lebih aman. Gunakan password baru ini saat login berikutnya.</p>
				<button type="button" class="btn btn-success" data-bs-dismiss="modal">Lanjutkan</button>
			</div>
		</div>
	</div>
</div>
<script>
	$(function() {
		var el = document.getElementById('modal_berhasil');
		document.body.appendChild(el);
		el.addEventListener('shown.bs.modal', function() {
			$(el).find('.btn').focus();
		});
		new bootstrap.Modal(el).show();
	});
</script>
