<?= $this->extend('layouts/main') ?>

<?= $this->section('page_title') ?>Kontak<?= $this->endSection() ?>

<?= $this->section('breadcrumb') ?>
<li><a href="<?= site_url('/') ?>"><i class="fa fa-dashboard"></i> Home</a></li>
<li class="active">Kontak</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
$errors = session()->getFlashdata('errors') ?? [];
$modalAksi = session()->getFlashdata('modal_aksi'); // terisi jika validasi gagal

$kelas = static fn(string $f) => isset($errors[$f]) ? 'has-error' : '';
$pesan = static fn(string $f) => isset($errors[$f])
    ? '<span class="help-block pesan-error">' . esc($errors[$f]) . '</span>'
    : '';

$detailImport = session()->getFlashdata('detail_import') ?? [];
$halaman = $pager->getCurrentPage();
$totalData = method_exists($pager, 'getTotal') ? $pager->getTotal() : count($kontak);
$totalHalaman = method_exists($pager, 'getPageCount') ? $pager->getPageCount() : 1;
$adaFilter = ($cari !== '') || ($kategoriDipilih !== '') || ($statusDipilih !== '');
?>

<style>
    /* ===== Halaman Kontak ===== */
    .kp-head { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 18px; }
    .kp-sub { color: #6c757d; font-size: 13px; margin: 0; }
    .kp-head-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .kp-head-actions .btn { white-space: nowrap; }

    .kp-btn { border-radius: 6px; font-weight: 500; padding: 7px 14px; }
    .kp-btn-primary { color: #fff; background: #0d6efd; border: 1px solid #0d6efd; }
    .kp-btn-primary:hover, .kp-btn-primary:focus { color: #fff; background: #0b5ed7; border-color: #0a58ca; }
    .kp-btn-secondary { color: #fff; background: #6c757d; border: 1px solid #6c757d; }
    .kp-btn-secondary:hover, .kp-btn-secondary:focus { color: #fff; background: #5c636a; }
    .kp-btn-danger { color: #fff; background: #dc3545; border: 1px solid #dc3545; }
    .kp-btn-danger:hover, .kp-btn-danger:focus { color: #fff; background: #bb2d3b; }
    .kp-btn-outline-primary { color: #0d6efd; background: #fff; border: 1px solid #0d6efd; }
    .kp-btn-outline-primary:hover, .kp-btn-outline-primary:focus { color: #fff; background: #0d6efd; }
    .kp-btn-outline-success { color: #198754; background: #fff; border: 1px solid #198754; }
    .kp-btn-outline-success:hover, .kp-btn-outline-success:focus { color: #fff; background: #198754; }
    .kp-btn-outline-danger { color: #dc3545; background: #fff; border: 1px solid #dc3545; }
    .kp-btn-outline-danger:hover, .kp-btn-outline-danger:focus { color: #fff; background: #dc3545; }

    .kp-alert { border-radius: 8px; box-shadow: 0 1px 3px rgba(0, 0, 0, .08); }

    .kp-card { background: #fff; border: 1px solid #e7e9ed; border-radius: 10px; box-shadow: 0 1px 3px rgba(16, 24, 40, .07); margin-bottom: 20px; overflow: hidden; }
    .kp-card-head { padding: 14px 18px; border-bottom: 1px solid #e7e9ed; display: flex; align-items: center; justify-content: space-between; gap: 10px; min-height: 56px; }
    .kp-card-body { padding: 18px; }
    .kp-card-foot { padding: 12px 18px; border-top: 1px solid #e7e9ed; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
    .kp-total { font-weight: 600; color: #212529; }
    .kp-muted { color: #6c757d; }

    .kp-filter .input-group-addon { background: #f8f9fa; color: #6c757d; border-radius: 6px 0 0 6px; }
    .kp-filter .form-control { height: 38px; border-radius: 0 6px 6px 0; box-shadow: none; }
    .kp-filter select.form-control { border-radius: 6px; }
    .kp-filter .form-control:focus { border-color: #86b7fe; }
    .kp-filter-row > div { margin-bottom: 8px; }

    /* Tabel */
    .kp-table { width: 100%; margin: 0; border-collapse: collapse; }
    .kp-table th { background: #f8f9fa; color: #495057; font-weight: 600; font-size: 13px; padding: 12px 14px; border-bottom: 1px solid #dee2e6; white-space: nowrap; }
    .kp-table td { padding: 12px 14px; border-top: 1px solid #eef0f2; vertical-align: middle; font-size: 13.5px; color: #374151; }
    .kp-table tbody tr:first-child td { border-top: 0; }
    .kp-table tbody tr:hover { background: #f6f9ff; }
    .kp-no { color: #6c757d; font-size: 12.5px; }
    .kp-name { font-weight: 600; color: #1f2937; }
    .kp-small { font-size: 12px; color: #6b7280; }
    .kp-line { max-width: 230px; display: flex; align-items: center; gap: 4px; white-space: nowrap; }
    .kp-line .kp-text { overflow: hidden; text-overflow: ellipsis; min-width: 0; }
    .kp-line .fa { width: 14px; flex: 0 0 14px; color: #9aa1ab; }
    .kp-produk { max-height: 80px; overflow-y: auto; white-space: pre-line; font-size: 12.5px; background: #f8f9fa; border: 1px solid #e7e9ed; border-radius: 6px; padding: 8px; color: #6c757d; }

    /* Tombol "+N lainnya" */
    .kp-more { flex: 0 0 auto; display: inline-block; padding: 1px 7px; font-size: 11.5px; font-weight: 600; line-height: 1.5; color: #0d6efd; background: #eef4ff; border: 1px solid #cfe0ff; border-radius: 10px; cursor: pointer; }
    a.kp-more:hover { text-decoration: none; }
    .kp-more:hover, .kp-more:focus { color: #fff; background: #0d6efd; border-color: #0d6efd; outline: 0; }

    .kp-badge { display: inline-block; padding: 3px 9px; border-radius: 6px; font-size: 12px; font-weight: 500; border: 1px solid #dee2e6; background: #f8f9fa; color: #6c757d; line-height: 1.4; }
    .kp-badge-primary { color: #0d6efd; background: #eef4ff; border-color: #cfe0ff; }
    .kp-badge-danger { color: #dc3545; background: #fdecee; border-color: #f6c7cc; }
    .kp-badge-success { color: #198754; background: #e9f7ef; border-color: #bfe5cf; }
    .kp-badge-warning { color: #8a6100; background: #fff6dd; border-color: #f5e0a0; }
    .kp-badge-info { color: #055160; background: #e0f6fb; border-color: #a8e3f0; }
    a.kp-badge:hover { text-decoration: none; opacity: .85; }

    .kp-links { display: flex; flex-direction: column; gap: 4px; align-items: flex-start; }
    .kp-links-row { display: flex; align-items: center; gap: 5px; }

    .kp-actions { display: inline-flex; gap: 4px; align-items: center; }
    .kp-actions form { margin: 0; display: inline-block; }
    .kp-icon-btn { width: 32px; height: 32px; padding: 0; display: inline-flex; align-items: center; justify-content: center; background: #fff; border: 1px solid #dee2e6; border-radius: 6px; cursor: pointer; color: #6c757d; }
    .kp-icon-btn:hover { background: #f1f3f5; text-decoration: none; }
    .kp-icon-btn.is-blue { color: #0d6efd; }
    .kp-icon-btn.is-green { color: #198754; }
    .kp-icon-btn.is-red { color: #dc3545; }

    .kp-empty { padding: 44px 10px; text-align: center; color: #6c757d; }
    .kp-empty .fa { display: block; font-size: 30px; margin-bottom: 8px; }

    .kp-card-foot .pagination { margin: 0; }
    .kp-card-foot .pagination > li > a, .kp-card-foot .pagination > li > span { font-size: 13px; padding: 4px 10px; color: #0d6efd; }
    .kp-card-foot .pagination > .active > a, .kp-card-foot .pagination > .active > span { background: #0d6efd; border-color: #0d6efd; color: #fff; }

    /* Modal umum */
    .kp-modal .modal-content { border: 0; border-radius: 10px; overflow: hidden; }
    .kp-modal .modal-header { background: #f8f9fa; border-bottom: 1px solid #e7e9ed; padding: 14px 18px; }
    .kp-modal .modal-title { font-weight: 600; }
    .kp-modal .modal-title .fa { color: #0d6efd; margin-right: 6px; }
    .kp-modal .modal-footer { background: #fff; border-top: 1px solid #e7e9ed; }
    .kp-modal .form-control { border-radius: 0 6px 6px 0; box-shadow: none; }
    .kp-modal textarea.form-control, .kp-modal select.form-control { border-radius: 6px; }
    .kp-modal .input-group-addon { background: #f8f9fa; color: #6c757d; border-radius: 6px 0 0 6px; min-width: 40px; }
    .kp-modal label.control-label { font-weight: 600; font-size: 13px; color: #495057; }

    .kp-section { font-size: 13px; font-weight: 600; color: #0d6efd; border-bottom: 1px solid #e7e9ed; padding-bottom: 6px; margin: 0 0 14px; }
    .kp-info { background: #e8f3fe; border: 1px solid #cfe2ff; color: #084298; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; font-size: 13px; }
    .kp-drop { border: 2px dashed #ced4da; border-radius: 8px; background: #fafbfc; padding: 18px; text-align: center; }
    .kp-drop .fa { font-size: 28px; color: #198754; display: block; margin-bottom: 8px; }
    .kp-drop input[type=file] { margin: 0 auto; }

    .kp-label { display: block; font-size: 12px; color: #6c757d; margin-bottom: 2px; }
    .kp-box { border: 1px solid #e7e9ed; border-radius: 8px; padding: 12px; text-align: center; background: #f8f9fa; margin-bottom: 10px; }
    .kp-box .n { font-size: 22px; font-weight: 700; }
    .kp-block { border: 1px solid #e7e9ed; border-radius: 8px; padding: 12px; margin-bottom: 12px; }
    .kp-block h5 { margin: 0 0 10px; font-weight: 600; font-size: 14px; }
    .kp-row { display: flex; justify-content: space-between; padding: 3px 0; font-size: 13px; }

    /* ===== Modal detail ===== */
    .dt-hero { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; justify-content: space-between; margin-bottom: 14px; }
    .dt-hero h3 { margin: 0; font-size: 19px; font-weight: 700; color: #1f2937; }
    .dt-hero .dt-meta { color: #6c757d; font-size: 13px; margin-top: 2px; }

    .dt-contact { border: 1px solid #e7e9ed; border-radius: 10px; background: #fff; padding: 12px 14px; margin-bottom: 12px; min-height: 86px; }
    .dt-contact-head { display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; color: #6c757d; text-transform: uppercase; letter-spacing: .03em; margin-bottom: 6px; }
    .dt-contact-head .fa { color: #0d6efd; font-size: 14px; }
    .dt-contact-val { font-size: 14px; color: #1f2937; word-break: break-all; }
    .dt-contact-foot { margin-top: 8px; }
    .dt-contact-foot .kp-more { padding: 3px 10px; font-size: 12px; }

    .dt-kv { margin-top: 12px; }
    .dt-kv .dt-v { word-break: break-word; font-size: 13.5px; color: #1f2937; }
    .dt-sec { margin-top: 18px; border-top: 1px solid #e7e9ed; padding-top: 12px; }
    .dt-sec-title { font-weight: 700; font-size: 14px; color: #1f2937; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
    .dt-sec-title .fa { color: #0d6efd; }
    .dt-text { white-space: pre-wrap; word-break: break-word; background: #f8f9fa; border: 1px solid #e7e9ed; border-radius: 6px; padding: 10px; font-size: 13px; color: #374151; }
    .dt-hist { padding: 8px 0; border-top: 1px solid #eef0f2; font-size: 13px; word-break: break-word; }
    .dt-hist:first-child { border-top: 0; }

    /* ===== Modal daftar email / HP / website ===== */
    .ls-table { width: 100%; margin: 0; }
    .ls-table td { padding: 10px 6px; border-top: 1px solid #eef0f2; vertical-align: middle; font-size: 13.5px; }
    .ls-table tr:first-child td { border-top: 0; }
    .ls-val { word-break: break-all; font-weight: 500; color: #1f2937; }
    .ls-sub { font-size: 12px; color: #6b7280; margin-top: 2px; }
    .ls-act { white-space: nowrap; text-align: right; width: 82px; }
    .ls-act .kp-icon-btn { width: 30px; height: 30px; }

    .ls-no { display: inline-block; min-width: 24px; text-align: center; font-size: 12px; color: #6c757d; background: #f1f3f5; border-radius: 10px; padding: 1px 6px; }
    .ls-chk { width: 17px; height: 17px; cursor: pointer; margin: 0; }
    .ls-table tr.is-utama td { background: #f6f9ff; }
    .ls-btn-buka { padding: 4px 10px; font-size: 12px; border-radius: 6px; }
    .kp-toast { position: fixed; top: 70px; right: 20px; z-index: 2000; max-width: 340px; color: #fff; background: #198754; padding: 10px 16px; border-radius: 8px; box-shadow: 0 4px 12px rgba(0, 0, 0, .18); font-size: 13.5px; }
    .kp-toast.is-error { background: #dc3545; }

    /* Modal analisis AI: posisi di tengah layar */
    #modalAnalisis.in { display: flex !important; align-items: center; justify-content: center; }
    #modalAnalisis .modal-dialog { margin: 0 auto; width: 100%; max-width: 480px; }
    .az-state { text-align: center; padding: 10px 6px; }
    .az-icon { font-size: 56px; line-height: 1; margin-bottom: 12px; }
    .az-icon.is-loading { color: #0d6efd; }
    .az-icon.is-success { color: #198754; }
    .az-icon.is-error { color: #dc3545; }
    .az-title { font-size: 17px; font-weight: 600; margin: 0 0 4px; }
    .az-sub { color: #6c757d; font-size: 13px; margin: 0; }
    .az-result { margin-top: 14px; text-align: left; max-height: 220px; overflow-y: auto; white-space: pre-line; font-size: 12.5px; background: #f8f9fa; border: 1px solid #e7e9ed; border-radius: 6px; padding: 10px; }
    .az-error-box { margin-top: 14px; text-align: left; background: #fdecee; border: 1px solid #f6c7cc; color: #842029; border-radius: 6px; padding: 10px; font-size: 13px; word-break: break-word; }
    .az-logs { margin-top: 10px; text-align: left; font-size: 12px; color: #6c757d; max-height: 120px; overflow-y: auto; }
</style>

<!-- HEADER -->
<div class="kp-head">
    <p class="kp-sub">Daftar kontak perusahaan beserta kategori, status analisis produk AI, dan data penghubungnya.</p>
    <div class="kp-head-actions">
        <button type="button" class="btn kp-btn kp-btn-outline-primary" id="btnAnalisisMassal"
            data-toggle="modal" data-target="#modalAnalisisMassal">
            <i class="fa fa-cubes"></i> Analisis data
        </button>
        <a href="<?= site_url('kontak/cek-semua-email') ?>" class="btn kp-btn kp-btn-outline-success" onclick="return confirm('Cek semua email sekarang? Proses ini mungkin memakan waktu.')">
            <i class="fa fa-envelope-square"></i> Cek Semua Email
        </a>
        <button type="button" class="btn kp-btn kp-btn-primary" data-toggle="modal" data-target="#modalPilihanTambah">
            <i class="fa fa-plus"></i> Tambah Kontak
        </button>
    </div>
</div>

<!-- NOTIFIKASI -->
<?php if (session()->getFlashdata('sukses')): ?>
    <div class="alert alert-success alert-dismissible kp-alert">
        <button type="button" class="close" data-dismiss="alert" aria-label="Tutup">&times;</button>
        <i class="fa fa-check-circle"></i> <?= esc(session()->getFlashdata('sukses')) ?>
    </div>
<?php endif; ?>
<?php if (session()->getFlashdata('gagal')): ?>
    <div class="alert alert-danger alert-dismissible kp-alert">
        <button type="button" class="close" data-dismiss="alert" aria-label="Tutup">&times;</button>
        <i class="fa fa-exclamation-circle"></i> <?= esc(session()->getFlashdata('gagal')) ?>
    </div>
<?php endif; ?>
<?php if (!empty($detailImport)): ?>
    <div class="alert alert-warning alert-dismissible kp-alert">
        <button type="button" class="close" data-dismiss="alert" aria-label="Tutup">&times;</button>
        <strong><i class="fa fa-warning"></i> Baris yang dilewati (maks. 30 ditampilkan):</strong>
        <ul style="margin:5px 0 0 15px">
            <?php foreach ($detailImport as $d): ?>
                <li><?= esc($d) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- FILTER & PENCARIAN -->
<div class="kp-card">
    <div class="kp-card-body">
        <form method="get" action="<?= site_url('kontak') ?>" class="kp-filter">
            <div class="row kp-filter-row">
                <div class="col-md-4">
                    <div class="input-group">
                        <span class="input-group-addon"><i class="fa fa-search"></i></span>
                        <input type="text" name="cari" value="<?= esc($cari) ?>" class="form-control"
                            placeholder="Cari nama, perusahaan, email, no HP, website, produk...">
                    </div>
                </div>
                <div class="col-md-3">
                    <select name="kategori" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua kategori</option>
                        <?php foreach ($daftarKategori as $kat): ?>
                            <option value="<?= $kat['id_kategori'] ?>" <?= (string) $kat['id_kategori'] === (string) $kategoriDipilih ? 'selected' : '' ?>>
                                <?= esc($kat['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-control" onchange="this.form.submit()">
                        <option value="">Semua status analisis (<?= $stats['total'] ?>)</option>
                        <option value="belum_dianalisis" <?= $statusDipilih === 'belum_dianalisis' ? 'selected' : '' ?>>
                            Belum dianalisis (<?= $stats['belum'] ?>)</option>
                        <option value="sukses" <?= $statusDipilih === 'sukses' ? 'selected' : '' ?>>Sukses AI
                            (<?= $stats['sukses'] ?>)</option>
                        <option value="manual" <?= $statusDipilih === 'manual' ? 'selected' : '' ?>>Koreksi manual
                            (<?= $stats['manual_edit'] ?>)</option>
                        <option value="gagal" <?= $statusDipilih === 'gagal' ? 'selected' : '' ?>>Gagal dianalisis
                            (<?= $stats['gagal'] ?>)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn kp-btn kp-btn-secondary"
                        style="width:<?= $adaFilter ? '65' : '100' ?>%">Filter</button>
                    <?php if ($adaFilter): ?>
                        <a href="<?= site_url('kontak') ?>" class="btn kp-btn kp-btn-outline-danger" title="Reset filter"><i
                                class="fa fa-undo"></i></a>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- TABEL DATA -->
<div class="kp-card">
    <div class="kp-card-head">
        <span class="kp-total">Total: <?= number_format($totalData) ?> Kontak</span>
        <div id="bulkActionContainer" style="display:none">
            <button type="button" class="btn btn-sm kp-btn kp-btn-danger" onclick="executeBulkDelete()">
                <i class="fa fa-trash"></i> Hapus Terpilih (<span id="selectedCount">0</span>)
            </button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="kp-table">
            <thead>
                <tr>
                    <th style="width:40px"><input type="checkbox" id="selectAll" onclick="toggleSelectAll(this)"></th>
                    <th style="width:55px">No</th>
                    <th>Perusahaan</th>
                    <th>Kontak</th>
                    <th class="text-center" style="width:150px">Status Email</th>
                    <th>Tautan</th>
                    <th>Status Analisis</th>
                    <th class="text-center">Tidak Terkirim</th>
                    <th style="min-width:200px">Produk Yang Dijual (Auto)</th>
                    <th class="text-center" style="width:150px">Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($kontak)): ?>
                    <tr>
                        <td colspan="10">
                            <div class="kp-empty">
                                <i class="fa fa-info-circle"></i>
                                Belum ada kontak yang ditemukan. Tambahkan kontak baru atau import dari Excel.
                            </div>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php $no = 1 + (($halaman - 1) * $pager->getPerPage()); ?>
                    <?php foreach ($kontak as $k): ?>
                        <?php
                        $idK = (int) $k['id_perusahaan'];

                        // Data untuk form ubah: tanpa daftar relasi agar atribut data-kontak tetap kecil
                        $jsonRow = $k;
                        unset($jsonRow['produk_list'], $jsonRow['emails'], $jsonRow['telepon'], $jsonRow['websites'], $jsonRow['produk_items']);

                        $lokasi = trim(($k['kota_kabupaten'] ?? '') . ', ' . ($k['provinsi'] ?? ''), ', ');

                        // Email / no HP / website diambil dari tabel masing-masing (lihat KontakModel::relasiUntuk)
                        $listEmail = $k['emails'] ?? [];
                        $listHp    = $k['telepon'] ?? [];
                        $listWeb   = $k['websites'] ?? [];
                        $emailUtama = $listEmail[0]['nilai'] ?? trim((string) ($k['email'] ?? ''));
                        $hpUtama    = $listHp[0]['nilai'] ?? trim((string) ($k['no_hp'] ?? ''));
                        $web        = trim((string) ($listWeb[0]['nilai'] ?? '')); // sudah dipecah per alamat oleh model

                        $adaWeb = $web !== '' && $web !== '-';
                        $urlWeb = $adaWeb ? (preg_match('#^https?://#i', $web) ? $web : 'https://' . $web) : '';
                        $katalog = trim((string) ($k['link_catalog'] ?? ''));
                        $adaKat = $katalog !== '' && $katalog !== '-';
                        $status = $k['status_analisis'] ?? 'belum_dianalisis';
                        $gagal = (int) ($k['jumlah_tidak_terkirim'] ?? 0);

                        // Variabel untuk status email
                        $statusEmail = $k['status_email'] ?? null;
                        $detailEmail = $k['detail_email'] ?? '';
                        ?>
                        <tr data-id="<?= $idK ?>">
                            <td><input type="checkbox" class="row-select" value="<?= $idK ?>"
                                    onclick="updateSelectedCount()"></td>
                            <td class="kp-no"><?= $no++ ?></td>
                            <td>
                                <div class="kp-name"><?= esc($k['nama_perusahaan'] ?? '-') ?></div>
                                <?php if (!empty($k['nama'])): ?>
                                    <div class="kp-small"><i class="fa fa-user-o"></i> <?= esc($k['nama']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($k['kategori_nama'])): ?>
                                    <span class="kp-badge kp-badge-primary"
                                        style="margin-top:4px"><?= esc($k['kategori_nama']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="kp-line" title="<?= esc($emailUtama, 'attr') ?>">
                                    <i class="fa fa-envelope-o"></i>
                                    <span class="kp-text js-email-utama"><?= esc($emailUtama !== '' ? $emailUtama : '-') ?></span>
                                    <?php if (count($listEmail) > 1): ?>
                                        <button type="button" class="kp-more btn-lihat-daftar" data-src="row"
                                            data-id="<?= $idK ?>" data-jenis="email"
                                            title="Lihat semua email">+<?= count($listEmail) - 1 ?></button>
                                    <?php endif; ?>
                                </div>
                                <div class="kp-line kp-small" title="<?= esc($hpUtama, 'attr') ?>">
                                    <i class="fa fa-phone"></i>
                                    <span class="kp-text"><?= esc($hpUtama !== '' ? $hpUtama : '-') ?></span>
                                    <?php if (count($listHp) > 1): ?>
                                        <button type="button" class="kp-more btn-lihat-daftar" data-src="row"
                                            data-id="<?= $idK ?>" data-jenis="telepon"
                                            title="Lihat semua nomor">+<?= count($listHp) - 1 ?></button>
                                    <?php endif; ?>
                                </div>
                                <div class="kp-line kp-small"><i class="fa fa-map-marker"></i><span
                                        class="kp-text"><?= esc($lokasi ?: '-') ?></span></div>
                            </td>

                            <!-- KOLOM STATUS EMAIL -->
                            <td class="text-center js-status-email" data-id="<?= $idK ?>">
                                <?php if ($statusEmail === 'terdaftar'): ?>
                                    <span class="kp-badge kp-badge-success" title="<?= esc($detailEmail, 'attr') ?>">
                                        <i class="fa fa-check"></i> Terdaftar
                                    </span>
                                <?php elseif ($statusEmail === 'tidak_terdaftar'): ?>
                                    <span class="kp-badge kp-badge-danger" title="<?= esc($detailEmail, 'attr') ?>">
                                        <i class="fa fa-times"></i> Tidak Terdaftar
                                    </span>
                                <?php else: ?>
                                    <span class="kp-badge kp-badge-warning">
                                        <i class="fa fa-clock-o"></i> Belum Dicek
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="kp-links">
                                    <div class="kp-links-row">
                                        <?php if ($adaWeb): ?>
                                            <a href="<?= esc($urlWeb, 'attr') ?>" target="_blank" rel="noopener"
                                                class="kp-badge kp-badge-primary js-web-link" title="<?= esc($web, 'attr') ?>"><i
                                                    class="fa fa-globe"></i> Web</a>
                                        <?php else: ?>
                                            <span class="kp-badge"><i class="fa fa-globe"></i> -</span>
                                        <?php endif; ?>
                                        <?php if (count($listWeb) > 1): ?>
                                            <button type="button" class="kp-more btn-lihat-daftar" data-src="row"
                                                data-id="<?= $idK ?>" data-jenis="website"
                                                title="Lihat semua website">+<?= count($listWeb) - 1 ?></button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($adaKat): ?>
                                        <a href="<?= esc($katalog, 'attr') ?>" target="_blank" rel="noopener"
                                            class="kp-badge kp-badge-danger" title="<?= esc($katalog, 'attr') ?>"><i
                                                class="fa fa-file-pdf-o"></i> Katalog</a>
                                    <?php else: ?>
                                        <span class="kp-badge"><i class="fa fa-file-pdf-o"></i> -</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="js-status">
                                <?php if ($status === 'sukses'): ?>
                                    <span class="kp-badge kp-badge-success"><i class="fa fa-check"></i> Sukses</span>
                                <?php elseif ($status === 'manual'): ?>
                                    <span class="kp-badge kp-badge-info"><i class="fa fa-pencil"></i> Koreksi</span>
                                <?php elseif ($status === 'gagal'): ?>
                                    <span class="kp-badge kp-badge-danger"><i class="fa fa-times"></i> Gagal</span>
                                <?php elseif ($status === 'tanpa_produk'): ?>
                                    <span class="kp-badge"><i class="fa fa-ban"></i> Tanpa produk</span>
                                <?php elseif ($status === 'sumber_tidak_ada'): ?>
                                    <span class="kp-badge kp-badge-warning"><i class="fa fa-question"></i> Sumber kosong</span>
                                <?php else: ?>
                                    <span class="kp-badge kp-badge-warning"><i class="fa fa-clock-o"></i> Belum</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <span class="kp-badge <?= $gagal > 0 ? 'kp-badge-danger' : '' ?>"><?= $gagal ?></span>
                            </td>
                            <td class="js-produk">
                                <?php if (!empty($k['produk_yang_dijual_auto'])): ?>
                                    <div class="kp-produk"><?= esc($k['produk_yang_dijual_auto']) ?></div>
                                <?php else: ?>
                                    <span class="kp-muted"><em>Belum ada hasil analisis.</em></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="kp-actions">
                                    <!-- TOMBOL CEK EMAIL -->
                                    <button type="button" class="kp-icon-btn is-green btn-cek-email"
                                        title="Cek Validitas Email" data-id="<?= $idK ?>">
                                        <i class="fa fa-envelope-o"></i>
                                    </button>
                                    <button type="button" class="kp-icon-btn is-blue"
                                        onclick="showCompanyDetail(<?= $idK ?>)" title="Lihat detail">
                                        <i class="fa fa-eye"></i>
                                    </button>
                                    <button type="button" class="kp-icon-btn is-green btn-analisis-ai" title="Analisis AI"
                                        data-url="<?= site_url('analisis-ai/kontak/' . $idK) ?>"
                                        data-nama="<?= esc($k['nama_perusahaan'] ?? '', 'attr') ?>">
                                        <i class="fa fa-magic"></i>
                                    </button>
                                    <button type="button" class="kp-icon-btn is-blue" title="Ubah kontak" data-toggle="modal"
                                        data-target="#modalKontak" data-judul="Ubah Kontak"
                                        data-aksi="<?= site_url('kontak/perbarui/' . $idK) ?>"
                                        data-kontak="<?= esc(json_encode($jsonRow), 'attr') ?>">
                                        <i class="fa fa-pencil"></i>
                                    </button>

                                    <form action="<?= site_url('kontak/hapus/' . $idK) ?>" method="post"
                                        onsubmit="return confirm('Hapus kontak ini?')" style="margin:0">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="kp-icon-btn is-red" title="Hapus kontak"><i
                                                class="fa fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="kp-card-foot">
        <span class="kp-muted" style="font-size:13px">
            Halaman <?= $halaman ?> dari <?= max(1, $totalHalaman) ?> (Total <?= number_format($totalData) ?> data)
        </span>
        <?= $pager->links() ?>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL PILIHAN TAMBAH KONTAK (4 OPSI) -->
<!-- ============================================== -->
<div class="modal fade" id="modalPilihanTambah" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span
                        aria-hidden="true">&times;</span></button>
                <h4 class="modal-title"><i class="fa fa-plus"></i> Pilih Metode Tambah Kontak</h4>
            </div>
            <div class="modal-body text-center">
                <p class="text-muted" style="margin-bottom: 20px;">Silakan pilih metode yang ingin Anda gunakan untuk
                    menambahkan kontak baru.</p>
                <div class="row">
                    <!-- OPSI 1: GMAPS -->
                    <div class="col-xs-6 col-md-3" style="margin-bottom: 15px;">
                        <a href="<?= site_url('scrapper') ?>" class="btn btn-default btn-block btn-lg">
                            <i class="fa fa-google" style="color: #db4437; font-size: 24px;"></i><br>Gmaps
                        </a>
                    </div>
                    <!-- OPSI 2: IMPORT EXCEL -->
                    <div class="col-xs-6 col-md-3" style="margin-bottom: 15px;">
                        <a href="<?= site_url('import-excel') ?>" class="btn btn-default btn-block btn-lg">
                            <i class="fa fa-file-excel-o" style="color: #db4437; font-size: 24px;"></i><br>Import Excel
                        </a>
                    </div>
                    <!-- OPSI 3: MANUAL -->
                    <div class="col-xs-6 col-md-3" style="margin-bottom: 15px;">
                        <button type="button" class="btn btn-default btn-block btn-lg" data-dismiss="modal"
                            data-toggle="modal" data-target="#modalKontak" data-judul="Tambah Kontak Manual"
                            data-aksi="<?= site_url('kontak/simpan') ?>" data-kontak="{}">
                            <i class="fa fa-pencil" style="color: #f39c12; font-size: 24px;"></i><br>Manual
                        </button>
                    </div>
                    <!-- OPSI 4: EXCEL WEB -->
                     <div class="col-xs-6 col-md-3" style="margin-bottom: 15px;">
                        <a href="<?= site_url('scrapping?mode=url') ?>" class="btn btn-default btn-block btn-lg">
                            <i class="fa fa-globe" style="color: #00c0ef; font-size: 24px;"></i><br>Import Web
                        </a>
                    </div>
                    <!-- OPSI 5: pdf -->
                     <div class="col-xs-6 col-md-3" style="margin-bottom: 15px;">
                        <a href="<?= site_url('scrapping?mode=pdf') ?>" class="btn btn-default btn-block btn-lg">
                            <i class="fa fa-file-pdf-o" style="color: #00c0ef; font-size: 24px;"></i><br>Import pdf
                        </a>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL MANUAL (TAMBAH / UBAH) -->
<!-- ============================================== -->
<div class="modal fade" id="modalKontak" tabindex="-1" role="dialog" aria-labelledby="modalKontakJudul">
    <div class="modal-dialog modal-lg" role="document">
        <form id="formKontak" action="<?= esc($modalAksi ?? site_url('kontak/simpan'), 'attr') ?>" method="post"
            class="modal-content">
            <?= csrf_field() ?>

            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span
                        aria-hidden="true">&times;</span></button>
                <h4 class="modal-title">
                    <i class="fa fa-address-book-o"></i>
                    <span
                        id="modalKontakJudul"><?= $modalAksi && str_contains($modalAksi, 'perbarui') ? 'Ubah Kontak' : 'Tambah Kontak' ?></span>
                </h4>
            </div>

            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <h5 class="kp-section">Data kontak</h5>

                        <div class="form-group <?= $kelas('kategori_id') ?>">
                            <label class="control-label" for="kategori_id">Kategori</label>
                            <select name="kategori_id" id="kategori_id" class="form-control">
                                <option value="">- Tanpa kategori -</option>
                                <?php foreach ($daftarKategori as $kat): ?>
                                    <option value="<?= $kat['id_kategori'] ?>" <?= (string) old('kategori_id') === (string) $kat['id_kategori'] ? 'selected' : '' ?>>
                                        <?= esc($kat['nama']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= $pesan('kategori_id') ?>
                        </div>

                        <div class="form-group <?= $kelas('nama') ?>">
                            <label class="control-label" for="nama">Nama</label>
                            <div class="input-group">
                                <span class="input-group-addon"><i class="fa fa-user-o"></i></span>
                                <input type="text" name="nama" id="nama" maxlength="150" class="form-control"
                                    value="<?= esc(old('nama', ''), 'attr') ?>">
                            </div>
                            <?= $pesan('nama') ?>
                        </div>

                        <div class="form-group <?= $kelas('nama_perusahaan') ?>">
                            <label class="control-label" for="nama_perusahaan">Nama perusahaan <span
                                    class="text-red">*</span></label>
                            <div class="input-group">
                                <span class="input-group-addon"><i class="fa fa-building-o"></i></span>
                                <input type="text" name="nama_perusahaan" id="nama_perusahaan" maxlength="150" required
                                    class="form-control" value="<?= esc(old('nama_perusahaan', ''), 'attr') ?>">
                            </div>
                            <?= $pesan('nama_perusahaan') ?>
                        </div>

                        <div class="form-group <?= $kelas('email') ?>">
                            <label class="control-label" for="email">Email <span class="text-red">*</span></label>
                            <div class="input-group">
                                <span class="input-group-addon"><i class="fa fa-envelope-o"></i></span>
                                <input type="email" name="email" id="email" maxlength="254" required
                                    class="form-control" value="<?= esc(old('email', ''), 'attr') ?>">
                            </div>
                            <?= $pesan('email') ?>
                        </div>

                        <div class="form-group <?= $kelas('no_hp') ?>">
                            <label class="control-label" for="no_hp">No HP</label>
                            <div class="input-group">
                                <span class="input-group-addon"><i class="fa fa-phone"></i></span>
                                <input type="text" name="no_hp" id="no_hp" maxlength="20" class="form-control"
                                    value="<?= esc(old('no_hp', ''), 'attr') ?>">
                            </div>
                            <?= $pesan('no_hp') ?>
                        </div>

                        <div class="form-group <?= $kelas('website') ?>">
                            <label class="control-label" for="website">Website</label>
                            <div class="input-group">
                                <span class="input-group-addon"><i class="fa fa-globe"></i></span>
                                <input type="text" name="website" id="website" maxlength="255" class="form-control"
                                    value="<?= esc(old('website', ''), 'attr') ?>">
                            </div>
                            <?= $pesan('website') ?>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <h5 class="kp-section">Lokasi &amp; informasi tambahan</h5>

                        <div class="form-group <?= $kelas('kota_kabupaten') ?>">
                            <label class="control-label" for="kota_kabupaten">Kota / Kabupaten</label>
                            <div class="input-group">
                                <span class="input-group-addon"><i class="fa fa-map-marker"></i></span>
                                <input type="text" name="kota_kabupaten" id="kota_kabupaten" maxlength="100"
                                    class="form-control" value="<?= esc(old('kota_kabupaten', ''), 'attr') ?>">
                            </div>
                            <?= $pesan('kota_kabupaten') ?>
                        </div>

                        <div class="form-group <?= $kelas('provinsi') ?>">
                            <label class="control-label" for="provinsi">Provinsi</label>
                            <div class="input-group">
                                <span class="input-group-addon"><i class="fa fa-map-o"></i></span>
                                <input type="text" name="provinsi" id="provinsi" maxlength="100" class="form-control"
                                    value="<?= esc(old('provinsi', ''), 'attr') ?>">
                            </div>
                            <?= $pesan('provinsi') ?>
                        </div>

                        <div class="form-group">
                            <label class="control-label" for="produk_perusahaan">Produk perusahaan</label>
                            <textarea name="produk_perusahaan" id="produk_perusahaan" rows="3"
                                class="form-control"><?= esc(old('produk_perusahaan', '')) ?></textarea>
                        </div>

                        <div class="form-group <?= $kelas('sumber_data') ?>">
                            <label class="control-label" for="sumber_data">Sumber data</label>
                            <div class="input-group">
                                <span class="input-group-addon"><i class="fa fa-database"></i></span>
                                <input type="text" name="sumber_data" id="sumber_data" maxlength="150"
                                    class="form-control" value="<?= esc(old('sumber_data', ''), 'attr') ?>">
                            </div>
                            <?= $pesan('sumber_data') ?>
                        </div>

                        <div class="form-group">
                            <label class="control-label" for="catatan">Catatan</label>
                            <textarea name="catatan" id="catatan" rows="3"
                                class="form-control"><?= esc(old('catatan', '')) ?></textarea>
                        </div>

                        <div class="form-group <?= $kelas('jumlah_tidak_terkirim') ?>">
                            <label class="control-label" for="jumlah_tidak_terkirim">Jumlah tidak terkirim</label>
                            <div class="input-group">
                                <span class="input-group-addon"><i class="fa fa-ban"></i></span>
                                <input type="number" min="0" name="jumlah_tidak_terkirim" id="jumlah_tidak_terkirim"
                                    class="form-control" value="<?= esc(old('jumlah_tidak_terkirim', '0'), 'attr') ?>">
                            </div>
                            <?= $pesan('jumlah_tidak_terkirim') ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn kp-btn kp-btn-secondary" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn kp-btn kp-btn-primary"><i class="fa fa-floppy-o"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal import Excel -->
<div class="modal fade kp-modal" id="modalImport" tabindex="-1" role="dialog" aria-labelledby="modalImportJudul">
    <div class="modal-dialog" role="document">
        <form action="<?= site_url('kontak/import') ?>" method="post" enctype="multipart/form-data"
            class="modal-content">
            <?= csrf_field() ?>

            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span
                        aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="modalImportJudul"><i class="fa fa-file-excel-o" style="color:#198754"></i>
                    Import Kontak dari Excel</h4>
            </div>

            <div class="modal-body">
                <div class="kp-info">
                    <i class="fa fa-info-circle"></i>
                    Gunakan file dengan header seperti template.
                    <a href="<?= site_url('kontak/template') ?>"><i class="fa fa-download"></i> Unduh template</a>
                </div>

                <div class="form-group">
                    <label for="file_excel" class="control-label">File Excel (.xlsx, .xls, .csv)</label>
                    <div class="kp-drop">
                        <i class="fa fa-cloud-upload"></i>
                        <input type="file" name="file_excel" id="file_excel" accept=".xlsx,.xls,.csv" required>
                    </div>
                </div>

                <div class="checkbox">
                    <label>
                        <input type="checkbox" name="perbarui" value="1">
                        Perbarui data jika email sudah ada (jika tidak dicentang, baris tersebut dilewati)
                    </label>
                </div>

                <p class="kp-muted" style="margin-bottom:0;font-size:13px">
                    Kolom wajib: <strong>ALAMAT EMAIL</strong> dan <strong>NAMA PERUSAHAAN</strong> (atau NAMA).
                    Kategori yang belum ada akan dibuat otomatis.
                </p>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn kp-btn kp-btn-secondary" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn kp-btn kp-btn-primary" style="background:#198754;border-color:#198754">
                    <i class="fa fa-upload"></i> Import
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL DETAIL -->
<!-- ============================================== -->
<div class="modal fade kp-modal" id="modalCompanyDetail" tabindex="-1" role="dialog">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span
                        aria-hidden="true">&times;</span></button>
                <h4 class="modal-title"><i class="fa fa-building-o"></i> <span id="modalCompanyTitle">Detail Perusahaan</span></h4>
            </div>
            <div class="modal-body" id="modalCompanyBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn kp-btn kp-btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- ============================================== -->
<!-- MODAL DAFTAR EMAIL / NO HP / WEBSITE (muncul bila data lebih dari satu) -->
<!-- ============================================== -->
<div class="modal fade kp-modal" id="modalDaftarKontak" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span
                        aria-hidden="true">&times;</span></button>
                <h4 class="modal-title"><i class="fa fa-list" id="modalDaftarIkon"></i> <span id="modalDaftarJudul">Daftar</span></h4>
                <div class="kp-small" id="modalDaftarSub" style="margin-top:2px"></div>
            </div>
            <div class="modal-body">
                <div class="kp-info" id="modalDaftarInfo" style="display:none"></div>
                <div id="modalDaftarPesan"></div>
                <div id="modalDaftarBody" style="max-height:55vh;overflow-y:auto"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn kp-btn kp-btn-primary" id="btnSimpanPilihan" style="display:none" disabled>
                    <i class="fa fa-floppy-o"></i> Simpan perubahan
                </button>
                <button type="button" class="btn kp-btn kp-btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL IMPORT SEMUA -->
<div class="modal fade kp-modal" id="modalImportAll" tabindex="-1" role="dialog" data-backdrop="static">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span
                        aria-hidden="true">&times;</span></button>
                <h4 class="modal-title"><i class="fa fa-cubes text-primary"></i> Import Semua ke Supplier</h4>
            </div>
            <div class="modal-body">
                <div class="text-center kp-muted" id="importAllLoading" style="padding:24px">
                    <i class="fa fa-spinner fa-spin fa-2x"></i>
                    <div style="margin-top:8px">Menghitung ringkasan data perusahaan dan produk...</div>
                </div>
                <div id="importAllContent" style="display:none">
                    <div class="kp-info">
                        <i class="fa fa-info-circle"></i>
                        Mengimpor seluruh perusahaan berstatus <strong>Sukses</strong> atau <strong>Koreksi
                            Manual</strong> yang memiliki daftar produk ke Portal Supplier.
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="kp-block">
                                <h5 class="text-success"><i class="fa fa-check-circle"></i> Siap diimpor</h5>
                                <div class="kp-row"><span class="kp-muted">Perusahaan memenuhi syarat</span><strong
                                        id="prevEligibleCompany">0</strong></div>
                                <div class="kp-row"><span class="kp-muted">Total baris produk</span><strong
                                        id="prevEligibleProduct">0</strong></div>
                                <div class="kp-row"><span class="kp-muted">Supplier baru</span><strong
                                        id="prevNewSupplier">0</strong></div>
                                <div class="kp-row"><span class="kp-muted">Supplier sudah ada</span><strong
                                        id="prevExistingSupplier">0</strong></div>
                                <div class="kp-small" style="margin-top:6px"><em>Supplier yang sudah ada tidak ditimpa,
                                        hanya produk baru yang ditambahkan.</em></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="kp-block">
                                <h5 class="text-muted"><i class="fa fa-times-circle"></i> Akan dilewati</h5>
                                <div class="kp-row"><span class="kp-muted">Total dilewati</span><strong
                                        class="text-danger" id="prevSkippedTotal">0</strong></div>
                                <div class="kp-small" style="margin:6px 0 2px">Rincian alasan:</div>
                                <div id="prevSkippedBreakdown"></div>
                            </div>
                        </div>
                    </div>
                    <div class="alert alert-warning kp-alert" style="margin-bottom:0;font-size:13px">
                        <i class="fa fa-warning"></i> Setiap perusahaan diproses dalam satu transaksi. Jika gagal, hanya
                        data itu yang dibatalkan dan proses lanjut ke perusahaan berikutnya.
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn kp-btn kp-btn-secondary" data-dismiss="modal">Batal</button>
                <button type="button" class="btn kp-btn kp-btn-primary" id="btnExecuteImportAll"
                    onclick="executeImportAll()" disabled>
                    <i class="fa fa-upload"></i> Konfirmasi &amp; Mulai Import Semua
                </button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL ANALISIS AI -->
<div class="modal fade kp-modal" id="modalAnalisis" tabindex="-1" role="dialog" data-backdrop="static"
    data-keyboard="false">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-body">
                <div class="az-state">
                    <div class="az-icon is-loading" id="azIcon"><i class="fa fa-spinner fa-spin"></i></div>
                    <h4 class="az-title" id="azTitle">Menganalisis...</h4>
                    <p class="az-sub" id="azSub">Mohon tunggu.</p>
                    <div id="azDetail"></div>
                </div>
            </div>
            <div class="modal-footer" id="azFooter" style="display:none">
                <button type="button" class="btn kp-btn kp-btn-secondary" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL ANALISIS MASSAL (tombol "Analisis data") -->
<div class="modal fade kp-modal" id="modalAnalisisMassal" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title"><i class="fa fa-cubes"></i> Analisis Produk dengan AI</h4>
            </div>
            <div class="modal-body">
                <div id="amPilihan">
                    <p class="kp-small" style="margin-top:0">Hasil produk disimpan ke data produk perusahaan (<code>tb_produk_perusahaan</code>). Produk yang sudah ada tidak dihapus.</p>
                    <div class="radio"><label><input type="radio" name="amMode" value="selected" id="amModeSel"> Perusahaan yang dicentang (<span id="amCntSel">0</span>)</label></div>
                    <div class="radio"><label><input type="radio" name="amMode" value="pending"> Belum dianalisis + yang gagal</label></div>
                    <div class="radio"><label><input type="radio" name="amMode" value="failed"> Hanya yang gagal</label></div>
                    <div class="radio"><label><input type="radio" name="amMode" value="all"> Semua perusahaan (analisis ulang)</label></div>
                </div>

                <div id="amProses" style="display:none">
                    <div class="progress" style="margin-bottom:8px"><div class="progress-bar progress-bar-success" id="amBar" style="width:0%">0%</div></div>
                    <div class="kp-small" id="amSub">Menyiapkan antrean...</div>
                    <div class="kp-small" style="margin-top:6px">
                        Sukses: <b id="amOk">0</b> &middot; Tanpa produk: <b id="amNop">0</b> &middot;
                        Sumber kosong: <b id="amSkip">0</b> &middot; Gagal: <b id="amFail">0</b> &middot;
                        Produk baru: <b id="amProduk">0</b>
                    </div>
                    <div class="az-logs" id="amLog" style="max-height:200px"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn kp-btn kp-btn-primary" id="amMulai"><i class="fa fa-play"></i> Mulai</button>
                <button type="button" class="btn kp-btn kp-btn-secondary" id="amStop" style="display:none"><i class="fa fa-stop"></i> Hentikan</button>
                <button type="button" class="btn kp-btn kp-btn-secondary" id="amTutup" data-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- MODAL HASIL IMPORT -->
<div class="modal fade kp-modal" id="modalImportResult" tabindex="-1" role="dialog" data-backdrop="static">
    <div class="modal-dialog modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h4 class="modal-title" id="modalImportResultTitle">Ringkasan Hasil Import</h4>
            </div>
            <div class="modal-body" id="modalImportResultBody"></div>
            <div class="modal-footer" id="modalImportResultFooter"></div>
        </div>
    </div>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
    // Data email / no HP / website per baris di halaman ini (untuk tombol "+N" di tabel)
    var RELASI = <?php
        $relasiJs = [];
        foreach ($kontak as $kRow) {
            $relasiJs[(int) $kRow['id_perusahaan']] = [
                'nama'     => $kRow['nama_perusahaan'] ?? ($kRow['nama'] ?? ''),
                'emails'   => $kRow['emails'] ?? [],
                'phones'   => $kRow['telepon'] ?? [],
                'websites' => $kRow['websites'] ?? [],
            ];
        }
        echo json_encode($relasiJs ?: new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    ?>;
    var DETAIL_AKTIF = null; // data relasi milik modal detail yang sedang terbuka

    $(function() {
        var $modal = $('#modalKontak');
        var fields = [
            'kategori_id', 'nama', 'nama_perusahaan', 'email', 'no_hp', 'website',
            'kota_kabupaten', 'provinsi', 'produk_perusahaan', 'sumber_data',
            'catatan', 'jumlah_tidak_terkirim'
        ];

        // Isi modal sesuai tombol yang diklik (tambah / ubah)
        $modal.on('show.bs.modal', function(e) {
            var btn = e.relatedTarget;
            if (!btn) return; // dibuka otomatis setelah error validasi

            var $btn = $(btn);
            var data = $btn.data('kontak') || {};

            $('#formKontak').attr('action', $btn.data('aksi'));
            $('#modalKontakJudul').text($btn.data('judul'));

            fields.forEach(function(f) {
                var nilai = data[f];
                if (nilai === null || nilai === undefined) {
                    nilai = (f === 'jumlah_tidak_terkirim') ? 0 : '';
                }
                $('#' + f).val(nilai);
            });

            $modal.find('.has-error').removeClass('has-error');
            $modal.find('.pesan-error').remove();
        });

        $modal.on('shown.bs.modal', function() {
            $('#nama_perusahaan').focus();
        });

        <?php if ($modalAksi): ?>
            // Buka lagi modal jika validasi gagal
            $modal.modal('show');
        <?php endif; ?>
    });

    // ---------- Modal bertumpuk (modal daftar di atas modal detail) ----------
    $(document).on('show.bs.modal', '.modal', function() {
        var z = 1050 + (10 * $('.modal:visible').length);
        $(this).css('z-index', z);
        setTimeout(function() {
            $('.modal-backdrop').not('.modal-stack').css('z-index', z - 1).addClass('modal-stack');
        }, 0);
    });
    $(document).on('hidden.bs.modal', '.modal', function() {
        // Bootstrap 3 menghapus 'modal-open' saat salah satu modal tertutup; kembalikan bila masih ada modal terbuka
        if ($('.modal:visible').length) {
            $(document.body).addClass('modal-open');
        }
    });

    var BASE = '<?= site_url('kontak') ?>';
    var csrfTokenName = '<?= csrf_token() ?>';
    var csrfHash = '<?= csrf_hash() ?>';

    function updateCsrf(d) {
        if (d && d.csrf_hash) csrfHash = d.csrf_hash;
    }

    function esc(t) {
        if (t === null || t === undefined) return '';
        return String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function postData() {
        var fd = new FormData();
        fd.append(csrfTokenName, csrfHash);
        return fd;
    }

    // ---------- Pembantu tampilan ----------
    function kosong(v) {
        return v === null || v === undefined || String(v).trim() === '';
    }

    function nilai(v) {
        return kosong(v) ? '-' : esc(v);
    }

    // Hanya http/https yang dijadikan link (mencegah link berbahaya dari data impor)
    function linkAman(u) {
        u = String(u || '').trim();
        if (!u || u === '-') return '';
        if (!/^https?:\/\//i.test(u)) u = 'https://' + u;
        return /^https?:\/\/[^\s]+$/i.test(u) ? u : '';
    }

    function tautan(u, teks) {
        if (kosong(u)) return '-';
        var h = linkAman(u);
        return h ? '<a href="' + esc(h) + '" target="_blank" rel="noopener">' + esc(teks || u) + '</a>' : esc(u);
    }

    // ---------- Pilih & hapus massal ----------
    function toggleSelectAll(master) {
        $('.row-select').prop('checked', master.checked);
        updateSelectedCount();
    }

    function updateSelectedCount() {
        var n = $('.row-select:checked').length;
        $('#bulkActionContainer').toggle(n > 0);
        $('#selectedCount').text(n);
    }

    function executeBulkDelete() {
        var ids = $('.row-select:checked').map(function() {
            return this.value;
        }).get();
        if (!ids.length) return;
        if (!confirm('Hapus ' + ids.length + ' data perusahaan yang dipilih? Tindakan ini tidak dapat dibatalkan.')) return;

        var body = new URLSearchParams();
        ids.forEach(function(id) {
            body.append('ids[]', id);
        });
        body.append(csrfTokenName, csrfHash);

        fetch(BASE + '/bulk-delete', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: body
            })
            .then(function(r) {
                return r.json();
            })
            .then(function(d) {
                if (d.success) {
                    location.reload();
                } else {
                    alert(d.message || 'Gagal menghapus data');
                }
            })
            .catch(function(e) {
                alert('Kesalahan jaringan: ' + e.message);
            });
    }

    // ==================================================================
    // DAFTAR EMAIL / NO HP / WEBSITE
    // ==================================================================
    var JENIS = {
        email: {
            judul: 'Daftar Email',
            ikon: 'fa-envelope-o'
        },
        telepon: {
            judul: 'Daftar No HP',
            ikon: 'fa-phone'
        },
        website: {
            judul: 'Daftar Website',
            ikon: 'fa-globe'
        }
    };

    // Teks nilai sesuai jenisnya (email & telepon = teks, website = link)
    function nilaiKontak(jenis, it) {
        if (jenis === 'website') {
            return tautan(it.nilai, it.host || it.nilai);
        }
        return esc(it.nilai);
    }

    function badgeStatusEmail(s) {
        if (s === 'terdaftar') return ' <span class="kp-badge kp-badge-success"><i class="fa fa-check"></i> Terdaftar</span>';
        if (s === 'tidak_terdaftar') return ' <span class="kp-badge kp-badge-danger"><i class="fa fa-times"></i> Tidak terdaftar</span>';
        return '';
    }

    function badgeStatusEmailTabel(s, detail) {
        if (s === 'terdaftar') return '<span class="kp-badge kp-badge-success" title="' + esc(detail) + '"><i class="fa fa-check"></i> Terdaftar</span>';
        if (s === 'tidak_terdaftar') return '<span class="kp-badge kp-badge-danger" title="' + esc(detail) + '"><i class="fa fa-times"></i> Tidak Terdaftar</span>';
        return '<span class="kp-badge kp-badge-warning"><i class="fa fa-clock-o"></i> Belum Dicek</span>';
    }

    function tampilToast(pesan, tipe) {
        var $t = $('<div class="kp-toast' + (tipe === 'gagal' ? ' is-error' : '') + '"></div>').text(pesan).appendTo('body');
        setTimeout(function() {
            $t.fadeOut(300, function() {
                $t.remove();
            });
        }, 3200);
    }

    var LIST_CTX = null; // {jenis, id, nama, utama} untuk modal daftar yang sedang terbuka
    var LABEL_SIMPAN = '<i class="fa fa-floppy-o"></i> Simpan perubahan';

    // Buka modal berisi semua data (dipanggil bila data lebih dari satu)
    function bukaDaftarKontak(jenis, namaPerusahaan, items, idPerusahaan) {
        var cfg = JENIS[jenis] || JENIS.email;
        items = items || [];

        var utama = '';
        items.forEach(function(it) {
            if (it.utama) utama = String(it.nilai).toLowerCase();
        });
        LIST_CTX = {
            jenis: jenis,
            id: idPerusahaan,
            nama: namaPerusahaan,
            utama: utama
        };

        $('#modalDaftarJudul').text(cfg.judul + ' (' + items.length + ')');
        $('#modalDaftarIkon').attr('class', 'fa ' + cfg.ikon);
        $('#modalDaftarSub').text(namaPerusahaan || '');
        $('#modalDaftarPesan').empty();

        var $info = $('#modalDaftarInfo'),
            $simpan = $('#btnSimpanPilihan');
        if (jenis === 'email') {
            $info.html('<i class="fa fa-info-circle"></i> Centang email yang ingin <strong>dipakai di kontak</strong>, lalu klik <strong>Simpan perubahan</strong>.').show();
            $simpan.show().prop('disabled', true).html(LABEL_SIMPAN);
        } else if (jenis === 'website') {
            $info.html(utama ?
                '<i class="fa fa-info-circle"></i> Klik <strong>Buka</strong> untuk memeriksa tiap website satu per satu. Centang website yang ingin <strong>dipakai di kontak</strong>, lalu klik <strong>Simpan perubahan</strong>.' :
                '<i class="fa fa-info-circle"></i> Kontak ini menyimpan beberapa website dalam satu kolom. Klik <strong>Buka</strong> untuk memeriksa tiap website satu per satu, lalu centang satu yang ingin <strong>dipakai di kontak</strong> (yang lain tetap tersimpan di daftar) dan klik <strong>Simpan perubahan</strong>.').show();
            $simpan.show().prop('disabled', true).html(LABEL_SIMPAN);
        } else {
            $info.hide();
            $simpan.hide();
        }

        var html = '<table class="ls-table"><tbody>';
        items.forEach(function(it, i) {
            var salin = '<button type="button" class="kp-icon-btn btn-salin" data-salin="' + esc(it.nilai) + '" title="Salin"><i class="fa fa-clipboard"></i></button>';
            var aksi = salin;
            var awal;

            if (jenis === 'email' || jenis === 'website') {
                // Centang untuk memilih email / website yang dipakai di kontak
                awal = '<input type="checkbox" class="ls-chk chk-pakai" value="' + esc(it.nilai) + '"' + (it.utama ? ' checked' : '') + ' title="Pakai di kontak">';
            } else {
                awal = '<span class="ls-no">' + (i + 1) + '</span>';
            }

            if (jenis === 'telepon') {
                var wa = String(it.normal || '').replace(/\D/g, '');
                if (wa) {
                    aksi = '<a class="kp-icon-btn is-green" href="https://wa.me/' + wa + '" target="_blank" rel="noopener" title="Buka WhatsApp"><i class="fa fa-whatsapp"></i></a> ' + salin;
                }
            } else if (jenis === 'website') {
                var h = linkAman(it.nilai);
                if (h) {
                    aksi = '<a class="btn kp-btn-outline-primary ls-btn-buka" href="' + esc(h) + '" target="_blank" rel="noopener" title="Buka website di tab baru"><i class="fa fa-external-link"></i> Buka</a> ' + salin;
                }
            }

            var sub = [];
            if (!kosong(it.label)) sub.push(esc(it.label));
            if (jenis === 'website' && linkAman(it.nilai) && esc(it.nilai) !== esc(it.host)) sub.push(esc(it.nilai));

            html += '<tr class="' + (it.utama ? 'is-utama' : '') + '"><td style="width:36px;text-align:center">' + awal + '</td><td>' +
                '<div class="ls-val">' + nilaiKontak(jenis, it) +
                (it.utama ? ' <span class="kp-badge kp-badge-primary">' + (jenis === 'telepon' ? 'Utama' : 'Dipakai di kontak') + '</span>' : '') +
                (jenis === 'email' ? badgeStatusEmail(it.status) : '') + '</div>' +
                (sub.length ? '<div class="ls-sub">' + sub.join(' · ') + '</div>' : '') +
                '</td><td class="ls-act" style="width:' + (jenis === 'website' ? '140' : '82') + 'px">' + aksi + '</td></tr>';
        });
        html += '</tbody></table>';

        $('#modalDaftarBody').html(items.length ? html : '<div class="kp-empty">Tidak ada data.</div>');
        $('#modalDaftarKontak').modal('show');
    }

    // Tombol "+N" (di tabel maupun di modal detail)
    $(document).on('click', '.btn-lihat-daftar', function() {
        var d = this.dataset;
        var src = d.src === 'detail' ? DETAIL_AKTIF : RELASI[d.id];
        if (!src) return;
        var peta = {
            email: src.emails,
            telepon: src.phones,
            website: src.websites
        };
        bukaDaftarKontak(d.jenis, src.nama, peta[d.jenis] || [], d.src === 'detail' ? src.id : d.id);
    });

    // Centang email: hanya satu yang boleh terpilih (seperti pilihan tunggal)
    $(document).on('change', '.chk-pakai', function() {
        var $semua = $('.chk-pakai');
        if (this.checked) {
            $semua.not(this).prop('checked', false);
        } else if (LIST_CTX && LIST_CTX.utama) {
            // Tidak boleh kosong: kembalikan ke email yang sedang dipakai
            $semua.filter(function() {
                return String(this.value).toLowerCase() === LIST_CTX.utama;
            }).prop('checked', true);
        }
        var pilih = $semua.filter(':checked').val();
        $('#btnSimpanPilihan').prop('disabled', !pilih || String(pilih).toLowerCase() === (LIST_CTX ? LIST_CTX.utama : ''));
    });

    function hostJs(u) {
        try {
            return new URL(linkAman(u)).hostname.replace(/^www\./, '').toLowerCase();
        } catch (e) {
            return String(u || '').toLowerCase();
        }
    }

    // Tandai satu item sebagai "utama" pada daftar (kunci dibandingkan lewat fungsi kunciFn)
    function tandaiUtama(arr, kunci, kunciFn) {
        var terpilih = null;
        arr.forEach(function(it) {
            it.utama = kunciFn(it.nilai) === kunci;
            it.dipakai = it.utama ? 1 : 0;
            if (it.utama) terpilih = it;
        });
        arr.sort(function(a, b) {
            return (b.utama ? 1 : 0) - (a.utama ? 1 : 0);
        });
        return terpilih;
    }

    function perbaruiDataForm($tr, kolom, nilaiBaru) {
        var $edit = $tr.find('[data-target="#modalKontak"]');
        if ($edit.length) {
            var dk = $edit.data('kontak') || {};
            dk[kolom] = nilaiBaru;
            $edit.data('kontak', dk);
        }
    }

    // Terapkan email baru ke tabel, data tersimpan di halaman, dan kartu detail
    function terapkanEmailUtama(id, email) {
        var kunci = String(email).toLowerCase();
        var lower = function(v) {
            return String(v).toLowerCase();
        };
        var terpilih = null;
        if (RELASI[id]) terpilih = tandaiUtama(RELASI[id].emails, kunci, lower) || terpilih;
        var detailAktif = DETAIL_AKTIF && String(DETAIL_AKTIF.id) === String(id);
        if (detailAktif) terpilih = tandaiUtama(DETAIL_AKTIF.emails, kunci, lower) || terpilih;

        var $tr = $('tr[data-id="' + id + '"]');
        $tr.find('.js-email-utama').text(email).closest('.kp-line').attr('title', email);
        $tr.find('.js-status-email').html(badgeStatusEmailTabel(terpilih ? terpilih.status : null, terpilih ? terpilih.detail : ''));
        perbaruiDataForm($tr, 'email', email);

        if (detailAktif) {
            $('#kartu-email').replaceWith(kartuKontak('fa-envelope-o', 'Email', 'email', DETAIL_AKTIF.emails));
        }
    }

    // Terapkan website baru ke tabel, data tersimpan di halaman, dan kartu detail
    function terapkanWebsiteUtama(id, url) {
        var kunci = hostJs(url);
        if (RELASI[id]) tandaiUtama(RELASI[id].websites, kunci, hostJs);
        var detailAktif = DETAIL_AKTIF && String(DETAIL_AKTIF.id) === String(id);
        if (detailAktif) tandaiUtama(DETAIL_AKTIF.websites, kunci, hostJs);

        var $tr = $('tr[data-id="' + id + '"]');
        var h = linkAman(url);
        $tr.find('.js-web-link').attr('href', h).attr('title', url);
        perbaruiDataForm($tr, 'website', url);

        if (detailAktif) {
            $('#kartu-website').replaceWith(kartuKontak('fa-globe', 'Website', 'website', DETAIL_AKTIF.websites));
        }
    }

    // Simpan perubahan email / website yang dipakai di kontak
    $(document).on('click', '#btnSimpanPilihan', function() {
        if (!LIST_CTX || (LIST_CTX.jenis !== 'email' && LIST_CTX.jenis !== 'website')) return;
        var jenis = LIST_CTX.jenis;
        var pilih = $('.chk-pakai:checked').val();
        if (!pilih) return;

        var $btn = $(this).prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Menyimpan...');
        var $pesan = $('#modalDaftarPesan').empty();

        var body = new URLSearchParams();
        body.append('id_perusahaan', LIST_CTX.id);
        body.append(jenis === 'email' ? 'email' : 'website', pilih);
        body.append(csrfTokenName, csrfHash);

        fetch(BASE + (jenis === 'email' ? '/ubah-email' : '/ubah-website'), {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: body
            })
            .then(function(r) {
                return r.json().catch(function() {
                    throw new Error('Server mengembalikan status ' + r.status + ' (bukan JSON).');
                });
            })
            .then(function(res) {
                updateCsrf(res);
                if (!res.success) {
                    $pesan.html('<div class="alert alert-danger kp-alert" style="font-size:13px">' + esc(res.message || 'Gagal menyimpan perubahan.') + '</div>');
                    $btn.prop('disabled', false).html(LABEL_SIMPAN);
                    return;
                }
                if (jenis === 'email') {
                    terapkanEmailUtama(LIST_CTX.id, res.email || pilih);
                } else {
                    terapkanWebsiteUtama(LIST_CTX.id, res.website || pilih);
                }
                $('#modalDaftarKontak').modal('hide');
                tampilToast(res.message || 'Perubahan berhasil disimpan.');
            })
            .catch(function(e) {
                $pesan.html('<div class="alert alert-danger kp-alert" style="font-size:13px">' + esc(e.message || 'Kesalahan jaringan.') + '</div>');
                $btn.prop('disabled', false).html(LABEL_SIMPAN);
            });
    });

    // Tombol salin
    $(document).on('click', '.btn-salin', function() {
        var teks = this.dataset.salin || '';
        var $ikon = $(this).find('i');

        function sukses() {
            $ikon.attr('class', 'fa fa-check');
            setTimeout(function() {
                $ikon.attr('class', 'fa fa-clipboard');
            }, 1200);
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(teks).then(sukses);
        } else {
            var ta = document.createElement('textarea');
            ta.value = teks;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try {
                document.execCommand('copy');
                sukses();
            } catch (e) {}
            document.body.removeChild(ta);
        }
    });

    // ==================================================================
    // MODAL DETAIL
    // ==================================================================
    function labelStatusAnalisis(s) {
        var peta = {
            sukses: ['kp-badge-success', 'Sukses AI'],
            manual: ['kp-badge-info', 'Koreksi manual'],
            gagal: ['kp-badge-danger', 'Gagal dianalisis'],
            belum_dianalisis: ['kp-badge-warning', 'Belum dianalisis']
        };
        var p = peta[s] || ['', s || '-'];
        return '<span class="kp-badge ' + p[0] + '">' + esc(p[1]) + '</span>';
    }

    // Kartu kontak: tampilkan 1 nilai utama, tombol "+N lainnya" bila data lebih dari satu
    function kartuKontak(ikon, judul, jenis, items) {
        items = items || [];
        var isi = items.length ? nilaiKontak(jenis, items[0]) : '<span class="kp-muted">-</span>';
        if (jenis === 'website' && items.length && linkAman(items[0].nilai)) {
            isi += ' <a class="kp-more" href="' + esc(linkAman(items[0].nilai)) + '" target="_blank" rel="noopener" title="Buka website"><i class="fa fa-external-link"></i> Buka</a>';
        }
        var kaki = '';
        if (items.length > 1) {
            kaki = '<div class="dt-contact-foot"><button type="button" class="kp-more btn-lihat-daftar" data-src="detail" data-jenis="' + jenis + '">' +
                '<i class="fa fa-list"></i> +' + (items.length - 1) + ' lainnya</button></div>';
            if (jenis === 'website' && !items.some(function(x) {
                    return x.utama;
                })) {
                kaki += '<div class="kp-small" style="margin-top:4px">Ada beberapa website, pilih yang dipakai di kontak.</div>';
            }
        }
        return '<div class="col-md-4" id="kartu-' + jenis + '"><div class="dt-contact">' +
            '<div class="dt-contact-head"><i class="fa ' + ikon + '"></i> ' + esc(judul) + '</div>' +
            '<div class="dt-contact-val">' + isi + '</div>' + kaki + '</div></div>';
    }

    function kolomDetail(label, isiHtml, penuh) {
        return '<div class="' + (penuh ? 'col-md-12' : 'col-md-6') + ' dt-kv">' +
            '<span class="kp-label">' + esc(label) + '</span><div class="dt-v">' + isiHtml + '</div></div>';
    }

    function bagianDetail(ikon, judul, isiHtml) {
        return '<div class="col-md-12 dt-sec"><div class="dt-sec-title"><i class="fa ' + ikon + '"></i> ' + judul + '</div>' + isiHtml + '</div>';
    }

    function blokTeks(v, kosongTeks) {
        if (kosong(v)) return '<em class="kp-muted">' + esc(kosongTeks) + '</em>';
        return '<div class="dt-text">' + esc(v) + '</div>';
    }

    function pertama(obj, kunci) {
        for (var i = 0; i < kunci.length; i++) {
            if (!kosong(obj[kunci[i]])) return obj[kunci[i]];
        }
        return null;
    }

    function showCompanyDetail(id) {
        var $body = $('#modalCompanyBody');
        DETAIL_AKTIF = null;

        $body.html('<div class="text-center kp-muted" style="padding:24px"><i class="fa fa-spinner fa-spin fa-2x"></i><div style="margin-top:8px">Memuat data...</div></div>');
        $('#modalCompanyTitle').text('Detail Perusahaan');
        $('#modalCompanyDetail').modal('show');

        fetch(BASE + '/detail/' + id, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
            .then(function(r) {
                return r.json();
            })
            .then(function(res) {
                if (!res.success || !res.company) {
                    $body.html('<div class="alert alert-danger">' + esc(res.error || 'Gagal memuat detail') + '</div>');
                    return;
                }

                var c = res.company;
                var emails = res.emails || [];
                var phones = res.phones || [];
                var websites = res.websites || [];
                var produk = res.product_items || [];

                DETAIL_AKTIF = {
                    id: c.id_perusahaan,
                    nama: c.nama_perusahaan || c.nama || '',
                    emails: emails,
                    phones: phones,
                    websites: websites
                };
                $('#modalCompanyTitle').text(c.nama_perusahaan || 'Detail Perusahaan');

                var lokasi = [c.kota_kabupaten, c.provinsi].filter(function(x) {
                    return !kosong(x);
                }).join(', ');

                var html = '<div class="row">';

                // ----- Judul ringkas -----
                html += '<div class="col-md-12"><div class="dt-hero"><div>' +
                    '<h3>' + esc(c.nama_perusahaan || c.nama || '-') + '</h3>' +
                    '<div class="dt-meta">' +
                    (!kosong(c.nama) && c.nama !== c.nama_perusahaan ? '<i class="fa fa-user-o"></i> ' + esc(c.nama) + '&nbsp;&nbsp;' : '') +
                    (lokasi ? '<i class="fa fa-map-marker"></i> ' + esc(lokasi) : '') + '</div></div>' +
                    '<div>' + labelStatusAnalisis(c.status_analisis) + '</div></div></div>';

                // ----- Email, No HP, Website (dari tabel masing-masing) -----
                html += kartuKontak('fa-envelope-o', 'Email', 'email', emails);
                html += kartuKontak('fa-phone', 'No HP', 'telepon', phones);
                html += kartuKontak('fa-globe', 'Website', 'website', websites);

                // ----- Informasi umum -----
                var DAFTAR = [
                    ['nomor_excel', 'Nomor Excel'],
                    ['main_categories', 'Kategori Utama'],
                    ['sub_categories', 'Sub Kategori'],
                    ['sumber_data', 'Sumber Data'],
                    ['terakhir_dianalisis', 'Terakhir Dianalisis'],
                    ['wa_status', 'Status WhatsApp'],
                    ['wa_checked_at', 'WhatsApp Dicek Pada'],
                    ['website_status', 'Status Website'],
                    ['website_checked_at', 'Website Dicek Pada'],
                    ['jumlah_tidak_terkirim', 'Jumlah Tidak Terkirim']
                ];
                var PENUH = [
                    ['alamat', 'Alamat'],
                    ['keyword', 'Keyword'],
                    ['catatan', 'Catatan']
                ];
                // Sudah dirender di bagian lain / tidak perlu ditampilkan
                var dipakai = {};
                ['id_perusahaan', 'nama', 'nama_perusahaan', 'email', 'no_hp', 'nomor', 'website', 'kota_kabupaten', 'provinsi',
                    'status_analisis', 'maps_url', 'link_catalog', 'company_profile', 'produk_yang_dijual_auto', 'produk_perusahaan',
                    'created_at', 'updated_at', 'dibuat_pada', 'diperbarui_pada', 'last_check', 'kategori_id',
                    'unique_hash', 'password', 'api_key', 'status_email', 'detail_email', 'email_dicek_pada'
                ].forEach(function(k) {
                    dipakai[k] = true;
                });

                var umum = '';
                DAFTAR.forEach(function(d) {
                    dipakai[d[0]] = true;
                    if (!(d[0] in c) || kosong(c[d[0]])) return;
                    umum += kolomDetail(d[1], nilai(c[d[0]]), false);
                });
                umum += kolomDetail('Link Google Maps', tautan(c.maps_url, 'Buka peta'), false);
                umum += kolomDetail('Link Catalog', tautan(c.link_catalog, 'Buka katalog'), false);
                PENUH.forEach(function(d) {
                    dipakai[d[0]] = true;
                    if (!(d[0] in c) || kosong(c[d[0]])) return;
                    umum += kolomDetail(d[1], '<div style="white-space:pre-wrap">' + esc(c[d[0]]) + '</div>', true);
                });
                var dibuat = pertama(c, ['created_at', 'dibuat_pada']);
                var diubah = pertama(c, ['updated_at', 'diperbarui_pada']);
                if (dibuat) umum += kolomDetail('Dibuat Pada', esc(dibuat), false);
                if (diubah) umum += kolomDetail('Diperbarui Pada', esc(diubah), false);
                html += bagianDetail('fa-info-circle', 'Informasi Umum', '<div class="row">' + umum + '</div>');

                // ----- Company profile -----
                html += bagianDetail('fa-id-card-o', 'Company Profile', blokTeks(c.company_profile, 'Tidak ada company profile.'));

                // ----- Produk (dari tabel produk; cadangan: ringkasan hasil AI) -----
                var merekById = {};
                (res.products || []).forEach(function(p) {
                    if (p && p.id_produk_perusahaan) merekById[p.id_produk_perusahaan] = p.brand;
                });
                var isiProduk = '<em class="kp-muted">Belum ada produk yang dianalisis.</em>';
                if (produk.length) {
                    var dariRingkasan = produk[0].asal === 'ringkasan';
                    isiProduk = '<div class="table-responsive"><table class="table table-bordered table-condensed" style="margin-bottom:0">' +
                        '<thead><tr><th style="width:40px">#</th><th>Nama Produk</th><th>English</th><th>Merek</th><th>MOQ</th><th>Harga EXW</th></tr></thead><tbody>';
                    produk.forEach(function(p, i) {
                        isiProduk += '<tr><td>' + (i + 1) + '</td><td>' + nilai(p.nama) + '</td><td>' + nilai(p.nama_en) +
                            '</td><td>' + nilai(merekById[p.id]) + '</td><td>' + nilai(p.moq) + '</td><td>' + nilai(p.harga_exw) + '</td></tr>';
                    });
                    isiProduk += '</tbody></table></div>';
                    if (dariRingkasan) {
                        isiProduk += '<div class="kp-small" style="margin-top:6px"><i class="fa fa-magic"></i> Diambil dari ringkasan hasil analisis (tabel produk masih kosong).</div>';
                    }
                }
                html += bagianDetail('fa-cubes', 'Produk (' + produk.length + ')', isiProduk);

                // ----- Data lain yang belum tampil (kolom baru otomatis ikut) -----
                var lain = '';
                Object.keys(c).forEach(function(k) {
                    if (dipakai[k] || kosong(c[k])) return;
                    lain += '<tr><td style="width:35%"><span class="kp-label" style="margin:0">' + esc(k) + '</span></td><td style="word-break:break-word">' + esc(c[k]) + '</td></tr>';
                });
                if (lain) {
                    html += bagianDetail('fa-th-list', 'Data Lainnya',
                        '<div class="table-responsive"><table class="table table-bordered table-condensed" style="margin-bottom:0"><tbody>' + lain + '</tbody></table></div>');
                }

                // ----- Riwayat analisis -----
                if (res.history && res.history.length) {
                    var riwayat = res.history.map(function(h) {
                        var ok = h.status === 'sukses';
                        return '<div class="dt-hist"><div style="display:flex;justify-content:space-between;gap:8px">' +
                            '<span class="kp-muted">' + nilai(h.waktu_analisis) + '</span>' +
                            '<span class="kp-badge ' + (ok ? 'kp-badge-success' : 'kp-badge-danger') + '">' + (ok ? 'Sukses' : 'Gagal') + '</span></div>' +
                            (!kosong(h.confidence) ? '<div class="kp-small">Confidence: ' + esc(h.confidence) + '</div>' : '') +
                            (!kosong(h.pesan_error) ? '<div class="text-danger">' + esc(h.pesan_error) + '</div>' : '') + '</div>';
                    }).join('');
                    html += bagianDetail('fa-history', 'Riwayat Analisis (' + res.history.length + ')', riwayat);
                }

                // ----- Sumber informasi -----
                var sumber = '<span class="kp-muted kp-small">Belum ada riwayat pengambilan sumber.</span>';
                if (res.sources && res.sources.length) {
                    sumber = res.sources.map(function(s) {
                        var ok = s.status_pengambilan === 'sukses';
                        return '<div class="dt-hist">' +
                            '<div style="display:flex;justify-content:space-between"><strong>' + esc((s.jenis_sumber || '').toUpperCase()) + '</strong>' +
                            '<span class="kp-badge ' + (ok ? 'kp-badge-success' : 'kp-badge-danger') + '">' + (ok ? 'Sukses' : 'Gagal') + '</span></div>' +
                            (s.url_sumber ? '<div class="kp-muted" style="word-break:break-all">' + tautan(s.url_sumber) + '</div>' : '') +
                            (s.pesan_error ? '<div class="text-danger">' + esc(s.pesan_error) + '</div>' : '') + '</div>';
                    }).join('');
                }
                html += bagianDetail('fa-link', 'Status Sumber Informasi', sumber);

                html += '</div>';
                $body.html(html);
            })
            .catch(function(e) {
                $body.html('<div class="alert alert-danger">Kesalahan jaringan: ' + esc(e.message) + '</div>');
            });
    }

    // ---------- Import semua ----------
    function openImportAllModal() {
        $('#importAllLoading').show();
        $('#importAllContent').hide();
        $('#btnExecuteImportAll').prop('disabled', true);
        $('#modalImportAll').modal('show');

        fetch(BASE + '/import-preview', {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(function(r) {
                return r.json();
            })
            .then(function(res) {
                updateCsrf(res);
                if (!res.success) {
                    alert(res.error || 'Gagal memuat preview data import.');
                    $('#modalImportAll').modal('hide');
                    return;
                }

                $('#prevEligibleCompany').text(res.akan_diimpor.perusahaan);
                $('#prevEligibleProduct').text(res.akan_diimpor.produk);
                $('#prevNewSupplier').text(res.akan_diimpor.supplier_baru);
                $('#prevExistingSupplier').text(res.akan_diimpor.supplier_sudah_ada);
                $('#prevSkippedTotal').text(res.dilewati.total);

                var $b = $('#prevSkippedBreakdown').empty();
                (res.dilewati.breakdown || []).forEach(function(it) {
                    $b.append('<div class="kp-row"><span>' + esc(it.label) + '</span><span class="kp-badge">' + esc(it.count) + '</span></div>');
                });

                $('#importAllLoading').hide();
                $('#importAllContent').show();
                $('#btnExecuteImportAll').prop('disabled', !(res.akan_diimpor.perusahaan > 0));
            })
            .catch(function(e) {
                alert('Kesalahan jaringan: ' + e.message);
                $('#modalImportAll').modal('hide');
            });
    }

    function executeImportAll() {
        var $btn = $('#btnExecuteImportAll');
        if (!confirm('Mulai import keseluruhan ke Portal Supplier sekarang?')) return;
        var label = '<i class="fa fa-upload"></i> Konfirmasi &amp; Mulai Import Semua';
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Mengimpor data... harap tunggu');

        fetch(BASE + '/import-all', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfHash
                },
                body: postData()
            })
            .then(function(r) {
                return r.json();
            })
            .then(function(res) {
                updateCsrf(res);
                $btn.prop('disabled', false).html(label);
                $('#modalImportAll').modal('hide');
                if (!res.success) {
                    alert(res.error || 'Gagal menjalankan import semua');
                    return;
                }
                showImportResult('Ringkasan Hasil Import Semua', res.summary, false);
            })
            .catch(function(e) {
                $btn.prop('disabled', false).html(label);
                alert('Kesalahan jaringan: ' + e.message);
            });
    }

    // ---------- Import satu perusahaan ----------
    $(document).on('click', '.btn-import-supplier', function(e) {
        e.preventDefault();
        var d = this.dataset;
        var n = parseInt(d.products || '0', 10);
        if (n === 0 || ['sukses', 'manual'].indexOf(d.status) === -1) {
            alert('Perusahaan "' + d.name + '" belum memiliki daftar produk hasil analisis yang valid, atau statusnya belum Sukses / Koreksi Manual.');
            return;
        }
        importSingle(d.id, d.name, n);
    });

    function importSingle(id, name, n) {
        if (!confirm('Import perusahaan "' + name + '" (' + n + ' produk) ke direktori Supplier sekarang?')) return;

        $('#modalImportResultTitle').html('<i class="fa fa-truck text-primary"></i> Mengimpor: ' + esc(name));
        $('#modalImportResultBody').html('<div class="text-center kp-muted" style="padding:24px"><i class="fa fa-spinner fa-spin fa-2x"></i><div style="margin-top:8px">Memproses import perusahaan dan produk...</div></div>');
        $('#modalImportResultFooter').html('<button type="button" class="btn kp-btn kp-btn-secondary" disabled>Harap tunggu...</button>');
        $('#modalImportResult').modal('show');

        fetch(BASE + '/import-single/' + id, {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfHash
                },
                body: postData()
            })
            .then(function(r) {
                return r.json();
            })
            .then(function(res) {
                updateCsrf(res);
                showImportResult('Hasil Import: ' + name, res, true);
            })
            .catch(function(e) {
                $('#modalImportResultBody').html('<div class="alert alert-danger">Kesalahan jaringan: ' + esc(e.message) + '</div>');
                $('#modalImportResultFooter').html('<button type="button" class="btn kp-btn kp-btn-secondary" data-dismiss="modal">Tutup</button>');
            });
    }

    function box(label, val, cls) {
        return '<div class="col-md-3 col-xs-6"><div class="kp-box"><div class="kp-small">' + label + '</div><div class="n ' + cls + '">' + esc(val) + '</div></div></div>';
    }

    function tabel(judul, rows, colA, colB, cls) {
        if (!rows || !rows.length) return '';
        return '<h5 class="' + cls + '" style="margin-top:14px"><strong>' + judul + ' (' + rows.length + ')</strong></h5>' +
            '<div class="table-responsive" style="max-height:180px;overflow-y:auto"><table class="table table-bordered table-condensed" style="font-size:12.5px">' +
            '<thead><tr><th>Perusahaan</th><th>' + colA + '</th></tr></thead><tbody>' +
            rows.map(function(r) {
                return '<tr><td>' + esc(r.nama) + '</td><td>' + esc(r[colB]) + '</td></tr>';
            }).join('') +
            '</tbody></table></div>';
    }

    function showImportResult(title, d, single) {
        $('#modalImportResultTitle').html('<i class="fa fa-list-alt text-success"></i> ' + esc(title));
        var closeBtn = '<button type="button" class="btn kp-btn kp-btn-secondary" data-dismiss="modal">Tutup</button>';
        var doneBtn = '<button type="button" class="btn kp-btn kp-btn-primary" onclick="location.reload()"><i class="fa fa-check"></i> Selesai &amp; Refresh</button>';
        var body, footer = closeBtn;

        if (single) {
            if (d.success) {
                body = '<div class="alert alert-success kp-alert"><i class="fa fa-check-circle"></i> ' + esc(d.message) + '</div>' +
                    '<p>' + (d.is_new_supplier ?
                        '<span class="kp-badge kp-badge-success">Supplier baru dibuat</span>' :
                        '<span class="kp-badge kp-badge-info">Supplier sudah terdaftar (data dipertahankan)</span>') + '</p>' +
                    '<div class="row">' + box('Produk ditambahkan', d.products_added, 'text-success').replace('col-md-3', 'col-md-6') +
                    box('Produk dilewati (sudah ada)', d.products_skipped, 'text-muted').replace('col-md-3', 'col-md-6') + '</div>';
                footer = doneBtn;
            } else if (d.is_skipped) {
                body = '<div class="alert alert-warning kp-alert"><strong><i class="fa fa-warning"></i> Perusahaan dilewati</strong><div>' + esc(d.reason || d.message) + '</div></div>' +
                    '<div class="kp-muted kp-small">Hanya perusahaan berstatus Sukses atau Koreksi Manual dengan minimal 1 produk yang dapat diimpor.</div>';
            } else {
                body = '<div class="alert alert-danger kp-alert"><strong><i class="fa fa-times-circle"></i> Import gagal</strong><div>' + esc(d.message || d.error || 'Terjadi kesalahan.') + '</div>' +
                    (d.error ? '<div class="kp-small" style="margin-top:6px">Pesan error: ' + esc(d.error) + '</div>' : '') + '</div>';
            }
        } else {
            body = '<div class="row">' +
                box('Supplier baru', d.supplier_baru, 'text-success') +
                box('Supplier terhubung', d.supplier_sudah_ada, 'text-info') +
                box('Produk ditambahkan', d.produk_ditambahkan, 'text-primary') +
                box('Produk dilewati', d.produk_dilewati, 'text-muted') + '</div>' +
                tabel('Perusahaan dilewati', d.dilewati, 'Alasan', 'alasan', 'text-muted') +
                tabel('Perusahaan gagal', d.gagal, 'Pesan error', 'pesan', 'text-danger');
            footer = doneBtn;
        }

        $('#modalImportResultBody').html(body);
        $('#modalImportResultFooter').html(footer);
        $('#modalImportResult').modal('show');
    }

    // ---------- Analisis AI per kontak ----------
    function azSet(state, title, sub, detailHtml) {
        var icons = {
            loading: '<i class="fa fa-spinner fa-spin"></i>',
            success: '<i class="fa fa-check-circle"></i>',
            error: '<i class="fa fa-times-circle"></i>'
        };
        $('#azIcon').attr('class', 'az-icon is-' + state).html(icons[state]);
        $('#azTitle').text(title);
        $('#azSub').text(sub || '');
        $('#azDetail').html(detailHtml || '');
        $('#azFooter').toggle(state !== 'loading');
    }

    function azBadge(status, perluDiperiksa) {
        if (perluDiperiksa) return '<span class="kp-badge kp-badge-warning"><i class="fa fa-clock-o"></i> Perlu diperiksa</span>';
        switch (status) {
            case 'sukses':
                return '<span class="kp-badge kp-badge-success"><i class="fa fa-check"></i> Sukses</span>';
            case 'gagal':
                return '<span class="kp-badge kp-badge-danger"><i class="fa fa-times"></i> Gagal</span>';
            case 'tanpa_produk':
                return '<span class="kp-badge"><i class="fa fa-ban"></i> Tanpa produk</span>';
            case 'sumber_tidak_ada':
                return '<span class="kp-badge kp-badge-warning"><i class="fa fa-question"></i> Sumber kosong</span>';
            default:
                return '<span class="kp-badge kp-badge-warning"><i class="fa fa-clock-o"></i> Belum</span>';
        }
    }

    function azLogs(logs) {
        if (!logs || !logs.length) return '';
        return '<div class="az-logs">' + logs.map(function(l) {
            return '<div>&rsaquo; ' + esc(l) + '</div>';
        }).join('') + '</div>';
    }

    $(document).on('click', '.btn-analisis-ai', function() {
        var $btn = $(this);
        if ($btn.prop('disabled')) return;

        var $tr = $btn.closest('tr');
        var nama = $btn.data('nama') || '';

        $btn.prop('disabled', true);
        azSet('loading', 'Menganalisis...', nama ? 'Perusahaan: ' + nama : 'Mohon tunggu, proses bisa memakan waktu.');
        $('#modalAnalisis').modal('show');

        var body = new URLSearchParams();
        body.append(csrfTokenName, csrfHash);

        fetch($btn.data('url'), {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfHash,
                    'Accept': 'application/json'
                },
                body: body
            })
            .then(function(r) {
                return r.json().catch(function() {
                    throw new Error('Server mengembalikan status ' + r.status + ' (bukan JSON).');
                });
            })
            .then(function(json) {
                updateCsrf(json);

                // ----- GAGAL -----
                if (!json.success) {
                    var alasan = json.error || 'Analisis gagal.';
                    var detail = '<div class="az-error-box"><strong>Penyebab:</strong><br>' + esc(alasan) + '</div>' + azLogs(json.logs);
                    azSet('error', 'Analisis Gagal', nama, detail);
                    return;
                }

                // ----- SUKSES -----
                var isi, judul = 'Analisis Berhasil',
                    sub = nama;
                if (json.skipped) {
                    judul = 'Dilewati';
                    isi = '<div class="az-result">' + esc(json.message) + '</div>';
                } else if (json.no_product) {
                    isi = '<div class="az-result">AI menyimpulkan: tidak ada produk fisik yang dijual.</div>';
                } else {
                    isi = '<div class="az-result">' + esc(json.formatted_text || 'Tidak ada hasil.') + '</div>';
                    if (typeof json.produk_total !== 'undefined') {
                        isi += '<div class="kp-small" style="margin-top:8px"><i class="fa fa-database"></i> ' +
                            esc(json.produk_tersimpan) + ' produk baru masuk ke data produk perusahaan, ' +
                            esc(json.produk_dilewati) + ' sudah ada (total ' + esc(json.produk_total) + ').</div>';
                    }
                }
                if (json.is_perlu_diperiksa) {
                    judul = 'Selesai, Perlu Diperiksa';
                }
                azSet('success', judul, sub, isi + azLogs(json.logs));

                // ----- Perbarui baris tabel langsung -----
                $tr.find('.js-status').html(azBadge(json.status_kode || json.status, json.is_perlu_diperiksa));

                var teks = json.formatted_text || '';
                $tr.find('.js-produk').html(
                    teks ? '<div class="kp-produk">' + esc(teks) + '</div>' :
                    '<span class="kp-muted"><em>Belum ada hasil analisis.</em></span>'
                );
            })
            .catch(function(err) {
                azSet('error', 'Analisis Gagal', nama,
                    '<div class="az-error-box"><strong>Penyebab:</strong><br>' + esc(err.message || 'Kesalahan jaringan.') + '</div>');
            })
            .finally(function() {
                $btn.prop('disabled', false);
            });
    });

    // ---------- Analisis AI massal (tombol "Analisis data") ----------
    var AM_QUEUE = '<?= site_url('analisis-ai/antrean') ?>';
    var AM_PROSES = '<?= site_url('analisis-ai/proses') ?>';
    var amJalan = false, amStop = false, amQueue = [], amC = {};

    function amDicentang() {
        return $('.row-select:checked').map(function() { return this.value; }).get();
    }

    function amLog(teks, err) {
        var $l = $('#amLog');
        $l.append('<div' + (err ? ' style="color:#842029"' : '') + '>&rsaquo; ' + esc(teks) + '</div>');
        $l.scrollTop($l[0].scrollHeight);
    }

    function amTampil() {
        $('#amOk').text(amC.ok); $('#amNop').text(amC.nop); $('#amSkip').text(amC.skip);
        $('#amFail').text(amC.fail); $('#amProduk').text(amC.produk);
        var persen = amQueue.length ? Math.round(amC.selesai / amQueue.length * 100) : 0;
        $('#amBar').css('width', persen + '%').text(persen + '%');
    }

    function amSelesai(pesan) {
        amJalan = false;
        $('#amStop').hide();
        $('#amTutup').prop('disabled', false).text(amC.selesai > 0 ? 'Tutup & muat ulang' : 'Tutup');
        $('#amMulai').hide();
        $('#amSub').text(pesan || ('Selesai: ' + amC.selesai + ' dari ' + amQueue.length + ' perusahaan diproses.'));
        $('#amBar').removeClass('active progress-bar-striped');
    }

    $('#modalAnalisisMassal').on('show.bs.modal', function() {
        if (amJalan) return;
        var n = amDicentang().length;
        $('#amCntSel').text(n);
        $('#amModeSel').prop('disabled', n === 0);
        $('input[name=amMode][value=' + (n > 0 ? 'selected' : 'pending') + ']').prop('checked', true);
        $('#amPilihan').show(); $('#amProses').hide(); $('#amLog').empty();
        $('#amMulai').show().prop('disabled', false); $('#amStop').hide();
        $('#amTutup').prop('disabled', false).text('Tutup');
        amC = {ok: 0, nop: 0, skip: 0, fail: 0, produk: 0, selesai: 0}; amQueue = []; amTampil();
    });

    $('#modalAnalisisMassal').on('hidden.bs.modal', function() {
        if (amC.selesai > 0) location.reload();
    });

    $('#amStop').on('click', function() {
        amStop = true;
        $(this).prop('disabled', true);
        $('#amSub').text('Menghentikan setelah perusahaan ini selesai...');
    });

    $('#amMulai').on('click', function() {
        if (amJalan) return;
        var mode = $('input[name=amMode]:checked').val();
        if (!mode) return;
        if (mode === 'all' && !confirm('Analisis ulang SEMUA perusahaan? Ini memakai kuota AI dan bisa lama.')) return;

        var url = AM_QUEUE + '?mode=' + encodeURIComponent(mode);
        if (mode === 'selected') url += '&ids=' + encodeURIComponent(amDicentang().join(','));

        amJalan = true; amStop = false;
        amC = {ok: 0, nop: 0, skip: 0, fail: 0, produk: 0, selesai: 0};
        $('#amPilihan').hide(); $('#amProses').show(); $('#amLog').empty();
        $('#amMulai').hide(); $('#amStop').show().prop('disabled', false);
        $('#amTutup').prop('disabled', true);
        $('#amBar').addClass('progress-bar-striped active');
        $('#amSub').text('Memuat antrean...');

        fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
            .then(function(r) { return r.json(); })
            .then(function(j) {
                if (!j.success) { amLog(j.message || 'Gagal memuat antrean.', true); amSelesai('Dibatalkan.'); return; }
                amQueue = j.queue || [];
                if (!amQueue.length) { amSelesai('Tidak ada perusahaan yang perlu dianalisis.'); return; }
                amTampil();
                amLangkah(0);
            })
            .catch(function(e) { amLog(e.message || 'Kesalahan jaringan.', true); amSelesai('Dibatalkan.'); });
    });

    function amLangkah(i) {
        if (amStop) { amSelesai('Dihentikan. ' + amC.selesai + ' dari ' + amQueue.length + ' diproses.'); return; }
        if (i >= amQueue.length) { amSelesai(); return; }

        var c = amQueue[i];
        $('#amSub').text('(' + (i + 1) + '/' + amQueue.length + ') Menganalisis: ' + (c.nama_perusahaan || ('#' + c.id)));

        var body = new URLSearchParams();
        body.append('id', c.id);
        body.append(csrfTokenName, csrfHash);

        var lanjut = true;
        fetch(AM_PROSES, {
                method: 'POST',
                headers: {'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrfHash, 'Accept': 'application/json'},
                body: body
            })
            .then(function(r) {
                return r.json().catch(function() { throw new Error('Server mengembalikan status ' + r.status + ' (bukan JSON).'); });
            })
            .then(function(json) {
                updateCsrf(json);
                var nama = c.nama_perusahaan || ('#' + c.id);
                amC.selesai++;

                if (!json.success) {
                    amC.fail++;
                    amLog(nama + ': ' + (json.error || 'gagal'), true);
                    if (json.quota_exceeded) { lanjut = false; amLog('Kuota AI habis, antrean dihentikan.', true); }
                } else if (json.skipped) {
                    amC.skip++; amLog(nama + ': sumber kosong, dilewati');
                } else if (json.no_product) {
                    amC.nop++; amLog(nama + ': tidak ada produk fisik');
                } else {
                    amC.ok++;
                    amC.produk += parseInt(json.produk_tersimpan || 0, 10);
                    amLog(nama + ': ' + (json.produk_tersimpan || 0) + ' produk baru (total ' + (json.produk_total || 0) + ')');
                }

                // perbarui baris di tabel bila perusahaan ini tampil di halaman
                var $tr = $('tr[data-id="' + c.id + '"]');
                if ($tr.length) {
                    $tr.find('.js-status').html(azBadge(json.status_kode || json.status, json.is_perlu_diperiksa));
                    if (json.success && !json.skipped) {
                        var teks = json.formatted_text || '';
                        $tr.find('.js-produk').html(teks ? '<div class="kp-produk">' + esc(teks) + '</div>' :
                            '<span class="kp-muted"><em>Belum ada hasil analisis.</em></span>');
                    }
                }
            })
            .catch(function(err) {
                amC.selesai++; amC.fail++;
                amLog((c.nama_perusahaan || ('#' + c.id)) + ': ' + (err.message || 'kesalahan jaringan'), true);
            })
            .finally(function() {
                amTampil();
                if (!lanjut) { amSelesai('Dihentikan: kuota AI habis.'); return; }
                setTimeout(function() { amLangkah(i + 1); }, 1500);
            });
    }
</script>
<?= $this->endSection() ?>