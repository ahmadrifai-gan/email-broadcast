<?php

namespace App\Controllers;

use App\Models\KategoriKontakModel;
use App\Models\KontakModel;
use App\Models\PerusahaanModel;
use App\Models\ProdukPerusahaanModel;
use App\Models\SumberAnalisisModel;
use App\Models\SupplierModel;
use App\Models\SupplierProductModel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class KontakController extends BaseController
{
    private const PER_HALAMAN    = 15;
    private const TABEL_KATEGORI = 'kategori';

    /**
     * Satu halaman: daftar kontak + kategori + status analisis + produk.
     */
    public function index()
    {
        $kontakModel   = new PerusahaanModel();
        $kategoriModel = new KategoriKontakModel();
        $tabelKategori = self::TABEL_KATEGORI;

        $cari          = trim((string) $this->request->getGet('cari'));
        $statusDipilih = trim((string) $this->request->getGet('status'));
        $kategori      = $this->request->getGet('kategori');
        $kategori      = ($kategori !== null && $kategori !== '') ? (int) $kategori : '';

        $kontakModel
            ->select("tb_perusahaan.*, {$tabelKategori}.nama AS kategori_nama, tb_perusahaan.produk_yang_dijual_auto AS produk_perusahaan")
            ->join($tabelKategori, "{$tabelKategori}.id_kategori = tb_perusahaan.kategori_id", 'left');

        if ($cari !== '') {
            $db     = \Config\Database::connect();
            $q      = $db->escape('%' . $cari . '%');
            $normal = KontakModel::normalNomor($cari);
            $qNomor = strlen($normal) >= 3 ? $db->escape('%' . $normal . '%') : null;

            $kontakModel->groupStart()
                ->like('tb_perusahaan.nama', $cari)
                ->orLike('tb_perusahaan.nama_perusahaan', $cari)
                ->orLike('tb_perusahaan.email', $cari)
                ->orLike('tb_perusahaan.no_hp', $cari)
                ->orLike('tb_perusahaan.kota_kabupaten', $cari)
                ->orLike('tb_perusahaan.provinsi', $cari)
                ->orLike('tb_perusahaan.main_categories', $cari)
                ->orLike('tb_perusahaan.sub_categories', $cari)
                ->orLike('tb_perusahaan.website', $cari)
                ->orLike('tb_perusahaan.produk_yang_dijual_auto', $cari)
                ->orWhere("EXISTS (SELECT 1 FROM tb_email_perusahaan x WHERE x.id_perusahaan = tb_perusahaan.id_perusahaan AND (x.email LIKE {$q} OR x.label LIKE {$q}))", null, false)
                ->orWhere("EXISTS (SELECT 1 FROM tb_kontak_perusahaan x WHERE x.id_perusahaan = tb_perusahaan.id_perusahaan AND (x.nomor LIKE {$q} OR x.label LIKE {$q}" . ($qNomor !== null ? " OR x.nomor_normal LIKE {$qNomor}" : '') . "))", null, false)
                ->orWhere("EXISTS (SELECT 1 FROM tb_website_perusahaan x WHERE x.id_perusahaan = tb_perusahaan.id_perusahaan AND (x.url LIKE {$q} OR x.host LIKE {$q}))", null, false)
                ->orWhere("EXISTS (SELECT 1 FROM tb_produk_perusahaan x WHERE x.id_perusahaan = tb_perusahaan.id_perusahaan AND (x.nama_produk LIKE {$q}))", null, false)
                ->groupEnd();
        }

        if ($kategori !== '') {
            $kontakModel->where('tb_perusahaan.kategori_id', $kategori);
        }
        if ($statusDipilih !== '') {
            $kontakModel->where('tb_perusahaan.status_analisis', $statusDipilih);
        }

        $kontak = $kontakModel->orderBy('tb_perusahaan.id_perusahaan', 'DESC')->paginate(self::PER_HALAMAN);
        $pager  = $kontakModel->pager;

        $produkModel = new ProdukPerusahaanModel();
        $relasi      = (new KontakModel())->relasiUntuk($kontak);
        foreach ($kontak as &$k) {
            $r = $relasi[(int) $k['id_perusahaan']] ?? [];
            $k['emails']       = $r['emails']   ?? [];
            $k['telepon']      = $r['telepon']  ?? [];
            $k['websites']     = $r['websites'] ?? [];
            $k['produk_items'] = $r['produk']   ?? [];

            try {
                $k['produk_list'] = $produkModel->getByPerusahaan((int) $k['id_perusahaan']);
            } catch (\Throwable $e) {
                log_message('error', 'Gagal memuat produk perusahaan: ' . $e->getMessage());
                $k['produk_list'] = [];
            }
        }
        unset($k);

        return view('kontak_email/index', [
            'title'           => 'Data Kontak',
            'kontak'          => $kontak,
            'pager'           => $pager,
            'daftarKategori'  => $kategoriModel->orderBy('nama', 'ASC')->findAll(),
            'cari'            => $cari,
            'kategoriDipilih' => $kategori,
            'statusDipilih'   => $statusDipilih,
            'stats'           => (new PerusahaanModel())->getStatistics(),
        ]);
    }

    /* ============================================================ */
    /*  SINKRONISASI Tabel Anak (Email / Telepon / Website)          */
    /* ============================================================ */

    /**
     * Salin data kontak utama dari tb_perusahaan ke tabel anak
     * (tb_email_perusahaan, tb_kontak_perusahaan, tb_website_perusahaan)
     * bila belum ada. Tidak membuat duplikat.
     */
    private function sinkronTabelAnak(int $idPerusahaan, array $data, string $label = 'Data utama'): void
    {
        if ($idPerusahaan <= 0) {
            return;
        }
        try {
            \App\Libraries\PerusahaanSync::sinkron($idPerusahaan, [
                'email'   => $data['email'] ?? '',
                'no_hp'   => $data['no_hp_asli'] ?? ($data['no_hp'] ?? ''),
                'website' => $data['website'] ?? '',
                'produk'  => $data['produk_yang_dijual_auto'] ?? '',
            ], $label);
        } catch (\Throwable $e) {
            log_message('error', 'sinkronTabelAnak id=' . $idPerusahaan . ': ' . $e->getMessage());
        }
    }

    /** Normalisasi nomor HP: kembalikan [nomor_asli, nomor_normal] atau null. */
    private function normalisasiNomor(string $nomor): ?array
    {
        if (class_exists(\App\Libraries\ContactStore::class)) {
            try {
                $r = \App\Libraries\ContactStore::normalizePhone($nomor);
                if (is_array($r) && count($r) >= 2) {
                    return [$r[0], $r[1]];
                }
            } catch (\Throwable $e) {
                log_message('warning', 'normalizePhone: ' . $e->getMessage());
            }
        }

        $digits = preg_replace('/\D+/', '', $nomor);
        if ($digits === '' || strlen($digits) < 8) {
            return null;
        }
        if (str_starts_with($digits, '62')) {
            $normalized = $digits;
        } elseif (str_starts_with($digits, '0')) {
            $normalized = '62' . substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $normalized = '62' . $digits;
        } else {
            return null;
        }
        return [$nomor, $normalized];
    }

    /** Tambahkan skema https:// bila belum ada; kembalikan string kosong bila tidak valid. */
    private function normalisasiWebsite(string $url): string
    {
        $url = trim($url);
        if ($url === '' || $url === '-') {
            return '';
        }
        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        }
        return $url;
    }

    /** Hapus data anak saat perusahaan dihapus (aman untuk FK CASCADE). */
    private function hapusAnakPerusahaan(int $idPerusahaan): void
    {
        $db = \Config\Database::connect();
        foreach (['tb_email_perusahaan', 'tb_kontak_perusahaan', 'tb_website_perusahaan'] as $tbl) {
            try {
                $db->table($tbl)->where('id_perusahaan', $idPerusahaan)->delete();
            } catch (\Throwable $e) {
                // mungkin sudah terhapus via ON DELETE CASCADE
            }
        }
    }

    /* ============================================================ */
    /*  CRUD Perusahaan                                             */
    /* ============================================================ */

    public function simpan()
    {
        if (! $this->validate($this->aturan(), $this->pesan())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors())
                ->with('modal_aksi', site_url('kontak/simpan'));
        }

        $model = new PerusahaanModel();
        $data  = $this->ambilData();
        $db    = \Config\Database::connect();

        // Perusahaan + email + no HP + website + produk disimpan dalam satu transaksi
        $db->transStart();
        try {
            if (! $model->insert($data)) {
                throw new \RuntimeException(implode(' ', $model->errors()) ?: 'Gagal menyimpan perusahaan.');
            }
            $idBaru = (int) $model->getInsertID();
            \App\Libraries\PerusahaanSync::sinkron($idBaru, [
                'email' => $data['email'], 'no_hp' => $data['no_hp'],
                'website' => $data['website'], 'produk' => $data['produk_yang_dijual_auto'],
            ], 'Data utama');
        } catch (\Throwable $e) {
            $db->transRollback();
            log_message('error', 'simpan kontak gagal: ' . $e->getMessage());
            return redirect()->back()->withInput()
                ->with('gagal', 'Kontak gagal disimpan: ' . $e->getMessage())
                ->with('modal_aksi', site_url('kontak/simpan'));
        }
        $db->transComplete();

        return redirect()->to(site_url('kontak'))->with('sukses', 'Kontak berhasil ditambahkan.');
    }

    public function perbarui(int $id)
    {
        $model = new PerusahaanModel();

        $lama = $model->find($id);
        if (! $lama) {
            return redirect()->to(site_url('kontak'))->with('gagal', 'Kontak tidak ditemukan.');
        }

        if (! $this->validate($this->aturan($id), $this->pesan())) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors())
                ->with('modal_aksi', site_url('kontak/perbarui/' . $id));
        }

        $data = $this->ambilData();
        $model->update($id, $data);
        try {
            (new KontakModel())->sinkronDariForm($id, $data, $lama);
        } catch (\Throwable $e) {
            log_message('error', 'sinkronDariForm perbarui id=' . $id . ': ' . $e->getMessage());
        }
        $this->sinkronTabelAnak($id, $data);

        return redirect()->to(site_url('kontak'))->with('sukses', 'Kontak berhasil diperbarui.');
    }

    public function hapus(int $id)
    {
        $model = new PerusahaanModel();
        if (! $model->find($id)) {
            return redirect()->to(site_url('kontak'))->with('gagal', 'Kontak tidak ditemukan.');
        }
        $model->delete($id);
        $this->hapusAnakPerusahaan($id);

        return redirect()->to(site_url('kontak'))->with('sukses', 'Kontak berhasil dihapus.');
    }

    /* ============================================================ */
    /*  Import Excel/CSV                                            */
    /* ============================================================ */

    public function import()
    {
        if (! class_exists(IOFactory::class)) {
            return redirect()->to(site_url('kontak'))->with('gagal',
                'Library PhpSpreadsheet belum terpasang. Jalankan: composer require phpoffice/phpspreadsheet');
        }

        $file = $this->request->getFile('file_excel');
        if (! $file || ! $file->isValid()) {
            return redirect()->to(site_url('kontak'))->with('gagal', 'File belum dipilih atau gagal diunggah.');
        }
        if (! in_array(strtolower($file->getClientExtension()), ['xlsx', 'xls', 'csv'], true)) {
            return redirect()->to(site_url('kontak'))->with('gagal', 'Format file harus .xlsx, .xls, atau .csv.');
        }

        @set_time_limit(300);

        try {
            $spreadsheet = IOFactory::load($file->getTempName());
            $rows        = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } catch (\Throwable $e) {
            return redirect()->to(site_url('kontak'))->with('gagal', 'File tidak dapat dibaca: ' . $e->getMessage());
        }

        if (count($rows) < 2) {
            return redirect()->to(site_url('kontak'))->with('gagal', 'File kosong atau hanya berisi header.');
        }

        $peta = [
            'KATEGORI'          => 'kategori',
            'NAMA'              => 'nama',
            'NAMA PERUSAHAAN'   => 'nama_perusahaan',
            'PERUSAHAAN'        => 'nama_perusahaan',
            'ALAMAT EMAIL'      => 'email',
            'EMAIL'             => 'email',
            'NO HP'             => 'no_hp',
            'NO. HP'            => 'no_hp',
            'NOMOR HP'          => 'no_hp',
            'KOTA/KABUPATEN'    => 'kota_kabupaten',
            'KOTA / KABUPATEN'  => 'kota_kabupaten',
            'KOTA KABUPATEN'    => 'kota_kabupaten',
            'KOTA'              => 'kota_kabupaten',
            'PROVINSI'          => 'provinsi',
            'WEBSITE'           => 'website',
            'SUMBER DATA'       => 'sumber_data',
            'CATATAN'           => 'catatan',
        ];

        $kolom = [];
        foreach ($rows[0] as $idx => $judul) {
            $kunci = strtoupper(trim(preg_replace('/\s+/', ' ', (string) $judul)));
            if (isset($peta[$kunci])) {
                $kolom[$idx] = $peta[$kunci];
            }
        }

        $adaEmail      = in_array('email', $kolom, true);
        $adaPerusahaan = in_array('nama_perusahaan', $kolom, true) || in_array('nama', $kolom, true);
        if (! $adaEmail || ! $adaPerusahaan) {
            return redirect()->to(site_url('kontak'))->with('gagal',
                'Header tidak sesuai. Kolom wajib: ALAMAT EMAIL dan NAMA PERUSAHAAN (atau NAMA).');
        }

        $perbarui      = (bool) $this->request->getPost('perbarui');
        $kontakModel   = new PerusahaanModel();
        $kategoriModel = new KategoriKontakModel();

        $petaKategori = [];
        foreach ($kategoriModel->findAll() as $kat) {
            $petaKategori[mb_strtolower(trim((string) $kat['nama']))] = (int) $kat['id_kategori'];
        }

        $tambah = $ubah = $lewati = 0;
        $detail = [];
        $catat  = static function (string $pesan) use (&$detail) {
            if (count($detail) < 30) {
                $detail[] = $pesan;
            }
        };

        foreach ($rows as $i => $row) {
            if ($i === 0) {
                continue;
            }
            $baris = $i + 1;

            $d = [];
            foreach ($kolom as $idx => $field) {
                $d[$field] = trim((string) ($row[$idx] ?? ''));
            }
            if (implode('', $d) === '') {
                continue;
            }

            $email      = strtolower($d['email'] ?? '');
            $perusahaan = $d['nama_perusahaan'] ?? '';
            if ($perusahaan === '') {
                $perusahaan = $d['nama'] ?? '';
            }

            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $lewati++;
                $catat("Baris {$baris}: email kosong atau tidak valid.");
                continue;
            }
            if ($perusahaan === '') {
                $lewati++;
                $catat("Baris {$baris}: nama perusahaan kosong.");
                continue;
            }

            try {
                $idKategori = null;
                $namaKat    = $d['kategori'] ?? '';
                if ($namaKat !== '') {
                    $kunciKat = mb_strtolower($namaKat);
                    if (! isset($petaKategori[$kunciKat])) {
                        $petaKategori[$kunciKat] = (int) $kategoriModel->insert(['nama' => $namaKat], true);
                    }
                    $idKategori = $petaKategori[$kunciKat];
                }

                $data = [
                    'kategori_id'     => $idKategori,
                    'nama'            => $d['nama'] ?? '',
                    'nama_perusahaan' => $perusahaan,
                    'email'           => $email,
                    'no_hp'           => mb_substr($d['no_hp'] ?? '', 0, 20),
                    'no_hp_asli'      => $d['no_hp'] ?? '',   // tidak ikut disimpan ke tb_perusahaan; dipakai untuk tabel anak
                    'kota_kabupaten'  => $d['kota_kabupaten'] ?? '',
                    'provinsi'        => $d['provinsi'] ?? '',
                    'website'         => mb_substr($d['website'] ?? '', 0, 255),
                    'sumber_data'     => $d['sumber_data'] ?? '',
                    'catatan'         => $d['catatan'] ?? '',
                    'unique_hash'     => hash('sha256', $email),
                ];

                $ada = $kontakModel->select('id_perusahaan')->where('email', $email)->first();

                if ($ada) {
                    if ($perbarui) {
                        $isi = array_filter($data, static fn($v) => $v !== '' && $v !== null);
                        $kontakModel->update($ada['id_perusahaan'], $isi);

                        try {
                            (new KontakModel())->sinkronDariForm((int) $ada['id_perusahaan'], $isi);
                        } catch (\Throwable $e) {
                            log_message('error', 'sinkronDariForm import-update id=' . $ada['id_perusahaan'] . ': ' . $e->getMessage());
                        }
                        $this->sinkronTabelAnak((int) $ada['id_perusahaan'], $isi);

                        $ubah++;
                    } else {
                        $lewati++;
                        $catat("Baris {$baris}: email {$email} sudah terdaftar (dilewati).");
                    }
                    continue;
                }

                $data['jumlah_tidak_terkirim'] = 0;
                $kontakModel->insert($data);
                $idBaru = (int) $kontakModel->getInsertID();
                if ($idBaru > 0) {
                    $this->sinkronTabelAnak($idBaru, $data);
                }
                $tambah++;
            } catch (\Throwable $e) {
                $lewati++;
                $catat("Baris {$baris}: gagal disimpan ({$e->getMessage()}).");
            }
        }

        return redirect()->to(site_url('kontak'))
            ->with('sukses', "Import selesai: {$tambah} ditambahkan, {$ubah} diperbarui, {$lewati} dilewati.")
            ->with('detail_import', $detail);
    }

    public function template()
    {
        if (! class_exists(Spreadsheet::class)) {
            return redirect()->to(site_url('kontak'))->with('gagal',
                'Library PhpSpreadsheet belum terpasang.');
        }

        $sheet = new Spreadsheet();
        $ws    = $sheet->getActiveSheet();
        $ws->setTitle('Kontak');

        $ws->fromArray([
            ['KATEGORI', 'NAMA', 'NAMA PERUSAHAAN', 'ALAMAT EMAIL', 'NO HP', 'KOTA/KABUPATEN', 'PROVINSI', 'WEBSITE', 'SUMBER DATA', 'CATATAN'],
            ['Makanan', 'Budi', 'PT Contoh Sejahtera', 'budi@contoh.co.id', '081234567890', 'Malang', 'Jawa Timur', 'contoh.co.id', 'Pameran 2026', ''],
        ], null, 'A1');

        foreach (range('A', 'J') as $col) {
            $ws->getColumnDimension($col)->setAutoSize(true);
        }
        $ws->getStyle('A1:J1')->getFont()->setBold(true);

        ob_start();
        (new Xlsx($sheet))->save('php://output');
        $isi = ob_get_clean();

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="template_kontak.xlsx"')
            ->setBody($isi);
    }

    /* ============================================================ */
    /*  Detail & Operasi Perusahaan                                 */
    /* ============================================================ */

    public function detail($id)
    {
        $id              = (int) $id;
        $perusahaanModel = new PerusahaanModel();

        $company = $perusahaanModel->find($id);
        if (! $company) {
            return $this->response->setStatusCode(404)->setJSON(['error' => 'Perusahaan tidak ditemukan']);
        }

        $relasi = (new KontakModel())->relasiUntuk([$company])[$id]
            ?? ['emails' => [], 'telepon' => [], 'websites' => [], 'produk' => []];

        $db = \Config\Database::connect();

        try {
            $products = (new ProdukPerusahaanModel())->getByPerusahaan($id);
        } catch (\Throwable $e) {
            log_message('error', 'detail: gagal memuat produk: ' . $e->getMessage());
            $products = [];
        }

        try {
            $history = $db->table('riwayat_analisis')
                ->where('id_perusahaan', $id)
                ->orderBy('id_riwayat_analisis', 'DESC')
                ->limit(5)
                ->get()->getResultArray();
        } catch (\Throwable $e) {
            log_message('error', 'detail: gagal memuat riwayat analisis: ' . $e->getMessage());
            $history = [];
        }

        try {
            $sources = (new SumberAnalisisModel())->getByPerusahaan($id);
        } catch (\Throwable $e) {
            log_message('error', 'detail: gagal memuat sumber analisis: ' . $e->getMessage());
            $sources = [];
        }

        return $this->response->setJSON([
            'success'       => true,
            'company'       => $company,
            'products'      => $products,
            'history'       => $history,
            'sources'       => $sources,
            'emails'        => $relasi['emails'],
            'phones'        => $relasi['telepon'],
            'websites'      => $relasi['websites'],
            'product_items' => $relasi['produk'],
        ]);
    }

    public function delete($id)
    {
        $perusahaanModel = new PerusahaanModel();
        $perusahaanModel->delete($id);
        $this->hapusAnakPerusahaan((int) $id);

        return redirect()->to(site_url('kontak'))
            ->with('sukses', 'Data perusahaan berhasil dihapus.');
    }

    public function ubahEmailUtama()
    {
        $id    = (int) $this->request->getPost('id_perusahaan');
        $email = (string) $this->request->getPost('email');

        $hasil = (new KontakModel())->gantiEmailUtama($id, $email);

        return $this->response->setJSON([
            'success'    => $hasil['ok'],
            'message'    => $hasil['pesan'],
            'email'      => $hasil['email'],
            'csrf_token' => csrf_token(),
            'csrf_hash'  => csrf_hash(),
        ]);
    }

    public function ubahWebsiteUtama()
    {
        $id      = (int) $this->request->getPost('id_perusahaan');
        $website = (string) $this->request->getPost('website');

        $hasil = (new KontakModel())->gantiWebsiteUtama($id, $website);

        return $this->response->setJSON([
            'success'    => $hasil['ok'],
            'message'    => $hasil['pesan'],
            'website'    => $hasil['website'],
            'csrf_token' => csrf_token(),
            'csrf_hash'  => csrf_hash(),
        ]);
    }

    public function bulkDelete()
    {
        $ids = $this->request->getPost('ids');
        if (! is_array($ids) || empty($ids)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Tidak ada data yang dipilih']);
        }

        $perusahaanModel = new PerusahaanModel();
        $perusahaanModel->whereIn('id_perusahaan', $ids)->delete();
        foreach ($ids as $id) {
            $this->hapusAnakPerusahaan((int) $id);
        }

        return $this->response->setJSON(['success' => true, 'message' => count($ids) . ' perusahaan berhasil dihapus.']);
    }

    /* ============================================================ */
    /*  Import ke tb_supplier                                       */
    /* ============================================================ */

    public function importSingle($id)
    {
        $perusahaanModel = new PerusahaanModel();
        $produkModel     = new ProdukPerusahaanModel();

        $company = $perusahaanModel->find($id);
        if (! $company) {
            return $this->response->setStatusCode(404)->setJSON([
                'success'    => false,
                'error'      => 'Data perusahaan tidak ditemukan',
                'csrf_token' => csrf_token(),
                'csrf_hash'  => csrf_hash(),
            ]);
        }

        $products = $produkModel->getByPerusahaan((int) $id);
        $result   = $this->processImportCompany($company, $products);

        $response = [
            'success'          => $result['success'],
            'company_name'     => $company['nama_perusahaan'],
            'is_new_supplier'  => $result['is_new_supplier'],
            'supplier_id'      => $result['supplier_id'],
            'products_added'   => $result['products_added'],
            'products_skipped' => $result['products_skipped'],
            'is_skipped'       => $result['is_skipped'],
            'reason'           => $result['reason'],
            'error'            => $result['error'],
            'csrf_token'       => csrf_token(),
            'csrf_hash'        => csrf_hash(),
        ];

        if ($result['success']) {
            $response['message'] = $result['is_new_supplier']
                ? "Berhasil membuat supplier baru '{$company['nama_perusahaan']}' dan menambahkan {$result['products_added']} produk."
                : "Supplier '{$company['nama_perusahaan']}' sudah terdaftar. Berhasil menambahkan {$result['products_added']} produk baru ({$result['products_skipped']} produk sudah ada).";
        } else {
            $response['message'] = $result['reason'] ?? $result['error'] ?? 'Gagal mengimpor perusahaan ke supplier.';
        }

        return $this->response->setJSON($response);
    }

    public function importPreview()
    {
        $perusahaanModel = new PerusahaanModel();
        $supplierModel   = new SupplierModel();

        $companies = $perusahaanModel->select('id_perusahaan, nama_perusahaan, status_analisis')->findAll();
        $totalPerusahaan = count($companies);

        $db = \Config\Database::connect();
        $productCounts = $db->table('tb_produk_perusahaan')
            ->select('id_perusahaan, COUNT(*) as cnt')
            ->groupBy('id_perusahaan')
            ->get()->getResultArray();

        $productCountMap = [];
        foreach ($productCounts as $pc) {
            $productCountMap[(int) $pc['id_perusahaan']] = (int) $pc['cnt'];
        }

        $existingKeys = $supplierModel->select('nama_kunci')->findAll();
        $existingKeyMap = [];
        foreach ($existingKeys as $ek) {
            if (! empty($ek['nama_kunci'])) {
                $existingKeyMap[$ek['nama_kunci']] = true;
            }
        }

        $eligibleCount     = 0;
        $eligibleProducts  = 0;
        $newSuppliers      = 0;
        $existingSuppliers = 0;

        $skippedBreakdown = [
            'belum_dianalisis' => ['label' => 'Belum Dianalisis', 'count' => 0],
            'gagal'            => ['label' => 'Status Analisis Gagal', 'count' => 0],
            'tanpa_produk'     => ['label' => 'Tanpa Produk Terdeteksi', 'count' => 0],
            'lainnya'          => ['label' => 'Status Lainnya', 'count' => 0],
        ];

        foreach ($companies as $comp) {
            $status = $comp['status_analisis'];
            $pCount = $productCountMap[(int) $comp['id_perusahaan']] ?? 0;

            if (! in_array($status, ['sukses', 'manual'], true)) {
                if ($status === 'belum_dianalisis') {
                    $skippedBreakdown['belum_dianalisis']['count']++;
                } elseif ($status === 'gagal') {
                    $skippedBreakdown['gagal']['count']++;
                } else {
                    $skippedBreakdown['lainnya']['count']++;
                }
                continue;
            }
            if ($pCount === 0) {
                $skippedBreakdown['tanpa_produk']['count']++;
                continue;
            }

            $eligibleCount++;
            $eligibleProducts += $pCount;

            $key = SupplierModel::makeKey($comp['nama_perusahaan']);
            if (isset($existingKeyMap[$key])) {
                $existingSuppliers++;
            } else {
                $newSuppliers++;
            }
        }

        return $this->response->setJSON([
            'success'          => true,
            'total_perusahaan' => $totalPerusahaan,
            'akan_diimpor'     => [
                'perusahaan'         => $eligibleCount,
                'produk'             => $eligibleProducts,
                'supplier_baru'      => $newSuppliers,
                'supplier_sudah_ada' => $existingSuppliers,
            ],
            'dilewati'         => [
                'total'     => $totalPerusahaan - $eligibleCount,
                'breakdown' => array_values($skippedBreakdown),
            ],
            'csrf_token'       => csrf_token(),
            'csrf_hash'        => csrf_hash(),
        ]);
    }

    public function importAll()
    {
        set_time_limit(300);

        $perusahaanModel = new PerusahaanModel();
        $produkModel     = new ProdukPerusahaanModel();

        $companies = $perusahaanModel->findAll();

        $summary = [
            'total_diproses'     => count($companies),
            'supplier_baru'      => 0,
            'supplier_sudah_ada' => 0,
            'produk_ditambahkan' => 0,
            'produk_dilewati'    => 0,
            'dilewati'           => [],
            'gagal'              => [],
        ];

        foreach ($companies as $comp) {
            $products = $produkModel->getByPerusahaan((int) $comp['id_perusahaan']);
            $res = $this->processImportCompany($comp, $products);

            if ($res['success']) {
                if ($res['is_new_supplier']) {
                    $summary['supplier_baru']++;
                } else {
                    $summary['supplier_sudah_ada']++;
                }
                $summary['produk_ditambahkan'] += $res['products_added'];
                $summary['produk_dilewati']    += $res['products_skipped'];
            } elseif (! empty($res['is_skipped'])) {
                $summary['dilewati'][] = [
                    'nama'   => $comp['nama_perusahaan'],
                    'alasan' => $res['reason'],
                ];
            } else {
                $summary['gagal'][] = [
                    'nama'  => $comp['nama_perusahaan'],
                    'pesan' => $res['error'] ?? $res['reason'] ?? 'Kesalahan tidak diketahui',
                ];
            }
        }

        return $this->response->setJSON([
            'success'    => true,
            'summary'    => $summary,
            'csrf_token' => csrf_token(),
            'csrf_hash'  => csrf_hash(),
        ]);
    }

    private function processImportCompany(array $company, array $products): array
    {
        $status = $company['status_analisis'] ?? '';
        if (! in_array($status, ['sukses', 'manual'], true)) {
            $reason = ($status === 'belum_dianalisis')
                ? 'Status analisis masih belum dianalisis'
                : (($status === 'gagal') ? 'Status analisis gagal' : "Status analisis tidak memenuhi syarat ({$status})");

            return [
                'success'          => false,
                'is_skipped'       => true,
                'reason'           => $reason,
                'is_new_supplier'  => false,
                'supplier_id'      => null,
                'products_added'   => 0,
                'products_skipped' => 0,
                'error'            => null,
            ];
        }
        if (empty($products)) {
            return [
                'success'          => false,
                'is_skipped'       => true,
                'reason'           => 'Tidak memiliki daftar produk terdeteksi',
                'is_new_supplier'  => false,
                'supplier_id'      => null,
                'products_added'   => 0,
                'products_skipped' => 0,
                'error'            => null,
            ];
        }

        $namaPerusahaan = trim($company['nama_perusahaan'] ?? '');
        if ($namaPerusahaan === '') {
            return [
                'success'          => false,
                'is_skipped'       => true,
                'reason'           => 'Nama perusahaan kosong',
                'is_new_supplier'  => false,
                'supplier_id'      => null,
                'products_added'   => 0,
                'products_skipped' => 0,
                'error'            => null,
            ];
        }

        $namaKunci = SupplierModel::makeKey($namaPerusahaan);
        if (empty($namaKunci)) {
            $namaKunci = 'supplier' . $company['id_perusahaan'];
        }

        $db = \Config\Database::connect();
        $supplierModel        = new SupplierModel();
        $supplierProductModel = new SupplierProductModel();

        $db->transBegin();

        try {
            $existingSupplier = $supplierModel->where('nama_kunci', $namaKunci)->first();
            if (! $existingSupplier) {
                $cleanName = trim(preg_replace('/\s+/', ' ', $namaPerusahaan));
                $existingSupplier = $supplierModel->where('LOWER(TRIM(nama_perusahaan))', mb_strtolower($cleanName, 'UTF-8'))->first();
            }

            $isNewSupplier = false;
            $idSupplier    = null;

            if ($existingSupplier) {
                $idSupplier    = (int) $existingSupplier['id_supplier'];
                $isNewSupplier = false;
            } else {
                $kategori = [];
                if (! empty($company['main_categories']) && $company['main_categories'] !== '-') {
                    $kategori[] = trim($company['main_categories']);
                }
                if (! empty($company['sub_categories']) && $company['sub_categories'] !== '-') {
                    $kategori[] = trim($company['sub_categories']);
                }
                $kategoriEkspor = ! empty($kategori) ? implode(' - ', $kategori) : null;

                $website       = (! empty($company['website']) && $company['website'] !== '-') ? trim($company['website']) : null;
                $rawDipasarkan = (! empty($company['produk_yang_dijual_auto']) && $company['produk_yang_dijual_auto'] !== '-') ? trim($company['produk_yang_dijual_auto']) : null;

                $produkDipasarkan = null;
                if (! empty($rawDipasarkan)) {
                    $aiSvc  = new \App\Libraries\AIService();
                    $parsed = $aiSvc->parseProductLines($rawDipasarkan);
                    $produkDipasarkan = ! empty($parsed) ? $aiSvc->formatToBilingualText($parsed) : $rawDipasarkan;
                }

                $keunggulan = (! empty($company['company_profile']) && $company['company_profile'] !== '-') ? trim($company['company_profile']) : null;

                $supplierData = [
                    'nama_perusahaan'   => $namaPerusahaan,
                    'nama_kunci'        => $namaKunci,
                    'website'           => $website,
                    'produk_dipasarkan' => $produkDipasarkan,
                    'kategori_ekspor'   => $kategoriEkspor,
                    'keunggulan_produk' => $keunggulan,
                    'sumber_tahun'      => date('Y'),
                    'created_at'        => date('Y-m-d H:i:s'),
                    'updated_at'        => date('Y-m-d H:i:s'),
                ];

                $supplierModel->insert($supplierData);
                $idSupplier    = (int) $supplierModel->getInsertID();
                $isNewSupplier = true;
            }

            $existingProds = $supplierProductModel->where('id_supplier', $idSupplier)->findAll();
            $existingKeys  = [];
            foreach ($existingProds as $ep) {
                if (! empty($ep['nama_produk'])) {
                    $existingKeys[] = mb_strtolower(trim($ep['nama_produk']), 'UTF-8');
                }
            }

            $productsAdded     = 0;
            $productsSkipped   = 0;
            $seenKeysThisBatch = [];

            foreach ($products as $p) {
                $namaProdukTarget = ! empty($p['nama_produk_id']) ? trim($p['nama_produk_id']) : trim($p['nama_produk_en'] ?? '');
                if (\App\Libraries\AIService::isDescription($namaProdukTarget) && ! empty($p['nama_produk_en']) && ! \App\Libraries\AIService::isDescription($p['nama_produk_en'])) {
                    $namaProdukTarget = trim($p['nama_produk_en']);
                }
                if ($namaProdukTarget === '') {
                    $productsSkipped++;
                    continue;
                }

                $normKey = mb_strtolower($namaProdukTarget, 'UTF-8');
                if (in_array($normKey, $existingKeys, true) || in_array($normKey, $seenKeysThisBatch, true)) {
                    $productsSkipped++;
                    continue;
                }
                $seenKeysThisBatch[] = $normKey;

                $brand = ! empty($p['brand']) && \App\Libraries\AIService::isValidBrand($p['brand']) ? trim($p['brand']) : null;
                $spesifikasi = $brand ? 'Merk: ' . $brand : null;

                $supplierProductModel->insert([
                    'id_supplier' => $idSupplier,
                    'nama_produk' => $namaProdukTarget,
                    'spesifikasi' => $spesifikasi,
                    'views'       => 0,
                    'created_at'  => date('Y-m-d H:i:s'),
                    'updated_at'  => date('Y-m-d H:i:s'),
                ]);
                $productsAdded++;
            }

            if ($db->transStatus() === false) {
                $db->transRollback();
                return [
                    'success'          => false,
                    'is_skipped'       => false,
                    'reason'           => 'Transaksi database gagal',
                    'is_new_supplier'  => false,
                    'supplier_id'      => null,
                    'products_added'   => 0,
                    'products_skipped' => 0,
                    'error'            => 'Database transaction status false',
                ];
            }

            $db->transCommit();

            return [
                'success'          => true,
                'is_skipped'       => false,
                'reason'           => null,
                'is_new_supplier'  => $isNewSupplier,
                'supplier_id'      => $idSupplier,
                'products_added'   => $productsAdded,
                'products_skipped' => $productsSkipped,
                'error'            => null,
            ];
        } catch (\Throwable $e) {
            $db->transRollback();
            return [
                'success'          => false,
                'is_skipped'       => false,
                'reason'           => 'Terjadi error: ' . $e->getMessage(),
                'is_new_supplier'  => false,
                'supplier_id'      => null,
                'products_added'   => 0,
                'products_skipped' => 0,
                'error'            => $e->getMessage(),
            ];
        }
    }

    /* ============================================================ */
    /*  Helper form                                                 */
    /* ============================================================ */

    private function aturan(?int $id = null): array
    {
        $emailUnik = $id !== null
            ? "is_unique[tb_perusahaan.email,id_perusahaan,{$id}]"
            : 'is_unique[tb_perusahaan.email]';
        $tabelKategori = self::TABEL_KATEGORI;

        return [
            'kategori_id'           => "permit_empty|is_natural_no_zero|is_not_unique[{$tabelKategori}.id_kategori]",
            'nama'                  => 'permit_empty|max_length[150]',
            'nama_perusahaan'       => 'required|max_length[150]',
            'email'                 => "required|valid_email|max_length[254]|{$emailUnik}",
            'no_hp'                 => 'permit_empty|max_length[20]',
            'website'               => 'permit_empty|max_length[255]',
            'kota_kabupaten'        => 'permit_empty|max_length[100]',
            'provinsi'              => 'permit_empty|max_length[100]',
            'sumber_data'           => 'permit_empty|max_length[150]',
            'jumlah_tidak_terkirim' => 'permit_empty|is_natural',
        ];
    }

    private function pesan(): array
    {
        return [
            'nama_perusahaan' => ['required' => 'Nama perusahaan wajib diisi.'],
            'email'           => [
                'required'    => 'Email wajib diisi.',
                'valid_email' => 'Format email tidak valid.',
                'is_unique'   => 'Email ini sudah terdaftar.',
            ],
            'kategori_id'     => ['is_not_unique' => 'Kategori yang dipilih tidak ditemukan.'],
        ];
    }

    private function ambilData(): array
    {
        $teks     = fn(string $k): string => trim((string) $this->request->getPost($k));
        $kategori = $teks('kategori_id');
        $email    = strtolower($teks('email'));

        return [
            'kategori_id'             => $kategori !== '' ? (int) $kategori : null,
            'nama'                    => $teks('nama'),
            'nama_perusahaan'         => $teks('nama_perusahaan'),
            'email'                   => $email,
            'no_hp'                   => $teks('no_hp'),
            'website'                 => $teks('website'),
            'kota_kabupaten'          => $teks('kota_kabupaten'),
            'provinsi'                => $teks('provinsi'),
            'sumber_data'             => $teks('sumber_data'),
            'catatan'                 => $teks('catatan'),
            'jumlah_tidak_terkirim'   => (int) $teks('jumlah_tidak_terkirim'),
            'produk_yang_dijual_auto' => $teks('produk_perusahaan'),
            'unique_hash'             => hash('sha256', $email),
        ];
    }

    /* ============================================================ */
    /*  Cek Email                                                   */
    /* ============================================================ */

    public function cekEmail($id)
    {
        $model  = new \App\Models\PerusahaanModel();
        $kontak = $model->find($id);

        if (! $kontak) {
            return $this->response->setStatusCode(404)->setJSON(['success' => false, 'message' => 'Data tidak ditemukan.']);
        }

        $email = trim((string) $kontak['email']);
        if ($email === '') {
            return $this->response->setJSON(['success' => false, 'message' => 'Kontak ini tidak memiliki email.']);
        }

        try {
            $checker = new \App\Libraries\EmailChecker();
            $hasil   = $checker->check($email);

            $dataUpdate = [
                'status_email'     => $hasil['status'],
                'detail_email'     => $hasil['detail'],
                'email_dicek_pada' => date('Y-m-d H:i:s'),
            ];

            $updateStatus = $model->update($id, $dataUpdate);
            if ($updateStatus === false) {
                $errors = $model->errors();
                log_message('error', 'Gagal update status email ID ' . $id . ': ' . json_encode($errors));
                return $this->response->setJSON([
                    'success' => false,
                    'message' => 'Gagal menyimpan ke database. Periksa log.',
                ]);
            }

            return $this->response->setJSON([
                'success'          => true,
                'status_email'     => $hasil['status'],
                'detail_email'     => $hasil['detail'],
                'email_dicek_pada' => date('d M Y H:i'),
                'csrf_hash'        => csrf_hash(),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'ERROR cekEmail: ' . $e->getMessage());
            return $this->response->setJSON(['success' => false, 'message' => 'Gagal mengecek email.']);
        }
    }

    public function cekSemuaEmail()
    {
        $model   = new \App\Models\PerusahaanModel();
        $checker = new \App\Libraries\EmailChecker();

        $berhasil = 0;
        $gagal    = 0;

        $model->where('email !=', '')->chunk(200, function ($rows) use ($model, $checker, &$berhasil, &$gagal) {
            foreach ($rows as $kontak) {
                $email = trim((string) $kontak['email']);
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $gagal++;
                    continue;
                }
                try {
                    $hasil = $checker->check($email);
                    $model->update($kontak['id_perusahaan'], [
                        'status_email'     => $hasil['status'],
                        'detail_email'     => $hasil['detail'],
                        'email_dicek_pada' => date('Y-m-d H:i:s'),
                    ]);
                    $berhasil++;
                } catch (\Throwable $e) {
                    log_message('error', 'cekSemuaEmail(' . $kontak['id_perusahaan'] . '): ' . $e->getMessage());
                    $gagal++;
                }
            }
        });

        return redirect()->to(site_url('kontak'))
            ->with('sukses', "Pengecekan selesai. {$berhasil} email berhasil dicek, {$gagal} dilewati/gagal.");
    }

    /* ============================================================ */
    /*  Backfill: sinkronkan SEMUA data lama yang belum masuk anak  */
    /* ============================================================ */

    /**
     * Jalankan sekali untuk mengisi tabel anak dari data lama.
     * Tambahkan route di Config/Routes.php:
     *   $routes->get('kontak/sinkron-semua', 'KontakController::sinkronSemua');
     * Lalu buka: /kontak/sinkron-semua
     */
    public function sinkronSemua()
    {
        $db    = \Config\Database::connect();
        $rows  = $db->table('tb_perusahaan')->get()->getResultArray();
        $total = 0;

        foreach ($rows as $row) {
            $this->sinkronTabelAnak((int) $row['id_perusahaan'], $row);
            $total++;
        }

        return redirect()->to(site_url('kontak'))
            ->with('sukses', "Sinkronisasi selesai. {$total} perusahaan diproses. Cek halaman Email/Telepon/Website.");
    }
}