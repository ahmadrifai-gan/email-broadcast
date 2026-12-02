<?= $this->extend('layouts/main') ?>

<?= $this->section('title') ?><?= esc($title) ?><?= $this->endSection() ?>
<?= $this->section('page_title') ?><?= esc($title) ?><?= $this->endSection() ?>
<?= $this->section('page_subtitle') ?>Form Produk Perusahaan<?= $this->endSection() ?>

<?= $this->section('breadcrumb') ?>
<li><a href="<?= base_url('/') ?>"><i class="fa fa-dashboard"></i> Home</a></li>
<li><a href="<?= base_url('data-kontak/produk-perusahaan') ?>">Produk Perusahaan</a></li>
<li class="active"><?= !empty($produk) ? 'Edit' : 'Tambah' ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php /* Flash message ditampilkan lewat SweetAlert2 (lihat section scripts) */ ?>

<?php $errors = session('errors') ?? []; ?>

<div class="box box-primary">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-cubes"></i> <?= esc($title) ?></h3>
        <div class="box-tools pull-right">
            <a href="<?= base_url('data-kontak/produk-perusahaan') ?>" class="btn btn-default btn-sm">
                <i class="fa fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>
    <form method="post" action="<?= $action ?>" autocomplete="off" id="formProduk">
        <?= csrf_field() ?>
        <div class="box-body">
            <div class="row">
                <div class="col-md-6">
                    <div class="form-group <?= isset($errors['id_perusahaan']) ? 'has-error' : '' ?>">
                        <label>ID Perusahaan <span class="text-danger">*</span></label>
                        <input type="number" name="id_perusahaan" class="form-control"
                               value="<?= esc(old('id_perusahaan', $produk['id_perusahaan'] ?? '')) ?>" required>
                        <?php if (isset($errors['id_perusahaan'])): ?><small class="text-danger"><?= esc($errors['id_perusahaan']) ?></small><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group <?= isset($errors['nama_produk']) ? 'has-error' : '' ?>">
                        <label>Nama Produk <span class="text-danger">*</span></label>
                        <input type="text" name="nama_produk" class="form-control"
                               value="<?= esc(old('nama_produk', $produk['nama_produk'] ?? '')) ?>" required>
                        <?php if (isset($errors['nama_produk'])): ?><small class="text-danger"><?= esc($errors['nama_produk']) ?></small><?php endif; ?>
                    </div>
                </div>

                <div class="col-md-12">
                    <div class="form-group <?= isset($errors['deskripsi']) ? 'has-error' : '' ?>">
                        <label>Deskripsi</label>
                        <textarea name="deskripsi" class="form-control" rows="3"><?= esc(old('deskripsi', $produk['deskripsi'] ?? '')) ?></textarea>
                        <?php if (isset($errors['deskripsi'])): ?><small class="text-danger"><?= esc($errors['deskripsi']) ?></small><?php endif; ?>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-group <?= isset($errors['kategori']) ? 'has-error' : '' ?>">
                        <label>Kategori</label>
                        <input type="text" name="kategori" class="form-control"
                               value="<?= esc(old('kategori', $produk['kategori'] ?? '')) ?>">
                        <?php if (isset($errors['kategori'])): ?><small class="text-danger"><?= esc($errors['kategori']) ?></small><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="form-group <?= isset($errors['satuan']) ? 'has-error' : '' ?>">
                        <label>Satuan</label>
                        <input type="text" name="satuan" class="form-control" placeholder="kg / ton / pcs"
                               value="<?= esc(old('satuan', $produk['satuan'] ?? '')) ?>">
                        <?php if (isset($errors['satuan'])): ?><small class="text-danger"><?= esc($errors['satuan']) ?></small><?php endif; ?>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="form-group <?= isset($errors['harga']) ? 'has-error' : '' ?>">
                        <label>Harga</label>
                        <div class="input-group">
                            <span class="input-group-addon">Rp</span>
                            <input type="number" step="0.01" name="harga" class="form-control"
                                   value="<?= esc(old('harga', $produk['harga'] ?? 0)) ?>">
                        </div>
                        <?php if (isset($errors['harga'])): ?><small class="text-danger"><?= esc($errors['harga']) ?></small><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group <?= isset($errors['stok']) ? 'has-error' : '' ?>">
                        <label>Stok</label>
                        <input type="number" name="stok" class="form-control"
                               value="<?= esc(old('stok', $produk['stok'] ?? 0)) ?>">
                        <?php if (isset($errors['stok'])): ?><small class="text-danger"><?= esc($errors['stok']) ?></small><?php endif; ?>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="form-group">
                        <label>Status</label>
                        <?php $statusVal = old('status', $produk['status'] ?? 'aktif'); ?>
                        <select name="status" class="form-control">
                            <option value="aktif"    <?= $statusVal === 'aktif'    ? 'selected' : '' ?>>Aktif</option>
                            <option value="nonaktif" <?= $statusVal === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>
        <div class="box-footer">
            <a href="<?= base_url('data-kontak/produk-perusahaan') ?>" class="btn btn-default">Batal</a>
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

    const form = document.getElementById('formProduk');
    let sedang = false;

    form.addEventListener('submit', function (e) {
        if (sedang) { e.preventDefault(); return; }   // cegah klik ganda
        sedang = true;
        AppSwal.loading('Menyimpan produk...', 'Mohon tunggu sebentar.');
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