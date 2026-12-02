<?= $this->extend('layouts/main') ?>

<?= $this->section('title') ?>Data Website<?= $this->endSection() ?>
<?= $this->section('page_title') ?>Data Website Perusahaan<?= $this->endSection() ?>
<?= $this->section('page_subtitle') ?>Satu perusahaan bisa punya banyak website; satu di antaranya menjadi website utama<?= $this->endSection() ?>

<?= $this->section('breadcrumb') ?>
<li><a href="<?= base_url('/') ?>"><i class="fa fa-dashboard"></i> Home</a></li>
<li><a href="#">Data Kontak</a></li>
<li class="active">Website</li>
<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap.min.css">
<style>
    .tbl td { vertical-align: middle !important; }
    .url-cell { max-width: 320px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-block; vertical-align: middle; }
    .btn-aksi { margin-right: 2px; }
    .box-tools .form-control { display: inline-block; width: auto; max-width: 300px; }
    .modal-header.bg-blue   { background-color: #3c8dbc; color: #fff; border-radius: 4px 4px 0 0; }
    .modal-header.bg-yellow { background-color: #f39c12; color: #fff; border-radius: 4px 4px 0 0; }
    .modal-header .close    { color: #fff; opacity: .8; text-shadow: none; }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php /* Notifikasi ditampilkan lewat SweetAlert2 (lihat section scripts) */ ?>

<div class="box box-primary">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-globe"></i> Daftar Website <span class="badge bg-yellow" id="cnt">0</span></h3>
        <div class="box-tools pull-right">
            <select id="fKontak" class="form-control input-sm">
                <option value="0">Semua perusahaan</option>
                <?php foreach ($opsi as $k): ?>
                    <option value="<?= (int) $k['id_perusahaan'] ?>" <?= (int) $kontakId === (int) $k['id_perusahaan'] ? 'selected' : '' ?>>
                        <?= esc(($k['nama_perusahaan'] ?: $k['nama']) ?: '(tanpa nama)') ?> · #<?= (int) $k['id_perusahaan'] ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-primary btn-sm" id="btnTambah">
                <i class="fa fa-plus"></i> Tambah Website
            </button>
        </div>
    </div>
    <div class="box-body">
        <div class="table-responsive">
            <table id="tbl" class="table table-bordered table-striped table-hover tbl" style="width:100%;">
                <thead>
                    <tr>
                        <th>Perusahaan</th>
                        <th>Website</th>
                        <th>Label</th>
                        <th class="text-center" width="90">Utama</th>
                        <th class="text-center" width="140">Terakhir dicek</th>
                        <th class="text-center" width="90">Aksi</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
        <p class="help-block">
            <i class="fa fa-info-circle"></i> Satu perusahaan boleh memiliki banyak website, tetapi hanya <strong>satu</strong> yang menjadi website utama.
        </p>
    </div>
</div>

<!-- ===== Modal tambah / ubah ===== -->
<div class="modal fade" id="mdl" tabindex="-1" role="dialog">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header bg-blue" id="mdlHeader">
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title"><i class="fa fa-globe"></i> <span id="mdlTitle">Tambah Website</span></h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="mKontak">Perusahaan</label>
                    <select id="mKontak" class="form-control">
                        <?php foreach ($opsi as $k): ?>
                            <option value="<?= (int) $k['id_perusahaan'] ?>"><?= esc(($k['nama_perusahaan'] ?: $k['nama']) ?: '(tanpa nama)') ?> · #<?= (int) $k['id_perusahaan'] ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="help-block" id="mKontakHint" style="display:none;">Perusahaan tidak bisa diganti saat mengubah data.</p>
                </div>
                <div class="form-group">
                    <label for="fUrl">Website <span class="text-danger">*</span></label>
                    <input type="text" id="fUrl" class="form-control" placeholder="https://perusahaan.co.id" maxlength="500" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="fLabel">Label <small class="text-muted">(opsional, mis. Toko online, Katalog)</small></label>
                    <input type="text" id="fLabel" class="form-control" maxlength="100" autocomplete="off">
                </div>
                <div class="checkbox">
                    <label><input type="checkbox" id="fPrimary"> Jadikan website utama perusahaan</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary" id="btnSimpan"><i class="fa fa-save"></i> Simpan</button>
            </div>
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

const API_BASE = '<?= base_url('data-kontak/website') ?>';
const CSRF     = { header: '<?= csrf_header() ?>', hash: '<?= csrf_hash() ?>' };
const NAMA     = 'Website';

/* DataTables dimuat otomatis bila layout belum menyediakannya */
const DT_CSS = 'https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap.min.css';
const DT_JS  = 'https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js';
const DT_BS  = 'https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap.min.js';

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

const LANG = {
    search: 'Cari:', lengthMenu: 'Tampilkan _MENU_ data',
    info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
    infoEmpty: 'Tidak ada data', infoFiltered: '(disaring dari _MAX_ data)',
    zeroRecords: 'Tidak ada data yang cocok', emptyTable: 'Belum ada data website',
    paginate: { first: 'Pertama', last: 'Terakhir', next: 'Selanjutnya', previous: 'Sebelumnya' }
};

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
            console.warn('[Website] DataTables gagal dimuat:', e);
            return false;
        }
    }
    return true;
}

/* ---------- API (JSON + CSRF) ---------- */
async function api(path, body) {
    const post = body !== undefined;
    const headers = { 'X-Requested-With': 'XMLHttpRequest' };
    if (post) {
        headers['Content-Type'] = 'application/json';
        if (CSRF.header && CSRF.hash) headers[CSRF.header] = CSRF.hash;
    }
    const res = await fetch(API_BASE + path, {
        method: post ? 'POST' : 'GET', headers,
        body: post ? JSON.stringify(body) : undefined
    });
    if (!res.ok) {
        let m = 'HTTP ' + res.status;
        try { m = (await res.json()).error || m; } catch (e) { /* abaikan */ }
        throw new Error(m);
    }
    return res.json();
}

/* ---------- sel tabel ---------- */
const kontakCell = (d, t, r) => {
    const main = r.nama_perusahaan || r.nama_kontak || '(tanpa nama)';
    if (t !== 'display') return main + ' ' + (r.nama_kontak || '');
    const sub = r.nama_perusahaan && r.nama_kontak ? '<br><small class="text-muted">' + esc(r.nama_kontak) + '</small>' : '';
    return '<strong>' + esc(main) + '</strong>' + sub;
};
const labelCell = (d, t) => t === 'display' ? (d ? esc(d) : '<span class="text-muted">—</span>') : (d || '');
const checkCell = (d, t) => {
    if (t !== 'display') return d || '';
    if (!d) return '<span class="text-muted">Manual / belum dicek</span>';
    const days = Math.floor((Date.now() - new Date(String(d).replace(' ', 'T')).getTime()) / 864e5);
    return '<span class="label label-' + (days < 30 ? 'success' : 'default') + '" title="' + esc(d) + '">'
         + (days <= 0 ? 'Hari ini' : days + ' hari lalu') + '</span>';
};
const yesCell = (d, t) => t === 'display'
    ? (Number(d) === 1 ? '<span class="label label-success"><i class="fa fa-check"></i> Ya</span>' : '<span class="text-muted">—</span>')
    : Number(d || 0);
const aksiCell = () =>
    '<button type="button" class="btn btn-xs btn-warning btn-aksi" data-act="edit" title="Ubah"><i class="fa fa-pencil"></i></button>' +
    '<button type="button" class="btn btn-xs btn-danger btn-aksi" data-act="hapus" title="Hapus"><i class="fa fa-trash"></i></button>';

async function mulai() {
    const $  = window.jQuery;
    const Sw = await AppSwal.muat();   // SweetAlert2 (null bila gagal dimuat)

    AppSwal.flash(<?= json_encode($flashSwal, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>);

    function notif(icon, title) {
        if (Sw) Sw.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, timerProgressBar: true, icon: icon, title: title });
    }
    function galat(judul, pesan, ikon) {
        if (Sw) return Sw.fire(judul, pesan, ikon || 'error');
        alert(judul + ': ' + pesan);
    }

    if (!(await siapkanDataTables())) {
        galat('Tabel gagal dimuat', 'DataTables tidak dapat dimuat. Periksa koneksi internet lalu muat ulang halaman.');
        return;
    }

    const dt = $('#tbl').DataTable({
        data: [], deferRender: true, autoWidth: false, order: [], pageLength: 10, language: LANG,
        columns: [
            { data: 'nama_perusahaan', render: kontakCell },
            { data: 'url', render: (d, t) => t === 'display'
                ? '<a class="url-cell" href="' + esc(d) + '" target="_blank" rel="noopener" title="' + esc(d) + '"><i class="fa fa-external-link"></i> ' + esc(d) + '</a>'
                : d },
            { data: 'label', render: labelCell },
            { data: 'is_primary', className: 'text-center', render: yesCell },
            { data: 'last_check', className: 'text-center', render: checkCell },
            { data: null, orderable: false, className: 'text-center', render: aksiCell }
        ]
    });

    /* ---------- muat data ---------- */
    async function load() {
        try {
            const id   = Number($('#fKontak').val() || 0);
            const rows = await api('/data' + (id > 0 ? '?id_perusahaan=' + id : ''));
            dt.clear().rows.add(rows).draw(false);
            $('#cnt').text(rows.length.toLocaleString('id-ID'));
        } catch (e) {
            galat('Gagal memuat data', e.message, 'error');
        }
    }
    $('#fKontak').on('change', load);

    /* ---------- form tambah / ubah ---------- */
    let editId = 0;   // 0 = tambah

    function openForm(row) {
        editId = row ? row.id_website : 0;
        $('#mdlTitle').text((row ? 'Ubah ' : 'Tambah ') + NAMA);
        $('#mdlHeader').toggleClass('bg-yellow', !!row).toggleClass('bg-blue', !row);
        $('#btnSimpan').toggleClass('btn-warning', !!row).toggleClass('btn-primary', !row);
        $('#mdl input[type=text], #mdl input[type=email]').val('');
        $('#fPrimary').prop('checked', false);
        if (row) {
            $('#mKontak').val(String(row.id_perusahaan)).prop('disabled', true);
            $('#mKontakHint').show();
            $('#fUrl').val(row.url || '');
            $('#fLabel').val(row.label || '');
            $('#fPrimary').prop('checked', Number(row.is_primary) === 1);
        } else {
            $('#mKontak').prop('disabled', false);
            $('#mKontakHint').hide();
            const f = Number($('#fKontak').val() || 0);
            if (f > 0) $('#mKontak').val(String(f));
        }
        $('#mdl').modal('show');
        setTimeout(function () { $('#fUrl').trigger('focus'); }, 300);
    }

    $('#btnTambah').on('click', function () { openForm(null); });

    $('#btnSimpan').on('click', async function () {
        const body = {
            url: $('#fUrl').val(),
            label: $('#fLabel').val(),
            is_primary: $('#fPrimary').is(':checked') ? 1 : 0
        };
        let path = '/simpan';
        if (editId) { path = '/perbarui/' + editId; }
        else        { body.id_perusahaan = Number($('#mKontak').val() || 0); }

        const $b = $(this).prop('disabled', true);
        try {
            await api(path, body);
            $('#mdl').modal('hide');
            notif('success', editId ? 'Data diperbarui' : 'Data ditambahkan');
            await load();
        } catch (e) {
            galat('Tidak bisa menyimpan', e.message, 'warning');
        } finally {
            $b.prop('disabled', false);
        }
    });
    $('#mdl').on('keydown', 'input', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); $('#btnSimpan').trigger('click'); }
    });

    /* ---------- ubah & hapus ---------- */
    $('#tbl').on('click', '[data-act]', async function () {
        const row = dt.row($(this).closest('tr')).data();
        if (!row) return;
        if ($(this).data('act') === 'edit') { openForm(row); return; }

        const ok = await AppSwal.konfirmasi({
            judul:  'Hapus website ini?',
            html:   '<b>' + esc(row.url) + '</b><br><small style="color:#667085;">' +
                    esc(row.nama_perusahaan || row.nama_kontak || '') + '</small><br>' +
                    '<small style="color:#667085;">Tindakan ini tidak dapat dibatalkan.</small>',
            ikon:   'warning',
            ya:     'Ya, Hapus!',
            bahaya: true
        });
        if (!ok) return;

        try {
            AppSwal.loading('Menghapus data...', 'Mohon tunggu sebentar.');
            await api('/hapus/' + row.id_website, {});
            AppSwal.tutup();
            notif('success', 'Data dihapus');
            await load();
        } catch (e) {
            AppSwal.tutup();
            galat('Gagal menghapus', e.message, 'error');
        }
    });

    load();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mulai);
} else { mulai(); }

})();
</script>
<?= $this->endSection() ?>