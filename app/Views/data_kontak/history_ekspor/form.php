<?= $this->extend('layouts/main') ?>

<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>
<?= $this->section('page_title') ?><?= esc($title) ?><?= $this->endSection() ?>
<?= $this->section('page_subtitle') ?>Form History Ekspor<?= $this->endSection() ?>

<?= $this->section('breadcrumb') ?>
<li><a href="<?= base_url('/') ?>"><i class="fa fa-dashboard"></i> Home</a></li>
<li><a href="<?= base_url('data-kontak/history-ekspor') ?>">History Ekspor</a></li>
<li class="active"><?= !empty($ekspor) ? 'Edit' : 'Tambah' ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php /* Flash message ditampilkan lewat SweetAlert2 (lihat section scripts) */ ?>

<?php $errors = session('errors') ?? []; ?>

<div class="box box-primary">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-ship"></i> <?= esc($title) ?></h3>
        <div class="box-tools pull-right">
            <a href="<?= base_url('data-kontak/history-ekspor') ?>" class="btn btn-default btn-sm">
                <i class="fa fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>
    <form method="post" action="<?= $action ?>" autocomplete="off" id="formEkspor">
        <?= csrf_field() ?>
        <div class="box-body">
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group <?= isset($errors['id_perusahaan']) ? 'has-error' : '' ?>">
                        <label>ID Perusahaan <span class="text-danger">*</span></label>
                        <input type="number" name="id_perusahaan" class="form-control"
                               value="<?= esc(old('id_perusahaan', $ekspor['id_perusahaan'] ?? '')) ?>" required>
                        <?php if (isset($errors['id_perusahaan'])): ?><small class="text-danger"><?= esc($errors['id_perusahaan']) ?></small><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group <?= isset($errors['id_produk_perusahaan']) ? 'has-error' : '' ?>">
                        <label>ID Produk Perusahaan <small class="text-muted">(opsional)</small></label>
                        <input type="number" name="id_produk_perusahaan" class="form-control"
                               value="<?= esc(old('id_produk_perusahaan', $ekspor['id_produk_perusahaan'] ?? '')) ?>">
                        <?php if (isset($errors['id_produk_perusahaan'])): ?><small class="text-danger"><?= esc($errors['id_produk_perusahaan']) ?></small><?php endif; ?>
                    </div>
                </div>

                <div class="col-md-12">
                    <div class="form-group <?= isset($errors['negara_tujuan']) ? 'has-error' : '' ?>">
                        <label>Negara Tujuan <span class="text-danger">*</span></label>
                        <input type="text" name="negara_tujuan" class="form-control"
                               placeholder="Contoh: Malaysia"
                               value="<?= esc(old('negara_tujuan', $ekspor['negara_tujuan'] ?? '')) ?>" required>
                        <?php if (isset($errors['negara_tujuan'])): ?><small class="text-danger"><?= esc($errors['negara_tujuan']) ?></small><?php endif; ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="form-group <?= isset($errors['jumlah']) ? 'has-error' : '' ?>">
                        <label>Jumlah</label>
                        <input type="number" step="0.01" name="jumlah" class="form-control"
                               value="<?= esc(old('jumlah', $ekspor['jumlah'] ?? 0)) ?>">
                        <?php if (isset($errors['jumlah'])): ?><small class="text-danger"><?= esc($errors['jumlah']) ?></small><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group <?= isset($errors['satuan']) ? 'has-error' : '' ?>">
                        <label>Satuan</label>
                        <input type="text" name="satuan" class="form-control" placeholder="kg / ton / pcs"
                               value="<?= esc(old('satuan', $ekspor['satuan'] ?? '')) ?>">
                        <?php if (isset($errors['satuan'])): ?><small class="text-danger"><?= esc($errors['satuan']) ?></small><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group <?= isset($errors['nilai_ekspor']) ? 'has-error' : '' ?>">
                        <label>Nilai Ekspor (Rp)</label>
                        <div class="input-group">
                            <span class="input-group-addon">Rp</span>
                            <input type="number" step="0.01" name="nilai_ekspor" class="form-control"
                                   value="<?= esc(old('nilai_ekspor', $ekspor['nilai_ekspor'] ?? 0)) ?>">
                        </div>
                        <?php if (isset($errors['nilai_ekspor'])): ?><small class="text-danger"><?= esc($errors['nilai_ekspor']) ?></small><?php endif; ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-group <?= isset($errors['tanggal_ekspor']) ? 'has-error' : '' ?>">
                        <label>Tanggal Ekspor <small class="text-muted">(opsional)</small></label>
                        <input type="date" name="tanggal_ekspor" class="form-control"
                               value="<?= esc(old('tanggal_ekspor', $ekspor['tanggal_ekspor'] ?? date('Y-m-d'))) ?>">
                        <?php if (isset($errors['tanggal_ekspor'])): ?><small class="text-danger"><?= esc($errors['tanggal_ekspor']) ?></small><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group">
                        <label>Status</label>
                        <?php $statusVal = old('status', $ekspor['status'] ?? 'selesai'); ?>
                        <select name="status" class="form-control">
                            <?php foreach (['selesai', 'diproses', 'dibatalkan'] as $opt): ?>
                                <option value="<?= $opt ?>" <?= $statusVal === $opt ? 'selected' : '' ?>><?= ucfirst($opt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="col-md-12">
                    <div class="form-group <?= isset($errors['catatan']) ? 'has-error' : '' ?>">
                        <label>Catatan</label>
                        <textarea name="catatan" class="form-control" rows="3"><?= esc(old('catatan', $ekspor['catatan'] ?? '')) ?></textarea>
                        <?php if (isset($errors['catatan'])): ?><small class="text-danger"><?= esc($errors['catatan']) ?></small><?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="box-footer">
            <a href="<?= base_url('data-kontak/history-ekspor') ?>" class="btn btn-default">Batal</a>
            <button type="submit" class="btn btn-primary pull-right"><i class="fa fa-save"></i> Simpan</button>
        </div>
    </form>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<?php
    $flashSwal = [
        'success' => session()->getFlashdata('success'),
        'error'   => session()->getFlashdata('error'),
        'errors'  => (array) session()->getFlashdata('errors'),
    ];
?>
<?= $this->include('layouts/swal_helper') ?>
<script>
(function () {
'use strict';

function mulai() {
    AppSwal.flash(<?= json_encode($flashSwal, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>);

    const form = document.getElementById('formEkspor');
    let sedang = false;

    form.addEventListener('submit', function (e) {
        if (sedang) { e.preventDefault(); return; }   // cegah klik ganda
        sedang = true;
        AppSwal.loading('Menyimpan data...', 'Mohon tunggu sebentar.');
    });

    // Tombol "Kembali" browser (bfcache) -> pulihkan form
    window.addEventListener('pageshow', function (ev) {
        if (!ev.persisted) return;
        AppSwal.tutup();
        sedang = false;
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mulai);
} else { mulai(); }

})();
</script>
<?= $this->endSection() ?>