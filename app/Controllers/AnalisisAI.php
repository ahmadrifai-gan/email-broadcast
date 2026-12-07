<?php

namespace App\Controllers;

use App\Libraries\AIService;
use App\Libraries\CatalogExtractor;
use App\Libraries\PerusahaanSync;
use App\Libraries\WebsiteExtractor;
use App\Models\RiwayatAnalisisModel;
use App\Models\SumberAnalisisModel;
use Config\Database;

/**
 * Analisis produk perusahaan dengan AI (tanpa login/auth).
 *
 * Perbedaan dari versi lama:
 *  - Tidak lagi extends AdminAuthBase / checkAuth().
 *  - PK tabel adalah id_perusahaan (bukan "id"): memakai alias "id" agar JS di view tetap jalan.
 *  - status_analisis hanya memakai nilai enum yang ada: belum_dianalisis, sukses, gagal, manual.
 *  - Update tb_perusahaan lewat query builder langsung (tidak tergantung allowedFields PerusahaanModel).
 *  - Pencatatan riwayat/sumber tidak boleh menggagalkan analisis.
 *  - Website diambil juga dari tb_website_perusahaan bila kolom website kosong.
 *  - Produk disimpan ke tb_produk_perusahaan lewat PerusahaanSync::simpanProdukAI (hanya menambah, tidak menghapus).
 *  - Bisa dipanggil dari halaman Data Kontak: POST analisis-ai/kontak/{id} (method kontak()).
 *  - Respons selalu memuat status_kode (sukses|gagal|tanpa_produk|sumber_tidak_ada) untuk badge di halaman Data Kontak.
 */
class AnalisisAI extends BaseController
{
    private const STATUS_FINAL = ['sukses', 'manual'];

    /** Tidak ada halaman sendiri: analisis dijalankan dari tombol "Analisis data" di halaman Data Kontak. */
    public function index()
    {
        return redirect()->to(site_url('kontak'));
    }

    /** Daftar antrean perusahaan menurut mode: single | selected | failed | pending | all */
    public function getQueue()
    {
        $mode    = $this->request->getGet('mode') ?: 'pending';
        $builder = Database::connect()->table('tb_perusahaan')
            ->select('id_perusahaan AS id, nama_perusahaan, status_analisis');

        if ($mode === 'single') {
            $builder->where('id_perusahaan', (int) $this->request->getGet('id'));
        } elseif ($mode === 'selected') {
            $ids = array_filter(array_map('intval', explode(',', (string) $this->request->getGet('ids'))));
            if (! $ids) {
                return $this->response->setJSON(['success' => false, 'message' => 'Tidak ada perusahaan yang dipilih.']);
            }
            $builder->whereIn('id_perusahaan', $ids);
        } elseif ($mode === 'failed') {
            $builder->where('status_analisis', 'gagal');
        } elseif ($mode === 'pending') {
            $builder->whereIn('status_analisis', ['belum_dianalisis', 'gagal']);
        }

        $queue = $builder->orderBy('id_perusahaan', 'ASC')->get()->getResultArray();

        return $this->response->setJSON(['success' => true, 'total' => count($queue), 'queue' => $queue]);
    }

    /** Halaman antrean analisis: id dikirim lewat POST (dipanggil berulang lewat AJAX). */
    public function processOne()
    {
        return $this->proses((int) $this->request->getPost('id'));
    }

    /** Halaman Data Kontak: POST analisis-ai/kontak/{id}. */
    public function kontak($id = 0)
    {
        return $this->proses((int) $id);
    }

    /** Analisis satu perusahaan; hasil produk masuk ke tb_produk_perusahaan. */
    private function proses(int $id)
    {
        ini_set('display_errors', '0');
        error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
        set_time_limit(180);

        try {
            if ($id <= 0) {
                return $this->json(['success' => false, 'error' => 'ID perusahaan tidak valid.']);
            }

            $db      = Database::connect();
            $company = $db->table('tb_perusahaan')->where('id_perusahaan', $id)->get()->getRowArray();
            if (! $company) {
                return $this->json(['success' => false, 'error' => 'Data perusahaan tidak ditemukan.']);
            }

            $namaPerusahaan = $company['nama_perusahaan'] ?: ($company['nama'] ?: '-');
            $catalogUrl     = trim((string) ($company['link_catalog'] ?? ''));
            $profile        = trim((string) ($company['company_profile'] ?? ''));
            $websiteUrl     = $this->websiteDari($company);

            $sourcesUsed = [];
            $webText = $catalogText = $candidatesText = '';
            $candidatesList = $groupCategories = [];
            $stepLogs = [];
            $now = date('Y-m-d H:i:s');

            // 1. Company profile
            if ($profile !== '') {
                $sourcesUsed[] = 'company_profile';
                $this->catatSumber($id, 'company_profile', null, 'sukses', $profile, null);
                $stepLogs[] = 'Profil Perusahaan berhasil dibaca.';
            } else {
                $stepLogs[] = 'Profil Perusahaan kosong.';
            }

            // 2. Website
            if ($this->urlAda($websiteUrl)) {
                try {
                    $webRes = (new WebsiteExtractor())->extractText($websiteUrl);
                } catch (\Throwable $e) {
                    $webRes = ['success' => false, 'error' => $e->getMessage()];
                }
                if (! empty($webRes['success']) && trim((string) ($webRes['content'] ?? '')) !== '') {
                    $webText         = $webRes['content'];
                    $candidatesText  = $webRes['candidates_text'] ?? '';
                    $candidatesList  = $webRes['candidates'] ?? [];
                    $groupCategories = $webRes['groups'] ?? [];
                    $sourcesUsed[]   = 'website';
                    $this->catatSumber($id, 'website', $webRes['url'] ?? $websiteUrl, 'sukses', $webText, null);
                    $stepLogs[] = 'Website berhasil dibaca (' . mb_strlen($webText) . ' karakter, ' . count($candidatesList) . ' kandidat produk).';
                    if (empty($webRes['menu_read'])) {
                        $stepLogs[] = 'Menu produk tidak terbaca (menggunakan teks halaman yang ada).';
                    }
                } else {
                    $this->catatSumber($id, 'website', $websiteUrl, 'gagal', null, $webRes['error'] ?? 'Gagal membaca konten website.');
                    $stepLogs[] = 'Website dilewati/gagal: ' . ($webRes['error'] ?? 'Tidak ada teks.');
                }
            } else {
                $stepLogs[] = 'URL Website tidak tersedia.';
            }

            // 3. Katalog PDF
            if ($this->urlAda($catalogUrl)) {
                try {
                    $catRes = (new CatalogExtractor())->extractText($catalogUrl);
                } catch (\Throwable $e) {
                    $catRes = ['success' => false, 'error' => $e->getMessage()];
                }
                if (! empty($catRes['success']) && trim((string) ($catRes['content'] ?? '')) !== '') {
                    $catalogText   = $catRes['content'];
                    $sourcesUsed[] = 'catalog';
                    $this->catatSumber($id, 'catalog', $catRes['url'] ?? $catalogUrl, 'sukses', $catalogText, null);
                    $stepLogs[] = 'Katalog PDF berhasil dibaca (' . mb_strlen($catalogText) . ' karakter).';
                } else {
                    $this->catatSumber($id, 'catalog', $catalogUrl, 'gagal', null, $catRes['error'] ?? 'Gagal membaca berkas katalog.');
                    $stepLogs[] = 'Katalog dilewati/gagal: ' . ($catRes['error'] ?? 'Tidak ada teks.');
                }
            } else {
                $stepLogs[] = 'Link Katalog tidak tersedia.';
            }

            // Tidak ada sumber sama sekali: jangan panggil AI. Status tetap belum_dianalisis (enum valid).
            if ($profile === '' && $webText === '' && $catalogText === '') {
                $this->ubahPerusahaan($id, ['terakhir_dianalisis' => $now]);
                $this->catatRiwayat($id, 'sukses', 'tidak ada', null, null, 'Dilewati: tidak ada sumber informasi', $now);
                $stepLogs[] = 'Dilewati: tidak ada sumber informasi (AI tidak dipanggil untuk menghemat kuota).';

                return $this->json([
                    'success' => true, 'skipped' => true, 'company_id' => $id,
                    'nama_perusahaan' => $namaPerusahaan, 'status' => 'Sumber tidak ada', 'status_kode' => 'sumber_tidak_ada',
                    'message' => 'Dilewati: tidak ada sumber informasi', 'logs' => $stepLogs,
                ]);
            }

            // 4. Panggil AI
            $aiService = new AIService();
            if (! $aiService->hasApiKey()) {
                $err = 'API Key Google Gemini belum diatur di file .env (gemini.apiKey).';
                $this->catatRiwayat($id, 'gagal', implode(', ', $sourcesUsed), null, null, $err, $now);
                return $this->json(['success' => false, 'error' => $err, 'logs' => array_merge($stepLogs, [$err])]);
            }

            $stepLogs[] = 'Mengirim data ke Google Gemini API (' . $aiService->getModel() . ')...';
            $aiResult = $aiService->analyzeCompanyProducts([
                'nama_perusahaan'  => $namaPerusahaan,
                'main_categories'  => $company['main_categories'] ?? '',
                'sub_categories'   => $company['sub_categories'] ?? '',
                'company_profile'  => $profile,
                'website_text'     => $webText,
                'catalog_text'     => $catalogText,
                'candidates_text'  => $candidatesText,
                'candidates'       => $candidatesList,
                'group_categories' => $groupCategories,
                'website_failed'   => $webText === '',
                'catalog_failed'   => $catalogText === '',
            ]);

            // Kuota habis
            if (! empty($aiResult['is_quota_exceeded'])) {
                $this->catatRiwayat($id, 'gagal', implode(', ', $sourcesUsed), null, null, 'Kuota AI habis (HTTP 429)', $now);
                $stepLogs[] = 'Peringatan: Kuota AI habis (HTTP 429). Antrean dihentikan.';
                return $this->json([
                    'success' => false, 'status_kode' => 'gagal', 'quota_exceeded' => true, 'company_id' => $id,
                    'nama_perusahaan' => $namaPerusahaan, 'error' => 'Kuota AI habis, coba lagi nanti', 'logs' => $stepLogs,
                ]);
            }

            // AI menyimpulkan tidak ada produk fisik
            if (! empty($aiResult['success']) && ! empty($aiResult['is_no_product'])) {
                $this->ubahPerusahaan($id, [
                    'produk_yang_dijual_auto' => '',
                    'status_analisis'         => 'sukses',   // selesai dianalisis, hasilnya memang kosong
                    'terakhir_dianalisis'     => $now,
                ]);
                $this->catatRiwayat($id, 'sukses', implode(', ', $sourcesUsed), $aiResult['raw'] ?? 'TIDAK ADA', 'low', null, $now);
                $stepLogs[] = 'AI menyimpulkan: TIDAK ADA produk fisik yang dijual. Status "Tanpa produk".';

                return $this->json([
                    'success' => true, 'no_product' => true, 'company_id' => $id,
                    'nama_perusahaan' => $namaPerusahaan, 'status' => 'Tanpa produk', 'status_kode' => 'tanpa_produk',
                    'formatted_text' => '', 'products' => [], 'logs' => $stepLogs,
                ]);
            }

            // Sukses dengan daftar produk
            if (! empty($aiResult['success'])) {
                $products      = $aiResult['products'] ?? [];
                $formattedText = (string) ($aiResult['formatted_text'] ?? '');
                $used          = implode(', ', $sourcesUsed);

                $perluDiperiksa = ! empty($aiResult['is_perlu_diperiksa']);
                $dibuang        = (int) ($aiResult['discarded_count'] ?? 0);
                $pesan          = $perluDiperiksa ? ($aiResult['perlu_diperiksa_reason'] ?? 'Perlu diperiksa') : null;
                if ($dibuang > 0) {
                    $pesan = ($pesan ? $pesan . ' | ' : '') . "Jumlah produk dibuang: {$dibuang} item.";
                }

                // Perusahaan + produk disimpan satu transaksi
                $db->transStart();
                $this->ubahPerusahaan($id, [
                    'produk_yang_dijual_auto' => $formattedText,
                    'status_analisis'         => $perluDiperiksa ? 'belum_dianalisis' : 'sukses',
                    'terakhir_dianalisis'     => $now,
                ]);
                $simpan = PerusahaanSync::simpanProdukAI($id, $products);   // -> tb_produk_perusahaan
                $db->transComplete();
                if (! $db->transStatus()) {
                    throw new \RuntimeException('Gagal menyimpan hasil analisis ke database.');
                }

                $this->catatRiwayat($id, $perluDiperiksa ? 'gagal' : 'sukses', $used, $aiResult['raw'] ?? '', $perluDiperiksa ? 'low' : 'high', $pesan, $now);

                $log = $perluDiperiksa
                    ? 'Analisis AI selesai dengan status "Perlu diperiksa": ' . $pesan
                    : 'Analisis AI sukses! Ditemukan ' . count($products) . ' nama produk murni.';
                if ($dibuang > 0) {
                    $log .= " ({$dibuang} produk dibuang oleh filter validasi).";
                }
                $stepLogs[] = $log;
                $stepLogs[] = "Tabel produk perusahaan: {$simpan['added']} produk baru disimpan, {$simpan['skipped']} sudah ada/dilewati (total {$simpan['total']} produk).";

                return $this->json([
                    'success' => true, 'company_id' => $id, 'nama_perusahaan' => $namaPerusahaan,
                    'status' => $perluDiperiksa ? 'Perlu diperiksa' : 'sukses',
                    'status_kode' => 'sukses',
                    'produk_tersimpan' => $simpan['added'], 'produk_dilewati' => $simpan['skipped'], 'produk_total' => $simpan['total'],
                    'is_perlu_diperiksa' => $perluDiperiksa, 'discarded_count' => $dibuang,
                    'products' => $products, 'formatted_text' => $formattedText,
                    'sources_used' => $sourcesUsed, 'logs' => $stepLogs,
                ]);
            }

            // Gagal (koneksi putus, AI error). Hasil lama yang sudah final tidak ditimpa.
            $err = $aiResult['error'] ?? 'Terjadi kesalahan tidak diketahui pada AI Service.';
            $upd = ['terakhir_dianalisis' => $now];
            if (! in_array($company['status_analisis'], self::STATUS_FINAL, true)) {
                $upd['status_analisis'] = 'gagal';
            }
            $this->ubahPerusahaan($id, $upd);
            $this->catatRiwayat($id, 'gagal', implode(', ', $sourcesUsed), $aiResult['raw'] ?? null, null, $err, $now);
            $stepLogs[] = 'Analisis AI gagal: ' . $err;

            return $this->json([
                'success' => false, 'status_kode' => 'gagal', 'company_id' => $id, 'nama_perusahaan' => $namaPerusahaan,
                'error' => $err, 'logs' => $stepLogs,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'AnalisisAI::processOne: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            return $this->json([
                'success' => false,
                'status_kode' => 'gagal',
                'error'   => 'Kesalahan sistem: ' . $e->getMessage(),
                'logs'    => ['Pengecualian sistem tidak terduga: ' . $e->getMessage()],
            ]);
        }
    }

    /* ======================= HELPER ======================= */

    /** Selalu sertakan token CSRF terbaru agar permintaan berikutnya tidak ditolak (403). */
    private function json(array $data)
    {
        $data['csrf_token'] = csrf_token();
        $data['csrf_hash']  = csrf_hash();
        return $this->response->setJSON($data);
    }

    private function urlAda(string $u): bool
    {
        $u = trim($u);
        return $u !== '' && $u !== '-' && strtolower($u) !== 'n/a';
    }

    /** Website dari kolom tb_perusahaan; bila kosong, ambil yang utama dari tb_website_perusahaan. */
    private function websiteDari(array $company): string
    {
        $w = trim((string) ($company['website'] ?? ''));
        if ($this->urlAda($w)) {
            $daftar = PerusahaanSync::pecahWebsite($w);
            return $daftar[0] ?? $w;
        }
        $r = Database::connect()->table('tb_website_perusahaan')->select('url')
            ->where('id_perusahaan', (int) $company['id_perusahaan'])
            ->orderBy('is_primary', 'DESC')->orderBy('id_website', 'ASC')->get(1)->getRowArray();
        return $r['url'] ?? '';
    }

    private function ubahPerusahaan(int $id, array $data): void
    {
        $data['diperbarui_pada'] = $data['updated_at'] = date('Y-m-d H:i:s');
        Database::connect()->table('tb_perusahaan')->where('id_perusahaan', $id)->update($data);
    }

    private function catatRiwayat(int $id, string $status, ?string $sumber, ?string $mentah, ?string $conf, ?string $error, string $waktu): void
    {
        try {
            (new RiwayatAnalisisModel())->insert([
                'id_perusahaan' => $id, 'status' => $status, 'sumber_digunakan' => $sumber,
                'hasil_mentah' => $mentah, 'confidence' => $conf, 'pesan_error' => $error, 'waktu_analisis' => $waktu,
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Riwayat analisis gagal dicatat: ' . $e->getMessage());
        }
    }

    private function catatSumber(int $id, string $jenis, ?string $url, string $status, ?string $isi, ?string $err): void
    {
        try {
            (new SumberAnalisisModel())->logSource($id, $jenis, $url, $status, $isi, $err);
        } catch (\Throwable $e) {
            log_message('error', 'Sumber analisis gagal dicatat: ' . $e->getMessage());
        }
    }
}