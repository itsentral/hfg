<?php if ($this->session->flashdata('password_berhasil')) echo $this->template->load_view('password_berhasil'); ?>
<?php if (password_perlu_diingatkan($userData ?? null)) echo $this->template->load_view('pengingat_password'); ?>
<div class="card">
    <div class="card-body">
        <h4 class="mb-0"><i>"Welcome"</i></h4>
    </div>
</div>
