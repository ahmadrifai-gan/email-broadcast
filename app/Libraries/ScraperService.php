<?php

namespace App\Libraries;

use App\Models\PerusahaanModel;
use App\Models\ScrappingJobModel;

/**
 * Universal Pure PHP Scraper Orchestration Service
 * 100% PHP 8.2+ / CodeIgniter 4 (Zero Python, Zero CLI)
 * Dual-Mode Crawler (Master->Detail & Direct Cards/Table) + Multi-Page PDF Pipeline
 */
class ScraperService
{
    protected ?ScrappingJobModel $jobModel = null;
    protected WebCrawlerService $crawler;
    protected GeminiExtractorService $gemini;
    protected ExcelGeneratorService $excel;
    protected string $uploadsDir;
    protected string $exportsDir;

    public function __construct(?ScrappingJobModel $jobModel = null)
    {
        if ($jobModel !== null) {
            $this->jobModel = $jobModel;
        } else {
            $this->jobModel = new ScrappingJobModel();
        }
        $this->crawler  = new WebCrawlerService();
        $this->gemini   = new GeminiExtractorService();
        $this->excel    = new ExcelGeneratorService();

        $baseWritePath = defined('WRITEPATH') ? WRITEPATH : (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'writable' . DIRECTORY_SEPARATOR);
        $this->uploadsDir = rtrim($baseWritePath, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
        $this->exportsDir = rtrim($baseWritePath, '/\\') . DIRECTORY_SEPARATOR . 'exports' . DIRECTORY_SEPARATOR;

        if (!is_dir($this->uploadsDir)) {
            @mkdir($this->uploadsDir, 0775, true);
        }
        if (!is_dir($this->uploadsDir . 'pdf')) {
            @mkdir($this->uploadsDir . 'pdf', 0775, true);
        }
        if (!is_dir($this->exportsDir)) {
            @mkdir($this->exportsDir, 0775, true);
        }
    }

    /**
     * Resolusi aman lokasi fisik file PDF dengan fallback ke writable/uploads/pdf/ dan writable/uploads/
     */
    public function resolvePdfFilePath(string $primaryPath, string $fallbackInput = ''): string
    {
        $candidates = array_filter([
            $primaryPath,
            $fallbackInput,
            $primaryPath !== '' ? ($this->uploadsDir . 'pdf' . DIRECTORY_SEPARATOR . basename($primaryPath)) : '',
            $fallbackInput !== '' ? ($this->uploadsDir . 'pdf' . DIRECTORY_SEPARATOR . basename($fallbackInput)) : '',
            $primaryPath !== '' ? ($this->uploadsDir . basename($primaryPath)) : '',
            $fallbackInput !== '' ? ($this->uploadsDir . basename($fallbackInput)) : '',
        ]);

        foreach ($candidates as $path) {
            if (is_string($path) && $path !== '' && is_file($path)) {
                return $path;
            }
        }

        return $primaryPath !== '' ? $primaryPath : $fallbackInput;
    }

    /**
     * Normalisasi item tugas agar seragam dan aman dari error array/string
     */
    public function normalizeTask($task, string $defaultType = 'detail_page', ?string $defaultFilter = null): array
    {
        if (is_string($task)) {
            return [
                'type'          => $defaultType,
                'url'           => trim($task),
                'title'         => '',
                'content'       => '',
                'hints'         => [],
                'filter_label'  => $defaultFilter,
                'filter_params' => [],
                'page'          => 1,
                'max_pages'     => 5,
            ];
        }

        if (is_array($task)) {
            $filterLbl = isset($task['filter_label']) ? (string) $task['filter_label'] : $defaultFilter;
            $activeCat = isset($task['active_category']) && trim((string) $task['active_category']) !== ''
                ? (string) $task['active_category']
                : $filterLbl;

            $normalized = [
                'type'            => (string) ($task['type'] ?? $defaultType),
                'url'             => trim((string) ($task['url'] ?? '')),
                'title'           => (string) ($task['title'] ?? ''),
                'content'         => (string) ($task['content'] ?? ''),
                'hints'           => is_array($task['hints'] ?? null) ? $task['hints'] : [],
                'filter_label'    => $filterLbl,
                'active_category' => $activeCat,
                'filter_params'   => is_array($task['filter_params'] ?? null) ? $task['filter_params'] : [],
                'page'            => (int) ($task['page'] ?? 1),
                'max_pages'       => (int) ($task['max_pages'] ?? 5),
            ];

            if (isset($task['json_record']) && is_array($task['json_record'])) {
                $normalized['json_record'] = $task['json_record'];
            }
            if (isset($task['api_meta']) && is_array($task['api_meta'])) {
                $normalized['api_meta'] = $task['api_meta'];
            }

            if (($normalized['type'] === 'pdf_chunk' || $normalized['type'] === 'pdf_page')) {
                $normalized['file_path']         = (string) ($task['file_path'] ?? '');
                $normalized['original_filename'] = (string) ($task['original_filename'] ?? '');
                $normalized['start_page']        = (int) ($task['start_page'] ?? 1);
                $normalized['end_page']          = (int) ($task['end_page'] ?? $normalized['start_page']);
                $normalized['total_pages']       = (int) ($task['total_pages'] ?? 1);
                $normalized['engine']            = (string) ($task['engine'] ?? 'text_parser');
                $normalized['scope_limit']       = (int) ($task['scope_limit'] ?? 0);
                if ($normalized['url'] === '') {
                    $normalized['url'] = "pdf-chunk://{$normalized['start_page']}-{$normalized['end_page']}";
                }
            }

            return $normalized;
        }

        return [
            'type'          => $defaultType,
            'url'           => '',
            'title'         => '',
            'content'       => '',
            'hints'         => [],
            'filter_label'  => $defaultFilter,
            'filter_params' => [],
            'page'          => 1,
            'max_pages'     => 5,
        ];
    }

    /**
     * MODUL 5: QUALITY GATE ANTI-BARIS KOSONG (Entity Validation Gate)
     * Memeriksa apakah baris data hasil ekstraksi merupakan profil entitas yang valid.
     * Jika seluruh atribut entitas bernilai '-' atau kosong, atau judulnya halaman statis, buang otomatis!
     */
    public function isValidEntityRow(array $row, array $selectedFields, array $task = []): bool
    {
        if (empty($row)) {
            return false;
        }

        // 1. Cek judul tugas / entitas terhadap rute dan judul statis
        $title = strtolower(trim((string) ($task['title'] ?? ($row['Nama'] ?? ($row['Nama Usaha / Toko'] ?? ($row['Judul'] ?? ''))))));
        $staticKeywords = [
            'disklaimer', 'disclaimer', 'kebijakan privasi', 'privacy policy',
            'syarat & ketentuan', 'syarat dan ketentuan', 'terms of service',
            'tentang kami', 'about us', 'kontak kami', 'contact us', 'hubungi kami',
            'beranda', 'home', 'halaman utama', 'login', 'daftar', 'register',
            'page not found', '404 not found', 'access denied', 'forbidden', 'error'
        ];
        foreach ($staticKeywords as $kw) {
            if ($title === $kw || str_starts_with($title, $kw . ' -') || str_starts_with($title, $kw . ' |')) {
                return false;
            }
        }

        // 1b. Cek URL tugas & kolom URL: TOLAK jika merupakan URL filter atau listing! (Kecuali tugas direct_item, pdf_page, pdf_chunk)
        $isDirectOrPdf = in_array($task['type'] ?? '', ['direct_item', 'pdf_page', 'pdf_chunk'], true);
        if (!$isDirectOrPdf) {
            $taskUrl = trim((string) ($task['url'] ?? ''));
            if (!empty($taskUrl) && ($this->crawler->isFilterOrListingUrl($taskUrl) || !$this->crawler->isEntityDetailUrl($taskUrl))) {
                return false;
            }
        }

        // 1c. Tolak baris header tabel yang berulang (misal nilai sel == nama kolom)
        if (!isset($this->gemini)) {
            $this->gemini = new GeminiExtractorService();
        }
        if ($this->gemini->isRepeatedPdfHeaderRow($row, $selectedFields)) {
            return false;
        }

        // 1d. MODUL 4.2: Strict Anti-Navigation & Noise Row Filter khusus untuk baris Web
        $isPdfTask = in_array($task['type'] ?? '', ['pdf_page', 'pdf_chunk'], true);
        if (!$isPdfTask && !$this->isValidWebEntityRow($row, $selectedFields, $task)) {
            return false;
        }

        foreach ($row as $col => $val) {
            $cleanCol = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
            if (in_array($cleanCol, ['url', 'urldetail', 'link', 'tautan', 'linkdetail'], true)) {
                $urlVal = trim((string) $val);
                if (!empty($urlVal) && $urlVal !== '-') {
                    if ($this->crawler->isFilterOrListingUrl($urlVal) || !$this->crawler->isEntityDetailUrl($urlVal)) {
                        return false; // TOLAK TOTAL jika URL Detail mengarah ke listing/filter!
                    }
                }
            }
        }

        // 2. Cek apakah ada nilai substantif selain kolom meta (No, URL, Kategori)
        $substantiveCount = 0;
        foreach ($row as $col => $val) {
            $cleanCol = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
            // Lewati kolom metadata
            if (in_array($cleanCol, ['no', 'url', 'urldetail', 'link', 'tautan', 'linkdetail'], true)) {
                continue;
            }
            $v = trim((string) $val);
            if ($v !== '' && $v !== '-' && $v !== 'Tidak Tersedia' && $v !== 'N/A' && strcasecmp($v, 'null') !== 0) {
                $substantiveCount++;
            }
        }

        // Harus ada minimal 1 atribut entitas bernilai substantif nyata
        return $substantiveCount >= 1;
    }

    /**
     * MODUL 4.1: Universal JSON-to-Row Flattener (flattenAndMapJsonRecord)
     * Meratakan properti objek JSON bersarang (misal alamat.kota, contact.phone, profile.name, KodeEmiten,
     * NamaEmiten, Sektor, SubSektor, Telepon, Email, Website) menjadi string bersih ke dalam kolom
     * kanonik pilihan pengguna tanpa pernah menghasilkan teks "Array" atau JSON mentah yang tidak terbaca.
     */
    public function flattenAndMapJsonRecord(
        array $rawJson,
        array $selectedFields,
        ?string $activeCategory = null,
        string $sourceUrl = ''
    ): array {
        if (!isset($this->gemini)) {
            $this->gemini = new GeminiExtractorService();
        }

        // 1. Ratakan struktur JSON bersarang ke dalam map flat [dotKey => scalarStr] dan [normLeafKey => scalarStr]
        $flatDotMap = [];
        $flatNormMap = [];
        $flatCanonMap = [];

        $flattenFn = function (array $node, string $prefix = '') use (&$flattenFn, &$flatDotMap, &$flatNormMap, &$flatCanonMap): void {
            foreach ($node as $k => $v) {
                $keyStr = (string) $k;
                $fullKey = $prefix !== '' ? ($prefix . '.' . $keyStr) : $keyStr;

                if (is_array($v)) {
                    if (array_is_list($v)) {
                        $scalarItems = [];
                        foreach ($v as $subItem) {
                            if (is_scalar($subItem) && !is_bool($subItem)) {
                                $s = trim((string) $subItem);
                                if ($s !== '') {
                                    $scalarItems[] = $s;
                                }
                            } elseif (is_array($subItem)) {
                                foreach (['name', 'nama', 'title', 'label', 'value'] as $nameKey) {
                                    if (!empty($subItem[$nameKey]) && is_scalar($subItem[$nameKey])) {
                                        $scalarItems[] = trim((string) $subItem[$nameKey]);
                                        break;
                                    }
                                }
                            }
                        }
                        if (!empty($scalarItems)) {
                            $joined = implode(', ', array_unique($scalarItems));
                            $flatDotMap[$fullKey] = $joined;
                            $normLeaf = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $keyStr));
                            if ($normLeaf !== '' && (!isset($flatNormMap[$normLeaf]) || $flatNormMap[$normLeaf] === '-')) {
                                $flatNormMap[$normLeaf] = $joined;
                            }
                        }
                    } else {
                        $flattenFn($v, $fullKey);
                    }
                } elseif (is_scalar($v) && !is_bool($v)) {
                    $valStr = trim((string) $v);
                    if ($valStr === '' || strcasecmp($valStr, 'null') === 0) {
                        continue;
                    }
                    $flatDotMap[$fullKey] = $valStr;

                    $normFull = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $fullKey));
                    $normLeaf = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $keyStr));
                    if ($normFull !== '') {
                        $flatNormMap[$normFull] = $valStr;
                    }
                    if ($normLeaf !== '' && (!isset($flatNormMap[$normLeaf]) || $flatNormMap[$normLeaf] === '-')) {
                        $flatNormMap[$normLeaf] = $valStr;
                    }

                    $humanKey = preg_replace('/(?<!^)[A-Z]/', ' $0', str_replace(['_', '.', '-'], ' ', $keyStr));
                    $canon = $this->gemini->mapToCanonicalColumnName(trim((string) $humanKey));
                    if ($canon !== '' && (!isset($flatCanonMap[$canon]) || $flatCanonMap[$canon] === '-')) {
                        $flatCanonMap[$canon] = $valStr;
                    }
                }
            }
        };

        $flattenFn($rawJson);

        // Gabungkan alamat bertingkat jika ada sub-key alamat (misal alamat.jalan, alamat.kota, alamat.provinsi)
        $addressParts = [];
        foreach (['jalan', 'street', 'alamat', 'address', 'alamatusaha', 'alamatkantor', 'kecamatan', 'kota', 'kabupaten', 'city', 'provinsi', 'province'] as $addrKey) {
            if (!empty($flatNormMap[$addrKey]) && !in_array($flatNormMap[$addrKey], $addressParts, true)) {
                $addressParts[] = $flatNormMap[$addrKey];
            }
        }

        // 2. Petakan ke setiap kolom dalam $selectedFields
        $cleanColNames = [];
        foreach ($selectedFields as $f) {
            $cName = is_array($f) ? (string) ($f['name'] ?? '') : (string) $f;
            $cName = trim($cName);
            if ($cName !== '') {
                $cleanColNames[] = $cName;
            }
        }
        if (empty($cleanColNames)) {
            $cleanColNames = ['Nama Usaha / Entitas', 'Kategori', 'Alamat Lengkap', 'No. Telepon / WhatsApp', 'Email', 'Website'];
        }

        $hasDedicatedCodeCol = false;
        foreach ($cleanColNames as $cn) {
            $cnNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $cn));
            if (str_contains($cnNorm, 'kode') || str_contains($cnNorm, 'ticker')) {
                $hasDedicatedCodeCol = true;
                break;
            }
        }

        $mappedRow = [];
        foreach ($cleanColNames as $col) {
            $colNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $col));
            $colCanon = $this->gemini->mapToCanonicalColumnName($col);
            $val = '-';

            // A. Exact key match atau dot-notation match
            if (isset($flatDotMap[$col]) && $flatDotMap[$col] !== '') {
                $val = $flatDotMap[$col];
            } elseif ($colNorm !== '' && isset($flatNormMap[$colNorm]) && $flatNormMap[$colNorm] !== '') {
                $val = $flatNormMap[$colNorm];
            } elseif ($colCanon !== '' && isset($flatCanonMap[$colCanon]) && $flatCanonMap[$colCanon] !== '') {
                $val = $flatCanonMap[$colCanon];
            }

            // B. Sinonim semantik per kategori kolom kanonik
            if ($val === '-' || $val === '') {
                if ($colCanon === 'Nama Usaha / Entitas' || str_starts_with($colNorm, 'nama') || in_array($colNorm, ['perusahaan', 'usaha', 'entitas', 'judul', 'emiten'], true)) {
                    foreach (['namaemiten', 'namausaha', 'namaperusahaan', 'companyname', 'name', 'nama', 'title', 'judul', 'entityname', 'brand', 'toko'] as $kCand) {
                        if (!empty($flatNormMap[$kCand])) {
                            $val = $flatNormMap[$kCand];
                            break;
                        }
                    }
                    // Jika terdapat KodeEmiten dan tidak ada kolom Kode terpisah, sertakan kode ticker di belakang/depan nama
                    if ($val !== '-' && !$hasDedicatedCodeCol && !empty($flatNormMap['kodeemiten']) && !str_contains($val, $flatNormMap['kodeemiten'])) {
                        $val = $val . ' (' . $flatNormMap['kodeemiten'] . ')';
                    }
                } elseif (str_contains($colNorm, 'kode') || str_contains($colNorm, 'ticker')) {
                    foreach (['kodeemiten', 'kode', 'code', 'ticker', 'symbol', 'id'] as $kCand) {
                        if (!empty($flatNormMap[$kCand])) {
                            $val = $flatNormMap[$kCand];
                            break;
                        }
                    }
                } elseif ($colCanon === 'Kategori' || in_array($colNorm, ['kategori', 'sektor', 'subsektor', 'bidangusaha', 'komoditas', 'jenisusaha', 'industri'], true)) {
                    foreach (['sektor', 'subsektor', 'subindustri', 'namakategori', 'kategori', 'category', 'sector', 'industry', 'bidangusaha', 'jenisusaha', 'komoditas', 'kegiatanusahautama'] as $kCand) {
                        if (!empty($flatNormMap[$kCand])) {
                            $val = $flatNormMap[$kCand];
                            break;
                        }
                    }
                    if (($val === '-' || $val === '') && !empty($activeCategory) && !in_array(strtolower(trim($activeCategory)), ['semua', 'halaman utama', 'sesuai url input', 'all'], true)) {
                        $val = $activeCategory;
                    }
                } elseif ($colCanon === 'Alamat Lengkap' || str_contains($colNorm, 'alamat') || $colNorm === 'lokasi') {
                    foreach (['alamat', 'alamatlengkap', 'alamatusaha', 'alamatkantor', 'address', 'fulladdress', 'officeaddress', 'street', 'jalan', 'lokasi'] as $kCand) {
                        if (!empty($flatNormMap[$kCand])) {
                            $val = $flatNormMap[$kCand];
                            break;
                        }
                    }
                    if (($val === '-' || $val === '') && !empty($addressParts)) {
                        $val = implode(', ', $addressParts);
                    }
                } elseif ($colCanon === 'Wilayah' || in_array($colNorm, ['wilayah', 'kota', 'kabupaten', 'provinsi', 'daerah', 'negara', 'country'], true)) {
                    foreach (['kota', 'kabupaten', 'city', 'wilayah', 'provinsi', 'province', 'region', 'daerah', 'country', 'negara', 'alamatkopi', 'alamatlement'] as $kCand) {
                        if (!empty($flatNormMap[$kCand])) {
                            $val = $flatNormMap[$kCand];
                            break;
                        }
                    }
                    // Jika masih belum ada, coba cari sub-key yang berakhiran kota/city/provinsi
                    if ($val === '-' || $val === '') {
                        foreach ($flatNormMap as $nk => $nv) {
                            if (preg_match('/(?:kota|kabupaten|city|provinsi|province|region|country)$/', $nk) && $nv !== '') {
                                $val = $nv;
                                break;
                            }
                        }
                    }
                } elseif ($colCanon === 'No. Telepon / WhatsApp' || str_contains($colNorm, 'telepon') || str_contains($colNorm, 'telp') || str_contains($colNorm, 'whatsapp') || str_contains($colNorm, 'kontak') || $colNorm === 'nohp') {
                    foreach (['telepon', 'telp', 'phone', 'nohp', 'notelp', 'notelepon', 'whatsapp', 'wa', 'mobile', 'contactphone', 'handphone', 'faks', 'fax'] as $kCand) {
                        if (!empty($flatNormMap[$kCand])) {
                            $val = $flatNormMap[$kCand];
                            break;
                        }
                    }
                    if ($val === '-' || $val === '') {
                        foreach ($flatNormMap as $nk => $nv) {
                            if (preg_match('/(?:phone|telepon|telp|whatsapp|mobile|nohp)/', $nk) && $nv !== '') {
                                $val = $nv;
                                break;
                            }
                        }
                    }
                } elseif ($colCanon === 'Email' || str_contains($colNorm, 'email') || $colNorm === 'surel') {
                    foreach (['email', 'surel', 'mail', 'companyemail', 'contactemail', 'emailperusahaan'] as $kCand) {
                        if (!empty($flatNormMap[$kCand])) {
                            $val = $flatNormMap[$kCand];
                            break;
                        }
                    }
                    if ($val === '-' || $val === '') {
                        foreach ($flatNormMap as $nk => $nv) {
                            if (str_contains($nk, 'email') && $nv !== '') {
                                $val = $nv;
                                break;
                            }
                        }
                    }
                } elseif ($colCanon === 'Website' || in_array($colNorm, ['website', 'situs', 'web'], true)) {
                    foreach (['website', 'situs', 'web', 'homepage', 'domain', 'siteurl', 'companyurl'] as $kCand) {
                        if (!empty($flatNormMap[$kCand])) {
                            $val = $flatNormMap[$kCand];
                            break;
                        }
                    }
                } elseif ($colCanon === 'URL Detail' || in_array($colNorm, ['url', 'urldetail', 'link', 'urllinksumber', 'linksumber'], true)) {
                    foreach (['detailurl', 'url', 'link', 'href', 'permalink'] as $kCand) {
                        if (!empty($flatNormMap[$kCand])) {
                            $val = $flatNormMap[$kCand];
                            break;
                        }
                    }
                    if (($val === '-' || $val === '') && $sourceUrl !== '') {
                        $val = $sourceUrl;
                    }
                } elseif ($colCanon === 'Deskripsi' || str_contains($colNorm, 'deskripsi') || str_contains($colNorm, 'kegiatan')) {
                    foreach (['kegiatanusahautama', 'deskripsi', 'description', 'about', 'summary', 'keterangan', 'subindustri'] as $kCand) {
                        if (!empty($flatNormMap[$kCand])) {
                            $val = $flatNormMap[$kCand];
                            break;
                        }
                    }
                }
            }

            // Pastikan tidak pernah ada nilai "Array"
            if (is_array($val) || strcasecmp(trim((string) $val), 'Array') === 0) {
                $val = '-';
            }

            $mappedRow[$col] = trim((string) $val) !== '' ? trim((string) $val) : '-';
        }

        // 3. Pewarisan Kategori Aktif Otomatis (MODUL 3.2) jika kolom Kategori masih kosong atau "-"
        if (!empty($activeCategory) && !in_array(strtolower(trim($activeCategory)), ['semua', 'halaman utama', 'sesuai url input', 'all', 'default'], true)) {
            foreach ($cleanColNames as $col) {
                $cCanon = $this->gemini->mapToCanonicalColumnName($col);
                $cNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $col));
                if ($cCanon === 'Kategori' || in_array($cNorm, ['kategori', 'sektor', 'subsektor', 'bidangusaha', 'komoditas'], true)) {
                    if (($mappedRow[$col] ?? '-') === '-' || trim((string) ($mappedRow[$col] ?? '')) === '') {
                        $mappedRow[$col] = trim($activeCategory);
                    }
                }
            }
        }

        return $this->sanitizeStructuredRowFields($mappedRow);
    }

    /**
     * MODUL 4.2: Strict Anti-Navigation & Noise Row Filter (isValidWebEntityRow)
     * Menolak baris ekstraksi web apabila:
     * 1. Kolom utama (Nama Usaha / Entitas atau kolom pertama) berisi teks navigasi/UI standar
     *    (Home, Beranda, About, Tentang Kami, Contact, Hubungi Kami, Login, Masuk, Register, Daftar,
     *    Privacy Policy, Terms, Sitemap, Next, Previous, Read More, Selengkapnya, Search, Cari).
     * 2. Seluruh kolom pendukung bernilai "-" DAN kolom utama hanya terdiri dari 1 kata generik atau simbol.
     * 3. Baris merupakan duplikat header tabel.
     */
    public function isValidWebEntityRow(array $row, array $selectedFields = [], array $task = []): bool
    {
        if (empty($row)) {
            return false;
        }

        if (!isset($this->gemini)) {
            $this->gemini = new GeminiExtractorService();
        }

        // 1. Tolak jika merupakan duplikat header tabel
        if ($this->gemini->isRepeatedPdfHeaderRow($row, $selectedFields)) {
            return false;
        }

        $cleanColNames = [];
        foreach ($selectedFields as $f) {
            $cName = is_array($f) ? (string) ($f['name'] ?? '') : (string) $f;
            $cName = trim($cName);
            if ($cName !== '') {
                $cleanColNames[] = $cName;
            }
        }
        if (empty($cleanColNames)) {
            $cleanColNames = array_keys($row);
        }

        $mainCol = $cleanColNames[0] ?? 'Nama';
        foreach ($cleanColNames as $f) {
            $fNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $f));
            if (str_starts_with($fNorm, 'nama') || in_array($fNorm, ['perusahaan', 'usaha', 'produk', 'judul', 'entitas', 'emiten'], true)) {
                $mainCol = $f;
                break;
            }
        }

        $mainVal = trim((string) ($row[$mainCol] ?? ($row[$cleanColNames[0]] ?? '')));
        if ($mainVal === '' || $mainVal === '-' || $mainVal === '–' || strcasecmp($mainVal, 'null') === 0 || strcasecmp($mainVal, 'Array') === 0) {
            return false;
        }

        // Bersihkan simbol panah / bullet di awal/akhir untuk pengecekan label navigasi
        $normalizedMain = strtolower(trim(preg_replace('/^[\s›»>«‹<\-–—•·|]+|[\s›»>«‹<\-–—•·|]+$/u', '', $mainVal)));
        $normalizedMain = trim(preg_replace('/\s+/u', ' ', $normalizedMain));

        $navigationLabels = [
            'home', 'beranda', 'halaman utama', 'main page', 'index',
            'about', 'about us', 'tentang', 'tentang kami', 'profil kami',
            'contact', 'contact us', 'hubungi kami', 'kontak', 'kontak kami',
            'login', 'sign in', 'signin', 'masuk', 'log in',
            'register', 'sign up', 'signup', 'daftar', 'registrasi',
            'logout', 'sign out', 'keluar',
            'privacy policy', 'kebijakan privasi', 'privacy', 'privasi',
            'terms', 'terms of service', 'terms & conditions', 'terms and conditions', 'syarat & ketentuan', 'syarat dan ketentuan',
            'sitemap', 'peta situs', 'site map',
            'next', 'next page', 'previous', 'prev', 'selanjutnya', 'sebelumnya', 'berikutnya', 'halaman berikutnya',
            'read more', 'learn more', 'view details', 'selengkapnya', 'lihat detail', 'baca selengkapnya',
            'search', 'cari', 'pencarian', 'filter', 'reset',
            'menu', 'navigation', 'toggle navigation', 'skip to content', 'back to top', 'kembali', 'back',
            'faq', 'help', 'bantuan', 'support', 'disclaimer', 'disklaimer', 'cookie policy',
            'all categories', 'semua kategori', 'all', 'semua', 'english', 'indonesia'
        ];

        if (in_array($normalizedMain, $navigationLabels, true)) {
            return false;
        }
        if (preg_match('/\b(?:forgot\s+your\s+password|forgot\s+your\s+username|create\s+an?\s+account|privacy\s+policy|terms\s+of\s+service|all\s+rights\s+reserved|cookie\s+policy)\b/iu', $normalizedMain)) {
            return false;
        }

        // Hitung kolom pendukung yang memiliki nilai riil (selain kolom utama, No, dan URL sumber)
        $supportingFilled = 0;
        $nonMetaColsCount = 0;
        foreach ($cleanColNames as $col) {
            if ($col === $mainCol) {
                continue;
            }
            $cNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
            if (in_array($cNorm, ['no', 'nomor', 'url', 'urldetail', 'link', 'tautan', 'linkdetail', 'urllinksumber'], true)) {
                continue;
            }
            $nonMetaColsCount++;
            $v = trim((string) ($row[$col] ?? '-'));
            if ($v !== '' && $v !== '-' && $v !== '–' && $v !== 'Tidak Tersedia' && $v !== 'N/A' && strcasecmp($v, 'null') !== 0) {
                $supportingFilled++;
            }
        }

        // 2. Tolak jika seluruh kolom pendukung bernilai "-" DAN kolom utama hanya terdiri dari 1 kata generik atau simbol/angka murni
        if (preg_match('/^[\d\W_]+$/u', $mainVal)) {
            return false;
        }

        if ($nonMetaColsCount >= 1 && $supportingFilled === 0) {
            $words = array_values(array_filter(preg_split('/\s+/u', $mainVal) ?: [], fn($w) => $w !== ''));
            if (count($words) <= 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * MODUL 5: Deteksi Kalimat Narasi, Penjelasan, & Teks Front-Matter
     */
    public function isNarrativeProseOrNoiseText(string $text): bool
    {
        $clean = trim($text);
        if ($clean === '' || $clean === '-') {
            return false;
        }

        // Kata kunci noise front-matter & teks kredit ilustrasi / hak cipta
        if (preg_match('/\b(?:freepik\.com|unsplash\.com|katalog\s+dalam\s+terbitan|kdt|isbn|issn|hak\s*cipta|all\s*rights\s*reserved|tanpa\s+izin\s+tertulis|dilaksanakan\s+updating|adalah\s+data|merupakan\s+rangkaian|dilarang\s+(?:mengutip|memperbanyak)|undang-undang\s+hak\s+cipta|dicetak\s+oleh|diterbitkan\s+oleh|desain\s+sampul|volume\s+\d+[\s,]+\d{4})\b/iu', $clean)) {
            return true;
        }

        // Periksa jumlah kata untuk deteksi paragraf kalimat narasi
        $words = @preg_split('/\s+/u', $clean, -1, PREG_SPLIT_NO_EMPTY);
        $wordCount = is_array($words) ? count($words) : count(explode(' ', $clean));

        if ($wordCount > 12) {
            // Paragraf lanjutan diawali huruf kecil
            if (preg_match('/^[a-z]/u', $clean)) {
                return true;
            }
            // Mengandung kata penghubung kalimat berjalan
            if (preg_match('/\b(?:adalah|merupakan|sebagaimana|dimaksud|berdasarkan|meliputi|terdiri\s+dari|dalam\s+rangka|pada\s+tahun|dengan\s+tujuan)\b/iu', $clean)) {
                return true;
            }
        }

        return false;
    }

    /**
     * MODUL 4 & MODUL 5: Quality Gate Khusus Baris PDF & Penyelarasan Kolom
     * - Tolak baris kalimat narasi, penjelasan panjang, atau teks front-matter
     * - Tolak baris jika seluruh kolomnya bernilai '-' atau kosong
     * - Tolak baris jika hanya 1 kolom yang terisi sementara kolom lainnya '-' (mencegah kop surat/sub-bab/nomor halaman lolos)
     * - Tolak baris jika skema >= 3 kolom dan seluruh atribut pendukung bernilai '-'
     * - Tolak baris pengulangan header tabel (isRepeatedPdfHeaderRow) dan baris rekapitulasi/total (isPdfSummaryOrNoiseRow)
     */
    public function isValidPdfEntityRow(array $row, array $selectedFields): bool
    {
        if (empty($row)) {
            return false;
        }

        if (!isset($this->gemini)) {
            $this->gemini = new GeminiExtractorService();
        }

        if ($this->gemini->isRepeatedPdfHeaderRow($row, $selectedFields)) {
            return false;
        }

        if ($this->gemini->isPdfSummaryOrNoiseRow($row)) {
            return false;
        }

        $cleanColNames = [];
        foreach ($selectedFields as $f) {
            $cName = is_array($f) ? (string) ($f['name'] ?? '') : (string) $f;
            $cName = trim($cName);
            if ($cName !== '') {
                $cleanColNames[] = $cName;
            }
        }
        if (empty($cleanColNames)) {
            $cleanColNames = array_keys($row);
        }

        // 1. MODUL 4 & 5: Quality Gate Kalimat Narasi, Front-Matter & Larangan Atribut Murni pada Kolom Utama
        $mainCol = $cleanColNames[0] ?? 'Nama';
        foreach ($cleanColNames as $f) {
            $fNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $f));
            if (str_starts_with($fNorm, 'nama') || in_array($fNorm, ['perusahaan', 'usaha', 'produk', 'judul', 'entitas'], true)) {
                $mainCol = $f;
                break;
            }
        }
        $mainVal = trim((string) ($row[$mainCol] ?? ($row[$cleanColNames[0]] ?? '')));
        if ($mainVal === '' || $mainVal === '-' || $mainVal === '–' || $mainVal === 'Tidak Tersedia' || $mainVal === 'N/A' || strcasecmp($mainVal, 'null') === 0) {
            return false;
        }
        if ($this->isNarrativeProseOrNoiseText($mainVal)) {
            return false;
        }
        // Tolak jika nama entitas berupa angka/kode pos murni, running title buku, atau diawali label atribut
        if (preg_match('/^\d+$/', $mainVal) || preg_match('/^DIREKTORI\s+(?:USAHA|PERUSAHAAN)\s+PERTANIAN(?:\s+LAINNYA)?\b/iu', $mainVal)) {
            return false;
        }
        if ($this->gemini->isAttributeOrContinuationLine($mainVal)) {
            return false;
        }

        $filledColumns = 0;
        $supportingFilledColumns = 0;
        $totalTrackedColumns = count($cleanColNames);

        foreach ($cleanColNames as $col) {
            $v = trim((string) ($row[$col] ?? ''));
            $isFilled = ($v !== '' && $v !== '-' && $v !== '–' && $v !== 'Tidak Tersedia' && $v !== 'N/A' && strcasecmp($v, 'null') !== 0);
            if ($isFilled) {
                $filledColumns++;
                if ($col !== $mainCol) {
                    $supportingFilledColumns++;
                }
            }
        }

        if ($filledColumns === 0) {
            return false;
        }

        // MODUL 4: Universal Row Validator - terima record dari jenis PDF apa pun selama:
        // - Tidak seluruh kolomnya berisi '-' ($filledColumns > 0)
        // - Memiliki minimal 2 kolom yang berisi nilai riil (!= '-') ketika jumlah kolom terpilih >= 2
        // - Bukan baris header tabel berulang, nomor halaman, atau teks hak cipta/TOC
        if ($totalTrackedColumns >= 2 && $filledColumns < 2) {
            return false;
        }

        return true;
    }

    /**
     * MODUL 4: Pembersihan Awalan Label Atribut pada Sel Data PDF
     */
    public function cleanPdfCellAttributeLabel($val): string
    {
        if (!isset($this->gemini)) {
            $this->gemini = new GeminiExtractorService();
        }
        return $this->gemini->cleanAttributePrefix((string) $val);
    }

    /**
     * Memeriksa apakah suatu baris hanya berisi judul grup/wilayah yang berdiri sendiri
     */
    protected function isPdfStandaloneGroupTitleRow(array $row, string $mainVal, array $selectedFields): bool
    {
        if (!isset($this->gemini)) {
            $this->gemini = new GeminiExtractorService();
        }
        $detected = $this->gemini->detectGroupContextLine($mainVal);
        if ($detected === null) {
            return false;
        }

        $filledNonMain = 0;
        foreach ($selectedFields as $col) {
            $colKey = is_array($col) ? (string) ($col['name'] ?? '') : (string) $col;
            $colNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $colKey));
            if (in_array($colNorm, ['wilayah', 'kabupaten', 'kota', 'provinsi', 'daerah'], true)) {
                continue;
            }
            $v = trim((string) ($row[$colKey] ?? '-'));
            if ($v !== '' && $v !== '-' && $v !== 'Tidak Tersedia' && $v !== 'N/A' && strcasecmp($v, 'null') !== 0 && $v !== $mainVal) {
                $filledNonMain++;
            }
        }
        return $filledNonMain === 0;
    }

    /**
     * MODUL 4: Penggabung Fragmen Yatim & Validasi Kohesi Baris PDF
     * 1. Auto-Merge Baris Fragmen Lanjutan (Orphan Continuation Merger):
     *    Jika kolom identitas utama kosong/'-', sementara atribut pendukung memiliki nilai nyata,
     *    gabungkan nilai atribut tersebut ke baris entitas valid tepat sebelumnya.
     * 2. Filter Baris Non-Entitas (judul grup murni, header berulang, total/jumlah).
     * 3. Pembersihan Awalan Label Atribut ("Alamat :", "Telp :", dll.).
     * 4. Pewarisan [ACTIVE_GROUP_CONTEXT] untuk kolom wilayah/kategori jika bernilai '-'.
     */
    public function coalesceAndValidatePdfRows(
        array $rows,
        array $selectedFields,
        ?string $activeGroupContext = null,
        array $selectedPdfCategories = []
    ): array {
        if (empty($rows)) {
            return [];
        }

        if (!isset($this->gemini)) {
            $this->gemini = new GeminiExtractorService();
        }

        $cleanColNames = [];
        foreach ($selectedFields as $f) {
            $cName = is_array($f) ? (string) ($f['name'] ?? '') : (string) $f;
            $cName = trim($cName);
            if ($cName !== '') {
                $cleanColNames[] = $cName;
            }
        }
        if (empty($cleanColNames)) {
            $cleanColNames = array_keys($rows[0] ?? ['Nama' => '-']);
        }

        $coalesced = [];
        $firstCol = $cleanColNames[0] ?? 'Nama';
        $mainCol = $firstCol;
        foreach ($cleanColNames as $f) {
            $fNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $f));
            if (in_array($fNorm, ['nama', 'namausaha', 'namaentitas', 'namaperusahaan', 'namatoko', 'namalembaga', 'perusahaan', 'usaha', 'produk', 'judul'], true)) {
                $mainCol = $f;
                break;
            }
        }

        $currentCtx = $activeGroupContext;
        $selectedCategoryFallback = !empty($selectedPdfCategories) ? trim((string) ($selectedPdfCategories[0] ?? '')) : '';

        foreach ($rows as $r) {
            if (!is_array($r) || empty($r)) {
                continue;
            }

            // 1. Bersihkan label atribut dari setiap nilai sel
            $cleanedRow = [];
            foreach ($cleanColNames as $col) {
                $val = $r[$col] ?? ($this->gemini->matchColumnValue($r, $col, []));
                $valStr = is_scalar($val) ? trim((string) $val) : '';
                $cleanedVal = $this->cleanPdfCellAttributeLabel($valStr);
                $cleanedRow[$col] = ($cleanedVal !== '' && $cleanedVal !== null) ? $cleanedVal : '-';
            }

            $mainVal = trim((string) ($cleanedRow[$mainCol] ?? '-'));

            // Quality Gate MODUL 5: Tolak jika kolom utama berupa kalimat narasi / front-matter
            if ($this->isNarrativeProseOrNoiseText($mainVal)) {
                continue;
            }

            // Cek apakah ini baris judul grup/wilayah yang berdiri sendiri
            if ($this->isPdfStandaloneGroupTitleRow($cleanedRow, $mainVal, $cleanColNames)) {
                $detectedGroup = $this->gemini->detectGroupContextLine($mainVal);
                if ($detectedGroup !== null) {
                    $currentCtx = $detectedGroup;
                }
                continue;
            }

            // 2. MODUL 4: Hierarki Pewarisan Konteks untuk kolom Wilayah dan Kategori jika bernilai '-'
            foreach ($cleanColNames as $col) {
                $colNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
                if ($cleanedRow[$col] === '-' || empty($cleanedRow[$col])) {
                    if (in_array($colNorm, ['wilayah', 'kabupaten', 'kota', 'provinsi', 'daerah'], true)) {
                        if (!empty($currentCtx) && !preg_match('/^(?:SUBSEKTOR|SEKTOR|KATEGORI|BAB|BAGIAN)\b/iu', $currentCtx)) {
                            $cleanedRow[$col] = $currentCtx;
                        }
                    } elseif (in_array($colNorm, ['kategori', 'subsektor', 'sektor', 'bidang', 'bidangusaha', 'komoditas', 'jeniskomoditas', 'jeniskomoditasusaha'], true)) {
                        if (!empty($currentCtx) && !preg_match('/^(?:KABUPATEN|KOTA|PROVINSI|KECAMATAN|WILAYAH|DAERAH)\b/iu', $currentCtx)) {
                            $cleanedRow[$col] = $this->gemini->normalizeCategoryTitle($currentCtx) ?? $currentCtx;
                        } elseif ($selectedCategoryFallback !== '') {
                            $cleanedRow[$col] = $selectedCategoryFallback;
                        } elseif (!empty($currentCtx)) {
                            $cleanedRow[$col] = $currentCtx;
                        }
                    }
                }
            }

            // 3. Filter Baris Non-Entitas (Header tabel berulang & baris ringkasan Total/Jumlah)
            if ($this->gemini->isRepeatedPdfHeaderRow($cleanedRow, $cleanColNames) || $this->gemini->isPdfSummaryOrNoiseRow($cleanedRow)) {
                continue;
            }

            $hasValidMain = ($mainVal !== '' && $mainVal !== '-' && $mainVal !== 'Tidak Tersedia' && $mainVal !== 'N/A' && strcasecmp($mainVal, 'null') !== 0);

            // Hitung atribut pendukung yang terisi (selain kolom utama dan kolom wilayah)
            $hasSubstantiveDetails = false;
            foreach ($cleanColNames as $col) {
                if ($col === $mainCol) continue;
                $colNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
                if (in_array($colNorm, ['wilayah', 'kabupaten', 'kota', 'provinsi', 'daerah'], true)) continue;
                $v = trim((string) ($cleanedRow[$col] ?? '-'));
                if ($v !== '' && $v !== '-' && $v !== 'Tidak Tersedia' && $v !== 'N/A' && strcasecmp($v, 'null') !== 0) {
                    $hasSubstantiveDetails = true;
                    break;
                }
            }

            // 4. Auto-Merge Baris Fragmen Lanjutan (Orphan Continuation Merger)
            if (!$hasValidMain && $hasSubstantiveDetails && !empty($coalesced)) {
                $prevIdx = count($coalesced) - 1;
                foreach ($cleanColNames as $col) {
                    if ($col === $mainCol) continue;
                    $newVal = trim((string) ($cleanedRow[$col] ?? '-'));
                    if ($newVal === '' || $newVal === '-' || $newVal === 'Tidak Tersedia' || $newVal === 'N/A' || strcasecmp($newVal, 'null') === 0) {
                        continue;
                    }

                    $prevVal = trim((string) ($coalesced[$prevIdx][$col] ?? '-'));
                    if ($prevVal === '-' || $prevVal === '' || $prevVal === 'Tidak Tersedia' || $prevVal === 'N/A') {
                        $coalesced[$prevIdx][$col] = $newVal;
                    } elseif (!str_contains($prevVal, $newVal)) {
                        $coalesced[$prevIdx][$col] = $prevVal . ', ' . $newVal;
                    }
                }
                continue;
            }

            if (!$hasValidMain) {
                continue;
            }

            // Quality Gate MODUL 5: Pastikan baris memenuhi validasi entitas
            if (!$this->isValidPdfEntityRow($cleanedRow, $cleanColNames)) {
                continue;
            }

            $coalesced[] = $cleanedRow;
        }

        // Pastikan seluruh key terurut konsisten sesuai daftar kolom yang dipilih
        $finalOrdered = [];
        foreach ($coalesced as $crow) {
            $orderedRow = [];
            foreach ($cleanColNames as $col) {
                $orderedRow[$col] = $crow[$col] ?? '-';
            }
            // MODUL 4: Sanitasi nilai per tipe kolom
            $finalOrdered[] = $this->sanitizeStructuredRowFields($orderedRow);
        }

        return $finalOrdered;
    }

    /**
     * MODUL 4: Post-Extraction Field Value Sanitizer
     * Membersihkan nilai per tipe kolom dari kebocoran label tetangga,
     * menormalkan nomor telepon/WA, email, URL website, nama entitas, dan wilayah.
     */
    public function sanitizeStructuredRowFields(array $row): array
    {
        $sanitized = [];
        foreach ($row as $col => $val) {
            $colNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
            $valStr = is_scalar($val) ? trim((string) $val) : '';

            // 1. Pembersih Kolom Email
            if (in_array($colNorm, ['email', 'emailperusahaan', 'surel', 'mail'], true) || str_contains($colNorm, 'email')) {
                if (preg_match_all('/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/u', $valStr, $mEmails)) {
                    $validEmails = [];
                    $invalidTlds = ['telp', 'faks', 'fax', 'alamat', 'web', 'wa', 'hp', 'kel', 'kec', 'kab', 'kota'];
                    foreach ($mEmails[0] as $em) {
                        $parts = explode('.', $em);
                        $tld = strtolower(end($parts));
                        if (!in_array($tld, $invalidTlds, true)) {
                            $validEmails[] = $em;
                        }
                    }
                    $uniqueEmails = array_values(array_unique(array_filter($validEmails)));
                    $sanitized[$col] = !empty($uniqueEmails) ? implode(' / ', $uniqueEmails) : '-';
                } else {
                    $sanitized[$col] = '-';
                }
                continue;
            }

            // 2. Pembersih Kolom No. Telepon / WhatsApp
            if (in_array($colNorm, ['telepon', 'telp', 'notelepon', 'notelp', 'nohp', 'hp', 'whatsapp', 'wa', 'kontak', 'noteleponwhatsapp', 'noteleponwa'], true) || str_contains($colNorm, 'telepon') || str_contains($colNorm, 'telp') || str_contains($colNorm, 'whatsapp') || str_contains($colNorm, 'nohp')) {
                // Buang label atribut dan teks pengganggu
                $cleaned = preg_replace('/\b(?:Faks(?:\.?\s*[:\.]?\s*[\d\-–—]+)?|E-?mail\b.*|Instagram\b.*|Youtube\b.*|Website\b.*)/iu', '', $valStr);
                if (preg_match_all('/(?:\+62\s*8\d{8,12}|08\d{8,12}|\(?0\d{2,4}\)?[\s\-]?\d{5,8}|\b\d{7,15}\b)/u', $cleaned, $mPhones)) {
                    $uniquePhones = [];
                    foreach ($mPhones[0] as $ph) {
                        $normPh = preg_replace('/[^\d+]/', '', $ph);
                        if (strlen($normPh) >= 7 && !in_array($normPh, $uniquePhones, true)) {
                            $uniquePhones[] = $normPh;
                        }
                    }
                    $sanitized[$col] = !empty($uniquePhones) ? implode(' / ', $uniquePhones) : '-';
                } else {
                    $sanitized[$col] = '-';
                }
                continue;
            }

            // 3. Pembersih Kolom Website & Media Sosial
            if (in_array($colNorm, ['website', 'situs', 'web', 'url', 'link'], true) || str_contains($colNorm, 'website')) {
                // Hapus token label sosial media & normalisasi tanda hubung Unicode di dalam domain
                $cleaned = preg_replace('/\b(?:Instagram|IG|Whatsapp|WA|Youtube|Facebook|FB|Email|Telp|Faks)\b\s*[:\.]?\s*[^,\n]*/iu', '', $valStr);
                $cleaned = preg_replace('/(?<=[a-zA-Z0-9])[–—](?=[a-zA-Z0-9])/u', '-', (string) $cleaned);
                $cleaned = trim(preg_replace('/^[\s,–—\-:]+|[\s,–—\-:]+$/u', '', (string) $cleaned));
                if (preg_match('/(?:https?:\/\/[^\s,]+|[a-zA-Z0-9.\-]+\.(?:com|co\.id|go\.id|sch\.id|ac\.id|or\.id|net|org|id|io)[^\s,]*)/iu', $cleaned, $mWeb)) {
                    $cleanUrl = trim($mWeb[0], " \t\n\r\0\x0B.,:-–—");
                    $sanitized[$col] = ($cleanUrl !== '' && !str_contains($cleanUrl, 'bps.go.id')) ? $cleanUrl : '-';
                } else {
                    $sanitized[$col] = '-';
                }
                continue;
            }

            // 3b. Pembersih Kolom Media Sosial
            if (in_array($colNorm, ['mediasosial', 'sosialmedia', 'sosmed', 'medsos', 'akunmediasosial', 'instagram', 'youtube', 'facebook', 'tiktok', 'twitter'], true) || str_contains($colNorm, 'mediasosial') || str_contains($colNorm, 'sosialmedia') || str_contains($colNorm, 'sosmed')) {
                $valStr = preg_replace('/https?:\/\/[a-z0-9.\-]*bps\.go\.id\S*/iu', '', $valStr);
                $valStr = trim((string) $valStr, " \t\n\r\0\x0B.,:-–—|");
                $sanitized[$col] = ($valStr !== '' && $valStr !== '-' && $valStr !== '–') ? $valStr : '-';
                continue;
            }

            // 4. Pembersih Kolom Nama Usaha / Entitas
            if (str_starts_with($colNorm, 'nama') || in_array($colNorm, ['perusahaan', 'usaha', 'produk', 'judul', 'entitas'], true)) {
                // Bersihkan jika ada pemisah '|' yang menggabungkan 2 entitas
                if (str_contains($valStr, '|')) {
                    $parts = explode('|', $valStr);
                    $valStr = trim($parts[0]);
                }
                $valStr = preg_replace('/\s+/u', ' ', $valStr);
                $sanitized[$col] = $valStr !== '' ? $valStr : '-';
                continue;
            }

            // 5. Pembersih Kolom Wilayah (Pertahankan kombinasi hierarkis Kabupaten/Kota + Kecamatan)
            if (in_array($colNorm, ['wilayah', 'kabupaten', 'kota', 'provinsi', 'daerah', 'kabupatenkotakecamatan', 'kecamatan'], true)) {
                // Bersihkan angka dalam tanda kurung / statistik (misal "(30 unit usaha)")
                $valStr = preg_replace('/\s*\([^)]*\)/u', '', $valStr);
                // Hanya potong koma jika segmen kedua BUKAN sub-wilayah (Kec./Kel./Desa)
                if (str_contains($valStr, ',')) {
                    $parts = array_map('trim', explode(',', $valStr));
                    if (!empty($parts[1]) && preg_match('/^(?:kec\.?|kecamatan|kel\.?|kelurahan|desa)\b/iu', $parts[1])) {
                        $valStr = $parts[0] . ' - ' . $parts[1];
                    } else {
                        $valStr = $parts[0];
                    }
                }
                $valStr = trim((string) $valStr, " \t\n\r\0\x0B.,:-–—");
                $sanitized[$col] = $valStr !== '' ? $valStr : '-';
                continue;
            }

            // 6. Pembersih Kolom Kategori / Komoditas / Kegiatan
            if (in_array($colNorm, ['kategori', 'kategorikegiatan', 'komoditas', 'jeniskomoditas', 'jeniskomoditasusaha', 'subsektor', 'sektor', 'bidangusaha', 'kegiatan'], true) || str_contains($colNorm, 'kategori') || str_contains($colNorm, 'komoditas') || str_contains($colNorm, 'subsektor')) {
                $valStr = preg_replace('/https?:\/\/\S+/iu', '', $valStr);
                $valStr = preg_replace('/^(?:Jenis\s*komoditas(?:\s*\/\s*usaha)?|Komoditas(?:\s*\/\s*usaha)?|Kategori(?:\s*usaha)?|Subsektor|Sektor|Kegiatan)\s*[:\.]?\s*/iu', '', $valStr);
                $valStr = preg_replace('/\b(?:Telp|Faks|Fax|E\-?mail|Website|Instagram|Whatsapp|Youtube)\b.*$/iu', '', $valStr);
                if (str_contains($valStr, '|')) {
                    $valStr = trim(explode('|', $valStr)[0]);
                }
                $valStr = trim($valStr, " \t\n\r\0\x0B.,:-–—");
                $sanitized[$col] = $valStr !== '' ? $valStr : '-';
                continue;
            }

            // 7. Pembersih Kolom Alamat Lengkap
            if (in_array($colNorm, ['alamat', 'alamatlengkap', 'lokasi', 'domisili'], true) || str_contains($colNorm, 'alamat')) {
                $valStr = preg_replace('/https?:\/\/\S+/iu', '', $valStr);
                $valStr = preg_replace('/^(?:[\-–—]+\s*,\s*)+/u', '', (string) $valStr);
                $valStr = preg_replace('/^[\s:,\-–—]+/u', '', (string) $valStr);
                $valStr = trim((string) $valStr, " \t\n\r\0\x0B:,-–—");
                $sanitized[$col] = $valStr !== '' ? $valStr : '-';
                continue;
            }

            // Default cleaning
            $sanitized[$col] = $valStr !== '' ? $valStr : '-';
        }
        return $sanitized;
    }

    /**
     * Penyelarasan Urutan & Nama Key Baris PDF agar 100% identik dengan selected_fields
     */
    public function alignPdfRowColumns(array $row, array $selectedFields): array
    {
        if (empty($selectedFields)) {
            return $row;
        }

        if (!isset($this->gemini)) {
            $this->gemini = new GeminiExtractorService();
        }

        $aligned = [];
        foreach ($selectedFields as $col) {
            $colKey = is_array($col) ? (string) ($col['name'] ?? '') : (string) $col;
            $colKey = trim($colKey);
            if ($colKey === '') {
                continue;
            }
            if (array_key_exists($colKey, $row)) {
                $val = trim((string) $row[$colKey]);
            } else {
                $val = $this->gemini->matchColumnValue($row, $colKey, []);
            }
            $cleanVal = $this->cleanPdfCellAttributeLabel($val);
            $aligned[$colKey] = ($cleanVal !== '' && $cleanVal !== null) ? $cleanVal : '-';
        }

        return $this->sanitizeStructuredRowFields($aligned);
    }

    /**
     * MODUL 4: Validasi Lapis Kedua Filter Kategori PDF di PHP
     * Memastikan 100% baris yang disimpan benar-benar sesuai dengan kategori terpilih user.
     */
    public function filterPdfRowsBySelectedCategory(
        array $rows,
        array $selectedCategories,
        string $keywordFilter = '',
        ?string $activeGroupContext = null
    ): array {
        if (empty($rows)) {
            return [];
        }
        if (empty($selectedCategories) && empty($keywordFilter)) {
            return $rows;
        }

        $catTokens = [];
        foreach ($selectedCategories as $sc) {
            $scClean = strtolower(trim((string) $sc));
            if ($scClean !== '') {
                $catTokens[] = $scClean;
                if (preg_match('/(?:subsektor|kategori|bidang|sektor)\s+([a-z0-9\s]+)/i', $scClean, $mSub)) {
                    $catTokens[] = trim($mSub[1]);
                }
            }
        }
        $catTokens = array_values(array_unique(array_filter($catTokens)));

        $kwTokens = [];
        if ($keywordFilter !== '') {
            $kwTokens[] = strtolower(trim($keywordFilter));
        }

        $filteredRows = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;

            $rowValuesText = implode(' ', array_map('strval', array_values($row)));
            $ctxVal = (string) ($activeGroupContext ?? '');
            $combinedText = strtolower("{$rowValuesText} {$ctxVal}");

            // 1. Validasi Kategori Terpilih
            $matchCat = empty($catTokens);
            if (!$matchCat) {
                foreach ($catTokens as $tok) {
                    if (stripos($combinedText, $tok) !== false) {
                        $matchCat = true;
                        break;
                    }
                }
            }

            // 2. Validasi Keyword Kustom
            $matchKw = empty($kwTokens);
            if (!$matchKw) {
                foreach ($kwTokens as $ktok) {
                    if (stripos($combinedText, $ktok) !== false) {
                        $matchKw = true;
                        break;
                    }
                }
            }

            if ($matchCat && $matchKw) {
                $filteredRows[] = $row;
            }
        }

        return $filteredRows;
    }

    /**
     * MODUL 3.1: Normalisasi & Pembersihan Nilai Relasional ke struktur scrapping_companies
     */
    public function mapCanonicalRowToCompanyRecord(array $row, int $jobId = 0, array $jobMeta = []): ?array
{
    return PerusahaanModel::mapCanonicalRowToCompanyRecord($row, $jobId, $jobMeta); // DIUBAH: sebelumnya ScrappingCompanyModel
}

    /**
     * MODUL 4: Bulk Database Insert ke tabel scrapping_results & scrapping_companies
     */
public function bulkInsertResults(int $jobId, array $rows, array $jobMeta = []): int
{
    if (empty($rows)) {
        return 0;
    }

    $now = date('Y-m-d H:i:s');
    $records = [];
    foreach ($rows as $r) {
        $records[] = [
            'job_id'     => $jobId,
            'row_data'   => json_encode($r, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'created_at' => $now,
        ];
    }

    $db = ($this->jobModel !== null && isset($this->jobModel->db))
        ? $this->jobModel->db
        : \Config\Database::connect();

    // 1) Simpan ke scrapping_results
    try {
        if ($db->tableExists('scrapping_results')) {
            $db->table('scrapping_results')->insertBatch($records);
        }
    } catch (\Throwable $e) {
        log_message('error', '[bulkInsertResults] scrapping_results Job #' . $jobId . ': ' . $e->getMessage());
    }
        // Lengkapi info sumber bila pemanggil tidak mengirim $jobMeta
    if (empty($jobMeta['sumber_referensi']) && empty($jobMeta['source_input'])) {
        $jobRow = $this->jobModel->find($jobId);
        if ($jobRow) {
            $src = (string) ($jobRow['source_input'] ?? '');
            if (($jobRow['source_type'] ?? '') === 'pdf') {
                $schema = json_decode((string) ($jobRow['analyzed_schema'] ?? ''), true) ?: [];
                $src = (string) ($schema['original_filename'] ?? basename($src));
            }
            $jobMeta['sumber_referensi'] = $src;
            $jobMeta['source_input']     = (string) ($jobRow['source_input'] ?? '');
        }
    }

    // 2) Simpan ke tb_perusahaan (terpisah, tidak terpengaruh poin 1)
    try {
        if ($db->tableExists('tb_perusahaan')) {
            $companyModel = new PerusahaanModel();
            $companyModel->bulkInsertFromExtractedRows($jobId, $rows, $jobMeta);
        }
    } catch (\Throwable $e) {
        log_message('error', '[bulkInsertResults] tb_perusahaan Job #' . $jobId . ': ' . $e->getMessage());
    }

    return count($records);
}

    /**
     * Membuat entri job baru di database
     */
    public function createJob(string $sourceType, string $sourceInput, ?string $originalFilename = null): int
    {
        $dateStr = date('Ymd-His');
        $randomHex = substr(bin2hex(random_bytes(4)), 0, 6);
        $jobCode = "JOB-{$dateStr}-{$randomHex}";

        $slug = $this->excel->generateSlug($sourceType, $originalFilename ?: $sourceInput);

        $initialSchema = null;
        if ($sourceType === 'pdf') {
            $initialSchema = json_encode([
                'file_path'         => $this->resolvePdfFilePath($sourceInput),
                'original_filename' => $originalFilename ?: basename($sourceInput),
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
        }

        $data = [
            'job_code'          => $jobCode,
            'source_type'       => $sourceType,
            'source_input'      => $sourceInput,
            'source_slug'       => $slug,
            'detected_category' => 'Sedang Menganalisis Struktur Data...',
            'analyzed_schema'   => $initialSchema,
            'schema_columns'    => json_encode([], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'selected_fields'   => json_encode([], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'pending_urls'      => json_encode([], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'extracted_data'    => json_encode([], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'total_rows'        => 0,
            'excel_filename'    => null,
            'excel_path'        => null,
            'status'            => 'pending',
            'log_message'       => 'Tugas telah dibuat, siap untuk dianalisis.',
        ];

        return (int) $this->jobModel->insert($data, true);
    }

    /**
     * TAHAP 1: ANALISIS STRUKTUR CEPAT (QUICK STRUCTURE ANALYZER)
     */
    public function analyzeJob(int $jobId, ?string $customApiKey = null): array
    {
        $job = $this->jobModel->find($jobId);
        if (!$job) {
            return ['status' => 'failed', 'message' => "Job dengan ID #{$jobId} tidak ditemukan."];
        }

        $sourceType = $job['source_type'];
        $sourceInput = $job['source_input'];
        $existingSchema = !empty($job['analyzed_schema']) ? (json_decode($job['analyzed_schema'], true) ?: []) : [];
        $resolvedPdfPath = null;
        $originalFilename = $existingSchema['original_filename'] ?? null;

        if ($sourceType === 'url') {
            $analysis = $this->gemini->analyzeWebSource($sourceInput, $customApiKey);
        } else {
            // Resolusi path fisik file PDF secara presisi
            $pdfPath = $this->resolvePdfFilePath((string) ($existingSchema['file_path'] ?? ''), (string) $sourceInput);
            $resolvedPdfPath = $pdfPath;
            if (empty($originalFilename)) {
                $originalFilename = basename((string) $sourceInput);
            }
            $analysis = $this->gemini->analyzePdfSource($pdfPath, $customApiKey);
        }

        if ($analysis['status'] === 'failed') {
            $this->jobModel->update($jobId, [
                'status'      => 'failed',
                'log_message' => $analysis['message'] ?? 'Analisis gagal diproses.',
            ]);
            return $analysis;
        }

        $detectedCategory   = $analysis['detected_category'] ?? 'Data Terstruktur';
        $entityDefinition   = $analysis['entity_definition'] ?? null;
        $availableFilters   = $analysis['available_filters'] ?? [];
        $availableDropdowns = $analysis['available_dropdowns'] ?? [];
        $hiddenInputs       = $analysis['hidden_inputs'] ?? [];
        $detectedFields     = $analysis['detected_fields'] ?? [];
        $pendingUrls        = $analysis['pending_urls'] ?? [];
        $totalItems         = $analysis['total_items_found'] ?? count($pendingUrls);
        $totalPages         = (int) ($analysis['total_pages'] ?? 1);
        $extractionEngine   = $analysis['extraction_engine'] ?? ($sourceType === 'pdf' ? 'text_parser' : 'web_crawler');
        $mode               = $analysis['mode'] ?? ($sourceType === 'pdf' ? 'pdf_chunk' : 'detail_page');

        $hasInitialQuery    = !empty($analysis['has_initial_query']) || ($sourceType === 'url' && !empty(parse_url($sourceInput, PHP_URL_QUERY)));
        $initialQueryString = $analysis['initial_query_string'] ?? ($sourceType === 'url' ? (parse_url($sourceInput, PHP_URL_QUERY) ?? '') : '');

        // Penting: visited_detail_urls JANGAN diisi dulu di tahap analyze agar tidak memblokir antrean ekstraksi
        $analyzedPayload = [
            'mode'                 => $mode,
            'web_flow_archetype'   => $analysis['web_flow_archetype'] ?? null,
            'api_pagination_meta'  => $analysis['api_pagination_meta'] ?? null,
            'active_category'      => $analysis['active_category'] ?? null,
            'file_path'            => $resolvedPdfPath,
            'original_filename'    => $originalFilename,
            'total_pages'          => $totalPages,
            'first_data_page'      => $analysis['first_data_page'] ?? 1,
            'page_classifications' => $analysis['page_classifications'] ?? [],
            'extraction_engine'    => $extractionEngine,
            'entity_definition'    => $entityDefinition,
            'detected_category'    => $detectedCategory,
            'available_filters'    => $availableFilters,
            'available_dropdowns'  => $availableDropdowns,
            'detected_filters'     => $analysis['detected_filters'] ?? $availableFilters,
            'category_page_index'  => $analysis['category_page_index'] ?? [],
            'hidden_inputs'        => $hiddenInputs,
            'detected_fields'      => $detectedFields,
            'golden_sample'        => $analysis['golden_sample'] ?? null,
            'page_group_contexts'  => $analysis['page_group_contexts'] ?? [],
            'total_items_found'    => $totalItems,
            'has_initial_query'    => $hasInitialQuery,
            'initial_query_string' => $initialQueryString,
            'visited_detail_urls'  => [],
            'visited_list_hashes'  => [],
            'default_list_hash'    => null,
        ];

        // Simpan hasil analisis ke database
        $this->jobModel->update($jobId, [
            'status'            => 'analyzed',
            'detected_category' => $detectedCategory,
            'analyzed_schema'   => json_encode($analyzedPayload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'pending_urls'      => json_encode($pendingUrls, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'log_message'       => "Analisis selesai. Terdeteksi " . count($detectedFields) . " kolom dan {$totalItems} item/halaman (Mode: {$mode}).",
        ]);

        return [
            'status'               => 'success',
            'job_id'               => $jobId,
            'job_code'             => $job['job_code'],
            'source_type'          => $sourceType,
            'original_filename'    => $originalFilename,
            'total_pages'          => $totalPages,
            'extraction_engine'    => $extractionEngine,
            'mode'                 => $mode,
            'web_flow_archetype'   => $analysis['web_flow_archetype'] ?? null,
            'api_pagination_meta'  => $analysis['api_pagination_meta'] ?? null,
            'active_category'      => $analysis['active_category'] ?? null,
            'detected_category'    => $detectedCategory,
            'available_filters'    => $availableFilters,
            'available_dropdowns'  => $availableDropdowns,
            'detected_filters'     => $analysis['detected_filters'] ?? $availableFilters,
            'category_page_index'  => $analysis['category_page_index'] ?? [],
            'hidden_inputs'        => $hiddenInputs,
            'detected_fields'      => $detectedFields,
            'golden_sample'        => $analysis['golden_sample'] ?? null,
            'page_group_contexts'  => $analysis['page_group_contexts'] ?? [],
            'total_items_found'    => $totalItems,
            'has_initial_query'    => $hasInitialQuery,
            'initial_query_string' => $initialQueryString,
            'message'              => 'Struktur data berhasil dianalisis.',
        ];
    }

    /**
     * Menghitung produk Kartesius dari array multidimensi grup filter
     */
    public function computeCartesianProduct(array $input): array
    {
        $result = [[]];
        foreach ($input as $key => $values) {
            $append = [];
            foreach ($result as $product) {
                foreach ($values as $item) {
                    $product[$key] = $item;
                    $append[] = $product;
                }
            }
            $result = $append;
        }
        return $result;
    }

    /**
     * TAHAP 2: Inisialisasi Ekstraksi Terpilih (Membangun Antrean Dinamis 2-Fase)
     */
    public function initExtraction(
        int $jobId,
        array $selectedFields,
        string $scope = '5',
        $filter = null,
        int $maxPages = 5,
        ?string $filterMode = null,
        $selectedFiltersInput = null,
        ?string $pdfMode = 'auto',
        ?string $pdfKeywordFilter = null
    ): array {
        $job = $this->jobModel->getJobDecoded($jobId);
        if (!$job) {
            return ['status' => 'failed', 'message' => 'Job tidak ditemukan.'];
        }

        // Sanitasi & deduplikasi semantik selectedFields agar selalu unik dan terurut secara eksekutif
        $cleanSelectedFields = [];
        foreach ($selectedFields as $f) {
            $colName = is_array($f) ? ($f['name'] ?? ($f['label'] ?? '')) : (string) $f;
            $colName = trim($colName);
            if ($colName !== '' && $colName !== '-') {
                $cleanSelectedFields[] = $colName;
            }
        }
        $selectedFields = $this->gemini->normalizeAndDeduplicateColumns(array_values(array_unique($cleanSelectedFields)));

        $sourceType = $job['source_type'];
        $pendingTasks = [];
        $analyzedSchema = $job['analyzed_schema_arr'] ?? [];
        $availableFilters = $analyzedSchema['available_filters'] ?? [];
        $mode = $analyzedSchema['mode'] ?? 'detail_page';

        // Parsing filter terpilih dari $selectedFiltersInput maupun $filter
        $rawSelection = ($selectedFiltersInput !== null && $selectedFiltersInput !== '' && $selectedFiltersInput !== '[]')
            ? $selectedFiltersInput
            : $filter;

        $selectedFiltersList = [];
        if (!empty($rawSelection)) {
            if (is_array($rawSelection)) {
                $selectedFiltersList = $rawSelection;
            } elseif (is_string($rawSelection)) {
                $decoded = json_decode($rawSelection, true);
                if (is_array($decoded)) {
                    $selectedFiltersList = $decoded;
                } else {
                    $selectedFiltersList = [trim($rawSelection)];
                }
            }
        }

        if ($sourceType === 'pdf') {
            // MODUL 2 & 3: Antrean Chunk Multi-Halaman & Penyesuaian Engine Cerdas
            $filePath = $this->resolvePdfFilePath((string) ($analyzedSchema['file_path'] ?? ''), (string) $job['source_input']);
            $originalFilename = (string) ($analyzedSchema['original_filename'] ?? basename((string) $job['source_input']));
            $totalPages = (int) ($analyzedSchema['total_pages'] ?? 0);
            $firstDataPage = max(1, (int) ($analyzedSchema['first_data_page'] ?? 1));
            $categoryPageIndex = $analyzedSchema['category_page_index'] ?? [];

            if ((empty($categoryPageIndex) || $firstDataPage <= 1) && file_exists($filePath)) {
                $manifest = $this->gemini->ensurePdfPagesCached($filePath);
                if (empty($categoryPageIndex)) {
                    $categoryPageIndex = $manifest['category_page_index'] ?? [];
                }
                if (!empty($manifest['first_data_page'])) {
                    $firstDataPage = max(1, (int) $manifest['first_data_page']);
                }
                if ($totalPages <= 0) {
                    $totalPages = (int) ($manifest['total_pages'] ?? 1);
                }
            }

            $pdfModeStr = !empty($pdfMode) ? strtolower(trim($pdfMode)) : 'auto';
            if ($pdfModeStr === 'text' || $pdfModeStr === 'text_parser') {
                $engine = 'text_parser';
                $chunkSize = 2;
            } elseif ($pdfModeStr === 'visual' || $pdfModeStr === 'gemini_native_pdf') {
                $engine = 'gemini_native_pdf';
                $chunkSize = 2;
            } else {
                // Gunakan extraction_engine dari manifest terbaru (text_parser jika text-layer sehat, gemini_native_pdf jika scan/rusak)
                $manifestEngine = !empty($manifest['extraction_engine'])
                    ? (string) $manifest['extraction_engine']
                    : (string) ($analyzedSchema['extraction_engine'] ?? 'text_parser');
                $fileSize = @filesize($filePath) ?: 0;
                if ($manifestEngine === 'gemini_native_pdf' && $fileSize > 0 && $fileSize <= (int) (18.5 * 1024 * 1024)) {
                    $engine = 'gemini_native_pdf';
                    $chunkSize = 2;
                } else {
                    $engine = 'text_parser';
                    $chunkSize = 2;
                }
            }

            if ($totalPages <= 0) {
                $existingPending = $job['pending_urls_arr'] ?? [];
                $totalPages = max(1, count($existingPending));
            }
            // MODUL 4.1: Clamp first_data_page agar selalu berada di rentang 1 <= first_data_page <= total_pages
            if ($firstDataPage < 1 || $firstDataPage > $totalPages) {
                $firstDataPage = 1;
            }

            // MODUL 2: Filter Kategori & Cakupan Halaman Penuh (first_data_page s.d. total_pages)
            $selectedPdfCategories = [];
            $fmLow = strtolower(trim((string) $filterMode));
            $isCustomFilter = ($fmLow === 'custom' || $fmLow === 'selected');
            $isAllFilterMode = ($fmLow === 'all' || $fmLow === 'all_filters' || $fmLow === '' || !$isCustomFilter);

            if ($isCustomFilter && !empty($selectedFiltersList)) {
                foreach ($selectedFiltersList as $fItem) {
                    $rawVal = is_array($fItem) ? ($fItem['param_value'] ?? ($fItem['value'] ?? ($fItem['label'] ?? ''))) : (string) $fItem;
                    $cleanVal = trim(preg_replace('/\s*\(Hal\.\s*\d+.*?\)$/iu', '', $rawVal));
                    if ($cleanVal !== '' && $cleanVal !== 'all' && $cleanVal !== 'all_filters') {
                        $selectedPdfCategories[] = $cleanVal;
                    }
                }
                $selectedPdfCategories = array_values(array_unique($selectedPdfCategories));
            }

            $keywordFilter = !empty($pdfKeywordFilter) ? trim($pdfKeywordFilter) : '';

            $targetPages = [];
            if (!empty($selectedPdfCategories) || $keywordFilter !== '') {
                // 1. Gabungkan seluruh halaman dari category_page_index yang memuat kategori terpilih (baik bab maupun atribut inline)
                foreach ($categoryPageIndex as $catName => $pgs) {
                    $catMatch = false;
                    foreach ($selectedPdfCategories as $selCat) {
                        if (strcasecmp($catName, $selCat) === 0 || stripos($catName, $selCat) !== false || stripos($selCat, $catName) !== false) {
                            $catMatch = true;
                            break;
                        }
                    }
                    if (!$catMatch && $keywordFilter !== '' && stripos($catName, $keywordFilter) !== false) {
                        $catMatch = true;
                    }
                    if ($catMatch && is_array($pgs)) {
                        foreach ($pgs as $p) {
                            $targetPages[] = (int) $p;
                        }
                    }
                }

                // 2. Jika user memberikan kata kunci kustom atau kategori inline yang perlu dipindai dari teks halaman cache
                if ((empty($targetPages) || $keywordFilter !== '') && file_exists($filePath)) {
                    $manifest = $this->gemini->ensurePdfPagesCached($filePath);
                    $cDir = $manifest['cache_dir'] ?? '';
                    $searchTerms = $selectedPdfCategories;
                    if ($keywordFilter !== '') {
                        $searchTerms[] = $keywordFilter;
                    }
                    for ($p = $firstDataPage; $p <= $totalPages; $p++) {
                        $pTxtFile = $cDir . "page_{$p}.txt";
                        if (is_file($pTxtFile)) {
                            $pContent = (string) @file_get_contents($pTxtFile);
                            foreach ($searchTerms as $st) {
                                if ($st !== '' && stripos($pContent, $st) !== false) {
                                    $targetPages[] = $p;
                                    break;
                                }
                            }
                        }
                    }
                }

                $targetPages = array_values(array_unique(array_filter($targetPages, fn($p) => $p >= $firstDataPage && $p <= $totalPages)));
                sort($targetPages);
            }

            // MODUL 2 & MODUL 4.1: Zero-Empty-Queue Guard
            // Jika mode 'Ambil Semua Kategori' (filter_mode === 'all') atau jika target_pages kosong setelah pemfilteran,
            // otomatis fallback ke range($firstDataPage, $totalPages) agar pekerjaan tidak pernah berakhir dengan 0 tugas dan 0 baris!
            if (empty($targetPages)) {
                if ($isAllFilterMode || $maxPages <= 0 || $scope === 'all') {
                    $targetPages = range($firstDataPage, $totalPages);
                } else {
                    $endDataPage = min($totalPages, $firstDataPage + $maxPages - 1);
                    $targetPages = range($firstDataPage, max($firstDataPage, $endDataPage));
                }
            } elseif ($maxPages > 0 && !$isAllFilterMode && $scope !== 'all') {
                $targetPages = array_slice($targetPages, 0, $maxPages);
            }
            if (empty($targetPages)) {
                $targetPages = range($firstDataPage, $totalPages);
            }

            $scopeLimit = ($scope !== 'all' && is_numeric($scope)) ? max(1, (int) $scope) : 0;

            // Kelompokkan targetPages yang berurutan menjadi chunk sesuai chunkSize
            $pageRuns = [];
            $currentRun = [];
            foreach ($targetPages as $tp) {
                if (empty($currentRun)) {
                    $currentRun[] = $tp;
                } else {
                    $prev = end($currentRun);
                    if ($tp === $prev + 1 && count($currentRun) < $chunkSize) {
                        $currentRun[] = $tp;
                    } else {
                        $pageRuns[] = $currentRun;
                        $currentRun = [$tp];
                    }
                }
            }
            if (!empty($currentRun)) {
                $pageRuns[] = $currentRun;
            }

            foreach ($pageRuns as $run) {
                $startPage = min($run);
                $endPage = max($run);
                $chunkKey = "pdf_{$startPage}_{$endPage}";
                $pendingTasks[] = [
                    'type'              => 'pdf_chunk',
                    'chunk_key'         => $chunkKey,
                    'url'               => "pdf-chunk://{$startPage}-{$endPage}",
                    'file_path'         => $filePath,
                    'original_filename' => $originalFilename,
                    'start_page'        => $startPage,
                    'end_page'          => $endPage,
                    'pages'             => $run,
                    'total_pages'       => $totalPages,
                    'engine'            => $engine,
                    'scope_limit'       => $scopeLimit,
                    'filter_label'      => !empty($selectedPdfCategories) ? implode(', ', array_slice($selectedPdfCategories, 0, 2)) : 'PDF',
                    'filter_params'     => $selectedPdfCategories,
                ];
            }

            // Simpan konfigurasi filter terpilih di analyzedSchema
            $analyzedSchema['selected_pdf_categories'] = $selectedPdfCategories;
            $analyzedSchema['pdf_keyword_filter']      = $keywordFilter;
            $analyzedSchema['target_pages']             = $targetPages;
            $analyzedSchema['category_page_index']      = $categoryPageIndex;
        } else {
            // Antrean Website: Multi-Filter & Deep Pagination (Modul 2)
            $sourceUrl = $job['source_input'];
            $sourceParsed = parse_url($sourceUrl);
            $initialQueryParams = [];
            if (!empty($sourceParsed['query'])) {
                parse_str($sourceParsed['query'], $initialQueryParams);
            }

            // URL dasar tanpa query parameter lama yang bertabrakan
            $baseSourceUrl = ($sourceParsed['scheme'] ?? 'https') . '://' . ($sourceParsed['host'] ?? '');
            if (!empty($sourceParsed['port'])) {
                $baseSourceUrl .= ':' . $sourceParsed['port'];
            }
            $baseSourceUrl .= ($sourceParsed['path'] ?? '/');

            $schemaHiddenInputs = is_array($analyzedSchema['hidden_inputs'] ?? null) ? $analyzedSchema['hidden_inputs'] : [];

            // Pisahkan secara tegas 3 Mode Filter: 'custom', 'all', 'as_input_url'
            $resolvedFilterMode = '';
            if (!empty($filterMode)) {
                $fmLow = strtolower(trim($filterMode));
                if (in_array($fmLow, ['custom', 'selected'], true)) {
                    $resolvedFilterMode = 'custom';
                } elseif (in_array($fmLow, ['all', 'all_filters'], true)) {
                    $resolvedFilterMode = 'all';
                } elseif (in_array($fmLow, ['as_input_url', 'current_url'], true)) {
                    $resolvedFilterMode = 'as_input_url';
                }
            }

            if ($resolvedFilterMode === '') {
                if ($filter === 'as_input_url' || $filter === 'current_url' || in_array('as_input_url', $selectedFiltersList, true) || in_array('current_url', $selectedFiltersList, true)) {
                    $resolvedFilterMode = 'as_input_url';
                } elseif ($filter === 'all_filters' || $filter === 'all' || in_array('all_filters', $selectedFiltersList, true) || in_array('all', $selectedFiltersList, true)) {
                    $resolvedFilterMode = 'all';
                } elseif (!empty($selectedFiltersList)) {
                    $resolvedFilterMode = 'custom';
                } elseif (!empty($initialQueryParams)) {
                    $resolvedFilterMode = 'as_input_url';
                } else {
                    $resolvedFilterMode = 'none';
                }
            }

            // Helper sanitizer filter anti-placeholder / dropdown bertingkat kosong
            $sanitizeFilterItem = function($item) {
                if (!is_array($item)) return null;
                $lbl = trim((string) ($item['label'] ?? ''));
                $val = trim((string) ($item['param_value'] ?? ($item['value'] ?? '')));
                $grp = trim((string) ($item['group'] ?? ($item['group_name'] ?? '')));

                // 1. Tolak jika value adalah nilai kosong, 0, -1, #, atau kata kunci null/all/pilih
                if ($val === '' || $val === '0' || $val === '-1' || $val === '#' || in_array(strtolower($val), ['null', 'all', 'semua', 'pilih', 'undefined'], true)) {
                    return null;
                }

                // 2. Tolak jika label atau value persis sama dengan nama grup
                if ($grp !== '' && (strtolower($lbl) === strtolower($grp) || strtolower($val) === strtolower($grp))) {
                    return null;
                }

                // 3. Pola awalan placeholder seperti "Pilih ...", "Semua ...", "-- ..."
                $placeholderPattern = '/^(?:pilih|select|semua|all|\-\-|choose|\-)\b/i';
                if (preg_match($placeholderPattern, $lbl) || preg_match($placeholderPattern, $val)) {
                    return null;
                }

                // 4. Pola label yang murni nama grup taksonomi
                $groupPattern = '/^(?:provinsi|kota[\/\s_\-]*kabupaten|kabupaten[\/\s_\-]*kota|kota|kabupaten|kecamatan|kelurahan[\/\s_\-]*desa|desa[\/\s_\-]*kelurahan|kelurahan|desa|wilayah|daerah|kategori|sektor|status)$/i';
                if (preg_match($groupPattern, $lbl) || preg_match($groupPattern, $val)) {
                    return null;
                }

                return $item;
            };

            // MODE 1: Gunakan Filter Sesuai URL yang Dimasukkan ('as_input_url')
            if ($resolvedFilterMode === 'as_input_url') {
                $activeParams = array_merge($schemaHiddenInputs, $initialQueryParams);
                $pendingTasks[] = [
                    'type'          => 'list_page',
                    'url'           => $sourceUrl,
                    'filter_label'  => 'Sesuai URL Input',
                    'filter_params' => $activeParams,
                    'page'          => 1,
                    'max_pages'     => $maxPages,
                ];
            }
            // MODE 2: Ambil Semua Filter / Kategori ('all')
            elseif ($resolvedFilterMode === 'all' && !empty($availableFilters)) {
                $sanitizedAvailable = [];
                foreach ($availableFilters as $af) {
                    $clean = $sanitizeFilterItem($af);
                    if ($clean !== null) {
                        $sanitizedAvailable[] = $clean;
                    }
                }
                $availableFilters = $sanitizedAvailable;

                $allGroupsByParam = [];
                foreach ($availableFilters as $af) {
                    if (is_array($af) && !empty($af['param_name'])) {
                        $allGroupsByParam[$af['param_name']][] = $af;
                    }
                }

                if (count($allGroupsByParam) <= 1) {
                    $singleGroup = !empty($allGroupsByParam) ? reset($allGroupsByParam) : $availableFilters;
                    foreach (array_slice($singleGroup, 0, 30) as $af) {
                        $label = is_array($af) ? ($af['label'] ?? 'Kategori') : (string) $af;
                        $hidden = is_array($af) && !empty($af['hidden_inputs']) ? array_merge($schemaHiddenInputs, $af['hidden_inputs']) : $schemaHiddenInputs;
                        $pName = is_array($af) ? ($af['param_name'] ?? 'kategori') : 'kategori';
                        $pVal = is_array($af) ? (string) ($af['param_value'] ?? ($af['value'] ?? $label)) : $label;
                        $actUrl = is_array($af) && !empty($af['form_action']) ? $af['form_action'] : $baseSourceUrl;
                        $actBase = strtok($actUrl, '?') ?: $baseSourceUrl;

                        // MODUL 2 & 3: Jika filter menggunakan form POST terpandu (_form_method === POST) atau URL Sub-Kategori langsung (_category_url)
                        $afParams = is_array($af['params'] ?? null) ? $af['params'] : [];
                        if (!empty($afParams['_form_method']) && strtoupper((string) $afParams['_form_method']) === 'POST') {
                            $url = $actUrl;
                            $activeFilterParams = $afParams;
                        } elseif ($pName === '_category_url' || filter_var($pVal, FILTER_VALIDATE_URL)) {
                            $url = $pVal;
                            $activeFilterParams = [];
                        } else {
                            $activeFilterParams = array_merge($hidden, [$pName => $pVal]);
                            $url = $this->crawler->buildMultiParamFilterUrl($actBase, $activeFilterParams);
                        }

                        $pendingTasks[] = [
                            'type'            => 'list_page',
                            'url'             => $url,
                            'filter_label'    => $label,
                            'active_category' => $label,
                            'filter_params'   => $activeFilterParams,
                            'page'            => 1,
                            'max_pages'       => $maxPages,
                        ];
                    }
                } else {
                    $cartesianInputs = [];
                    foreach ($allGroupsByParam as $pKey => $pItems) {
                        $cartesianInputs[$pKey] = array_slice($pItems, 0, 6);
                    }
                    $combinations = $this->computeCartesianProduct($cartesianInputs);
                    foreach (array_slice($combinations, 0, 30) as $comb) {
                        $activeFilterParams = $schemaHiddenInputs;
                        $labels = [];
                        $actUrl = $baseSourceUrl;
                        foreach ($comb as $pKey => $opt) {
                            if (!empty($opt['hidden_inputs']) && is_array($opt['hidden_inputs'])) {
                                $activeFilterParams = array_merge($activeFilterParams, $opt['hidden_inputs']);
                            }
                            $pVal = (string) ($opt['param_value'] ?? ($opt['value'] ?? $opt['label']));
                            $activeFilterParams[$pKey] = $pVal;
                            $labels[] = $opt['label'] ?? $pVal;
                            if (!empty($opt['form_action'])) {
                                $actUrl = strtok($opt['form_action'], '?') ?: $baseSourceUrl;
                            }
                        }
                        $url = $this->crawler->buildMultiParamFilterUrl($actUrl, $activeFilterParams);
                        $pendingTasks[] = [
                            'type'          => 'list_page',
                            'url'           => $url,
                            'filter_label'  => implode(' - ', $labels),
                            'filter_params' => $activeFilterParams,
                            'page'          => 1,
                            'max_pages'     => $maxPages,
                        ];
                    }
                }
            }
            // MODE 3: Pilih Filter Tertentu Saja ('custom')
            elseif ($resolvedFilterMode === 'custom' && !empty($selectedFiltersList)) {
                $resolvedSelections = [];
                foreach ($selectedFiltersList as $sel) {
                    if (is_array($sel)) {
                        $pName = trim((string) ($sel['param_name'] ?? ($sel['param'] ?? '')));
                        $pVal = trim((string) ($sel['param_value'] ?? ($sel['value'] ?? '')));
                        $lbl = trim((string) ($sel['label'] ?? $pVal));
                        $grp = trim((string) ($sel['group'] ?? ($sel['group_name'] ?? 'Filter')));
                        $hid = is_array($sel['hidden_inputs'] ?? null) ? $sel['hidden_inputs'] : [];
                        $fAct = trim((string) ($sel['form_action'] ?? ''));

                        // Lengkapi metadata dari $availableFilters jika cocok
                        foreach ($availableFilters as $af) {
                            if (!is_array($af)) continue;
                            $afParam = (string) ($af['param_name'] ?? '');
                            $afVal = (string) ($af['param_value'] ?? ($af['value'] ?? ''));
                            $afLbl = (string) ($af['label'] ?? '');
                            $afGrp = (string) ($af['group'] ?? ($af['group_name'] ?? ''));

                            $paramMatches = ($pName !== '' && ($afParam === $pName || $this->crawler->extractCoreParamToken($afParam) === $this->crawler->extractCoreParamToken($pName)))
                                || ($grp !== '' && $afGrp !== '' && strcasecmp($grp, $afGrp) === 0);
                            $valMatches = ($pVal !== '' && strcasecmp($afVal, $pVal) === 0) || ($lbl !== '' && strcasecmp($afLbl, $lbl) === 0);

                            if ($paramMatches && $valMatches) {
                                $pName = $afParam ?: $pName;
                                $pVal = $afVal !== '' ? $afVal : $pVal;
                                $lbl = $afLbl !== '' ? $afLbl : $lbl;
                                $grp = $afGrp !== '' ? $afGrp : $grp;
                                if (empty($hid) && !empty($af['hidden_inputs'])) {
                                    $hid = $af['hidden_inputs'];
                                }
                                if ($fAct === '' && !empty($af['form_action'])) {
                                    $fAct = $af['form_action'];
                                }
                                break;
                            }
                        }

                        $resolvedSelections[] = [
                            'group'         => $grp ?: 'Filter',
                            'group_name'    => $grp ?: 'Filter',
                            'param_name'    => $pName ?: 'kategori',
                            'param_value'   => $pVal !== '' ? $pVal : $lbl,
                            'value'         => $pVal !== '' ? $pVal : $lbl,
                            'label'         => $lbl !== '' ? $lbl : $pVal,
                            'form_action'   => $fAct !== '' ? $fAct : $baseSourceUrl,
                            'hidden_inputs' => array_merge($schemaHiddenInputs, $hid),
                        ];
                        continue;
                    }

                    $selStr = trim((string) $sel);
                    $matched = false;
                    foreach ($availableFilters as $af) {
                        if (!is_array($af)) continue;
                        $l = (string) ($af['label'] ?? '');
                        $v = (string) ($af['param_value'] ?? ($af['value'] ?? ''));
                        $gn = (string) ($af['group'] ?? ($af['group_name'] ?? ''));
                        if (strcasecmp($l, $selStr) === 0 || strcasecmp($v, $selStr) === 0 || strcasecmp("{$gn}: {$l}", $selStr) === 0 || strcasecmp("{$l} ({$gn})", $selStr) === 0) {
                            $af['hidden_inputs'] = array_merge($schemaHiddenInputs, is_array($af['hidden_inputs'] ?? null) ? $af['hidden_inputs'] : []);
                            $af['param_value'] = $v;
                            $af['value'] = $v;
                            $resolvedSelections[] = $af;
                            $matched = true;
                            break;
                        }
                    }
                    if (!$matched) {
                        $resolvedSelections[] = [
                            'group'         => 'Filter',
                            'group_name'    => 'Filter',
                            'param_name'    => 'kategori',
                            'param_value'   => $selStr,
                            'value'         => $selStr,
                            'label'         => $selStr,
                            'form_action'   => $baseSourceUrl,
                            'hidden_inputs' => $schemaHiddenInputs,
                        ];
                    }
                }

                // Saring resolvedSelections: buang placeholder / nama grup kosong
                $sanitizedSelections = [];
                foreach ($resolvedSelections as $item) {
                    $clean = $sanitizeFilterItem($item);
                    if ($clean !== null) {
                        $sanitizedSelections[] = $clean;
                    }
                }
                $resolvedSelections = $sanitizedSelections;

                // Kelompokkan pilihan berdasarkan param_name
                $groupsByParam = [];
                foreach ($resolvedSelections as $item) {
                    $p = $item['param_name'] ?? 'kategori';
                    $groupsByParam[$p][] = $item;
                }

                if (empty($groupsByParam)) {
                    $activeParams = array_merge($schemaHiddenInputs, $initialQueryParams);
                    $pendingTasks[] = [
                        'type'          => 'list_page',
                        'url'           => $sourceUrl,
                        'filter_label'  => 'Sesuai URL Input',
                        'filter_params' => $activeParams,
                        'page'          => 1,
                        'max_pages'     => $maxPages,
                    ];
                } elseif (count($groupsByParam) === 1) {
                    $singleGroup = reset($groupsByParam);
                    if (is_array($singleGroup)) {
                        foreach ($singleGroup as $opt) {
                            $hidden = !empty($opt['hidden_inputs']) && is_array($opt['hidden_inputs'])
                                ? array_merge($schemaHiddenInputs, $opt['hidden_inputs'])
                                : $schemaHiddenInputs;
                            $pName = $opt['param_name'] ?? 'kategori';
                            $pVal = (string) ($opt['param_value'] ?? ($opt['value'] ?? $opt['label']));
                            $actUrl = !empty($opt['form_action']) ? (strtok($opt['form_action'], '?') ?: $baseSourceUrl) : $baseSourceUrl;

                            $optParams = is_array($opt['params'] ?? null) ? $opt['params'] : $hidden;
                            if (!empty($optParams['_form_method']) && strtoupper((string) $optParams['_form_method']) === 'POST') {
                                $combUrl = !empty($opt['form_action']) ? $opt['form_action'] : $baseSourceUrl;
                                $activeFilterParams = $optParams;
                            } elseif ($pName === '_category_url' || filter_var($pVal, FILTER_VALIDATE_URL)) {
                                $combUrl = $pVal;
                                $activeFilterParams = [];
                            } else {
                                $activeFilterParams = array_merge($hidden, [$pName => $pVal]);
                                $combUrl = $this->crawler->buildMultiParamFilterUrl($actUrl, $activeFilterParams);
                            }
                            $pendingTasks[] = [
                                'type'            => 'list_page',
                                'url'             => $combUrl,
                                'filter_label'    => $opt['label'],
                                'active_category' => $opt['label'],
                                'filter_params'   => $activeFilterParams,
                                'page'            => 1,
                                'max_pages'       => $maxPages,
                            ];
                        }
                    }
                } else {
                    // Pilihan lintas grup filter: Hitung produk Kartesius untuk menggabungkan parameter
                    $combinations = $this->computeCartesianProduct($groupsByParam);
                    foreach (array_slice($combinations, 0, 30) as $comb) {
                        $activeFilterParams = $schemaHiddenInputs;
                        $labels = [];
                        $actUrl = $baseSourceUrl;
                        foreach ($comb as $pKey => $opt) {
                            if (!empty($opt['hidden_inputs']) && is_array($opt['hidden_inputs'])) {
                                $activeFilterParams = array_merge($activeFilterParams, $opt['hidden_inputs']);
                            }
                            $pVal = (string) ($opt['param_value'] ?? ($opt['value'] ?? $opt['label']));
                            $activeFilterParams[$pKey] = $pVal;
                            $labels[] = $opt['label'] ?? $pVal;
                            if (!empty($opt['form_action'])) {
                                $actUrl = strtok($opt['form_action'], '?') ?: $baseSourceUrl;
                            }
                        }
                        $combUrl = $this->crawler->buildMultiParamFilterUrl($actUrl, $activeFilterParams);
                        $pendingTasks[] = [
                            'type'          => 'list_page',
                            'url'           => $combUrl,
                            'filter_label'  => implode(' - ', $labels),
                            'filter_params' => $activeFilterParams,
                            'page'          => 1,
                            'max_pages'     => $maxPages,
                        ];
                    }
                }
            }
            // MODE 4: Standard / Single Page (Tidak ada filter aktif)
            else {
                $preDetectedItems = $job['pending_urls_arr'] ?? [];
                if (!empty($preDetectedItems) && count($preDetectedItems) >= 1) {
                    $limit = ($scope !== 'all' && is_numeric($scope)) ? max(1, (int) $scope) : count($preDetectedItems);
                    $targetSlice = array_slice($preDetectedItems, 0, $limit);
                    foreach ($targetSlice as $u) {
                        $urlStr = is_array($u) ? ($u['url'] ?? '') : (string) $u;
                        if (is_array($u) && ($u['type'] ?? '') === 'direct_item') {
                            $pendingTasks[] = $u;
                        } elseif (!empty($urlStr) && !$this->crawler->isFilterOrListingUrl($urlStr) && $this->crawler->isEntityDetailUrl($urlStr)) {
                            $pendingTasks[] = [
                                'type'          => 'detail_page',
                                'url'           => $urlStr,
                                'filter_label'  => is_array($u) ? ($u['filter_label'] ?? null) : null,
                                'filter_params' => $initialQueryParams,
                            ];
                        }
                    }
                }
                if (empty($pendingTasks)) {
                    $pendingTasks[] = [
                        'type'          => 'list_page',
                        'url'           => $sourceUrl,
                        'filter_label'  => 'Halaman Utama',
                        'filter_params' => array_merge($schemaHiddenInputs, $initialQueryParams),
                        'page'          => 1,
                        'max_pages'     => $maxPages,
                    ];
                }
            }
        }

        // Deduplikasi awal antrean (sertakan filter_params pada signature list_page)
        $seen = [];
        $uniqueTasks = [];
        foreach ($pendingTasks as $t) {
            $norm = $this->normalizeTask($t);
            $sig = ($norm['type'] === 'list_page')
                ? ('list_page:' . $norm['url'] . ':' . http_build_query($norm['filter_params']) . ':p' . $norm['page'])
                : ($norm['url'] ?: ($norm['title'] . mb_substr($norm['content'], 0, 50)));
            if (!empty($sig) && !isset($seen[$sig])) {
                $seen[$sig] = true;
                $uniqueTasks[] = $norm;
            }
        }
        $pendingTasks = $uniqueTasks;
        $totalInitialTarget = count($pendingTasks);

        // Bangun ringkasan filter aktif untuk penamaan file Excel dinamis (MODUL 1)
        $activeFilterSummary = 'Semua-Kategori';
        if ($sourceType === 'pdf') {
            if (!empty($selectedPdfCategories)) {
                $activeFilterSummary = implode(', ', array_slice($selectedPdfCategories, 0, 2));
            } elseif (!empty($keywordFilter)) {
                $activeFilterSummary = $keywordFilter;
            } else {
                $activeFilterSummary = 'Semua-Dokumen';
            }
        } elseif ($sourceType === 'url') {
            if (($resolvedFilterMode ?? '') === 'all') {
                $activeFilterSummary = 'Semua-Kategori';
            } elseif (($resolvedFilterMode ?? '') === 'custom') {
                $labelsList = [];
                foreach ($pendingTasks as $pt) {
                    $fl = trim((string) ($pt['filter_label'] ?? ''));
                    if ($fl !== '' && !in_array(strtolower($fl), ['halaman utama', 'sesuai url input', 'semua'], true)) {
                        $labelsList[$fl] = $fl;
                    }
                }
                if (!empty($labelsList)) {
                    $activeFilterSummary = implode(', ', array_values($labelsList));
                }
            } elseif (($resolvedFilterMode ?? '') === 'as_input_url' && !empty($initialQueryParams)) {
                $matchedLabels = [];
                foreach ($initialQueryParams as $qk => $qv) {
                    if ($qv === '' || in_array(strtolower((string) $qk), ['_on_filter', 'on_filter', 'page', 'p', 'hal', '_last_id'], true)) {
                        continue;
                    }
                    foreach ($availableFilters as $af) {
                        if (!is_array($af)) continue;
                        $afP = (string) ($af['param_name'] ?? '');
                        $afV = (string) ($af['param_value'] ?? ($af['value'] ?? ''));
                        if (($afP === (string) $qk || $this->crawler->extractCoreParamToken($afP) === $this->crawler->extractCoreParamToken((string) $qk)) && strcasecmp($afV, (string) $qv) === 0) {
                            $matchedLabels[] = (string) ($af['label'] ?? $qv);
                            break;
                        }
                    }
                }
                $activeFilterSummary = !empty($matchedLabels) ? implode(' - ', $matchedLabels) : 'Semua-Kategori';
            }
        }
        $analyzedSchema['active_filter_summary'] = $activeFilterSummary;

        // Reset visited_detail_urls & completed_chunks untuk sesi ekstraksi ini
        $analyzedSchema['visited_detail_urls'] = [];
        $analyzedSchema['visited_list_hashes'] = [];
        $analyzedSchema['completed_chunks'] = [];

        $this->jobModel->update($jobId, [
            'status'          => 'processing',
            'analyzed_schema' => json_encode($analyzedSchema, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'selected_fields' => json_encode($selectedFields, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'schema_columns'  => json_encode($selectedFields, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'pending_urls'    => json_encode($pendingTasks, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'extracted_data'  => json_encode([], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'total_rows'      => 0,
            'log_message'     => "Inisialisasi antrean siap ({$totalInitialTarget} tugas awal).",
        ]);

        return [
            'status'       => 'processing',
            'job_id'       => $jobId,
            'total_target' => $totalInitialTarget,
            'total_urls'   => $totalInitialTarget,
            'batch_size'   => 8,
        ];
    }

    /**
     * MODUL 5: Pemulihan ("Lanjutkan / Selesaikan") untuk Job yang Terhenti
     */
    public function resumeJob(int $jobId): array
    {
        $job = $this->jobModel->getJobDecoded($jobId);
        if (!$job) {
            return ['status' => 'failed', 'message' => "Job #{$jobId} tidak ditemukan."];
        }

        // Jika job sudah completed, langsung kembalikan status completed
        if (($job['status'] ?? '') === 'completed') {
            return [
                'status'           => 'completed',
                'job_status'       => 'completed',
                'job_id'           => $jobId,
                'total_rows'       => (int) ($job['total_rows'] ?? 0),
                'remaining_tasks'  => 0,
                'total_target'     => (int) ($job['total_rows'] ?? 0),
                'progress_percent' => 100,
                'percent'          => 100,
                'excel_filename'   => $job['excel_filename'] ?? '',
                'redirect_url'     => base_url('scrapping/detail/' . $jobId),
                'download_url'     => !empty($job['excel_filename']) ? base_url('scrapping/download/' . $jobId) : null,
                'detail_url'       => base_url('scrapping/detail/' . $jobId),
                'message'          => 'Tugas ekstraksi telah selesai.',
            ];
        }

        $existingData = $job['extracted_data_arr'] ?? [];
        $totalRows = max((int) ($job['total_rows'] ?? 0), count($existingData));

        // Jika job berstatus 'finalizing', pertahankan status 'finalizing'
        if (($job['status'] ?? '') === 'finalizing') {
            return [
                'status'           => 'success',
                'job_status'       => 'finalizing',
                'job_id'           => $jobId,
                'total_rows'       => $totalRows,
                'remaining_tasks'  => 0,
                'total_target'     => max(1, $totalRows),
                'progress_percent' => 98,
                'percent'          => 98,
                'message'          => "Melanjutkan penyusunan file Excel (.xlsx) untuk {$totalRows} baris data yang telah tersimpan...",
            ];
        }

        $pendingTasks = $job['pending_urls_arr'] ?? [];
        $analyzedPayload = $job['analyzed_schema_arr'] ?? [];
        $completedChunks = is_array($analyzedPayload['completed_chunks'] ?? null) ? $analyzedPayload['completed_chunks'] : [];

        // MODUL 3: Saring $pendingTasks: buang chunk yang sudah diselesaikan & deduplikasi ketat antrean
        $filteredPending = [];
        $seenChunkKeys = [];
        foreach ($pendingTasks as $t) {
            $norm = $this->normalizeTask($t);
            $cKey = (string) ($norm['chunk_key'] ?? '');
            if (empty($cKey) && ($norm['type'] === 'pdf_chunk' || $norm['type'] === 'pdf_page')) {
                $cKey = "pdf_" . ($norm['start_page'] ?? 1) . "_" . ($norm['end_page'] ?? ($norm['start_page'] ?? 1));
                $norm['chunk_key'] = $cKey;
            }
            if (!empty($cKey)) {
                if (!empty($completedChunks[$cKey]) || isset($seenChunkKeys[$cKey])) {
                    continue; // Jangan proses ulang chunk yang sudah berstatus selesai atau duplikat
                }
                $seenChunkKeys[$cKey] = true;
            }
            $filteredPending[] = $norm;
        }
        $pendingTasks = $filteredPending;

        if (empty($pendingTasks) && $totalRows > 0) {
            $newStatus = 'finalizing';
            $progressPercent = 98;
            $logMsg = "Melanjutkan penyusunan file Excel (.xlsx) untuk {$totalRows} baris data yang telah tersimpan...";
        } else {
            $newStatus = 'processing';
            $totalEstimated = max(1, $totalRows + count($pendingTasks));
            $progressPercent = min(97, max(5, (int) round(($totalRows / $totalEstimated) * 100)));
            $logMsg = "Melanjutkan ekstraksi batch dari titik terakhir ({$totalRows} baris tersimpan, " . count($pendingTasks) . " antrean tersisa)...";
        }

        $this->jobModel->update($jobId, [
            'status'          => $newStatus,
            'pending_urls'    => json_encode($pendingTasks, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'total_rows'      => $totalRows,
            'log_message'     => $logMsg,
        ]);

        return [
            'status'           => 'success',
            'job_status'       => $newStatus,
            'job_id'           => $jobId,
            'total_rows'       => $totalRows,
            'remaining_tasks'  => count($pendingTasks),
            'total_target'     => max(1, $totalRows + count($pendingTasks)),
            'progress_percent' => $progressPercent,
            'percent'          => $progressPercent,
            'message'          => $logMsg,
        ];
    }

    /**
     * MODUL 3.1: Transisi ke Status 'finalizing' (Memisahkan Ekstraksi Batch Terakhir dari Generate Excel)
     */
    protected function transitionToFinalizing(
        int $jobId,
        array $analyzedPayload,
        array $existingData,
        int $batchIndex,
        int $totalTarget = 0
    ): array {
        $currentTotalRows = count($existingData);
        $effectiveTotal = $totalTarget > 0 ? $totalTarget : max(1, $currentTotalRows);
        $finalizingMsg = "Seluruh halaman selesai diproses (Total {$currentTotalRows} baris tersimpan). Menyusun file Excel (.xlsx)...";

        $this->jobModel->update($jobId, [
            'status'          => 'finalizing',
            'analyzed_schema' => json_encode($analyzedPayload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'extracted_data'  => json_encode($existingData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'pending_urls'    => json_encode([], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
            'total_rows'      => $currentTotalRows,
            'log_message'     => $finalizingMsg,
        ]);

        return [
            'status'           => 'finalizing',
            'job_id'           => $jobId,
            'batch_index'      => $batchIndex + 1,
            'processed'        => $effectiveTotal,
            'total'            => $effectiveTotal,
            'percent'          => 98,
            'progress_percent' => 98,
            'total_rows'       => $currentTotalRows,
            'message'          => $finalizingMsg,
        ];
    }

    /**
     * TAHAP 3: AJAX BATCH PROCESSOR (ANTI-RTO DENGAN PARALEL CRAWLING 8X & DUAL-MODE SUPPORT)
     */
    public function processBatch(int $jobId, int $batchIndex = 0, int $batchSize = 8, ?string $customApiKey = null): array
    {
        $job = $this->jobModel->getJobDecoded($jobId);
        if (!$job) {
            return ['status' => 'failed', 'message' => 'Job tidak ditemukan.'];
        }

        // 1. Cek status completed langsung return tanpa proses ulang
        if (($job['status'] ?? '') === 'completed') {
            return [
                'status'           => 'completed',
                'job_id'           => $jobId,
                'progress_percent' => 100,
                'percent'          => 100,
                'total_rows'       => (int) ($job['total_rows'] ?? 0),
                'excel_filename'   => $job['excel_filename'] ?? '',
                'redirect_url'     => base_url('scrapping/detail/' . $jobId),
                'download_url'     => !empty($job['excel_filename']) ? base_url('scrapping/download/' . $jobId) : null,
                'detail_url'       => base_url('scrapping/detail/' . $jobId),
                'message'          => 'Tugas ekstraksi telah selesai. File Excel: ' . ($job['excel_filename'] ?? ''),
            ];
        }

        // 2. Isolasi Total Blok status === 'finalizing' di Paling Atas ScraperService::processBatch()
        if (($job['status'] ?? '') === 'finalizing') {
            return $this->finalizeJobExcel($job);
        }

        $selectedFields = $job['selected_fields_arr'];
        if (empty($selectedFields)) {
            $selectedFields = $job['schema_columns_arr'] ?: ['Item / Nilai'];
        }

        $rawTasks = $job['pending_urls_arr'];
        $existingData = $job['extracted_data_arr'];
        $analyzedPayload = $job['analyzed_schema_arr'] ?? [];

        // Pre-Fetch Deduplication Map
        $visitedDetailUrls = $analyzedPayload['visited_detail_urls'] ?? [];
        if (!is_array($visitedDetailUrls)) {
            $visitedDetailUrls = [];
        }
        $visitedDetailMap = array_flip($visitedDetailUrls);

        $visitedListHashes = $analyzedPayload['visited_list_hashes'] ?? [];
        if (!is_array($visitedListHashes)) {
            $visitedListHashes = [];
        }
        $defaultListHash = $analyzedPayload['default_list_hash'] ?? null;

        // Normalisasi antrean
        $pendingTasks = [];
        foreach ($rawTasks as $pt) {
            $norm = $this->normalizeTask($pt);
            if (!empty($norm['url']) || !empty($norm['content'])) {
                $pendingTasks[] = $norm;
            }
        }

        if (empty($pendingTasks)) {
            return $this->transitionToFinalizing($jobId, $analyzedPayload, $existingData, $batchIndex);
        }

        $firstTask = $pendingTasks[0];
        $firstType = $firstTask['type'] ?? 'detail_page';

        // =========================================================================
        // KASUS 1: TASK LIST_PAGE (Menelusuri Halaman Daftar Filter & Pagination)
        // =========================================================================
        if ($firstType === 'list_page') {
            $task = array_shift($pendingTasks);
            $listUrl = $task['url'] ?? $job['source_input'];
            $page = (int) ($task['page'] ?? 1);
            $maxPages = (int) ($task['max_pages'] ?? 5);
            $filterLabel = $task['filter_label'] ?? 'Semua';
            $filterParams = is_array($task['filter_params'] ?? null) ? $task['filter_params'] : [];
            if (empty($filterParams)) {
                $parsedListQuery = parse_url($listUrl, PHP_URL_QUERY);
                if (!empty($parsedListQuery)) {
                    parse_str($parsedListQuery, $filterParams);
                }
            }

            $listResult = $this->crawler->fetchListPage($listUrl, $filterLabel, 100, $page, $filterParams);
            $newDetailItems = $listResult['detail_items'] ?? [];
            $subCategoryLinks = $listResult['sub_category_links'] ?? [];
            $nextPageUrl = $listResult['next_page_url'] ?? null;
            $effectiveCategory = $listResult['active_category'] ?? ($task['active_category'] ?? $filterLabel);

            // Pre-Fetch Deduplication
            $existingPendingKeys = [];
            foreach ($pendingTasks as $pt) {
                $sig = $pt['url'] ?: ($pt['title'] . mb_substr($pt['content'] ?? '', 0, 50));
                $existingPendingKeys[$sig] = true;
            }

            $filteredNewDetails = [];
            foreach ($newDetailItems as $ndi) {
                $normItem = $this->normalizeTask($ndi, 'detail_page', $effectiveCategory);
                $normItem['filter_label'] = $effectiveCategory;
                $normItem['active_category'] = $effectiveCategory;
                $normItem['filter_params'] = $filterParams;
                $isDirect = ($normItem['type'] === 'direct_item');
                $u = $normItem['url'];

                // TOLAK MUTLAK: Jangan pernah masukkan URL filter atau listing ke antrean detail_page!
                if (!$isDirect && !empty($u) && ($this->crawler->isFilterOrListingUrl($u) || !$this->crawler->isEntityDetailUrl($u))) {
                    continue;
                }

                $sig = (!$isDirect && !empty($u)) ? $u : ($normItem['title'] . mb_substr($normItem['content'] ?? '', 0, 50));

                if (!empty($sig) && !isset($visitedDetailMap[$sig]) && !isset($existingPendingKeys[$sig])) {
                    $visitedDetailMap[$sig] = true;
                    $visitedDetailUrls[] = $sig;
                    $existingPendingKeys[$sig] = true;
                    $filteredNewDetails[] = $normItem;
                }
            }

            // MODUL 2 (Archetype 2): Jika halaman ini adalah Category Hub yang memuat sub-category links (dan belum ada detail/direct items),
            // masukkan tautan sub-kategori ke dalam antrean list_page sambil mewariskan nama kategori!
            if (empty($filteredNewDetails) && !empty($subCategoryLinks) && $page === 1) {
                foreach (array_slice($subCategoryLinks, 0, 20) as $subCat) {
                    $subUrl = (string) ($subCat['target_url'] ?? ($subCat['value'] ?? ''));
                    $subLbl = trim((string) ($subCat['label'] ?? 'Sub-Kategori'));
                    if ($subUrl === '' || !filter_var($subUrl, FILTER_VALIDATE_URL)) {
                        continue;
                    }
                    $inheritedCat = (!empty($effectiveCategory) && !in_array(strtolower(trim($effectiveCategory)), ['semua', 'halaman utama', 'sesuai url input', 'all', 'default'], true) && strcasecmp($effectiveCategory, $subLbl) !== 0)
                        ? ($effectiveCategory . ' - ' . $subLbl)
                        : $subLbl;
                    $subSig = 'list_page:' . $subUrl . '::p1';
                    if (!isset($visitedDetailMap[$subSig]) && !isset($existingPendingKeys[$subUrl])) {
                        $visitedDetailMap[$subSig] = true;
                        $visitedDetailUrls[] = $subSig;
                        $existingPendingKeys[$subUrl] = true;
                        $pendingTasks[] = [
                            'type'            => 'list_page',
                            'url'             => $subUrl,
                            'filter_label'    => $inheritedCat,
                            'active_category' => $inheritedCat,
                            'filter_params'   => [],
                            'page'            => 1,
                            'max_pages'       => $maxPages,
                        ];
                    }
                }
            }

            // Masukkan item baru ke antrean depan
            if (!empty($filteredNewDetails)) {
                $pendingTasks = array_merge($filteredNewDetails, $pendingTasks);
            }

            // Pagination traversal: hormati total_page dari server/JSON agar tidak bocor ke halaman di luar filter
            $totalPageKnown = $listResult['total_page'] ?? null;
            if ($totalPageKnown !== null) {
                $hasMorePages = ($page < (int) $totalPageKnown);
            } else {
                $hasMorePages = ($listResult['has_more_pages'] ?? false) || (!empty($nextPageUrl) && $nextPageUrl !== $listUrl);
            }

            $nextPage = $page + 1;
            if (($maxPages <= 0 || $nextPage <= $maxPages) && count($filteredNewDetails) > 0 && $hasMorePages) {
                $targetNextUrl = $nextPageUrl ?: $this->crawler->buildPageUrl($listUrl, $nextPage);
                $nextPageSig = 'list_page:' . $targetNextUrl . ':' . http_build_query($filterParams) . ':p' . $nextPage;
                if (!isset($visitedDetailMap[$nextPageSig])) {
                    $visitedDetailMap[$nextPageSig] = true;
                    $pendingTasks[] = [
                        'type'            => 'list_page',
                        'url'             => $targetNextUrl,
                        'filter_label'    => $effectiveCategory,
                        'active_category' => $effectiveCategory,
                        'filter_params'   => $filterParams,
                        'page'            => $nextPage,
                        'max_pages'       => $maxPages,
                    ];
                }
            }

            $httpCode = $listResult['http_code'] ?? 200;
            $sizeKb = round(($listResult['html_size'] ?? 0) / 1024, 1);
            $sourceType = $listResult['source_type'] ?? 'HTML Cards';
            $currentTotalRows = count($existingData);
            $paramStr = !empty($filterParams) ? http_build_query($filterParams) : (parse_url($listUrl, PHP_URL_QUERY) ?: 'default');

            if (count($filteredNewDetails) > 0) {
                $logMsg = "Filter [{$filterLabel}] Hal {$page} (Params: {$paramStr}) [HTTP {$httpCode}, {$sizeKb}KB]: ditemukan " . count($filteredNewDetails) . " URL detail (Sumber: {$sourceType}) -> {$currentTotalRows} baris tersimpan (" . count($pendingTasks) . " dalam antrean).";
            } else {
                $rawSamples = $listResult['raw_candidates_sample'] ?? [];
                $totalBodyLinks = $listResult['total_body_links'] ?? 0;
                $ajaxReplayStatus = $listResult['ajax_replay_status'] ?? '0 endpoint';
                $scannedJs = $listResult['scanned_js_files'] ?? [];
                $ajaxTested = $listResult['ajax_tested_log'] ?? [];

                $jsStr = !empty($scannedJs) ? implode(', ', array_slice($scannedJs, 0, 4)) : 'tidak ada';
                $ajaxTestedStr = !empty($ajaxTested) ? implode(', ', array_slice($ajaxTested, 0, 3)) : $ajaxReplayStatus;
                $sampleStr = !empty($rawSamples) ? " | Sampel <a>: [" . implode(', ', array_slice($rawSamples, 0, 3)) . "]" : "";

                $logMsg = "Filter [{$filterLabel}] Hal {$page} (Params: {$paramStr}) [HTTP {$httpCode}, {$sizeKb}KB]: 0 URL detail ditemukan (Penyebab: tidak ada link kartu yang lolos filter anti-listing | Total <a> di body: {$totalBodyLinks} | JS scanned: [{$jsStr}] | AJAX tested: [{$ajaxTestedStr}]{$sampleStr}).";
            }
            $analyzedPayload['visited_detail_urls'] = array_values(array_unique($visitedDetailUrls));

            $this->jobModel->update($jobId, [
                'status'          => 'processing',
                'analyzed_schema' => json_encode($analyzedPayload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                'pending_urls'    => json_encode($pendingTasks, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                'total_rows'      => $currentTotalRows,
                'log_message'     => $logMsg,
            ]);

            return [
                'status'      => 'processing',
                'job_id'      => $jobId,
                'batch_index' => $batchIndex + 1,
                'processed'   => count($existingData),
                'total'       => count($existingData) + count($pendingTasks),
                'percent'     => min(95, max(5, (int) round((count($existingData) / max(1, count($existingData) + count($pendingTasks))) * 100))),
                'total_rows'  => $currentTotalRows,
                'message'     => $logMsg,
            ];
        }

        // =========================================================================
        // KASUS 2A: TASK DETAIL_PAGE (Mode 2-Level: Paralel 8 Halaman Detail)
        // =========================================================================
        if ($firstType === 'detail_page') {
            $detailBatchTasks = [];
            $remainingTasks = [];

            foreach ($pendingTasks as $t) {
                $norm = $this->normalizeTask($t, 'detail_page');
                if ($norm['type'] === 'detail_page') {
                    $u = $norm['url'];
                    // Larangan Mutlak: Tolak URL filter/listing dari antrean detail_page
                    if (!empty($u) && ($this->crawler->isFilterOrListingUrl($u) || !$this->crawler->isEntityDetailUrl($u))) {
                        continue;
                    }
                    if (count($detailBatchTasks) < $batchSize) {
                        $detailBatchTasks[] = $norm;
                    } else {
                        $remainingTasks[] = $norm;
                    }
                } else {
                    $remainingTasks[] = $norm;
                }
            }

            if (!empty($detailBatchTasks)) {
                $urlsToFetch = [];
                $validDetailTasks = [];
                foreach ($detailBatchTasks as $dt) {
                    $u = $dt['url'];
                    if (!empty($u) && filter_var($u, FILTER_VALIDATE_URL) && !$this->crawler->isFilterOrListingUrl($u) && $this->crawler->isEntityDetailUrl($u)) {
                        $urlsToFetch[] = $u;
                        $validDetailTasks[] = $dt;
                        $visitedDetailMap[$u] = true;
                        $visitedDetailUrls[] = $u;
                    }
                }

                $newRows = [];
                if (!empty($urlsToFetch)) {
                    $fetchedPages = $this->crawler->fetchMultiplePages($urlsToFetch, 8000);

                    foreach ($fetchedPages as $pIdx => &$pageInfo) {
                        $matchingTask = $validDetailTasks[$pIdx] ?? null;
                        if ($matchingTask && !empty($matchingTask['filter_label'])) {
                            $pageInfo['filter_label'] = $matchingTask['filter_label'];
                            $pageInfo['active_category'] = $matchingTask['filter_label'];
                        }
                    }
                    unset($pageInfo);

                    $newRows = $this->gemini->extractBatch($fetchedPages, $selectedFields, $job['detected_category'], $customApiKey);
                }

                $validRowsForBatch = [];
                foreach ($newRows as $rIdx => $nr) {
                    $matchingTask = $validDetailTasks[$rIdx] ?? [];
                    if (is_array($nr)) {
                        // MODUL 3.2: Pewarisan Kategori Aktif Otomatis pada halaman detail
                        $taskCat = trim((string) ($matchingTask['active_category'] ?? ($matchingTask['filter_label'] ?? ($analyzedPayload['active_category'] ?? ''))));
                        if ($taskCat !== '' && !in_array(strtolower($taskCat), ['semua', 'halaman utama', 'sesuai url input', 'all', 'default'], true)) {
                            foreach ($nr as $cKey => $cVal) {
                                $cNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $cKey));
                                if (in_array($cNorm, ['kategori', 'sektor', 'subsektor', 'bidangusaha', 'komoditas', 'subkategori'], true)) {
                                    if (trim((string) $cVal) === '' || trim((string) $cVal) === '-') {
                                        $nr[$cKey] = $taskCat;
                                    }
                                }
                            }
                        }
                        if ($this->isValidEntityRow($nr, $selectedFields, $matchingTask)) {
                            $existingData[] = $nr;
                            $validRowsForBatch[] = $nr;
                        }
                    }
                }
                if (!empty($validRowsForBatch)) {
                    $this->bulkInsertResults($jobId, $validRowsForBatch);
                }

                $currentTotalRows = count($existingData);
                $pendingTasks = $remainingTasks;
                $analyzedPayload['visited_detail_urls'] = array_values(array_unique($visitedDetailUrls));

                $logMsg = "Batch #" . ($batchIndex + 1) . ": Mengunduh " . count($urlsToFetch) . " halaman detail [cURL Multi] -> " . count($newRows) . " baris tersimpan (Total: {$currentTotalRows} baris tersimpan).";

                $this->jobModel->update($jobId, [
                    'status'          => 'processing',
                    'analyzed_schema' => json_encode($analyzedPayload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                    'extracted_data'  => json_encode($existingData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                    'pending_urls'    => json_encode($pendingTasks, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                    'total_rows'      => $currentTotalRows,
                    'log_message'     => $logMsg,
                ]);

                if (!empty($pendingTasks)) {
                    $totalEstimated = count($existingData) + count($pendingTasks);
                    $percent = min(98, max(10, (int) round((count($existingData) / max(1, $totalEstimated)) * 100)));

                    return [
                        'status'      => 'processing',
                        'job_id'      => $jobId,
                        'batch_index' => $batchIndex + 1,
                        'processed'   => count($existingData),
                        'total'       => $totalEstimated,
                        'percent'     => $percent,
                        'total_rows'  => $currentTotalRows,
                        'message'     => $logMsg,
                    ];
                }
            }
        }

        // =========================================================================
        // KASUS 2B: TASK DIRECT_ITEM (Mode 1-Level: Ekstraksi Kartu/Baris Langsung & API JSON)
        // =========================================================================
        if ($firstType === 'direct_item') {
            $directBatchTasks = array_splice($pendingTasks, 0, min(8, $batchSize));

            // MODUL 4.1: Pisahkan tugas berbasis JSON terstruktur (api_json_driven / structured table row)
            // agar diratakan secara deterministik melalui flattenAndMapJsonRecord() tanpa risiko nilai "Array"
            $jsonMappedRowsByIdx = [];
            $textTasksForGemini = [];
            $textTaskIndices = [];

            foreach ($directBatchTasks as $dIdx => $dTask) {
                $rawJson = $dTask['json_record'] ?? null;
                if (!is_array($rawJson)) {
                    $cTrim = trim((string) ($dTask['content'] ?? ''));
                    if (str_starts_with($cTrim, '{') && str_ends_with($cTrim, '}')) {
                        $decoded = json_decode($cTrim, true);
                        if (is_array($decoded) && !empty($decoded)) {
                            $rawJson = $decoded;
                        }
                    }
                }

                $taskActiveCat = trim((string) ($dTask['active_category'] ?? ($dTask['filter_label'] ?? ($analyzedPayload['active_category'] ?? ''))));
                if (is_array($rawJson) && !empty($rawJson)) {
                    $jsonMappedRowsByIdx[$dIdx] = $this->flattenAndMapJsonRecord(
                        $rawJson,
                        $selectedFields,
                        $taskActiveCat !== '' ? $taskActiveCat : null,
                        (string) ($dTask['url'] ?? '')
                    );
                } else {
                    $textTasksForGemini[] = $dTask;
                    $textTaskIndices[] = $dIdx;
                }
            }

            $geminiExtractedRows = [];
            if (!empty($textTasksForGemini)) {
                $geminiExtractedRows = $this->gemini->extractBatch($textTasksForGemini, $selectedFields, $job['detected_category'], $customApiKey);
            }

            $newRows = [];
            foreach ($directBatchTasks as $dIdx => $dTask) {
                if (isset($jsonMappedRowsByIdx[$dIdx])) {
                    $newRows[$dIdx] = $jsonMappedRowsByIdx[$dIdx];
                } else {
                    $pos = array_search($dIdx, $textTaskIndices, true);
                    $newRows[$dIdx] = ($pos !== false && isset($geminiExtractedRows[$pos])) ? $geminiExtractedRows[$pos] : [];
                }
            }

            $validRowsForBatch = [];
            foreach ($newRows as $rIdx => $nr) {
                $matchingTask = $directBatchTasks[$rIdx] ?? [];
                if (is_array($nr) && !empty($nr)) {
                    // MODUL 3.2: Pewarisan Kategori Aktif Otomatis pada direct_item
                    $taskCat = trim((string) ($matchingTask['active_category'] ?? ($matchingTask['filter_label'] ?? ($analyzedPayload['active_category'] ?? ''))));
                    if ($taskCat !== '' && !in_array(strtolower($taskCat), ['semua', 'halaman utama', 'sesuai url input', 'all', 'default'], true)) {
                        foreach ($nr as $cKey => $cVal) {
                            $cNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $cKey));
                            if (in_array($cNorm, ['kategori', 'sektor', 'subsektor', 'bidangusaha', 'komoditas', 'subkategori'], true)) {
                                if (trim((string) $cVal) === '' || trim((string) $cVal) === '-') {
                                    $nr[$cKey] = $taskCat;
                                }
                            }
                        }
                    }

                    if ($this->isValidEntityRow($nr, $selectedFields, $matchingTask)) {
                        $existingData[] = $nr;
                        $validRowsForBatch[] = $nr;
                    }
                }
            }
            if (!empty($validRowsForBatch)) {
                $this->bulkInsertResults($jobId, $validRowsForBatch);
            }

            $currentTotalRows = count($existingData);
            $logMsg = "Batch #" . ($batchIndex + 1) . ": Mengekstrak " . count($directBatchTasks) . " entitas data langsung (Total: {$currentTotalRows} baris tersimpan).";

            $this->jobModel->update($jobId, [
                'status'         => 'processing',
                'extracted_data' => json_encode($existingData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                'pending_urls'   => json_encode($pendingTasks, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                'total_rows'     => $currentTotalRows,
                'log_message'    => $logMsg,
            ]);

            if (!empty($pendingTasks)) {
                $totalEstimated = count($existingData) + count($pendingTasks);
                $percent = min(98, max(10, (int) round((count($existingData) / max(1, $totalEstimated)) * 100)));

                return [
                    'status'      => 'processing',
                    'job_id'      => $jobId,
                    'batch_index' => $batchIndex + 1,
                    'processed'   => count($existingData),
                    'total'       => $totalEstimated,
                    'percent'     => $percent,
                    'total_rows'  => $currentTotalRows,
                    'message'     => $logMsg,
                ];
            }
        }

        // =========================================================================
        // KASUS 3: PDF CHUNK / PAGE BATCH (Universal Multi-Page PDF Extractor)
        // MODUL 2: Ekstraksi Paralel 3-4 Chunk Sekaligus via curl_multi
        // MODUL 3: Pelacakan completed_chunks & Anti-Duplikasi
        // =========================================================================
        if ($firstType === 'pdf_chunk' || $firstType === 'pdf_page') {
            $completedChunks = is_array($analyzedPayload['completed_chunks'] ?? null) ? $analyzedPayload['completed_chunks'] : [];

            // Saring antrean dari chunk yang sudah pernah diselesaikan
            $filteredPending = [];
            $seenKeys = [];
            foreach ($pendingTasks as $pt) {
                $cKey = (string) ($pt['chunk_key'] ?? '');
                if (empty($cKey) && ($pt['type'] === 'pdf_chunk' || $pt['type'] === 'pdf_page')) {
                    $cKey = "pdf_" . ($pt['start_page'] ?? 1) . "_" . ($pt['end_page'] ?? ($pt['start_page'] ?? 1));
                    $pt['chunk_key'] = $cKey;
                }
                if (!empty($cKey)) {
                    if (!empty($completedChunks[$cKey]) || isset($seenKeys[$cKey])) {
                        continue;
                    }
                    $seenKeys[$cKey] = true;
                }
                $filteredPending[] = $pt;
            }
            $pendingTasks = $filteredPending;

            if (empty($pendingTasks)) {
                return $this->transitionToFinalizing($jobId, $analyzedPayload, $existingData, $batchIndex);
            }

            // Ambil hingga 4-5 chunk tugas sekaligus untuk dieksekusi secara simultan via curl_multi
            $batchChunks = array_splice($pendingTasks, 0, min(4, count($pendingTasks)));
            $firstChunk = $batchChunks[0];

            $pdfPath = $this->resolvePdfFilePath(
                (string) ($firstChunk['file_path'] ?? ($analyzedPayload['file_path'] ?? '')),
                (string) $job['source_input']
            );
            $docName = (string) ($firstChunk['original_filename'] ?? ($analyzedPayload['original_filename'] ?? basename($pdfPath)));
            $totalPages = (int) ($firstChunk['total_pages'] ?? ($analyzedPayload['total_pages'] ?? 1));
            $entityDefinition = isset($analyzedPayload['entity_definition']) ? (string) $analyzedPayload['entity_definition'] : null;
            $aiLayoutBlueprint = isset($analyzedPayload['ai_layout_blueprint']) ? (string) $analyzedPayload['ai_layout_blueprint'] : null;
            $goldenSample = $analyzedPayload['golden_sample'] ?? null;
            $pageGroupContexts = is_array($analyzedPayload['page_group_contexts'] ?? null) ? $analyzedPayload['page_group_contexts'] : [];
            $selectedPdfCategories = $analyzedPayload['selected_pdf_categories'] ?? [];
            $pdfKeywordFilter = (string) ($analyzedPayload['pdf_keyword_filter'] ?? '');

            // Panggil eksekusi paralel multi-chunk Gemini via curl_multi (dengan ai_layout_blueprint & Auto-Vision Rescue)
            $parallelResult = $this->gemini->extractMultiplePdfChunksParallel(
                $pdfPath,
                $batchChunks,
                $selectedFields,
                $job['detected_category'],
                $customApiKey,
                $entityDefinition,
                $goldenSample,
                $pageGroupContexts,
                $selectedPdfCategories,
                $pdfKeywordFilter,
                $aiLayoutBlueprint
            );

            $addedInBatch = 0;
            $newValidRows = [];
            $processedPagesMax = 0;
            $chunkSummaries = [];

            foreach ($batchChunks as $cIdx => $chunk) {
                $cStart = (int) ($chunk['start_page'] ?? 1);
                $cEnd = (int) ($chunk['end_page'] ?? $cStart);
                $cKey = (string) ($chunk['chunk_key'] ?? "pdf_{$cStart}_{$cEnd}");
                $completedChunks[$cKey] = true;

                if ($cEnd > $processedPagesMax) {
                    $processedPagesMax = $cEnd;
                }

                $chunkGroupContext = $pageGroupContexts[$cStart] ?? ($pageGroupContexts[$cStart - 1] ?? null);
                $rawChunkRows = $parallelResult['chunk_results'][$cIdx]['rows'] ?? [];

                // MODUL 4: Penggabung Fragmen Yatim & Validasi Kohesi Sebelum Simpan
                $chunkRows = $this->coalesceAndValidatePdfRows($rawChunkRows, $selectedFields, $chunkGroupContext, (array) $selectedPdfCategories);

                // MODUL 4: Filter Kategori Ketat (Lapis Kedua di PHP)
                if (!empty($selectedPdfCategories) || $pdfKeywordFilter !== '') {
                    $chunkRows = $this->filterPdfRowsBySelectedCategory(
                        $chunkRows,
                        $selectedPdfCategories,
                        $pdfKeywordFilter,
                        $chunkGroupContext
                    );
                }

                $addedInChunk = 0;

                foreach ($chunkRows as $nr) {
                    if (!is_array($nr)) continue;
                    $alignedRow = $this->alignPdfRowColumns($nr, $selectedFields);
                    if (!$this->isValidPdfEntityRow($alignedRow, $selectedFields)) {
                        continue;
                    }
                    if ($this->isValidEntityRow($alignedRow, $selectedFields, $chunk)) {
                        $existingData[] = $alignedRow;
                        $newValidRows[] = $alignedRow;
                        $addedInChunk++;
                        $addedInBatch++;
                    }
                }

                $chunkSummaries[] = "Hal {$cStart}-{$cEnd} ({$addedInChunk} baris)";
            }

            // MODUL 4: Bulk Database Insert ke tabel scrapping_results
            if (!empty($newValidRows)) {
                $this->bulkInsertResults($jobId, $newValidRows);
            }

            $analyzedPayload['completed_chunks'] = $completedChunks;
            $currentTotalRows = count($existingData);
            $summaryStr = implode(', ', $chunkSummaries);
            $catLabel = !empty($selectedPdfCategories) ? ' Kategori [' . implode(', ', array_slice($selectedPdfCategories, 0, 2)) . ']' : ($pdfKeywordFilter !== '' ? " Keyword [{$pdfKeywordFilter}]" : '');
            $logMsg = "PDF [{$docName}]{$catLabel} Batch #" . ($batchIndex + 1) . " Paralel [" . count($batchChunks) . " Chunk]: {$summaryStr} -> berhasil mengekstrak {$addedInBatch} baris data (Total: {$currentTotalRows} baris tersimpan).";

            $this->jobModel->update($jobId, [
                'status'          => 'processing',
                'analyzed_schema' => json_encode($analyzedPayload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                'extracted_data'  => json_encode($existingData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                'pending_urls'    => json_encode($pendingTasks, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                'total_rows'      => $currentTotalRows,
                'log_message'     => $logMsg,
            ]);

            if (!empty($pendingTasks)) {
                $processedPages = min($totalPages, $processedPagesMax);
                $percent = min(97, max(10, (int) round(($processedPages / max(1, $totalPages)) * 100)));

                return [
                    'status'      => 'processing',
                    'job_id'      => $jobId,
                    'batch_index' => $batchIndex + 1,
                    'processed'   => $processedPages,
                    'total'       => $totalPages,
                    'percent'     => $percent,
                    'total_rows'  => $currentTotalRows,
                    'message'     => $logMsg,
                ];
            }

            return $this->transitionToFinalizing($jobId, $analyzedPayload, $existingData, $batchIndex, $totalPages);
        }

        // Seluruh antrean tuntas -> Transisi ke Fase Finalisasi Excel ('finalizing')
        return $this->transitionToFinalizing($jobId, $analyzedPayload, $existingData, $batchIndex);
    }

    /**
     * MODUL 1: Eksekusi Finalisasi Excel Tegas & Anti-Loop
     */
    public function finalizeJobExcel(array $job): array
    {
        $jobId = (int) ($job['id_job'] ?? 0);
        if ($jobId <= 0) {
            return ['status' => 'error', 'message' => 'Job ID tidak valid.'];
        }

        try {
            $db = ($this->jobModel !== null && isset($this->jobModel->db)) ? $this->jobModel->db : \Config\Database::connect();

            // 1. Ambil seluruh baris data milik $jobId menggunakan Raw Query Builder dari tabel scrapping_results
            $finalRows = [];
            if ($db->tableExists('scrapping_results')) {
                $rawRows = $db->table('scrapping_results')
                    ->select('row_data')
                    ->where('job_id', $jobId)
                    ->orderBy('id_result', 'ASC')
                    ->get()
                    ->getResultArray();

                foreach ($rawRows as $res) {
                    $decoded = json_decode((string) ($res['row_data'] ?? ''), true);
                    if (is_array($decoded) && !empty($decoded)) {
                        $finalRows[] = $decoded;
                    }
                }
            }

            // Fallback ke kolom extracted_data pada tabel scrapping_jobs jika scrapping_results kosong
            if (empty($finalRows)) {
                $extractedData = is_array($job['extracted_data'] ?? null)
                    ? $job['extracted_data']
                    : (is_array($job['extracted_data_arr'] ?? null)
                        ? $job['extracted_data_arr']
                        : json_decode((string) ($job['extracted_data'] ?? ''), true));
                if (is_array($extractedData)) {
                    $finalRows = $extractedData;
                }
            }

            // 2. Siapkan kolom target untuk koalisi dan validasi
            $selectedFields = !empty($job['selected_fields_arr'])
                ? $job['selected_fields_arr']
                : (!empty($job['schema_columns_arr']) ? $job['schema_columns_arr'] : []);
            if (empty($selectedFields) && !empty($job['selected_fields'])) {
                $selectedFields = json_decode((string) $job['selected_fields'], true) ?: [];
            }
            if (empty($selectedFields) && !empty($job['schema_columns'])) {
                $selectedFields = json_decode((string) $job['schema_columns'], true) ?: [];
            }
            if (empty($selectedFields)) {
                $selectedFields = (!empty($finalRows[0]) && is_array($finalRows[0])) ? array_keys($finalRows[0]) : ['Data'];
            }

            // MODUL 4: Jalankan koalisi dan penggabung fragmen yatim pada baris PDF sebelum ekspor Excel
            $isPdfJob = ($job['source_type'] ?? '') === 'pdf' || str_contains((string) ($job['mode'] ?? ''), 'pdf');
            if ($isPdfJob && !empty($finalRows) && !empty($selectedFields)) {
                $finalRows = $this->coalesceAndValidatePdfRows($finalRows, $selectedFields);
            }

            // 3. MODUL 4.2: Deduplikasi Akhir yang Aman (Kombinasi Nama Usaha/Entitas + Alamat Lengkap + Wilayah + No. Telepon/WhatsApp)
            // Jangan pernah melakukan deduplikasi hanya berdasarkan Nama Usaha / Entitas saja!
            $uniqueData = [];
            $seenKeys = [];
            foreach ($finalRows as $row) {
                if (!is_array($row) || empty($row)) continue;

                $sig = '';
                if (!$isPdfJob) {
                    foreach ($row as $k => $v) {
                        $kLow = strtolower((string) $k);
                        if (str_contains($kLow, 'url') || str_contains($kLow, 'link')) {
                            $val = trim((string) $v);
                            if ($val !== '' && $val !== '-') {
                                $sig = 'url:' . $val;
                                break;
                            }
                        }
                    }
                }

                if (empty($sig)) {
                    $namePart = '';
                    $addrPart = '';
                    $wilPart  = '';
                    $telpPart = '';
                    $allParts = [];

                    foreach ($row as $k => $v) {
                        $kNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $k));
                        $vNorm = strtolower(trim((string) (is_array($v) ? json_encode($v) : $v)));
                        $allParts[] = $vNorm;

                        if ($namePart === '' && (str_starts_with($kNorm, 'nama') || in_array($kNorm, ['usaha', 'perusahaan', 'entitas', 'judul'], true))) {
                            $namePart = $vNorm;
                        } elseif ($addrPart === '' && (str_contains($kNorm, 'alamat') || str_contains($kNorm, 'lokasi'))) {
                            $addrPart = $vNorm;
                        } elseif ($wilPart === '' && in_array($kNorm, ['wilayah', 'kabupaten', 'kota', 'provinsi', 'daerah'], true)) {
                            $wilPart = $vNorm;
                        } elseif ($telpPart === '' && (str_contains($kNorm, 'telepon') || str_contains($kNorm, 'telp') || str_contains($kNorm, 'whatsapp') || str_contains($kNorm, 'nohp'))) {
                            $telpPart = $vNorm;
                        }
                    }

                    $sig = "entity:{$namePart}|addr:{$addrPart}|wil:{$wilPart}|telp:{$telpPart}|all:" . implode('|', $allParts);
                }

                if (empty($sig) || !isset($seenKeys[$sig])) {
                    if (!empty($sig)) {
                        $seenKeys[$sig] = true;
                    }
                    $uniqueData[] = $row;
                }
            }
            $finalRows = $uniqueData;
            $finalRowsCount = count($finalRows);

            $analyzedSchema = !empty($job['analyzed_schema_arr'])
                ? $job['analyzed_schema_arr']
                : (json_decode((string) ($job['analyzed_schema'] ?? ''), true) ?: []);
            $filterSummary = $analyzedSchema['active_filter_summary'] ?? null;
            $excelSourceInput = (($job['source_type'] ?? '') === 'pdf' && !empty($analyzedSchema['original_filename']))
                ? (string) $analyzedSchema['original_filename']
                : (string) ($job['source_input'] ?? 'Dokumen');

           // 3.5. Sinkronisasi akhir ke tb_perusahaan (duplikat dicegah lewat unique_hash)
try {
    if ($db->tableExists('tb_perusahaan') && !empty($finalRows)) {
        $companyModel = new PerusahaanModel();
        $companyModel->bulkInsertFromExtractedRows($jobId, $finalRows, [
            'source_input'     => (string) ($job['source_input'] ?? ''),
            'sumber_referensi' => $excelSourceInput,
        ]);
    }
} catch (\Throwable $syncEx) {
    log_message('error', "[finalizeJobExcel] Gagal sinkronisasi tb_perusahaan Job #{$jobId}: " . $syncEx->getMessage());
}

            // 4. Panggil ExcelGeneratorService untuk membuat file .xlsx di WRITEPATH . 'exports/'
            $excelResult = $this->excel->export(
                sourceType: (string) ($job['source_type'] ?? 'data'),
                sourceInput: $excelSourceInput,
                sourceSlug: (string) ($job['source_slug'] ?? 'export'),
                category: $job['detected_category'] ?? 'Data Terstruktur',
                schemaColumns: $selectedFields,
                dataRows: $finalRows,
                customFilename: null,
                filterSummary: $filterSummary
            );

            $excelFilename = $excelResult['filename'] ?? '';
            $fullPath = $excelResult['full_path'] ?? (WRITEPATH . 'exports' . DIRECTORY_SEPARATOR . $excelFilename);

            // 5. Verifikasi secara fisik bahwa file Excel benar-benar tercipta dan tidak kosong
            if (!file_exists($fullPath) || filesize($fullPath) <= 0) {
                throw new \RuntimeException("File Excel gagal dibuat atau berukuran 0 byte di path: {$fullPath}");
            }

            // 6. Simpan perubahan final ke database menggunakan Query Builder langsung
            $updateData = [
                'status'           => 'completed',
                'progress_percent' => 100,
                'total_rows'       => $finalRowsCount,
                'excel_filename'   => $excelFilename,
                'excel_path'       => $excelResult['rel_path'] ?? ('writable/exports/' . $excelFilename),
                'extracted_data'   => json_encode($finalRows, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                'pending_urls'     => json_encode([], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE),
                'log_message'      => "Ekstraksi selesai sempurna. Total {$finalRowsCount} baris data diekspor ke {$excelFilename}.",
                'updated_at'       => date('Y-m-d H:i:s'),
            ];
            $db->table('scrapping_jobs')->where('id_job', $jobId)->update($updateData);

            // 7. Kembalikan respon JSON lengkap
            return [
                'status'           => 'completed',
                'job_id'           => $jobId,
                'progress_percent' => 100,
                'percent'          => 100,
                'processed'        => $finalRowsCount,
                'total'            => $finalRowsCount,
                'total_rows'       => $finalRowsCount,
                'excel_filename'   => $excelFilename,
                'redirect_url'     => base_url('scrapping/detail/' . $jobId),
                'download_url'     => base_url('scrapping/download/' . $jobId),
                'detail_url'       => base_url('scrapping/detail/' . $jobId),
                'message'          => 'Ekstraksi selesai. File Excel berhasil disusun: ' . $excelFilename,
            ];
        } catch (\Throwable $e) {
            $errMsg = 'Gagal menyusun file Excel: ' . $e->getMessage();
            log_message('error', "[finalizeJobExcel] Job #{$jobId}: " . $errMsg);

            try {
                $db = ($this->jobModel !== null && isset($this->jobModel->db)) ? $this->jobModel->db : \Config\Database::connect();
                $db->table('scrapping_jobs')->where('id_job', $jobId)->update([
                    'status'      => 'error',
                    'log_message' => $errMsg,
                    'updated_at'  => date('Y-m-d H:i:s'),
                ]);
            } catch (\Throwable $dbEx) {
                // Abaikan jika DB update gagal
            }

            return [
                'status'   => 'error',
                'job_id'   => $jobId,
                'message'  => $errMsg,
            ];
        }
    }

    /**
     * Backward compatibility wrapper untuk finalizeJobExtraction
     */
    protected function finalizeJobExtraction(int $jobId, array $selectedFields, array $allData): array
    {
        $job = $this->jobModel->getJobDecoded($jobId);
        if (!$job) {
            return ['status' => 'error', 'message' => "Job #{$jobId} tidak ditemukan."];
        }
        return $this->finalizeJobExcel($job);
    }
}
