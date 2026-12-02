<?= $this->extend('layouts/main') ?>

<?= $this->section('title') ?>History Ekspor<?= $this->endSection() ?>
<?= $this->section('page_title') ?>History Ekspor<?= $this->endSection() ?>
<?= $this->section('page_subtitle') ?>Riwayat Ekspor Perusahaan<?= $this->endSection() ?>

<?= $this->section('breadcrumb') ?>
<li><a href="<?= base_url('/') ?>"><i class="fa fa-dashboard"></i> Home</a></li>
<li><a href="#">Data Kontak</a></li>
<li class="active">History Ekspor</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php /* Flash message ditampilkan lewat SweetAlert2 (lihat section scripts) */ ?>

<div class="box box-primary">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-ship"></i> Daftar History Ekspor</h3>
        <div class="box-tools pull-right">
            <a href="<?= base_url('data-kontak/history-ekspor/create') ?>" class="btn btn-primary btn-sm">
                <i class="fa fa-plus"></i> Tambah History Ekspor
            </a>
        </div>
    </div>
    <div class="box-body">
        <div class="table-responsive">
            <table id="eksporTable" class="table table-bordered table-striped table-hover" style="width:100%;">
                <thead>
                    <tr>
                        <th width="50">No</th>
                        <th width="70">ID</th>
                        <th>Negara Tujuan</th>
                        <th>Jumlah</th>
                        <th>Nilai Ekspor</th>
                        <th width="110">Status</th>
                        <th>Catatan</th>
                        <th width="120">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach (($ekspor ?? []) as $i => $row): ?>
                    <?php
                        $idEkspor = $row['id_history'] ?? null;
                        $status   = $row['status'] ?? '';
                        $cls      = 'default';
                        if ($status === 'selesai')         $cls = 'success';
                        elseif ($status === 'diproses')    $cls = 'warning';
                        elseif ($status === 'dibatalkan')  $cls = 'danger';
                    ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= esc($idEkspor ?? '-') ?></td>
                        <td><strong><?= esc($row['negara_tujuan'] ?? '-') ?></strong></td>
                        <td data-order="<?= (float) ($row['jumlah'] ?? 0) ?>">
                            <?= number_format((float) ($row['jumlah'] ?? 0), 2, ',', '.') ?>
                            <small class="text-muted"><?= esc($row['satuan'] ?? '') ?></small>
                        </td>
                        <td data-order="<?= (float) ($row['nilai_ekspor'] ?? 0) ?>">
                            Rp <?= number_format((float) ($row['nilai_ekspor'] ?? 0), 2, ',', '.') ?>
                        </td>
                        <td>
                            <span class="label label-<?= $cls ?>"><?= esc(ucfirst($status) ?: '-') ?></span>
                        </td>
                        <td><?= esc($row['catatan'] ?? '-') ?></td>
                        <td style="white-space:nowrap;">
                            <?php if ($idEkspor !== null): ?>
                                <a href="<?= base_url('data-kontak/history-ekspor/edit/' . $idEkspor) ?>"
                                   class="btn btn-warning btn-xs">
                                    <i class="fa fa-pencil"></i> Edit
                                </a>
                                <a href="<?= base_url('data-kontak/history-ekspor/delete/' . $idEkspor) ?>"
                                   class="btn btn-danger btn-xs" title="Hapus"
                                   data-swal-konfirmasi data-ikon="warning" data-bahaya="1"
                                   data-judul="Hapus history ekspor?"
                                   data-nama="<?= esc($row['negara_tujuan'] ?? '-', 'attr') ?>"
                                   data-teks="Data ekspor tujuan {nama} akan dihapus. Tindakan ini tidak dapat dibatalkan."
                                   data-ya="Ya, Hapus!" data-loading="Menghapus data...">
                                    <i class="fa fa-trash"></i>
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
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

/* DataTables dimuat otomatis bila layout belum menyediakannya */
const DT_CSS = 'https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap.min.css';
const DT_JS  = 'https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js';
const DT_BS  = 'https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap.min.js';

function muatScript(src) {
    return new Promise((ok, gagal) => {
        const s = document.createElement('script');
        s.src = src; s.onload = ok;
        s.onerror = () => gagal(new Error('Gagal memuat ' + src));
        document.head.appendChild(s);
    });
}
function muatCss(href) {
    if (document.querySelector('link[href="' + href + '"]')) return;
    const l = document.createElement('link');
    l.rel = 'stylesheet'; l.href = href;
    document.head.appendChild(l);
}

async function siapkanDataTables() {
    const $ = window.jQuery;
    if (!$) return false;
    if (!$.fn.DataTable) {
        try {
            muatCss(DT_CSS);
            await muatScript(DT_JS);
            await muatScript(DT_BS);
        } catch (e) {
            console.warn('[Ekspor] DataTables gagal dimuat:', e);
            return false;
        }
    }
    return true;
}

async function mulai() {
    AppSwal.flash(<?= json_encode($flashSwal, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>);

    if (await siapkanDataTables()) {
        window.jQuery('#eksporTable').DataTable({
            autoWidth: false,
            pageLength: 10,
            order: [],
            columnDefs: [
                { targets: 0, orderable: false, searchable: false },
                { targets: -1, orderable: false, searchable: false }
            ],
            drawCallback: function () {
                const api = this.api();
                api.column(0, { page: 'current' }).nodes().each(function (cell, i) {
                    cell.innerHTML = api.page.info().start + i + 1;
                });
            },
            language: {
                search: 'Cari:', lengthMenu: 'Tampilkan _MENU_ data',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data', zeroRecords: 'Tidak ada data yang cocok',
                emptyTable: 'Belum ada data history ekspor',
                paginate: { first: 'Pertama', last: 'Terakhir', next: 'Selanjutnya', previous: 'Sebelumnya' }
            }
        });
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mulai);
} else { mulai(); }

})();
</script>
<?= $this->endSection() ?>