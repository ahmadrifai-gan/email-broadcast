<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */
$routes->get('/', 'DashboardController::index');

$routes->group('kategori-template-email', function ($routes) {
    $routes->get('/',              'KategoriController::index');
    $routes->post('store',         'KategoriController::store');
    $routes->post('update/(:num)', 'KategoriController::update/$1');
    $routes->post('delete/(:num)', 'KategoriController::delete/$1');
});

//Kontak
$routes->group('kontak', static function ($routes) {
    // Kontak (CRUD + import Excel)
    $routes->get('/',                'KontakController::index');
    $routes->post('simpan',          'KontakController::simpan');
    $routes->post('perbarui/(:num)', 'KontakController::perbarui/$1');
    $routes->post('hapus/(:num)',    'KontakController::hapus/$1');
    $routes->post('import',          'KontakController::import');
    $routes->get('template',         'KontakController::template');

    // Perusahaan (detail, hapus massal, import ke supplier)
    $routes->get('detail/(:num)',         'KontakController::detail/$1');
    $routes->post('bulk-delete',          'KontakController::bulkDelete');
    $routes->get('import-preview',        'KontakController::importPreview');
    $routes->post('import-single/(:num)', 'KontakController::importSingle/$1');
    $routes->post('import-all',           'KontakController::importAll');
    $routes->post('cek-email/(:num)', 'KontakController::cekEmail/$1');
    $routes->get('cek-semua-email', 'KontakController::cekSemuaEmail');
    $routes->post('ubah-email',   'KontakController::ubahEmailUtama');
    $routes->post('ubah-website', 'KontakController::ubahWebsiteUtama');
});

$routes->group('template-email', ['namespace' => 'App\Controllers'], function ($routes) {
    $routes->get('/',              'TemplateController::index');
    $routes->get('tambah',         'TemplateController::tambah');
    $routes->post('store',         'TemplateController::store');
    $routes->get('edit/(:num)',    'TemplateController::edit/$1');
    $routes->post('update/(:num)', 'TemplateController::update/$1');
    $routes->post('delete/(:num)', 'TemplateController::delete/$1');
    $routes->post('cek-spam-sistem', 'TemplateController::cekSpamSistem');
    $routes->post('cek-spam-ai',     'TemplateController::cekSpamAI');
    $routes->post('upload-gambar', 'TemplateController::uploadGambar');
});

$routes->group('kirim-email', function ($routes) {
    $routes->get('/',                   'KirimEmailController::index');
    $routes->get('buat',                'KirimEmailController::buat');
    $routes->post('simpan',             'KirimEmailController::simpan');
    $routes->get('detail/(:num)',       'KirimEmailController::detail/$1');
    $routes->post('proses/(:num)',      'KirimEmailController::proses/$1');
    $routes->post('proses-terjadwal',   'KirimEmailController::prosesTerjadwal');
    $routes->get('cron/(:segment)',     'KirimEmailController::cron/$1');   // dipanggil cron eksternal (GET)
    $routes->post('kirim-ulang/(:num)', 'KirimEmailController::kirimUlang/$1');
    $routes->post('jeda/(:num)',        'KirimEmailController::jeda/$1');
    $routes->post('lanjut/(:num)',      'KirimEmailController::lanjut/$1');
    $routes->post('batal/(:num)',       'KirimEmailController::batal/$1');
    $routes->post('hapus/(:num)',       'KirimEmailController::hapus/$1');
});


$routes->get('smtp',                   'SmtpSettingsController::index');
$routes->get('smtp/create',            'SmtpSettingsController::create');
$routes->post('smtp',                  'SmtpSettingsController::store');
$routes->get('smtp/(:num)/edit',       'SmtpSettingsController::edit/$1');
$routes->post('smtp/(:num)',           'SmtpSettingsController::update/$1');
$routes->get('smtp/(:num)/activate',   'SmtpSettingsController::activate/$1');
$routes->get('smtp/(:num)/delete',     'SmtpSettingsController::delete/$1');
$routes->post('smtp/(:num)/test',      'SmtpSettingsController::test/$1');

$routes->group('riwayat-pengiriman', function ($routes) {
    $routes->get('/', 'RiwayatPengirimanController::index');
});

$routes->group('kategori', static function ($routes) {
    $routes->get('/', 'KategoriKontakController::index');
    $routes->post('simpan', 'KategoriKontakController::simpan');
    $routes->post('perbarui/(:num)', 'KategoriKontakController::perbarui/$1');
    $routes->post('hapus/(:num)', 'KategoriKontakController::hapus/$1');
});

$routes->get('laporan-smtp-kuota', 'LaporanSmtpController::index');
$routes->get('laporan-template', 'LaporanTemplateController::index');

// Rute untuk Laporan Ringkasan Kampanye
$routes->get('laporan/ringkasan-kampanye', 'RingkasanKampanyeController::ringkasanKampanye');
$routes->get('laporan/ringkasan-kampanye/export', 'RingkasanKampanyeController::exportRingkasanKampanye');

// Rute untuk Laporan Penerima & Kontak
$routes->get('laporan/penerima-kontak', 'PenerimaKontakController::penerimaKontak');
$routes->get('laporan/penerima-kontak/export/(:segment)', 'PenerimaKontakController::exportPenerimaKontak/$1');

// Laporan Per Kampanye — HARUS sebelum route lain yang mungkin konflik
$routes->get('laporan/per-kampanye',                   'PerKampanyeController::index');
$routes->get('laporan/per-kampanye/export/(:segment)', 'PerKampanyeController::export/$1');

// --------------------------------------------------------------------
// Extractor Routes
// --------------------------------------------------------------------
// Extractor Routes
// --- ROUTE UNTUK EXTRACTOR ---


$routes->group('extractor', ['namespace' => 'App\Controllers'], static function ($routes) {
    $routes->get('/',     'Extractor::index');   // halaman Data & Hasil Email (ada tombol "Cari Email")
    $routes->get('cari',  'Extractor::cari');    // halaman proses Cari Email
    $routes->get('detail/(:num)', 'Extractor::detail/$1');   // halaman DETAIL proses (progres, token per batch, hasil)

    $routes->group('api', static function ($routes) {
        $routes->get('ringkasan', 'Extractor::ringkasan');
        $routes->get('kontak',    'Extractor::kontak');          // ?check=all|fresh|stale
        $routes->get('kontak/(:num)', 'Extractor::kontakDetail/$1'); // email + no HP + website satu kontak
        $routes->get('hasil',     'Extractor::hasil');
        $routes->get('riwayat',   'Extractor::riwayat');
        $routes->get('items',     'Extractor::items');
        $routes->get('jobs',          'Extractor::daftarJob');      // riwayat proses
        $routes->get('detail/(:num)', 'Extractor::detailData/$1');  // data halaman detail (?items=1 untuk daftar kontak)
        $routes->get('status',    'Extractor::status');
        $routes->post('start',    'Extractor::start');
        $routes->post('stop',     'Extractor::stop');
        $routes->post('test',     'Extractor::test');
        $routes->post('models',   'Extractor::models');
        $routes->post('pakai',    'Extractor::pakai');
    });
});

// --------------------------------------------------------------------
// Data Kontak: CRUD Email, No HP, dan Website (masing-masing MVC sendiri)
// Bisa dibuka lewat  /data-kontak/email  maupun  /data_kontak/email
// --------------------------------------------------------------------
foreach (['data-kontak', 'data_kontak'] as $prefix) {
    $routes->group($prefix, ['namespace' => 'App\Controllers'], static function ($routes) {

        $routes->group('email', static function ($routes) {
            $routes->get('/',                'DataEmail::index');
            $routes->get('data',             'DataEmail::data');
            $routes->post('simpan',          'DataEmail::simpan');
            $routes->post('perbarui/(:num)', 'DataEmail::perbarui/$1');
            $routes->post('hapus/(:num)',    'DataEmail::hapus/$1');
        });

        $routes->group('telepon', static function ($routes) {
            $routes->get('/',                'DataTelepon::index');
            $routes->get('data',             'DataTelepon::data');
            $routes->post('simpan',          'DataTelepon::simpan');
            $routes->post('perbarui/(:num)', 'DataTelepon::perbarui/$1');
            $routes->post('hapus/(:num)',    'DataTelepon::hapus/$1');
        });

        $routes->group('website', static function ($routes) {
            $routes->get('/',                'DataWebsite::index');
            $routes->get('data',             'DataWebsite::data');
            $routes->post('simpan',          'DataWebsite::simpan');
            $routes->post('perbarui/(:num)', 'DataWebsite::perbarui/$1');
            $routes->post('hapus/(:num)',    'DataWebsite::hapus/$1');
        });
    });
}

$routes->group('scrapper', function ($routes) {
    $routes->get('/', 'Travel::index');
    $routes->post('scrape', 'Travel::scrape');
    $routes->get('edit-data', 'Travel::editData');
    $routes->get('edit-data/(:segment)', 'Travel::editDataKeyword/$1');
    $routes->get('edit/(:num)', 'Travel::edit/$1');
    $routes->post('update/(:num)', 'Travel::update/$1');
    $routes->get('delete/(:num)', 'Travel::delete/$1');
    $routes->get('export-excel/(:segment)', 'Travel::exportExcel/$1');


    // Fitur cek status
    $routes->post('check-website/(:num)', 'Travel::checkWebsite/$1');
    $routes->post('check-website-bulk', 'Travel::checkWebsiteBulk');
    $routes->post('check-wa/(:num)', 'Travel::checkWaNumber/$1');
    $routes->post('check-wa-bulk', 'Travel::checkWaNumberBulk');


    // Fitur import ke kontak
    $routes->get('import-ke-kontak', 'Travel::importKeKontak');
});

$routes->group('import-excel',  function ($routes) {
    $routes->get('/',         'ImportExcel::index');
    $routes->post('preview',  'ImportExcel::preview');
    $routes->post('process',  'ImportExcel::process');
    $routes->post('from-tei', 'ImportExcel::importFromTei');
});

$routes->group('pengaturan', function ($routes) {

    $routes->get('/', 'PengaturanAI::index');

    $routes->post('save', 'PengaturanAI::save');

    $routes->post('test-connection', 'PengaturanAI::testConnection');
});

$routes->group('analisis-ai', function ($routes) {
    $routes->get('/', 'AnalisisAI::index');                 // halaman utama
    $routes->get('queue', 'AnalisisAI::getQueue');          // ambil antrean
    $routes->post('process-one', 'AnalisisAI::processOne'); // proses 1 perusahaan
    $routes->post('kontak/(:num)', 'AnalisisAI::analisisKontak/$1');
    $routes->post('kontak/(:num)', 'AnalisisAI::analisisKontak/$1');
});
// Produk Perusahaan
$routes->get('data-kontak/produk-perusahaan', 'ProdukPerusahaan::index');
$routes->get('data-kontak/produk-perusahaan/create', 'ProdukPerusahaan::create');
$routes->post('data-kontak/produk-perusahaan/store', 'ProdukPerusahaan::store');
$routes->get('data-kontak/produk-perusahaan/edit/(:num)', 'ProdukPerusahaan::edit/$1');
$routes->post('data-kontak/produk-perusahaan/update/(:num)', 'ProdukPerusahaan::update/$1');
$routes->get('data-kontak/produk-perusahaan/delete/(:num)', 'ProdukPerusahaan::delete/$1');

$routes->group('scrapping', ['namespace' => 'App\Controllers'], static function ($routes) {
    $routes->options('(:any)', 'ScrappingController::options'); // DIUBAH: sebelumnya Scrapping::options

    $routes->get('/', 'ScrappingController::index'); // DIUBAH
    $routes->post('analyze', 'ScrappingController::analyze'); // DIUBAH
    $routes->post('init-extract/(:num)', 'ScrappingController::initExtract/$1'); // DIUBAH
    $routes->post('process-batch/(:num)', 'ScrappingController::processBatch/$1'); // DIUBAH
    $routes->post('resume/(:num)', 'ScrappingController::resume/$1'); // DIUBAH
    $routes->post('extract/(:num)', 'ScrappingController::extract/$1'); // DIUBAH
    $routes->get('status/(:num)', 'ScrappingController::status/$1'); // DIUBAH
    $routes->get('detail/(:num)', 'ScrappingController::detail/$1'); // DIUBAH
    $routes->get('download/(:num)', 'ScrappingController::download/$1'); // DIUBAH
    $routes->delete('delete/(:num)', 'ScrappingController::delete/$1'); // DIUBAH
    $routes->post('delete/(:num)', 'ScrappingController::delete/$1'); // DIUBAH
});
// $routes->group('perusahaan', static function ($routes) {
//     $routes->get('/',                     'Perusahaan::index');
//     $routes->get('detail/(:num)',         'Perusahaan::detail/$1');
//     $routes->post('delete/(:num)',        'Perusahaan::delete/$1');
//     $routes->post('bulk-delete',          'Perusahaan::bulkDelete');
//     $routes->post('import-single/(:num)', 'Perusahaan::importSingle/$1');
//     $routes->get('import-preview',        'Perusahaan::importPreview');
//     $routes->post('import-all',           'Perusahaan::importAll');
// });
// History Ekspor
// History Ekspor
$routes->get('data-kontak/history-ekspor', 'HistoryEkspor::index');
$routes->get('data-kontak/history-ekspor/create', 'HistoryEkspor::create');
$routes->post('data-kontak/history-ekspor/store', 'HistoryEkspor::store');
$routes->get('data-kontak/history-ekspor/edit/(:num)', 'HistoryEkspor::edit/$1');
$routes->post('data-kontak/history-ekspor/update/(:num)', 'HistoryEkspor::update/$1');
$routes->get('data-kontak/history-ekspor/delete/(:num)', 'HistoryEkspor::delete/$1');

$routes->get('extractor/auto',            'Extractor::auto');           // halaman menu Auto Extractor
$routes->get('extractor/api/auto',        'Extractor::autoStatus');     // pengaturan + status
$routes->post('extractor/api/auto',       'Extractor::autoSimpan');     // simpan pengaturan
$routes->post('extractor/api/auto/jalan', 'Extractor::autoJalan');      // pindai sekarang
// Tambahkan ke app/Config/Routes.php, DI SAMPING route analisis-ai yang sudah ada
// (samakan namespace/grup dengan route 'analisis-ai' Anda, mis. kalau ada group 'admin\analyzer', taruh di dalamnya):
// app/Config/Routes.php  -> ganti / tambahkan route analisis-ai berikut
// (hapus route analisis-ai lama yang mengarah ke 'admin\analyzer\AnalisisAI::...'):

$routes->get('analisis-ai',                'AnalisisAI::index');       // hanya mengarahkan ke halaman Data Kontak
$routes->get('analisis-ai/antrean',        'AnalisisAI::getQueue');    // daftar perusahaan yang akan dianalisis
$routes->post('analisis-ai/proses',        'AnalisisAI::processOne');  // analisis satu perusahaan (id lewat POST)
$routes->post('analisis-ai/kontak/(:num)', 'AnalisisAI::kontak/$1');   // tombol tongkat ajaib per baris