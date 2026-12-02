<?php

namespace App\Libraries;

use Smalot\PdfParser\Parser as PdfParser;

/**
 * Universal Pure PHP Gemini 2.5 Flash REST API Service
 * 100% PHP 8.2+ / CodeIgniter 4 (Zero Python, Zero CLI)
 * Features Fuzzy Key Mapping, Multi-Tier Fallbacks & Native PDF Extraction
 */
class GeminiExtractorService
{
    public const CACHE_SCHEMA_VERSION = 'v10_ai_blueprint_universal';

    protected string $defaultApiKey;
    protected string $model;
    protected WebCrawlerService $crawler;

    public ?string $lastError = null;

    public function __construct()
    {
        $this->defaultApiKey = function_exists('env') ? (string) env('GEMINI_API_KEY', '') : (string) ($_ENV['GEMINI_API_KEY'] ?? getenv('GEMINI_API_KEY') ?: '');
        $this->model = function_exists('env') ? (string) env('GEMINI_MODEL', 'gemini-3.8-flash') : (string) ($_ENV['GEMINI_MODEL'] ?? getenv('GEMINI_MODEL') ?: 'gemini-3.8-flash');
        $this->crawler = new WebCrawlerService();
    }

    /**
     * Call Gemini REST API dengan Auto-Retry (HTTP 429 / 500 / 502 / 503 / 504 / cURL timeout)
     */
    public function generateContent(array $payload, ?string $customApiKey = null): array
    {
        $this->lastError = null;
        $delays = [2, 4];
        $maxAttempts = 3;
        $result = ['success' => false, 'error' => 'Tidak ada respon dari Gemini API.'];

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $result = $this->requestGeminiOnce($payload, $customApiKey);

            if (!empty($result['success'])) {
                return $result;
            }

            $httpCode = (int) ($result['http_code'] ?? 0);
            $retryable = in_array($httpCode, [0, 429, 500, 502, 503, 504], true);

            if (!$retryable || !empty($result['fatal'])) {
                break;
            }

            if ($attempt < $maxAttempts) {
                if (function_exists('log_message')) {
                    log_message('warning', "[Gemini] Percobaan #{$attempt} gagal (HTTP {$httpCode}): " . ($result['error'] ?? '') . " — melakukan retry...");
                }
                sleep($delays[$attempt - 1] ?? 4);
            }
        }

        $this->lastError = $result['error'] ?? 'Gemini gagal merespons.';
        return $result;
    }

    /**
     * Satu kali pemanggilan REST API Gemini
     */
    protected function requestGeminiOnce(array $payload, ?string $customApiKey = null): array
    {
        $apiKey = !empty($customApiKey) ? trim($customApiKey) : $this->defaultApiKey;
        if (empty($apiKey) || str_contains($apiKey, 'ISI_API_KEY')) {
            return [
                'success'   => false,
                'fatal'     => true,
                'http_code' => 401,
                'error'     => 'GEMINI_API_KEY belum dikonfigurasi di file .env atau form.',
            ];
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent?key=" . urlencode($apiKey);

        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_IGNORE);
        if ($jsonPayload === false) {
            return [
                'success'   => false,
                'fatal'     => true,
                'http_code' => 400,
                'error'     => 'Gagal menyusun payload JSON Gemini: ' . json_last_error_msg(),
            ];
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $jsonPayload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            return [
                'success'   => false,
                'http_code' => 0,
                'error'     => "Gagal menghubungi API Gemini (cURL): {$curlError}",
            ];
        }

        if ($httpCode !== 200) {
            $errData = json_decode((string) $response, true);
            $msg = $errData['error']['message'] ?? "HTTP {$httpCode}: " . substr((string) $response, 0, 300);

            // Auto-fallback model jika 404
            if ($httpCode === 404 || str_contains($msg, 'no longer available') || str_contains($msg, 'not found')) {
                $fallbacks = ['gemini-3.8-flash', 'gemini-flash-latest', 'gemini-2.5-flash', 'gemini-1.5-flash'];
                foreach ($fallbacks as $fbModel) {
                    if ($fbModel === $this->model) continue;
                    $fallbackUrl = "https://generativelanguage.googleapis.com/v1beta/models/{$fbModel}:generateContent?key=" . urlencode($apiKey);
                    $chFb = curl_init($fallbackUrl);
                    curl_setopt_array($chFb, [
                        CURLOPT_POST           => true,
                        CURLOPT_POSTFIELDS     => $jsonPayload,
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_HTTPHEADER     => [
                            'Content-Type: application/json',
                            'Accept: application/json',
                        ],
                        CURLOPT_TIMEOUT        => 35,
                        CURLOPT_SSL_VERIFYPEER => false,
                        CURLOPT_SSL_VERIFYHOST => 0,
                        CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                    ]);
                    $fbResponse = curl_exec($chFb);
                    $fbHttpCode = (int) curl_getinfo($chFb, CURLINFO_HTTP_CODE);
                    curl_close($chFb);

                    if ($fbHttpCode === 200) {
                        $this->model = $fbModel;
                        $decoded = json_decode((string) $fbResponse, true);
                        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
                        return [
                            'success' => true,
                            'text'    => trim($text),
                            'raw'     => $decoded,
                        ];
                    }
                }
            }

            return [
                'success'   => false,
                'http_code' => $httpCode,
                'error'     => "API Gemini Error ({$httpCode}): {$msg}",
            ];
        }

        $decoded = json_decode((string) $response, true);
        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';

        if (trim((string) $text) === '') {
            $finishReason = $decoded['candidates'][0]['finishReason'] ?? ($decoded['promptFeedback']['blockReason'] ?? 'UNKNOWN');
            return [
                'success'   => false,
                'http_code' => 503,
                'error'     => "Gemini mengembalikan respon kosong (finishReason: {$finishReason}).",
            ];
        }

        return [
            'success' => true,
            'text'    => trim($text),
            'raw'     => $decoded,
        ];
    }

    /**
     * Resilient JSON Parser
     */
    public function parseJsonRowsResilient(string $text): array
    {
        $raw = trim($text);
        $raw = preg_replace('/^```(?:json|JSON)?\s*/', '', $raw);
        $raw = preg_replace('/\s*```\s*$/', '', $raw);
        $raw = trim($raw);

        $decoded = json_decode($raw, true);

        if (!is_array($decoded)) {
            $startArr = strpos($raw, '[');
            $startObj = strpos($raw, '{');
            $start = ($startArr !== false && ($startObj === false || $startArr < $startObj)) ? $startArr : $startObj;
            if ($start !== false) {
                $candidate = substr($raw, $start);
                $decoded = json_decode($candidate, true);

                if (!is_array($decoded) && str_starts_with($candidate, '[')) {
                    $lastBrace = strrpos($candidate, '}');
                    while ($lastBrace !== false && !is_array($decoded)) {
                        $fixed = substr($candidate, 0, $lastBrace + 1) . ']';
                        $decoded = json_decode($fixed, true);
                        if (!is_array($decoded)) {
                            $lastBrace = strrpos(substr($candidate, 0, $lastBrace), '}');
                        }
                    }
                }
            }
        }

        if (!is_array($decoded)) {
            return [];
        }

        if (array_is_list($decoded)) {
            return array_values(array_filter($decoded, 'is_array'));
        }

        foreach (['items', 'data', 'rows', 'results', 'hasil', 'records', 'entities', 'list'] as $wrapKey) {
            if (isset($decoded[$wrapKey]) && is_array($decoded[$wrapKey]) && array_is_list($decoded[$wrapKey])) {
                return array_values(array_filter($decoded[$wrapKey], 'is_array'));
            }
        }

        foreach ($decoded as $v) {
            if (is_array($v) && !empty($v) && array_is_list($v) && is_array($v[0] ?? null)) {
                return array_values(array_filter($v, 'is_array'));
            }
        }

        return [$decoded];
    }

    /**
     * FUZZY KEY MAPPER: Mencegah baris data terbuang jadi "-" atau 0
     * Mencocokkan nama kolom target user dengan key yang dikembalikan oleh AI
     * secara case-insensitive, normalized, token overlap, dan semantik sinonim.
     */
    public function matchColumnValue(array $row, string $targetCol, array $hints = []): string
    {
        // 1. Exact match
        if (isset($row[$targetCol])) {
            return $this->sanitizeCleanText($row[$targetCol]);
        }

        // 2. Case-insensitive exact match
        foreach ($row as $k => $v) {
            if (strcasecmp($k, $targetCol) === 0) {
                return $this->sanitizeCleanText($v);
            }
        }

        // 3. Normalized key match (strip simbol, spasi, underscore)
        $cleanTarget = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $targetCol));
        foreach ($row as $k => $v) {
            $cleanK = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $k));
            if ($cleanK === $cleanTarget) {
                return $this->sanitizeCleanText($v);
            }
        }

        // 4. Token Overlap Match
        $targetTokens = array_filter(preg_split('/[^a-zA-Z0-9]+/', strtolower($targetCol)));
        $bestMatchVal = null;
        $bestScore = 0;

        foreach ($row as $k => $v) {
            $kTokens = array_filter(preg_split('/[^a-zA-Z0-9]+/', strtolower((string) $k)));
            $common = array_intersect($targetTokens, $kTokens);
            $score = count($common);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatchVal = $v;
            }
        }

        if ($bestScore > 0 && $bestMatchVal !== null) {
            $cleanFound = $this->sanitizeCleanText($bestMatchVal);
            if ($cleanFound !== '-' && $cleanFound !== '') {
                return $cleanFound;
            }
        }

        // 5. Semantic Synonyms Fallback
        $synonyms = [
            'category'=> ['bidang', 'kategori', 'category', 'sektor', 'industri', 'klasifikasi', 'jenis', 'tipe', 'type', 'group'],
            'email'   => ['email', 'surel', 'mail'],
            'phone'   => ['telepon', 'phone', 'whatsapp', 'wa', 'telp', 'hp', 'kontak', 'contact', 'mobile'],
            'address' => ['alamat', 'lokasi', 'address', 'location', 'wilayah', 'daerah', 'kota', 'kabupaten', 'provinsi'],
            'name'    => ['nama', 'judul', 'title', 'toko', 'perusahaan', 'brand', 'item', 'produk', 'product', 'company', 'siswa', 'peserta', 'pegawai', 'uraian', 'rekening', 'akun'],
            'desc'    => ['deskripsi', 'description', 'keterangan', 'detail', 'rincian', 'ringkasan', 'summary', 'catatan'],
            'url'     => ['url', 'link', 'tautan', 'website', 'web'],
            'value'   => ['nilai', 'jumlah', 'harga', 'price', 'tarif', 'debet', 'kredit', 'saldo', 'total', 'biaya'],
            'date'    => ['tanggal', 'date', 'waktu', 'time', 'periode', 'tahun'],
            'status'  => ['status', 'kondisi', 'verifikasi'],
            'hq'      => ['kantorpusat', 'kantorinduk', 'perusahaaninduk', 'headquarter', 'headquarters', 'induk'],
        ];

        foreach ($synonyms as $group => $words) {
            $targetHasGroup = false;
            foreach ($words as $w) {
                if (str_contains($cleanTarget, $w)) {
                    $targetHasGroup = true;
                    break;
                }
            }

            if ($targetHasGroup) {
                foreach ($row as $k => $v) {
                    $cleanK = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $k));
                    foreach ($words as $w) {
                        if (str_contains($cleanK, $w)) {
                            $cleanFound = $this->sanitizeCleanText($v);
                            if ($cleanFound !== '-' && $cleanFound !== '') {
                                return $cleanFound;
                            }
                        }
                    }
                }

                // Cek hints kontak
                if ($group === 'email' && !empty($hints['email'])) {
                    return $this->sanitizeCleanText($hints['email']);
                }
                if ($group === 'phone') {
                    if (!empty($hints['whatsapp'])) return $this->sanitizeCleanText($hints['whatsapp']);
                    if (!empty($hints['phone'])) return $this->sanitizeCleanText($hints['phone']);
                }
            }
        }

        return '-';
    }

    /**
     * TAHAP 1: ANALISIS STRUKTUR CEPAT (DUAL-MODE: 2-Level & 1-Level)
     */
    public function analyzeWebSource(string $url, ?string $customApiKey = null): array
    {
        // 1. Fetch Halaman Utama (Request #1)
        $fetched = $this->crawler->fetchUrl($url, ['timeout' => 8, 'connect_timeout' => 5]);
        if (!empty($fetched['is_antibot_challenged'])) {
            return [
                'status'  => 'failed',
                'message' => "Situs target ({$url}) dilindungi oleh sistem verifikasi anti-bot / CAPTCHA aktif (HTTP " . ($fetched['status'] ?: 403) . "). Sistem menghentikan akses otomatis sesuai kebijakan keamanan.",
            ];
        }
        if ($fetched['status'] < 200 || $fetched['status'] >= 400 || empty($fetched['html'])) {
            return [
                'status'  => 'failed',
                'message' => "Gagal mengakses website ({$url}). Status code: " . ($fetched['status'] ?: 'Timeout/Koneksi Gagal'),
            ];
        }

        $html = $fetched['html'];
        $finalUrl = $fetched['final_url'];

        // MODUL 3.1: Isolasi Konten Utama & Ekstraksi Konteks Kategori Aktif (Breadcrumb / H1)
        $mainDomInfo = $this->crawler->extractMainContentDom($html, $finalUrl);
        $activeCategoryContext = $mainDomInfo['active_category'] ?? null;

        // 2. Deteksi Filter & Dropdown 
        $filterData = $this->crawler->detectFiltersAndDropdowns($html, $finalUrl);
        $dropdowns = $filterData['available_dropdowns'];
        $filters = $filterData['available_filters'];
        $hiddenInputs = $filterData['hidden_inputs'] ?? [];

        // 3. Deteksi Blok Berulang & Dual-Mode
        $listingData = $this->crawler->detectListingPatternAndDetailUrls($html, $finalUrl, 100);
        $mode = $listingData['mode'];
        $detailUrls = $listingData['detail_urls'];
        $directItems = $listingData['direct_items'];
        $sampleUrl = $listingData['sample_detail_url'];
        $sampleDirectItem = $listingData['sample_direct_item'];
        $totalItemsFound = $listingData['total_found'];

        // MODUL 1.2 & MODUL 2: SPA State / JS Bundle API Discovery & 4-Archetype Router
        $initQueryParams = [];
        $parsedInitQ = parse_url($finalUrl, PHP_URL_QUERY);
        if (!empty($parsedInitQ)) {
            parse_str($parsedInitQ, $initQueryParams);
        }
        $spaDiscovery = $this->crawler->discoverSpaAndJsonEndpoints($html, $finalUrl, $initQueryParams, 1, 100);
        $archetypeInfo = $this->crawler->detectWebsiteFlowArchetype($html, $finalUrl, $listingData, $filterData, $spaDiscovery);
        $webFlowArchetype = $archetypeInfo['web_flow_archetype'] ?? 'list_to_detail_ssr';
        $apiPaginationMeta = $archetypeInfo['api_pagination_meta'] ?? null;
        $jsonSampleRecords = $archetypeInfo['sample_records'] ?? [];

        if ($webFlowArchetype === 'api_json_driven' && !empty($archetypeInfo['direct_items'])) {
            $directItems = $archetypeInfo['direct_items'];
            $sampleDirectItem = $directItems[0] ?? null;
            $mode = 'direct_item';
            $totalItemsFound = !empty($spaDiscovery['total_records']) ? (int) $spaDiscovery['total_records'] : count($directItems);
        } elseif ($webFlowArchetype === 'hierarchical_hub_to_listing' || (empty($detailUrls) && empty($directItems) && !empty($archetypeInfo['hub_category_filters']))) {
            // MODUL 2: Deep Multi-Level Category Tree Crawler ("Auto-Click & Deep Traversal" Depth 1 -> Depth 2 -> Depth 3)
            $deepTree = $this->crawler->discoverDeepCategoryHierarchy($html, $finalUrl, 15);
            if (!empty($deepTree['filters'])) {
                $filters = $deepTree['filters'];
                $webFlowArchetype = 'deep_category_tree';
            } elseif (!empty($archetypeInfo['hub_category_filters'])) {
                $filters = $archetypeInfo['hub_category_filters'];
            }
            if (!empty($deepTree['dropdowns'])) {
                $dropdowns = $deepTree['dropdowns'];
            } elseif (empty($dropdowns) && !empty($filters)) {
                $dropdowns[] = [
                    'name'          => 'Kategori / Sub-Direktori',
                    'param'         => '_category_url',
                    'param_name'    => '_category_url',
                    'form_action'   => $finalUrl,
                    'hidden_inputs' => [],
                    'options'       => array_slice($filters, 0, 80),
                ];
            }
            if (!empty($deepTree['sample_category'])) {
                $activeCategoryContext = $deepTree['sample_category'];
            }
            if (empty($sampleUrl) && !empty($deepTree['sample_detail_url'])) {
                $sampleUrl = $deepTree['sample_detail_url'];
                $detailUrls = $deepTree['detail_urls'] ?? [$sampleUrl];
                $mode = 'detail_page';
                $totalItemsFound = count($detailUrls);
            } elseif (empty($sampleDirectItem) && !empty($deepTree['sample_direct_item'])) {
                $sampleDirectItem = $deepTree['sample_direct_item'];
                $directItems = $deepTree['direct_items'] ?? [$sampleDirectItem];
                $mode = 'direct_item';
                $totalItemsFound = count($directItems);
            }
        }

        // PERBAIKAN 3 & 4: WAJIB MENEMUKAN & MEMBUKA 1 HALAMAN DETAIL ENTITAS ASLI (DEEP-PEEK) VIA MULTI-MODE & AJAX REPLAY
        if (empty($sampleUrl) || !$this->crawler->isEntityDetailUrl($sampleUrl, $finalUrl) || $this->crawler->isFilterOrListingUrl($sampleUrl, $finalUrl)) {
            $sampleUrl = null;

            // 1. Coba cari dari daftar detail_urls yang ada
            foreach ($detailUrls as $dCandidate) {
                $candUrl = is_array($dCandidate) ? ($dCandidate['url'] ?? '') : (string) $dCandidate;
                if (!empty($candUrl) && $this->crawler->isEntityDetailUrl($candUrl, $finalUrl) && !$this->crawler->isFilterOrListingUrl($candUrl, $finalUrl)) {
                    $sampleUrl = $candUrl;
                    break;
                }
            }

            // 2. Jika belum menemukan sample detail URL entitas, jalankan AJAX Replay langsung pada halaman awal
            if (empty($sampleUrl)) {
                $initQueryParams = [];
                $parsedQ = parse_url($finalUrl, PHP_URL_QUERY);
                if (!empty($parsedQ)) {
                    parse_str($parsedQ, $initQueryParams);
                }
                $ajaxInit = $this->crawler->discoverAndReplayAjaxEndpoint($html, $finalUrl, null, 1, $initQueryParams, 20);
                if (!empty($ajaxInit['detail_urls'])) {
                    foreach ($ajaxInit['detail_urls'] as $aUrl => $aInfo) {
                        if ($this->crawler->isEntityDetailUrl($aUrl, $finalUrl) && !$this->crawler->isFilterOrListingUrl($aUrl, $finalUrl)) {
                            $sampleUrl = $aUrl;
                            $detailUrls = array_keys($ajaxInit['detail_urls']);
                            $mode = 'detail_page';
                            break;
                        }
                    }
                }
                if (empty($sampleUrl) && !empty($ajaxInit['direct_items'])) {
                    $sampleDirectItem = $ajaxInit['direct_items'][0];
                    $directItems = $ajaxInit['direct_items'];
                    $mode = 'direct_item';
                }
            }

            // 3. Coba uji opsi filter pertama untuk memicu halaman daftar yang memuat kartu (HTML & AJAX Replay)
            if (empty($sampleUrl) && empty($sampleDirectItem) && !empty($filters)) {
                $firstFilter = reset($filters);
                $filterUrl = $firstFilter['target_url'] ?? null;
                $filterParams = $firstFilter['params'] ?? [];
                if (!empty($filterUrl)) {
                    $filterFetched = $this->crawler->fetchUrl($filterUrl, ['timeout' => 8, 'connect_timeout' => 4]);
                    $fHtml = $filterFetched['html'] ?? '';
                    $fFinalUrl = $filterFetched['final_url'] ?? $filterUrl;
                    if (!empty($fHtml)) {
                        $fExtracted = $this->crawler->extractDetailUrlsFromListPage($fHtml, $fFinalUrl, 20, 1, $filterParams);
                        if (!empty($fExtracted['detail_urls'])) {
                            foreach ($fExtracted['detail_urls'] as $fUrl => $fInfo) {
                                if ($this->crawler->isEntityDetailUrl($fUrl, $fFinalUrl) && !$this->crawler->isFilterOrListingUrl($fUrl, $fFinalUrl)) {
                                    $sampleUrl = $fUrl;
                                    $detailUrls = array_keys($fExtracted['detail_urls']);
                                    $mode = 'detail_page';
                                    break;
                                }
                            }
                        }
                        if (empty($sampleUrl) && !empty($fExtracted['direct_items'])) {
                            $sampleDirectItem = $fExtracted['direct_items'][0];
                            $directItems = $fExtracted['direct_items'];
                            $mode = 'direct_item';
                        }

                        // Jika HTML filter masih kosong, jalankan AJAX Replay pada halaman filter tersebut
                        if (empty($sampleUrl) && empty($sampleDirectItem)) {
                            $ajaxFilter = $this->crawler->discoverAndReplayAjaxEndpoint($fHtml, $fFinalUrl, $firstFilter['label'] ?? null, 1, $filterParams, 20);
                            if (!empty($ajaxFilter['detail_urls'])) {
                                foreach ($ajaxFilter['detail_urls'] as $aUrl => $aInfo) {
                                    if ($this->crawler->isEntityDetailUrl($aUrl, $fFinalUrl) && !$this->crawler->isFilterOrListingUrl($aUrl, $fFinalUrl)) {
                                        $sampleUrl = $aUrl;
                                        $detailUrls = array_keys($ajaxFilter['detail_urls']);
                                        $mode = 'detail_page';
                                        break;
                                    }
                                }
                            }
                            if (empty($sampleUrl) && !empty($ajaxFilter['direct_items'])) {
                                $sampleDirectItem = $ajaxFilter['direct_items'][0];
                                $directItems = $ajaxFilter['direct_items'];
                                $mode = 'direct_item';
                            }
                        }
                    }
                }
            }

            // 4. Coba cari via embedded JSON script jika masih belum ditemukan
            if (empty($sampleUrl) && empty($sampleDirectItem)) {
                $embedded = $this->crawler->extractEmbeddedJsonScriptData($html, $finalUrl);
                if (!empty($embedded['detail_urls'])) {
                    foreach ($embedded['detail_urls'] as $eUrl => $eInfo) {
                        if ($this->crawler->isEntityDetailUrl($eUrl, $finalUrl) && !$this->crawler->isFilterOrListingUrl($eUrl, $finalUrl)) {
                            $sampleUrl = $eUrl;
                            $detailUrls = array_keys($embedded['detail_urls']);
                            $mode = 'detail_page';
                            break;
                        }
                    }
                }
                if (empty($sampleUrl) && !empty($embedded['direct_items'])) {
                    $sampleDirectItem = $embedded['direct_items'][0];
                    $directItems = $embedded['direct_items'];
                    $mode = 'direct_item';
                }
            }
        }

        // Siapkan sampel konten
        $contentSample = "";
        $sampleFetched = null;

        if ($sampleUrl && $this->crawler->isEntityDetailUrl($sampleUrl, $finalUrl) && !$this->crawler->isFilterOrListingUrl($sampleUrl, $finalUrl)) {
            // Mode 2-Level: Deep-Peek 1 sampel halaman detail profil entitas asli (Request #2 & #4)
            $fetchedDetail = $this->crawler->fetchMultiplePages([$sampleUrl], 15000);
            if (!empty($fetchedDetail[0]['content'])) {
                $sampleFetched = $fetchedDetail[0];
                $contentSample .= "### CONTOH 1 HALAMAN DETAIL LENGKAP ENTITAS ASLI (DEEP-PEEK):\n"
                    . "URL: {$sampleUrl}\n"
                    . "Judul Entitas: " . ($sampleFetched['title'] ?? 'Profil Entitas') . "\n"
                    . "Konten Profil Bersih:\n"
                    . $sampleFetched['content'] . "\n\n";
            }
        } elseif (!empty($sampleDirectItem)) {
            // Mode 1-Level: Cuplikan dari kartu/baris langsung atau objek JSON direct item
            $contentSample .= "### CONTOH ENTITAS DATA BERULANG LANGSUNG (MODE 1-LEVEL):\n";
            $directItemSamples = !empty($directItems) ? array_slice($directItems, 0, 3) : [$sampleDirectItem];
            foreach ($directItemSamples as $dIdx => $dItem) {
                $contentSample .= "--- SAMPEL ITEM #" . ($dIdx + 1) . " ---\n"
                    . "Judul: " . ($dItem['title'] ?? '') . "\n"
                    . ($dItem['content'] ?? '') . "\n\n";
            }
        }

        $mainSummary = $this->crawler->cleanPageToStructuredText($html, $finalUrl, 4000);
        $contentSample .= "### SAMPEL KONTEN DAFTAR HALAMAN:\n" . substr($mainSummary['text'], 0, 4000);
        $contentSample = substr($contentSample, 0, 14000);

        // Jika Archetype 1 (api_json_driven) memiliki sample JSON records, petakan key JSON langsung ke detected_fields
        $jsonMappedFields = [];
        if ($webFlowArchetype === 'api_json_driven' && !empty($jsonSampleRecords)) {
            $jsonMappedFields = $this->mapJsonSampleToDetectedFields($jsonSampleRecords, $activeCategoryContext);
        }

        // 4. Prompt ke Gemini
        $prompt = $this->buildUniversalAnalyzePrompt($contentSample, $filters, $dropdowns);

        $payload = [
            'contents' => [
                ['parts' => [['text' => $prompt]]]
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature'      => 0.1,
            ],
        ];

        $geminiResp = $this->generateContent($payload, $customApiKey);

        if ($geminiResp['success']) {
            $jsonParsed = json_decode($geminiResp['text'], true);
            if (is_array($jsonParsed)) {
                $detectedCategory = $jsonParsed['detected_category'] ?? 'Data Terstruktur Web';
                // Pertahankan objek filter nyata dari HTML yang memiliki target_url dan parameter asli
                $availableFilters = !empty($filters) ? $filters : (!empty($jsonParsed['available_filters']) ? $jsonParsed['available_filters'] : []);
                $rawFields = $jsonParsed['detected_fields'] ?? [];

                $validFields = [];
                if (is_array($rawFields)) {
                    foreach ($rawFields as $f) {
                        if (is_array($f) && !empty($f['name'])) {
                            $name = $this->sanitizeCleanText($f['name']);
                            $sample = $this->sanitizeCleanText($f['sample'] ?? '-');
                            if ($name !== '-' && strlen($name) > 1 && !$this->isUiNoise($name)) {
                                $validFields[] = [
                                    'name'   => $name,
                                    'sample' => $sample,
                                ];
                            }
                        }
                    }
                }

                if (!empty($jsonMappedFields)) {
                    $validFields = array_merge($jsonMappedFields, $validFields);
                }

                if (!empty($validFields)) {
                    $validFields = $this->normalizeAndDeduplicateColumns($validFields, $contentSample);
                    // Jika Mode 2-Level: antrean berisi detail URLs
                    // Jika Mode 1-Level: antrean berisi direct items
                    $pendingItems = ($mode === 'detail_page') ? $detailUrls : $directItems;
                    return [
                        'status'               => 'success',
                        'mode'                 => $mode,
                        'web_flow_archetype'   => $webFlowArchetype,
                        'api_pagination_meta'  => $apiPaginationMeta,
                        'active_category'      => $activeCategoryContext,
                        'sample_detail_url'    => $sampleUrl,
                        'detected_category'    => $detectedCategory,
                        'available_filters'    => $availableFilters,
                        'detected_filters'     => $availableFilters,
                        'available_dropdowns'  => $dropdowns,
                        'hidden_inputs'        => $hiddenInputs,
                        'detected_fields'      => $validFields,
                        'pending_urls'         => $pendingItems,
                        'total_items_found'    => $totalItemsFound ?: count($pendingItems),
                        'has_initial_query'    => !empty(parse_url($url, PHP_URL_QUERY)),
                        'initial_query_string' => parse_url($url, PHP_URL_QUERY) ?? '',
                    ];
                }
            }
        }

        // Fallback Heuristik (Prioritaskan jsonMappedFields untuk api_json_driven atau sampel halaman detail jika Mode 2-Level)
        $targetSample = $sampleFetched ?: ($sampleDirectItem ?? null);
        $rawHeuristicFields = !empty($jsonMappedFields)
            ? $jsonMappedFields
            : $this->getUniversalHeuristicFields($targetSample, $mainSummary);
        $heuristic = $this->normalizeAndDeduplicateColumns(
            $rawHeuristicFields,
            $contentSample
        );
        $pendingItems = ($mode === 'detail_page') ? $detailUrls : $directItems;

        return [
            'status'               => 'success',
            'mode'                 => $mode,
            'web_flow_archetype'   => $webFlowArchetype,
            'api_pagination_meta'  => $apiPaginationMeta,
            'active_category'      => $activeCategoryContext,
            'sample_detail_url'    => $sampleUrl,
            'detected_category'    => !empty($sampleFetched['title']) ? "Profil & Entitas Detail ({$sampleFetched['title']})" : $this->guessCategoryFromTitle($mainSummary['title'] ?? 'Data Web'),
            'available_filters'    => $filters,
            'detected_filters'     => $filters,
            'available_dropdowns'  => $dropdowns,
            'hidden_inputs'        => $hiddenInputs,
            'detected_fields'      => $heuristic,
            'pending_urls'         => $pendingItems,
            'total_items_found'    => $totalItemsFound ?: count($pendingItems),
            'has_initial_query'    => !empty(parse_url($url, PHP_URL_QUERY)),
            'initial_query_string' => parse_url($url, PHP_URL_QUERY) ?? '',
        ];
    }

    /**
     * MODUL 2 (Archetype 1): Pemetaan Otomatis Key Objek JSON ke detected_fields beserta Contoh Nilai Riil
     */
    public function mapJsonSampleToDetectedFields(array $sampleRecords, ?string $activeCategory = null): array
    {
        if (empty($sampleRecords)) {
            return [];
        }

        // Ratakan hingga 10 record sampel awal agar mendapatkan contoh nilai non-kosong terbaik untuk setiap key
        $flattenedKeySamples = [];
        $flattenRecord = function (array $arr, string $prefix = '') use (&$flattenRecord, &$flattenedKeySamples): void {
            foreach ($arr as $k => $v) {
                if (is_int($k)) {
                    continue;
                }
                $fullKey = $prefix !== '' ? ($prefix . '.' . $k) : (string) $k;
                if (is_array($v)) {
                    if (array_is_list($v)) {
                        $scalars = array_filter($v, 'is_scalar');
                        if (!empty($scalars)) {
                            $valStr = trim(implode(', ', array_map('strval', $scalars)));
                            if ($valStr !== '' && (!isset($flattenedKeySamples[$fullKey]) || $flattenedKeySamples[$fullKey] === '-')) {
                                $flattenedKeySamples[$fullKey] = $valStr;
                            }
                        }
                    } else {
                        $flattenRecord($v, $fullKey);
                    }
                } elseif (is_scalar($v) && !is_bool($v)) {
                    $valStr = trim((string) $v);
                    if (!isset($flattenedKeySamples[$fullKey])) {
                        $flattenedKeySamples[$fullKey] = $valStr !== '' ? $valStr : '-';
                    } elseif ($flattenedKeySamples[$fullKey] === '-' && $valStr !== '') {
                        $flattenedKeySamples[$fullKey] = $valStr;
                    }
                }
            }
        };

        foreach (array_slice($sampleRecords, 0, 10) as $rec) {
            if (is_array($rec)) {
                $flattenRecord($rec);
            }
        }

        $ignoredKeys = ['id', 'uuid', 'hash', 'token', 'csrf', 'created_at', 'updated_at', 'deleted_at', 'logo', 'image', 'img', 'thumbnail', 'avatar', 'icon', 'lat', 'lng', 'latitude', 'longitude'];
        $fields = [];

        foreach ($flattenedKeySamples as $rawKey => $sampleVal) {
            $leafKey = str_contains($rawKey, '.') ? substr($rawKey, strrpos($rawKey, '.') + 1) : $rawKey;
            $normKey = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $leafKey));
            if ($normKey === '' || in_array($normKey, $ignoredKeys, true)) {
                continue;
            }

            // Humanize camelCase / snake_case key sebelum dipetakan ke nama kolom kanonik
            $humanKey = preg_replace('/(?<!^)[A-Z]/', ' $0', str_replace(['_', '.', '-'], ' ', $leafKey));
            $humanKey = ucwords(strtolower(trim((string) $humanKey)));

            $canonName = $this->mapToCanonicalColumnName($humanKey);
            $fields[] = [
                'name'   => $canonName !== '' ? $canonName : $humanKey,
                'sample' => $sampleVal !== '' ? $sampleVal : '-',
            ];
        }

        if (!empty($activeCategory)) {
            $fields[] = [
                'name'   => 'Kategori',
                'sample' => $activeCategory,
            ];
        }

        return $this->normalizeAndDeduplicateColumns($fields);
    }

    /**
     * MODUL 3: Pembersihan Awalan Label Atribut
     * Menghapus awalan label seperti "Alamat :", "Telp :", "No. HP :", "Email :", "Kegiatan :", "Kantor Pusat :", dll.
     */
    public function cleanAttributePrefix(string $val): string
    {
        $val = trim($val);
        if ($val === '' || $val === '-' || $val === '–' || $val === '—') {
            return '-';
        }
        $val = trim(str_replace(['**', '__', '`'], '', $val));
        $val = preg_replace('/^[\s:,\-–—]+/u', '', $val);
        $cleaned = preg_replace('/^(?:Alamat(?:\s+Lengkap)?|Lokasi|Telp(?:\/Fax|\.?)|Telepon|No\.?\s*HP|No\.?\s*Telepon|No\.?\s*Telp|HP|Handphone|WhatsApp|WA|Faks\.?|Fax|Email|E\-mail|Surel|Website|Situs|Web|URL|Instagram|IG|Youtube|Facebook|Jenis\s*komoditas(?:\s*\/\s*usaha)?|Komoditas(?:\s*\/\s*usaha)?|Kategori(?:\s*usaha)?|Kegiatan|Produk|Usaha|Bidang\s*Usaha|Sektor|Subsektor|Skala(?:\s+Usaha)?|Nama\s*Pemilik|Pemilik|Owner|Pimpinan|Pengurus|Ketua|Kontak|PIC|Kode\s*Pos|Status|Keterangan|Kantor\s*Pusat|Cabang|Gudang|Pabrik|KBLI|NIB|NPWP)\s*[:\.]+\s*/iu', '', (string) $val);
        $cleaned = trim((string) $cleaned, " \t\n\r\0\x0B\"'|-–—:,");
        return ($cleaned !== '') ? $cleaned : '-';
    }

    /**
     * MODUL 1: Deteksi Konteks Grup / Wilayah / Klasifikasi
     * Mengenali baris judul wilayah atau bab yang berdiri sendiri (PROVINSI, KABUPATEN, KOTA, KECAMATAN, KATEGORI, dll.)
     */
    public function detectGroupContextLine(string $line): ?string
    {
        $clean = trim($line);
        $clean = preg_replace('/^\[(?:Baris Utama|Detail)\]\s*/iu', '', $clean);
        if ($clean === '' || mb_strlen($clean) < 3 || mb_strlen($clean) > 120) {
            return null;
        }

        // Tolak jika mengandung pipa '|' (baris tabel / kolom)
        if (str_contains($clean, '|')) {
            return null;
        }

        // Running header / banner subsektor eksplisit (misal "DIREKTORI USAHA ... SUBSEKTOR TANAMAN PANGAN")
        if (preg_match('/\b(SUBSEKTOR\s+[A-Z][A-Z\s]{2,45})$/u', $clean, $mBannerSub)) {
            return trim(preg_replace('/\s+/u', ' ', $mBannerSub[1]));
        }
        if (preg_match('/^(?:BAB\s+\d+\s*)?(DIREKTORI\s+USAHA\s+JASA\s+[A-Z\s]+)$/u', $clean, $mBannerJasa)) {
            return trim(preg_replace('/\s+/u', ' ', $mBannerJasa[1]));
        }

        // MODUL 3: Tolak jika diakhiri tanda baca kalimat (titik atau titik koma)
        if (preg_match('/[\.;]$/u', $clean)) {
            return null;
        }

        // MODUL 3: Tolak jika mengandung angka jumlah dalam tanda kurung atau persen (misal "(30 unit usaha)", "25%")
        if (preg_match('/\(\s*\d+[^)]*\)/u', $clean) || str_contains($clean, '%')) {
            return null;
        }

        // MODUL 3: Tolak jika memiliki lebih dari 6 kata
        $words = @preg_split('/\s+/u', $clean, -1, PREG_SPLIT_NO_EMPTY);
        if (is_array($words) && count($words) > 6) {
            return null;
        }

        // MODUL 3: Tolak jika mengandung lebih dari satu nama wilayah dipisahkan koma (misal "Kabupaten A, Kabupaten B")
        if (preg_match('/(?:kabupaten|kota|kecamatan|provinsi)\b.+,.+\b(?:kabupaten|kota|kecamatan|provinsi)\b/iu', $clean)) {
            return null;
        }

        // Tolak jika mengandung kata-kata kalimat berjalan atau statistik ringkasan
        if (preg_match('/\b(?:yang|dapat|digunakan|acuan|sebesar|persen|menunjukkan|bahwa|adalah|meliputi|unit|usaha|perusahaan|jumlah|total)\b/iu', $clean)) {
            return null;
        }

        // Jangan cocokkan jika mengandung atribut record atau format kontak
        if (preg_match('/^(?:\(?\d+[\.\)]\s*|alamat\b|telp\b|email\b|kegiatan\b|komoditas\b|produk\b|jenis\s+komoditas\b)/iu', $clean)) {
            return null;
        }
        if (str_contains($clean, '@') || str_contains($clean, 'http') || preg_match('/\b(?:jl\.|jalan|rt\s*\d|rw\s*\d|kel\.|kec\.|kab\.\/kota)\b/iu', $clean)) {
            return null;
        }

        // Pola kata kunci grup/wilayah eksplisit
        if (preg_match('/^(?:PROVINSI|KABUPATEN|KOTA|KECAMATAN|DESA|KELURAHAN|SUBSEKTOR|KATEGORI|KLASIFIKASI|BIDANG|SEKTOR|WILAYAH|DAERAH|BAB|BAGIAN)\b[:\s]*(.+)$/iu', $clean, $m)) {
            $prefix = preg_replace('/[:\s].*$/u', '', $clean);
            $val = trim($m[1]);
            // Tolak jika val mengandung tanda kurung, koma wilayah, atau deretan angka tabel statistik (misal "Kota Salatiga 1 15")
            if (preg_match('/\(\s*\d+[^)]*\)/u', $val) || str_contains($val, ',') || (!preg_match('/^(?:BAB|BAGIAN)$/iu', $prefix) && preg_match('/\d/', $val))) {
                return null;
            }
            if (mb_strlen($val) >= 2 && mb_strlen($val) <= 75) {
                if (stripos($clean, ':') === false) {
                    return trim(preg_replace('/\s+/u', ' ', $clean));
                }
                return trim($prefix . ' ' . $val);
            }
        }

        return null;
    }

    /**
     * MODUL 1: Normalisasi Judul Kategori / Subsektor / Wilayah PDF
     */
    public function normalizeCategoryTitle(string $rawTitle): ?string
    {
        $title = trim($rawTitle);
        $title = preg_replace('/^\[(?:ACTIVE_GROUP_CONTEXT|GROUP_CONTEXT|Baris Utama|Detail)[:\]]\s*/iu', '', $title);
        $title = preg_replace('/\]$/u', '', $title);
        $title = preg_replace('/https?:\/\/\S+/iu', '', $title);
        if (str_contains($title, '|')) {
            $title = trim(explode('|', $title)[0]);
        }
        $title = preg_replace('/\s+/u', ' ', $title);
        $title = trim($title, " \t\n\r\0\x0B.,:-–—");

        if (mb_strlen($title) < 2 || mb_strlen($title) > 85) {
            return null;
        }

        // Tolak jika berupa sub-bab pendahuluan (1.1 ..., A. Latar Belakang) atau baris tabel statistik yang memuat angka
        if (preg_match('/^(?:\d+\.\d+\b|[A-Z]\.\s+|bab\s+1\b|pendahuluan\b|tabel\s+\d|gambar\s+\d)/iu', $title)) {
            return null;
        }
        if (preg_match('/\b\d+\s+(?:\d+|–|-)\b/u', $title) || preg_match('/\s+\d+$/u', $title)) {
            return null;
        }

        // Tolak jika berupa kalimat deskriptif panjang / berisi kata-kata kalimat
        if (preg_match('/\b(?:yang|dapat|digunakan|acuan|sebesar|persen|menunjukkan|bahwa|kegiatan|adalah|meliputi|menurut|jumlah|tercatat|sebanyak|tersebar)\b/iu', $title)) {
            return null;
        }

        // Tolak jika angka murni atau kode pos
        if (preg_match('/^\d+$/', $title)) {
            return null;
        }

        // Rapikan format: jika terdapat "Subsektor [Nama]", pertahankan "Subsektor [Nama]" yang bersih
        if (preg_match('/\b(Subsektor\s+[A-Za-z0-9\s,\/&]+)/iu', $title, $mSub)) {
            $cleanSub = trim($mSub[1]);
            if (mb_strlen($cleanSub) >= 5 && mb_strlen($cleanSub) <= 60) {
                return $cleanSub;
            }
        }

        return $title;
    }

    /**
     * MODUL 2: Universal Multi-Source Category & Subsector Harvester (4 Sumber Terpadu)
     * - Sumber A: Daftar Isi Universal (Dot-leaders, tanpa titik, tabel 2-kolom '|', judul multi-baris)
     * - Sumber B: Judul Bab / Subsektor / Seksi Mandiri di seluruh halaman (rentang kontinu hingga bab berikutnya)
     * - Sumber C: Kategori Inline Multi-Baris di dalam RECORD_BLOCK (termasuk pemecahan komoditas majemuk koma/titik koma)
     * - Sumber D: Kolom Kategori / Produk / Komoditas / Sektor pada PDF berbentuk tabel ('|')
     */
    public function buildPdfCategoryPageIndex(array $pagesRawLines, array $pageGroupContexts, int $totalPages, array $pageClassifications = [], int $firstDataPage = 1): array
    {
        $categoryPageIndex = [];
        $categoryPriorityMap = []; // canonKey => priority (1 = struktural/bab, 2 = komoditas/inline/tabel, 3 = wilayah)
        $firstDataPage = max(1, $firstDataPage);

        $registerCategoryPage = function (string $rawCat, int $pageNum, int $priority = 2) use (&$categoryPageIndex, &$categoryPriorityMap) {
            $norm = $this->normalizeCategoryTitle($rawCat);
            if ($norm === null || $norm === '') {
                return;
            }
            if (preg_match('/^direktori\s+usaha\s+pertanian\s+lainnya(?:\s*\(dutl\))?$/iu', $norm)) {
                return;
            }
            $categoryPageIndex[$norm][] = $pageNum;
            $canonKey = mb_strtolower($norm, 'UTF-8');
            if (preg_match('/^(?:KABUPATEN|KOTA|PROVINSI|WILAYAH|DAERAH)\b/iu', $norm)) {
                $priority = 3;
            }
            if (!isset($categoryPriorityMap[$canonKey]) || $priority < $categoryPriorityMap[$canonKey]) {
                $categoryPriorityMap[$canonKey] = $priority;
            }
        };

        // 0. Deteksi otomatis selisih nomor halaman fisik PDF vs nomor halaman cetak (pageOffset)
        $offsets = [];
        for ($p = $firstDataPage; $p <= min($totalPages, $firstDataPage + 35); $p++) {
            $lines = $pagesRawLines[$p] ?? [];
            foreach ($lines as $l) {
                $t = trim((string) $l);
                if (preg_match('/^(\d{1,3})(?:\s*\|\s*PROVINSI.*)?$/iu', $t, $mPg) || preg_match('/\|\s*(\d{1,3})$/u', $t, $mPg)) {
                    $printedPg = (int) $mPg[1];
                    if ($printedPg > 0 && $printedPg <= $p && ($p - $printedPg) >= 0 && ($p - $printedPg) <= 45) {
                        $offsets[] = $p - $printedPg;
                    }
                }
            }
        }
        $pageOffset = 0;
        if (!empty($offsets)) {
            $freq = array_count_values($offsets);
            arsort($freq);
            $pageOffset = (int) array_key_first($freq);
        }

        // 1. SUMBER A: Daftar Isi Universal (Ber-titik, Tanpa Titik, Tabel 2-Kolom '|', & Judul 2-Baris)
        $tocEntries = [];
        $maxTocPage = min(35, $totalPages);
        for ($p = 1; $p <= $maxTocPage; $p++) {
            if ($p >= $firstDataPage && ($pageClassifications[$p] ?? '') === 'data') {
                continue;
            }

            $rawPageLines = $pagesRawLines[$p] ?? [];
            $isTocPage = (($pageClassifications[$p] ?? '') === 'toc');
            if (!$isTocPage) {
                $tocHints = 0;
                foreach ($rawPageLines as $chkLine) {
                    $chkTrim = trim((string) $chkLine);
                    if (preg_match('/^(?:daftar\s+isi|table\s+of\s+contents)\b/iu', $chkTrim)) {
                        $isTocPage = true;
                        break;
                    }
                    if (preg_match('/(?:\.{2,}|\s*\|\s*)\s*\d{1,4}$/u', $chkTrim)) {
                        $tocHints++;
                    }
                }
                if ($tocHints >= 2) {
                    $isTocPage = true;
                }
            }
            if (!$isTocPage) {
                continue;
            }

            $cleanTocLines = [];
            foreach ($rawPageLines as $rl) {
                $cl = trim((string) $rl);
                $cl = trim(preg_replace('/^\[(?:Baris Utama|Detail|ACTIVE_GROUP_CONTEXT[^\]]*|GROUP_CONTEXT[^\]]*)\]\s*/iu', '', $cl));
                if ($cl === '' || str_starts_with($cl, '===')) {
                    continue;
                }
                $cleanTocLines[] = $cl;
            }

            $lineCount = count($cleanTocLines);
            for ($idx = 0; $idx < $lineCount; $idx++) {
                $line = $cleanTocLines[$idx];

                if (preg_match('/^(?:Tabel|Gambar|Grafik|Lampiran)\s+\d+/iu', $line)) {
                    continue;
                }

                $rawTitle = null;
                $printedTarget = null;

                // Pola A1: Dot-leaders / dash-leaders (e.g. "Subsektor Tanaman Pangan ....... 15")
                if (preg_match('/^(.+?)\s*(?:\.{2,}|[\-_–—]{3,})\s*(\d{1,4})$/iu', $line, $mToc)) {
                    $rawTitle = trim($mToc[1]);
                    $printedTarget = (int) $mToc[2];
                }
                // Pola A2: Tabel 2-kolom dengan pipa '|' pada halaman TOC (e.g. "Subsektor Tanaman Pangan | 15" atau "1 | Subsektor Hortikultura | 51")
                elseif (preg_match('/^(?:\d+[\.\)]?\s*\|\s*)?([^|]{3,90}?)\s*\|\s*(?:\.{2,}\s*)?(\d{1,4})$/iu', $line, $mTocPipe)) {
                    $rawTitle = trim($mTocPipe[1]);
                    $printedTarget = (int) $mTocPipe[2];
                }
                // Pola A3: Baris TOC tanpa titik yang diakhiri nomor halaman pada halaman Daftar Isi
                elseif (preg_match('/^((?:Bab\s+[0-9IVXLCDM]+[\.:\s]+|Bagian\s+[0-9IVXLCDM]+[\.:\s]+|Subsektor\s+|Sektor\s+|Kategori\s+|Bidang\s+)[A-Za-z0-9\s\/,\(\)\-\.&]{3,85}?)\s+(\d{1,4})$/iu', $line, $mTocPlain)) {
                    $rawTitle = trim($mTocPlain[1]);
                    $printedTarget = (int) $mTocPlain[2];
                }
                // Pola A4: Judul TOC 2 baris di mana baris saat ini adalah judul dan baris berikutnya hanya titik-titik + angka halaman
                elseif ($idx + 1 < $lineCount && preg_match('/^(?:\.{2,}|[\-_–—]{2,}|\|)?\s*(\d{1,4})$/u', $cleanTocLines[$idx + 1], $mNextNum)) {
                    $rawTitle = trim($line);
                    $printedTarget = (int) $mNextNum[1];
                    $idx++;
                }

                if ($rawTitle === null || $printedTarget === null || $printedTarget <= 0) {
                    continue;
                }

                $targetPageNum = ($pageOffset > 0) ? ($printedTarget + $pageOffset) : $printedTarget;
                $cleanTitle = trim(preg_replace('/^(?:Bab\s+[0-9IVXLCDM]+[\.:\s]*|Bagian\s+[0-9IVXLCDM]+[\.:\s]*|Tabel\s+[\d\.]+[\.:\s]*)/iu', '', $rawTitle));
                $cleanTitle = trim(preg_replace('/[\.\-_–—]+$/u', '', $cleanTitle));
                $cleanTitle = trim(preg_replace('/\s+/u', ' ', $cleanTitle));

                if (preg_match('/^(?:kata\s*pengantar|daftar\s*isi|daftar\s*tabel|daftar\s*gambar|daftar\s*lampiran|daftar\s*pustaka|lampiran|pendahuluan|\d+\.\d+\b|[A-Z]\.\s+|latar\s*belakang|maksud\s*dan\s*tujuan|ruang\s*lingkup|tahapan\s*pelaksanaan|jadwal\s*kegiatan|metodologi.*|konsep\s*dan\s*definisi|ringkasan\s*hasil)$/iu', $cleanTitle)) {
                    $tocEntries[] = ['title' => null, 'page' => min($totalPages, $targetPageNum), 'is_end' => true];
                    continue;
                }

                if ($targetPageNum <= $totalPages && mb_strlen($cleanTitle) >= 3 && mb_strlen($cleanTitle) <= 100) {
                    $tocEntries[] = ['title' => $cleanTitle, 'page' => $targetPageNum, 'is_end' => false];
                }
            }
        }

        if (!empty($tocEntries)) {
            usort($tocEntries, fn($a, $b) => $a['page'] <=> $b['page']);
            $tocCount = count($tocEntries);
            for ($i = 0; $i < $tocCount; $i++) {
                $entry = $tocEntries[$i];
                if (empty($entry['title']) || !empty($entry['is_end'])) {
                    continue;
                }
                $rawStartP = $entry['page'];
                $rawEndP = $totalPages;
                for ($j = $i + 1; $j < $tocCount; $j++) {
                    if ($tocEntries[$j]['page'] > $rawStartP) {
                        $rawEndP = $tocEntries[$j]['page'] - 1;
                        break;
                    }
                }
                if ($rawEndP < $firstDataPage) {
                    continue;
                }
                $startP = max($firstDataPage, $rawStartP);
                $endP = max($startP, min($totalPages, $rawEndP));
                for ($pg = $startP; $pg <= $endP; $pg++) {
                    if ($pg >= $firstDataPage && ($pageClassifications[$pg] ?? '') === 'data') {
                        $registerCategoryPage($entry['title'], $pg, 1);
                    }
                }
            }
        }

        // 2. SUMBER B: Judul Bab / Subsektor / Seksi Mandiri di Seluruh Halaman (Pemetaan Rentang Halaman Kontinu)
        $sectionWaypoints = [];
        for ($p = 1; $p <= $totalPages; $p++) {
            if (($pageClassifications[$p] ?? '') === 'toc') {
                continue;
            }
            $lines = $pagesRawLines[$p] ?? [];
            foreach ($lines as $line) {
                $t = trim((string) $line);
                $t = trim(preg_replace('/^\[(?:Baris Utama|Detail|ACTIVE_GROUP_CONTEXT:\s*|GROUP_CONTEXT:\s*|ACTIVE_SECTION_CONTEXT:\s*)/iu', '', $t), " \t\n\r\0\x0B]");
                if ($t === '' || str_contains($t, '|')) {
                    continue;
                }
                if (preg_match('/^(?:SUBSEKTOR|SEKTOR|KATEGORI|BIDANG\s+USAHA|KLASIFIKASI)\s+([A-Za-z0-9\s,\/&\(\)\-]{3,75})$/iu', $t, $mSec)) {
                    $secTitle = $this->normalizeCategoryTitle($mSec[0]);
                    if ($secTitle !== null && $p >= max(1, $firstDataPage - 3)) {
                        $sectionWaypoints[$p] = $secTitle;
                    }
                }
            }
        }

        if (!empty($sectionWaypoints)) {
            ksort($sectionWaypoints);
            $wpPages = array_keys($sectionWaypoints);
            $wpCount = count($wpPages);
            for ($wi = 0; $wi < $wpCount; $wi++) {
                $wpStart = $wpPages[$wi];
                $wpTitle = $sectionWaypoints[$wpStart];
                $wpEnd = ($wi + 1 < $wpCount) ? ($wpPages[$wi + 1] - 1) : $totalPages;
                for ($pg = max($firstDataPage, $wpStart); $pg <= min($totalPages, $wpEnd); $pg++) {
                    if (($pageClassifications[$pg] ?? '') === 'data') {
                        $registerCategoryPage($wpTitle, $pg, 1);
                    }
                }
            }
        }

        // 3. SUMBER C & SUMBER D: Pindai Halaman Data (>= firstDataPage) untuk Kategori Inline Multi-Baris & Kolom Tabel '|'
        $activeTableCatCols = [];
        for ($p = $firstDataPage; $p <= $totalPages; $p++) {
            if (($pageClassifications[$p] ?? '') === 'toc' || ($pageClassifications[$p] ?? '') === 'front_matter') {
                continue;
            }

            $ctx = $pageGroupContexts[$p] ?? null;
            if (!empty($ctx)) {
                $isSecCtx = preg_match('/^(?:SUBSEKTOR|SEKTOR|KATEGORI|BIDANG|BAB|BAGIAN)\b/iu', (string) $ctx);
                $registerCategoryPage((string) $ctx, $p, $isSecCtx ? 1 : 3);
            }

            $lines = $pagesRawLines[$p] ?? [];
            $lineCount = count($lines);

            for ($li = 0; $li < $lineCount; $li++) {
                $line = trim((string) $lines[$li]);
                if ($line === '') {
                    continue;
                }

                // SUMBER C: Kategori Inline Multi-Baris di dalam kartu entitas (RECORD_BLOCK)
                if (preg_match('/^(?:\[Detail\]\s*)?(?:[:–\-,]\s*)?(?:Jenis\s*komoditas(?:\s*\/\s*usaha)?|Komoditas(?:\s*\/\s*usaha)?|Kategori(?:\s*usaha)?|Subsektor|Produk(?:\s*utama)?|Bidang(?:\s*usaha)?|Sektor|Kelompok(?:\s*usaha)?|Klasifikasi)\s*[:\.]\s*(.+)$/iu', $line, $mInline)) {
                    $rawInlineVal = trim($mInline[1]);
                    $rawInlineVal = preg_replace('/https?:\/\/\S+/iu', '', $rawInlineVal);
                    $rawInlineVal = preg_replace('/\b(?:Telp|Faks|Fax|E-?mail|Website|Instagram|Whatsapp|Youtube|–,\s*Kel|Kel\.|Kec\.|Kab\.|Alamat).*$/iu', '', $rawInlineVal);
                    $rawInlineVal = trim((string) $rawInlineVal, " \t\n\r\0\x0B.,:-–—|");

                    // Jika nilai eksplisit kosong ('-' atau '–'), jangan pernah menyambung ke baris berikutnya
                    if ($rawInlineVal === '' || $rawInlineVal === '-' || $rawInlineVal === '–') {
                        continue;
                    }

                    // Cek jika nilai kategori bersambung ke baris berikutnya di dalam RECORD_BLOCK yang sama
                    $isFormattedDetail = str_starts_with($line, '[Detail]');
                    while ($li + 1 < $lineCount) {
                        $nextLine = trim((string) $lines[$li + 1]);
                        if ($isFormattedDetail && !str_starts_with($nextLine, '[Detail]')) {
                            break;
                        }
                        $nextClean = trim(preg_replace('/^\[Detail\]\s*/iu', '', $nextLine));
                        if (
                            $nextClean === ''
                            || str_starts_with($nextClean, '[')
                            || str_starts_with($nextClean, '===')
                            || str_contains($nextClean, ':')
                            || str_contains($nextClean, '|')
                            || $this->isAttributeOrContinuationLine($nextClean)
                            || $this->isRecordAnchorLine($nextClean)
                            || (mb_strtoupper($nextClean, 'UTF-8') === $nextClean && mb_strlen($nextClean) > 4)
                        ) {
                            break;
                        }
                        $rawInlineVal .= ' ' . $nextClean;
                        $li++;
                    }

                    $rawInlineVal = trim((string) $rawInlineVal, " \t\n\r\0\x0B.,:-–—|");

                    if ($rawInlineVal !== '' && $rawInlineVal !== '-' && $rawInlineVal !== '–' && mb_strlen($rawInlineVal) >= 2 && mb_strlen($rawInlineVal) <= 75) {
                        $registerCategoryPage($rawInlineVal, $p, 2);

                        // Pecah komoditas majemuk yang dipisahkan koma atau titik koma (e.g. "Padi, Palawija")
                        if (str_contains($rawInlineVal, ',') || str_contains($rawInlineVal, ';')) {
                            $subParts = preg_split('/[,;]+/u', $rawInlineVal, -1, PREG_SPLIT_NO_EMPTY);
                            if (is_array($subParts)) {
                                foreach ($subParts as $sp) {
                                    $spClean = trim($sp, " \t\n\r\0\x0B.,:-–—|");
                                    if (mb_strlen($spClean) >= 2 && mb_strlen($spClean) <= 45) {
                                        $registerCategoryPage($spClean, $p, 2);
                                    }
                                }
                            }
                        }
                    }
                    continue;
                }

                // SUMBER D: Kolom Kategori / Produk / Komoditas / Sektor pada PDF berbentuk tabel ('|')
                if (str_contains($line, '|')) {
                    $cleanTblLine = trim(preg_replace('/^\[(?:Baris Utama|Detail)\]\s*/iu', '', $line));
                    if ($this->isTableHeaderLine($cleanTblLine)) {
                        $headerCells = $this->splitPdfTableLine($cleanTblLine);
                        $detectedCols = [];
                        foreach ($headerCells as $cIdx => $hCell) {
                            $hNorm = strtolower(trim(preg_replace('/[^a-zA-Z0-9\s\/]/', '', $hCell)));
                            if (preg_match('/\b(?:kategori|subsektor|sektor|komoditas|produk|jenis\s*(?:usaha|komoditas|produk|kegiatan)|bidang(?:\s*usaha)?|kelompok|klasifikasi)\b/iu', $hNorm)) {
                                $detectedCols[] = $cIdx;
                            }
                        }
                        if (!empty($detectedCols)) {
                            $activeTableCatCols = $detectedCols;
                        }
                        continue;
                    }

                    if (!empty($activeTableCatCols) && !$this->isStandaloneNoiseOrSummaryText($cleanTblLine)) {
                        $rowCells = $this->splitPdfTableLine($cleanTblLine);
                        if (count($rowCells) >= 2) {
                            foreach ($activeTableCatCols as $catColIdx) {
                                if (isset($rowCells[$catColIdx])) {
                                    $cellVal = trim($rowCells[$catColIdx], " \t\n\r\0\x0B.,:-–—|");
                                    if (
                                        $cellVal !== ''
                                        && $cellVal !== '-'
                                        && $cellVal !== '–'
                                        && !preg_match('/^\(?\d+\)?$/', $cellVal)
                                        && mb_strlen($cellVal) >= 2
                                        && mb_strlen($cellVal) <= 65
                                    ) {
                                        $registerCategoryPage($cellVal, $p, 2);
                                        if (str_contains($cellVal, ',') || str_contains($cellVal, ';')) {
                                            $subCells = preg_split('/[,;]+/u', $cellVal, -1, PREG_SPLIT_NO_EMPTY);
                                            if (is_array($subCells)) {
                                                foreach ($subCells as $sc) {
                                                    $scClean = trim($sc, " \t\n\r\0\x0B.,:-–—|");
                                                    if (mb_strlen($scClean) >= 3 && mb_strlen($scClean) <= 45 && !preg_match('/^\d/', $scClean)) {
                                                        $registerCategoryPage($scClean, $p, 2);
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                    continue;
                }

                // Banner Grup / Wilayah / Subsektor pada halaman data
                $grp = $this->detectGroupContextLine($line);
                if ($grp !== null) {
                    $isSec = preg_match('/^(?:SUBSEKTOR|SEKTOR|KATEGORI|BIDANG|BAB|BAGIAN)\b/iu', $grp);
                    $registerCategoryPage($grp, $p, $isSec ? 1 : 3);
                }
            }
        }

        // 4. Normalisasi, Deduplikasi & Pengurutan Logis (Kategori Struktural/Bab -> Komoditas/Inline/Tabel Alfabetis -> Wilayah)
        $dedupedCategories = [];
        foreach ($categoryPageIndex as $catName => $pgList) {
            $catTitle = trim($catName);
            if ($catTitle === '' || preg_match('/^direktori\s+usaha\s+pertanian\s+lainnya(?:\s*\(dutl\))?$/iu', $catTitle)) {
                continue;
            }
            if (mb_strtoupper($catTitle, 'UTF-8') === $catTitle && mb_strlen($catTitle) > 4 && !preg_match('/^(?:BPP|UD|CV|PT|KUD)\b/u', $catTitle)) {
                $catTitle = mb_convert_case(mb_strtolower($catTitle, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
            }
            $canonKey = mb_strtolower($catTitle, 'UTF-8');
            $prio = $categoryPriorityMap[$canonKey] ?? 2;

            if (!isset($dedupedCategories[$canonKey])) {
                $dedupedCategories[$canonKey] = [
                    'title'    => $catTitle,
                    'priority' => $prio,
                    'pages'    => [],
                ];
            } else {
                $dedupedCategories[$canonKey]['priority'] = min($dedupedCategories[$canonKey]['priority'], $prio);
            }
            foreach ($pgList as $pg) {
                $dedupedCategories[$canonKey]['pages'][] = (int) $pg;
            }
        }

        $validCategoryItems = [];
        foreach ($dedupedCategories as $canonKey => $item) {
            $uniquePages = array_values(array_unique(array_filter($item['pages'], function ($pg) use ($totalPages, $firstDataPage, $pageClassifications) {
                return $pg >= $firstDataPage && $pg <= $totalPages && ($pageClassifications[$pg] ?? '') !== 'toc' && ($pageClassifications[$pg] ?? '') !== 'front_matter';
            })));
            sort($uniquePages);
            if (!empty($uniquePages)) {
                $validCategoryItems[] = [
                    'title'      => $item['title'],
                    'priority'   => $item['priority'],
                    'first_page' => $uniquePages[0],
                    'pages'      => $uniquePages,
                ];
            }
        }

        usort($validCategoryItems, function ($a, $b) {
            if ($a['priority'] !== $b['priority']) {
                return $a['priority'] <=> $b['priority'];
            }
            if ($a['priority'] === 1) {
                return ($a['first_page'] <=> $b['first_page']) ?: strcasecmp($a['title'], $b['title']);
            }
            return strcasecmp($a['title'], $b['title']);
        });

        $finalIndex = [];
        foreach ($validCategoryItems as $vItem) {
            $finalIndex[$vItem['title']] = $vItem['pages'];
        }

        return $finalIndex;
    }

    /**
     * MODUL 1 & MODUL 2: Rekonstruksi Ulang Indeks Kategori PDF dari Direktori Cache
     */
    public function rebuildCategoryIndexFromCacheDir(string $cacheDir, int $totalPages, array $pageGroupContexts, array $pageClassifications = [], int $firstDataPage = 1): array
    {
        $pagesRawLines = [];
        for ($p = 1; $p <= $totalPages; $p++) {
            $txtFile = $cacheDir . "page_{$p}.txt";
            if (is_file($txtFile)) {
                $content = (string) @file_get_contents($txtFile);
                $pagesRawLines[$p] = explode("\n", $content);
            } else {
                $pagesRawLines[$p] = [];
            }
        }

        return $this->buildPdfCategoryPageIndex($pagesRawLines, $pageGroupContexts, $totalPages, $pageClassifications, $firstDataPage);
    }

    /**
     * MODUL 1: Deteksi Jangkar Awal Record Entitas Baru (Record Anchor)
     */
    public function isRecordAnchorLine(string $line, ?string $prevLine = null, ?string $nextLine = null): bool
    {
        $clean = trim($line);
        if ($clean === '' || mb_strlen($clean) < 3) {
            return false;
        }

        // Angka murni (misal nomor halaman atau kode pos) bukan jangkar record
        if (preg_match('/^\d+$/', $clean)) {
            return false;
        }

        if ($this->isTableHeaderLine($clean) || $this->isStandaloneNoiseOrSummaryText($clean)) {
            return false;
        }
        if ($this->detectGroupContextLine($clean) !== null) {
            return false;
        }

        // Tolak jika baris diawali tanda baca lanjutan (: , - – — .)
        if (preg_match('/^[:,\-–—\.]/u', $clean)) {
            return false;
        }

        // Tolak jika baris ini sendiri adalah atribut atau lanjutan atribut
        if ($this->isAttributeOrContinuationLine($clean)) {
            return false;
        }

        // 1. Pola nomor urut: 1., 2., 105., (1), [1], 1)
        if (preg_match('/^(?:\(?\d+[\.\)]\s+[A-Za-z0-9]|\[\d+\]\s+[A-Za-z0-9]|\d+\s*\|\s*[A-Za-z0-9])/u', $clean)) {
            return true;
        }

        // 2. Pola entitas bisnis / badan usaha / lembaga di awal baris
        if (preg_match('/^(?:PT[\.\s]|CV[\.\s]|UD[\.\s]|KOPERASI[\.\s]|YAYASAN[\.\s]|TOKO[\.\s]|WARUNG[\.\s]|KEDAI[\.\s]|BENGKEL[\.\s]|KLINIK[\.\s]|RUMAH SAKIT[\.\s]|HOTEL[\.\s]|RESTO[\.\s]|RUMAH MAKAN[\.\s]|USAHA[\.\s]|KLP[\.\s]|KELOMPOK[\.\s]|LEMBAGA[\.\s])/iu', $clean)) {
            return true;
        }

        // 3. Pola ID entitas / NIB / NIK / No. Registrasi
        if (preg_match('/^(?:NIB|NIK|ID|KODE|NO\.\s*REG|REG)\s*[:\.]?\s*[A-Z0-9\-]+/i', $clean)) {
            return true;
        }

        // 4. Baris tabel dengan pemisah '|' (memiliki >= 2 kolom)
        if (str_contains($clean, '|')) {
            $parts = $this->splitPdfTableLine($clean);
            if (count($parts) >= 2) {
                $p0 = trim($parts[0]);
                if (preg_match('/^\d+[\.\)]?$/', $p0) || mb_strlen($p0) >= 3) {
                    return true;
                }
            }
        }

        // 5. Universal Entity Boundary: Jika baris ini BUKAN baris atribut dan baris setelahnya adalah baris atribut
        if ($nextLine !== null && !$this->isAttributeOrContinuationLine($clean)) {
            if ($this->isAttributeOrContinuationLine($nextLine)) {
                if (mb_strlen($clean) <= 100 && !preg_match('/^(?:total|jumlah|subtotal|catatan|keterangan)/i', $clean)) {
                    return true;
                }
            }
        }

        // 6. Jika baris sebelumnya adalah baris atribut/kontak dan baris ini BUKAN baris atribut
        if ($prevLine !== null && $this->isAttributeOrContinuationLine($prevLine) && !$this->isAttributeOrContinuationLine($clean)) {
            if (mb_strlen($clean) <= 100 && !preg_match('/^(?:total|jumlah|subtotal|catatan|keterangan)/i', $clean)) {
                return true;
            }
        }

        return false;
    }

    /**
     * MODUL 1 & MODUL 3: Deteksi Baris Atribut / Lanjutan Entitas / Sub-Bagian Kartu
     */
    public function isAttributeOrContinuationLine(string $line): bool
    {
        $clean = trim($line);
        if ($clean === '') {
            return false;
        }

        // Marker lanjutan: diawali titik dua, tanda hubung/strip, koma, atau berupa 5 digit kode pos
        if (preg_match('/^(?:[:–\-,]\s*|–\s*|\d{5}$)/u', $clean)) {
            return true;
        }

        // Marker lanjutan dengan label atribut: e.g. "–, Kel.:", "–, Alamat:", "–, Telp:"
        if (preg_match('/^(?:[:–\-,]\s*)+(?:Kel\.|Kec\.|Kab\.|Kota|Alamat|Telp|Email|E\-mail|Website|Instagram|Whatsapp|Youtube|Jenis\s*komoditas|Komoditas|Kategori|Kantor|Cabang)\b/iu', $clean)) {
            return true;
        }

        // Lanjutan email / domain website
        if (preg_match('/^(?:com\b|net\b|org\b|id\b|co\.id\b|sch\.id\b|go\.id\b|ac\.id\b|gmail\b|yahoo\b)/i', $clean)) {
            return true;
        }

        // Sub-bagian kartu entitas atau atribut kontak/komoditas (kata umum wajib diikuti ':' agar kalimat narasi tidak salah dianggap atribut)
        if (preg_match('/^(?:(?:Jenis\s*komoditas(?:\s*\/\s*usaha)?|komoditas(?:\s*\/\s*usaha)?|usaha|Kegiatan|Produk|Bidang\s*Usaha|Sektor|Subsektor|Kategori|Status|Keterangan|Kel\.)\s*:|(?:Faks|Fax|Telp|Telepon|Email|E\-mail|Website|Instagram|Whatsapp|Youtube|Facebook|Kec\.|Kab\.(?:\/Kota)?)\s*[:\.]|(?:Kantor\s*Pusat|Cabang|Gudang|Pabrik|KBLI|NPWP|NIB)\b\s*:?)/iu', $clean)) {
            return true;
        }

        // Label atribut standar (wajib disertai ':' atau '.' untuk singkatan)
        if (preg_match('/^(?:Alamat(?:\s+Lengkap)?|Lokasi|Telp(?:\/Fax|\.?)|Telepon|No\.?\s*HP|No\.?\s*Telepon|No\.?\s*Telp|HP|Handphone|WhatsApp|WA|Faks\.?|Fax|Email|E\-mail|Surel|Website|Situs|Web|URL|Instagram|IG|Youtube|Facebook|Jenis\s*komoditas(?:\s*\/\s*usaha)?|Kegiatan|Komoditas|Produk|Usaha|Bidang\s*Usaha|Sektor|Subsektor|Kategori|Skala(?:\s+Usaha)?|Nama\s*Pemilik|Pemilik|Owner|Pimpinan|Pengurus|Ketua|Kontak|PIC|Kode\s*Pos|RT\/RW|Status|Keterangan|Legalitas|Tahun\s*Berdiri|Tenaga\s*Kerja|Kapasitas|Omset|Aset|Modal|Kantor\s*Pusat|Cabang|Gudang|Pabrik|KBLI|NIB|NPWP)\b\s*:/iu', $clean)) {
            return true;
        }
        if (preg_match('/^(?:Kecamatan|Kec\.|Kelurahan|Kel\.|Desa|Kota|Kabupaten|Kab\.(?:\/Kota)?)\s*:/iu', $clean)) {
            return true;
        }

        // Mengandung pasangan label atribut inline di tengah baris (misal setelah pemotongan baris nilai sebelumnya)
        if (preg_match('/(?:\b(?:Telp\.?|Telepon|Faks\.?|Fax|E\-?mail|Website|Instagram|Whatsapp|Youtube|Facebook|Kel\.|Kec\.|Kab\.(?:\/Kota)?|Prov\.|Kodepos|Kode\s*Pos|Jenis\s*komoditas(?:\s*\/\s*usaha)?)\s*:)/iu', $clean)) {
            return true;
        }

        // Mengandung komponen alamat wilayah terstruktur (Kel., Kec., Kab., Prov., Kodepos, RT/RW)
        if (preg_match('/\b(?:Kel\.|Kec\.|Kab\.(?:\/Kota)?|Prov\.|(?:Kelurahan|Kecamatan|Kodepos|Kode\s*Pos|RT\s*\d|RW\s*\d)\b)/iu', $clean)) {
            return true;
        }

        if (preg_match('/^(?:Jl\.|Jalan|Gedung|Kompleks|Komplek|Ruko|Dusun|Dk\.|Kp\.|Blok|RT\s*\d|RW\s*\d|No\.\s*\d|\+\d{2,}|\(0\d{2,}\)|08\d{8,}|https?:\/\/|www\.)/iu', $clean)) {
            return true;
        }

        $colonPos = strpos($clean, ':');
        if ($colonPos !== false && $colonPos > 1 && $colonPos <= 28) {
            $prefix = strtolower(trim(substr($clean, 0, $colonPos)));
            if (!preg_match('/^(?:kabupaten|provinsi|kota|kecamatan|bab|bagian)$/i', $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * MODUL 2: Un-Break Baris Domain / URL / Tanda Hubung / Atribut Terpotong Lintas Baris
     * Menggabungkan baris yang berurutan jika baris pertama diakhiri potongan email/URL/koma/label
     * dan baris kedua diawali ekstensi domain, kode pos, atau nilai lanjutan.
     */
    public function unwrapBrokenLinesInBlock(array $lines): array
    {
        $out = [];
        $count = count($lines);
        for ($i = 0; $i < $count; $i++) {
            $cur = trim((string) $lines[$i]);
            if ($cur === '') continue;
            // Bersihkan watermark URL pemerintah yang menempel di tengah/akhir baris atribut
            $cur = trim(preg_replace('/\s*https?:\/\/[a-z0-9.\-]*bps\.go\.id\S*/iu', '', $cur));
            if ($cur === '') continue;

            while ($i + 1 < $count) {
                $nxt = trim((string) $lines[$i + 1]);
                $nxt = trim(preg_replace('/\s*https?:\/\/[a-z0-9.\-]*bps\.go\.id\S*/iu', '', $nxt));
                if ($nxt === '') {
                    $i++;
                    continue;
                }

                // Kasus 1: Baris berakhir dengan @ atau domain dot (misal "gmail." atau "sch.")
                // dan baris selanjutnya diawali ekstensi domain ("com", "co.id", "go.id", dsb.)
                if (preg_match('/(?:[a-zA-Z0-9._%+-]+@|[a-zA-Z0-9.-]+\.)$/u', $cur) && preg_match('/^(?:com\b|co\.id\b|go\.id\b|sch\.id\b|ac\.id\b|or\.id\b|net\b|org\b|id\b|[a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/iu', $nxt)) {
                    $cur = $cur . $nxt;
                    $i++;
                    continue;
                }

                // Kasus 2: Baris berakhir dengan user@ dan baris berikutnya domain penuh
                if (preg_match('/[a-zA-Z0-9._%+-]+@$/u', $cur) && preg_match('/^[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/iu', $nxt)) {
                    $cur = $cur . $nxt;
                    $i++;
                    continue;
                }

                // Kasus 3: Pemotongan tanda hubung pada domain/kata (e.g. "smkmuda–" + "mertoyudan.sch.id")
                if (preg_match('/[a-zA-Z0-9]–$/u', $cur) && preg_match('/^[a-zA-Z0-9]/u', $nxt)) {
                    $cur = rtrim($cur, '–-') . '-' . $nxt;
                    $i++;
                    continue;
                }

                // Kasus 4: Baris alamat berakhir dengan koma dan baris berikutnya kode pos (misal "Kab./Kota: Magelang," + "56712" atau ": 50262")
                if (preg_match('/,\s*$/u', $cur) && preg_match('/^:?\s*\d{5}\b/u', $nxt)) {
                    $cleanPostal = trim(ltrim($nxt, ': '));
                    $cur = rtrim($cur) . ' ' . $cleanPostal;
                    $i++;
                    continue;
                }

                // Kasus 5: Baris berakhir dengan nama label atribut (dengan/tanpa ':') dan baris berikutnya adalah nilainya (misal "Whatsapp" + "–, Youtube : –" atau "Whatsapp :" + ": –, Youtube : –" atau "Jenis komoditas/usaha:" + "Padi")
                if (preg_match('/(?:\b(?:Telp\.?|Telepon|Faks\.?|Fax|E\-?mail|Website|Instagram|Whatsapp|Youtube|Facebook|Jenis\s*komoditas(?:\s*\/\s*usaha)?|Komoditas|Kategori)\s*:?|:)\s*$/iu', $cur)) {
                    $nxtTrim = ltrim($nxt, ': ');
                    if (!str_ends_with($cur, ':')) {
                        $cur .= ': ' . $nxtTrim;
                    } else {
                        $cur .= ' ' . $nxtTrim;
                    }
                    $i++;
                    continue;
                }

                // Kasus 6: Baris berikutnya diawali ": –" atau "–, Youtube" atau lanjutan nilai medsos sebelum koma
                if (preg_match('/^(?::\s*–|–\s*,\s*(?:Whatsapp|Youtube|Instagram|Website|E\-?mail)|[a-zA-Z0-9_.\-]+\s*,\s*(?:Whatsapp|Youtube|Instagram)\s*:)/iu', $nxt)) {
                    $nxtTrim = ltrim($nxt, ': ');
                    if (preg_match('/(?:https?:\/\/|@)\s*$/iu', $cur)) {
                        $cur = rtrim($cur) . $nxtTrim;
                    } else {
                        $cur = rtrim($cur, ', ') . ', ' . $nxtTrim;
                    }
                    $i++;
                    continue;
                }

                // Kasus 7: Baris berakhir dengan https://, http://, atau @ dan baris berikutnya adalah domain/handle lanjutan
                if (preg_match('/(?:https?:\/\/|@)\s*$/iu', $cur) && preg_match('/^[a-zA-Z0-9_.\-]+/u', $nxt)) {
                    $cur = rtrim($cur) . $nxt;
                    $i++;
                    continue;
                }

                // Kasus 8: Penggabungan baris alamat multi-baris yang terpotong (misal baris 1 berakhir dengan "Kec.", "Kab.", "Kota", "Kel." atau koma, dan baris 2 memuat Prov./Kodepos/Kab./Kota)
                $curIsContactOrCat = (bool) preg_match('/^(?:Telp|Telepon|Faks|Fax|E\-?mail|Website|Instagram|Whatsapp|Youtube|Jenis\s*komoditas|Komoditas|Kategori|Kantor\s*Pusat)\b/iu', $cur);
                $nxtIsContactOrCat = (bool) preg_match('/^(?:Telp|Telepon|Faks|Fax|E\-?mail|Website|Instagram|Whatsapp|Youtube|Jenis\s*komoditas|Komoditas|Kategori|Kantor\s*Pusat)\b/iu', $nxt);
                if (
                    !$curIsContactOrCat
                    && !$nxtIsContactOrCat
                    && (
                        preg_match('/(?:\b(?:Kel\.|Kec\.|Kab\.|Kota|Prov\.|Kodepos|RT|RW)|,)\s*$/iu', $cur)
                        || preg_match('/\b(?:Prov\.|(?:Provinsi|Kodepos|Kode\s*Pos)\b)/iu', $nxt)
                    )
                    && preg_match('/\b(?:Jl\.|Jalan|Dusun|Komplek|RT\s*\d|Kel\.|Kec\.|Kab\.|Kota|Prov\.|Kodepos)/iu', $cur . ' ' . $nxt)
                ) {
                    $cur = rtrim($cur) . ' ' . $nxt;
                    $i++;
                    continue;
                }

                break;
            }
            $out[] = $cur;
        }
        return $out;
    }

    /**
     * MODUL 2: Structured Attribute Tokenizer pada Pre-Processor & Fallback Parser
     * Memecah baris panjang yang memuat banyak atribut inline menjadi pasangan-pasangan terpisah,
     * sambil menjaga kesatuan komponen alamat (Kel., Kec., Kab./Kota, Kode Pos) dalam 1 baris alamat utuh.
     */
    public function parseBlockKeyValueAttributes(array $lines): array
    {
        $pattern = '/(?:,\s*|\s+)(?=(?:Alamat(?:\s+Lengkap)?|Telp(?:\/Fax|\.?)|Telepon|Faks\.?|Fax|E-?mail|Website|Web|Instagram|IG|Whatsapp|WA|Youtube|Facebook|Jenis\s+komoditas(?:\s*\/\s*usaha)?|Komoditas|Kategori|Subsektor|Produk|Kegiatan|Kantor\s+Pusat|Pemilik)\b\s*[:\.])/iu';
        $out = [];
        foreach ($lines as $l) {
            $l = trim((string) $l);
            if ($l === '') continue;
            $l = preg_replace('/^:\s*(?=(?:–|[A-Za-z]))/u', '', $l);
            $sub = preg_split($pattern, $l);
            if (is_array($sub) && count($sub) > 1) {
                foreach ($sub as $sp) {
                    $sp = trim($sp, " \t\n\r\0\x0B,");
                    if ($sp !== '' && $sp !== ':' && $sp !== '-' && $sp !== '–') {
                        $out[] = $sp;
                    }
                }
            } else {
                if ($l !== ':' && $l !== '-' && $l !== '–') {
                    $out[] = $l;
                }
            }
        }
        return $out;
    }

    /**
     * MODUL 1: Mengelompokkan Baris Halaman Menjadi Blok Entitas Terpadu (RECORD_BLOCK)
     * - Melindungi nama entitas 2-3 baris yang memuat kata kategori/wilayah agar tidak dianggap GROUP_CONTEXT
     * - Mencegah label atau nilai atribut menjadi nama entitas baru
     * - Memelihara konteks bab/subsektor ($currentSectionContext) secara terpisah dari konteks wilayah ($currentGroupContext)
     */
    public function buildEntityBlocksFromPageLines(
        array $rawLines,
        ?string &$currentGroupContext = null,
        ?string &$currentSectionContext = null
    ): array {
        $blocks = [];
        $leadingOrphans = [];
        $currentBlock = null;
        $initialGroupContext = $currentGroupContext;
        $initialSectionContext = $currentSectionContext;

        // Bersihkan baris kosong dan watermark URL dari rawLines terlebih dahulu
        $cleanLines = [];
        foreach ($rawLines as $rl) {
            $t = trim((string) $rl);
            $t = trim(preg_replace('/\s*https?:\/\/[a-z0-9.\-]*bps\.go\.id\S*/iu', '', $t));
            if ($t !== '') {
                $cleanLines[] = $t;
            }
        }
        $lineCount = count($cleanLines);

        $addBlock = function(array $b) use (&$blocks) {
            $main = trim((string) ($b['main'] ?? ''));
            $isTabularMain = str_contains($main, '|');
            if ($isTabularMain && empty($b['details'])) {
                // Baris tabel murni tanpa detail kartu: biarkan jalur tabel menangani kecuali memiliki detail
            }
            if ($isTabularMain && !empty($b['details'])) {
                $main = trim(explode('|', $main)[0]);
            }
            $main = trim($main, " \t\n\r\0\x0B:,-–—");
            if ($main === '' || preg_match('/^\d+$/', $main) || $this->isAttributeOrContinuationLine($main)) {
                return;
            }
            // Tolak jika $main adalah baris tabel rekapitulasi angka statistik (misal "Cilacap 17 17 –" atau "Banjarnegara 8 7 3")
            if (preg_match('/\b(?:\d+|–|-)\s+(?:\d+|–|-)\s+(?:\d+|–|-)$/u', $main)) {
                return;
            }
            $details = (array) ($b['details'] ?? []);
            // MODUL 2: Un-Break baris domain/URL/atribut terpotong
            $unwrapped = $this->unwrapBrokenLinesInBlock($details);
            // MODUL 2: Structured attribute tokenizer (pecah multiple key-values dalam 1 baris)
            $parsedDetails = $this->parseBlockKeyValueAttributes($unwrapped);

            if (empty($parsedDetails)) {
                return;
            }

            // Pastikan minimal ada 1 baris atribut terstruktur (mengandung ':' atau pola alamat/kontak)
            // agar paragraf narasi atau baris tabel statistik angka tidak pernah menjadi RECORD_BLOCK palsu
            $hasRealAttribute = false;
            foreach ($parsedDetails as $pd) {
                if (str_contains($pd, ':') || $this->isAttributeOrContinuationLine($pd)) {
                    $hasRealAttribute = true;
                    break;
                }
            }
            if (!$hasRealAttribute) {
                return;
            }

            $blocks[] = [
                'main'            => $main,
                'details'         => $parsedDetails,
                'group_context'   => $b['group_context'] ?? null,
                'section_context' => $b['section_context'] ?? null,
            ];
        };

        for ($i = 0; $i < $lineCount; $i++) {
            $line = $cleanLines[$i];
            $prevLine = ($i > 0) ? $cleanLines[$i - 1] : null;
            $nextLine = ($i + 1 < $lineCount) ? $cleanLines[$i + 1] : null;
            $nextNextLine = ($i + 2 < $lineCount) ? $cleanLines[$i + 2] : null;

            // Abaikan nomor halaman murni atau running header/footer buku di tepi halaman
            if (preg_match('/^\d{1,4}(?:\s*\|\s*PROVINSI\s+[A-Z\s]+)?$/iu', $line)) {
                continue;
            }
            if (preg_match('/^DIREKTORI\s+(?:USAHA|PERUSAHAAN)\s+PERTANIAN(?:\s+LAINNYA)?\s*(?:\([A-Z]{2,8}\))?(?:\s+PROVINSI\s+[A-Z\s]+)?\s*\d{4}$/iu', $line)) {
                continue;
            }

            // 1. Jika sedang menyusun judul entitas baru ($currentBlock !== null && empty($currentBlock['details']))
            //    dan baris saat ini BUKAN baris atribut, cek apakah ini baris ke-2 / ke-3 dari nama entitas tersebut!
            if ($currentBlock !== null && empty($currentBlock['details']) && !$this->isAttributeOrContinuationLine($line)) {
                $mainEndsWithConnector = (bool) preg_match('/(?:\b(?:dan|and|&|atau|or|dengan|dalam|pada|di|pertanian|perikanan)\b|\(bpp\)|[\/\-–])$/iu', $currentBlock['main']);
                $followedByAttributes = ($nextLine !== null && $this->isAttributeOrContinuationLine($nextLine))
                    || ($nextLine !== null && !$this->isAttributeOrContinuationLine($nextLine) && $nextNextLine !== null && $this->isAttributeOrContinuationLine($nextNextLine));

                if ($mainEndsWithConnector || $followedByAttributes) {
                    $currentBlock['main'] = trim($currentBlock['main'] . ' ' . $line);
                    continue;
                }
            }

            // 2. Jika blok saat ini sudah memiliki detail dan detail terakhir masih menggantung (diakhiri ':', ',', atau domain/kata terpotong tanda hubung),
            //    maka baris ini adalah kelanjutan nilai atribut tersebut (DILARANG dianggap entitas baru atau group context).
            //    PENTING: Baris atribut yang sudah selesai dengan nilai kosong seperti "E-mail: –" atau "Kantor Pusat: –" BUKAN baris menggantung!
            if ($currentBlock !== null && !empty($currentBlock['details'])) {
                $lastDIdx = count($currentBlock['details']) - 1;
                $lastD = trim($currentBlock['details'][$lastDIdx]);
                $isHangingDetail = (bool) preg_match('/(?::|,|[a-zA-Z0-9][\-–]|\b(?:Telp\.?|Faks\.?|E\-?mail|Website|Instagram|Whatsapp|Youtube|Jenis\s*komoditas(?:\s*\/\s*usaha)?|Komoditas|Kategori|Kantor\s*Pusat)\s*:?)\s*$/iu', $lastD);
                if (preg_match('/:\s*[\-–—]\s*$/u', $lastD)) {
                    $isHangingDetail = false;
                }
                if ($isHangingDetail || $this->isAttributeOrContinuationLine($line)) {
                    $currentBlock['details'][] = $line;
                    continue;
                }
            }

            // 3. MODUL 1: Proteksi Entitas Baru vs Group Context
            $isRunningFooterBanner = (bool) preg_match('/^DIREKTORI\s+(?:USAHA|PERUSAHAAN)\s+.*?\bSUBSEKTOR\s+/iu', $line);
            $isFollowedByEntityDetails = !$isRunningFooterBanner
                && !$this->isAttributeOrContinuationLine($line)
                && (
                    ($nextLine !== null && $this->isAttributeOrContinuationLine($nextLine))
                    || ($nextLine !== null && !$this->isAttributeOrContinuationLine($nextLine) && $nextNextLine !== null && $this->isAttributeOrContinuationLine($nextNextLine) && !preg_match('/^(?:bab\s+\d|tabel\s+\d|daftar\s+)/iu', $line))
                );

            if ($isFollowedByEntityDetails) {
                if ($currentBlock !== null) {
                    $addBlock($currentBlock);
                }
                $currentBlock = [
                    'main'            => $line,
                    'details'         => [],
                    'group_context'   => $currentGroupContext,
                    'section_context' => $currentSectionContext,
                ];
                continue;
            }

            // 4. Cek apakah ini judul grup / wilayah / running banner subsektor
            $groupContext = $this->detectGroupContextLine($line);
            if ($groupContext !== null) {
                $currentGroupContext = $groupContext;
                if ($initialGroupContext === null) {
                    $initialGroupContext = $groupContext;
                }
                if (!preg_match('/^(?:KABUPATEN|KOTA|PROVINSI|KECAMATAN|DISTRIK|WILAYAH|DAERAH)\b/iu', $groupContext)) {
                    $currentSectionContext = $groupContext;
                    if ($initialSectionContext === null) {
                        $initialSectionContext = $groupContext;
                    }
                }
                if ($currentBlock !== null && !empty($currentBlock['details'])) {
                    $addBlock($currentBlock);
                    $currentBlock = null;
                }
                continue;
            }

            if ($this->isTableHeaderLine($line) || $this->isStandaloneNoiseOrSummaryText($line)) {
                continue;
            }

            if ($this->isRecordAnchorLine($line, $prevLine, $nextLine)) {
                if ($currentBlock !== null) {
                    $addBlock($currentBlock);
                }
                $currentBlock = [
                    'main'            => $line,
                    'details'         => [],
                    'group_context'   => $currentGroupContext,
                    'section_context' => $currentSectionContext,
                ];
                continue;
            }

            // 5. Universal Entity Boundary: Jika blok saat ini sudah memiliki detail dan baris baru bukan baris atribut
            if ($currentBlock !== null && !empty($currentBlock['details']) && !$this->isAttributeOrContinuationLine($line) && mb_strlen($line) <= 100) {
                $addBlock($currentBlock);
                $currentBlock = [
                    'main'            => $line,
                    'details'         => [],
                    'group_context'   => $currentGroupContext,
                    'section_context' => $currentSectionContext,
                ];
                continue;
            }

            if ($currentBlock !== null) {
                $currentBlock['details'][] = $line;
            } else {
                $leadingOrphans[] = $line;
            }
        }

        if ($currentBlock !== null) {
            $addBlock($currentBlock);
        }

        $cleanedOrphans = $this->parseBlockKeyValueAttributes($this->unwrapBrokenLinesInBlock($leadingOrphans));

        return [
            'blocks'                 => $blocks,
            'leading_orphans'        => $cleanedOrphans,
            'initial_group_context'  => $initialGroupContext,
            'final_group_context'    => $currentGroupContext,
            'group_context'          => $initialGroupContext ?? $currentGroupContext,
            'section_context'        => $initialSectionContext ?? $currentSectionContext,
        ];
    }

    /**
     * Memetakan 1 RECORD_BLOCK ([Baris Utama] + [Detail]) ke daftar kolom target
     * Mendukung Hierarki 3 Tingkat untuk Kolom Kategori (MODUL 4):
     *   1. Nilai eksplisit di dalam blok entitas
     *   2. Konteks subsektor/bab halaman ($activeSectionCtx / $activeCtx)
     *   3. Nama filter kategori aktif yang dipilih user ($selectedCategoryFallback)
     */
    public function mapEntityBlockToColumns(
        string $mainText,
        array $details,
        array $cols,
        ?string $activeCtx = null,
        bool $noRequested = false,
        ?string $activeSectionCtx = null,
        ?string $selectedCategoryFallback = null
    ): array {
        $row = [];
        $mainClean = $this->cleanAttributePrefix($mainText);
        if (!$noRequested) {
            $mainClean = preg_replace('/^\d+[\.\)]\s+/', '', $mainClean);
        }

        // Pisahkan detail atribut utama entitas ($primaryDetails) dari sub-bagian Kantor Pusat ($kantorPusatDetails)
        // agar alamat/kontak Kantor Pusat tidak mencemari atribut entitas induk dan dapat dipetakan ke kolom Kantor Pusat.
        $primaryDetails = [];
        $kantorPusatDetails = [];
        $inKantorPusatSubBlock = false;
        foreach ($details as $dLine) {
            $dTrim = trim((string) $dLine);
            if ($dTrim === '') {
                continue;
            }
            if (preg_match('/^(?:Kantor\s*Pusat|Headquarter|Perusahaan\s*Induk)\b\s*[:\.]/iu', $dTrim)) {
                $inKantorPusatSubBlock = true;
            }
            if ($inKantorPusatSubBlock) {
                $kantorPusatDetails[] = $dTrim;
            } else {
                $primaryDetails[] = $dTrim;
            }
        }
        if (empty($primaryDetails)) {
            $primaryDetails = $details;
        }

        $kantorPusatSummary = '-';
        if (!empty($kantorPusatDetails)) {
            $hqName = $this->cleanAttributePrefix($kantorPusatDetails[0]);
            $hqName = trim((string) $hqName, " \t\n\r\0\x0B.,:-–—");
            if ($hqName !== '' && $hqName !== '-' && $hqName !== '–') {
                $hqAddrParts = [];
                foreach (array_slice($kantorPusatDetails, 1) as $hqLine) {
                    $hqTrim = trim((string) $hqLine);
                    if ($hqTrim === '' || preg_match('/^(?:Telp|Telepon|HP|WhatsApp|WA|Faks|Fax|E\-?mail|Website|Instagram|IG|Youtube|Facebook|Tiktok|Twitter)\b\s*[:\.]/iu', $hqTrim)) {
                        continue;
                    }
                    $hqClean = preg_replace('/^(?:Alamat(?:\s+Lengkap)?|Lokasi)\b\s*[:\.]?\s*/iu', '', $hqTrim);
                    // Bersihkan segmen placeholder kosong seperti "–, Kel. –, Kec. –, –, Prov. –, Kodepos: –"
                    $hqClean = preg_replace('/\b(?:Kel\.|Kelurahan|Kec\.|Kecamatan|Kab\.\/Kota|Kab\.|Kabupaten|Kota|Prov\.|Provinsi|Kode\s*Pos|Kodepos)\s*[:\.]?\s*[\-–—]+/iu', '', (string) $hqClean);
                    $hqClean = preg_replace('/(?:^|,\s*)[\-–—]+(?=\s*,|$)/u', '', (string) $hqClean);
                    $hqClean = trim((string) preg_replace('/(?:\s*,\s*)+/u', ', ', (string) $hqClean), " \t\n\r\0\x0B.,:-–—");
                    if ($hqClean !== '' && $hqClean !== '-' && $hqClean !== '–' && preg_match('/[A-Za-z]{3,}/u', $hqClean)) {
                        $hqAddrParts[] = $hqClean;
                    }
                }
                $kantorPusatSummary = !empty($hqAddrParts)
                    ? ($hqName . ' (' . implode(', ', $hqAddrParts) . ')')
                    : $hqName;
            }
        }

        foreach ($cols as $idx => $col) {
            $colNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));

            if ($idx === 0 && $noRequested) {
                if (preg_match('/^(\d+)[\.\)]/', $mainText, $mNo)) {
                    $row[$col] = $mNo[1];
                } else {
                    $row[$col] = (string) ($idx + 1);
                }
                continue;
            }

            if ($idx === 0 || in_array($colNorm, ['nama', 'namausaha', 'namaperusahaan', 'namaentitas', 'namausahaentitas', 'namatoko', 'namalembaga', 'perusahaan', 'usaha', 'judul'], true)) {
                if (!isset($row[$col])) {
                    $row[$col] = ($mainClean !== '') ? $this->sanitizeCleanText($mainClean) : '-';
                    continue;
                }
            }

            if (in_array($colNorm, ['kantorpusat', 'namakantorpusat', 'alamatkantorpusat', 'kantorinduk', 'perusahaaninduk', 'headquarter', 'headquarters', 'hq'], true) || str_contains($colNorm, 'kantorpusat') || str_contains($colNorm, 'kantorinduk')) {
                $row[$col] = ($kantorPusatSummary !== '' && $kantorPusatSummary !== '-') ? $this->sanitizeCleanText($kantorPusatSummary) : '-';
                continue;
            }

            if (in_array($colNorm, ['wilayah', 'kabupaten', 'kota', 'provinsi', 'daerah'], true)) {
                // MODUL 3: Prioritas Wilayah Milik Entitas Sendiri dari Primary Details/Alamat
                $entityWilayah = null;
                foreach ($primaryDetails as $d) {
                    if (preg_match('/\b(Kota)\s*[:\.]?\s*([A-Za-z][A-Za-z\s]{2,35}?)(?=,|\s+Prov\.|\s+Kodepos|$)/iu', $d, $mKota) && !preg_match('/Kab\.?\s*\/?\s*Kota/iu', $mKota[0])) {
                        $kotaVal = trim($mKota[2], " \t\n\r\0\x0B.,:-–—");
                        if ($kotaVal !== '' && $kotaVal !== '-' && $kotaVal !== '–') {
                            $entityWilayah = 'Kota ' . $kotaVal;
                            break;
                        }
                    } elseif (preg_match('/\b(?:Kab\.?\s*\/?\s*Kota|Kabupaten|Kab\.)\s*[:\.]?\s*([A-Za-z][A-Za-z\s]{2,35}?)(?=,|\s+Prov\.|\s+Kodepos|$)/iu', $d, $mKab)) {
                        $kabVal = trim($mKab[1], " \t\n\r\0\x0B.,:-–—");
                        if ($kabVal !== '' && $kabVal !== '-' && $kabVal !== '–') {
                            $entityWilayah = preg_match('/^Kota\b/iu', $kabVal) ? $kabVal : ('Kab. ' . $kabVal);
                            break;
                        }
                    } elseif (preg_match('/(?:Kec\.?|Kecamatan)\s*[:\.]?\s*([A-Za-z][A-Za-z\s]{2,35}?)(?=,|\s+Kab\.|\s+Kota|\s+Prov\.|$)/iu', $d, $mKec)) {
                        $kecVal = trim($mKec[1], " \t\n\r\0\x0B.,:-–—");
                        if ($kecVal !== '' && $kecVal !== '-' && $kecVal !== '–') {
                            $entityWilayah = 'Kec. ' . $kecVal;
                        }
                    }
                }
                if ($entityWilayah !== null && $entityWilayah !== '') {
                    $row[$col] = $this->sanitizeCleanText($entityWilayah);
                    continue;
                }
                if (!empty($activeCtx) && !preg_match('/\b(?:subsektor|sektor|kategori|bab)\b/iu', $activeCtx)) {
                    $row[$col] = $this->sanitizeCleanText($activeCtx);
                    continue;
                }
            }

            $foundVal = null;
            foreach ($primaryDetails as $d) {
                $dClean = trim($d);
                if (preg_match('/^' . preg_quote($col, '/') . '\b\s*[:\.]\s*(.+)$/iu', $dClean, $mMatch)) {
                    $candidate = $this->cleanAttributePrefix($mMatch[1]);
                    if ($candidate !== '' && $candidate !== '-' && $candidate !== '–') {
                        $foundVal = $candidate;
                        break;
                    }
                }
            }

            if ($foundVal === null) {
                if (in_array($colNorm, ['alamat', 'alamatlengkap', 'lokasi', 'domisili'], true) || str_contains($colNorm, 'alamat') || str_contains($colNorm, 'lokasi')) {
                    $addrParts = [];
                    foreach ($primaryDetails as $d) {
                        $dTrim = trim($d);
                        // Jangan ambil baris kontak/medsos/komoditas sebagai alamat
                        if (preg_match('/^(?:Telp|Telepon|HP|WhatsApp|WA|Faks|Fax|E\-?mail|Website|Instagram|IG|Youtube|Facebook|Tiktok|Twitter|Jenis\s*komoditas|Komoditas|Kategori|Subsektor|Sektor|Produk)\b\s*[:\.]/iu', $dTrim)) {
                            continue;
                        }
                        if (
                            preg_match('/^(?:Alamat(?:\s+Lengkap)?|Lokasi)\b\s*[:\.]?\s*(.+)$/iu', $dTrim)
                            || preg_match('/\b(?:Jl\.|Dk\.|Kp\.|Kel\.|Kec\.|Kab\.|Prov\.|(?:Jalan|Kompleks|Komplek|Dusun|Desa|RT\s*\d|RW\s*\d|Kelurahan|Kecamatan|Kabupaten|Kota|Provinsi|Kodepos|Kode\s*Pos)\b)/iu', $dTrim)
                        ) {
                            $addrCandidate = preg_replace('/^(?:Alamat(?:\s+Lengkap)?|Lokasi)\b\s*[:\.]?\s*/iu', '', $dTrim);
                            // Hilangkan tanda '-, ' atau '–, ' di awal alamat jika nama jalan kosong
                            $addrCandidate = preg_replace('/^(?:[\-–—]+\s*,\s*)+/u', '', (string) $addrCandidate);
                            $addrCandidate = preg_replace('/^[\s:,\-–—]+/u', '', (string) $addrCandidate);
                            $addrCandidate = trim((string) $addrCandidate, " \t\n\r\0\x0B:,-–—");
                            if ($addrCandidate !== '' && $addrCandidate !== '-' && $addrCandidate !== '–' && !in_array($addrCandidate, $addrParts, true)) {
                                $addrParts[] = $addrCandidate;
                            }
                        }
                    }
                    if (!empty($addrParts)) {
                        $foundVal = implode(', ', $addrParts);
                    }
                } elseif (in_array($colNorm, ['telepon', 'telp', 'notelepon', 'notelp', 'nohp', 'hp', 'whatsapp', 'wa', 'kontak', 'noteleponwhatsapp', 'noteleponwa'], true) || str_contains($colNorm, 'telepon') || str_contains($colNorm, 'telp') || str_contains($colNorm, 'whatsapp') || str_contains($colNorm, 'nohp')) {
                    $collectedPhones = [];
                    foreach ($primaryDetails as $d) {
                        if (preg_match('/^(?:Telp(?:\/Fax|\.?)|Telepon|HP|Handphone|WhatsApp|WA|No\.?\s*(?:HP|Telepon|Telp|WA))\b\s*[:\.]?\s*(.+)$/iu', $d, $m)) {
                            $rawPh = preg_replace('/\b(?:Faks|Fax|E\-?mail|Website|Instagram|Youtube|Facebook|Tiktok)\b.*$/iu', '', $m[1]);
                            if (preg_match_all('/(?:\+62\s*8\d{8,12}|08\d{8,12}|\(?0\d{2,4}\)?[\s\-]?\d{5,8}|\b\d{7,15}\b)/u', (string) $rawPh, $mPhAll)) {
                                foreach ($mPhAll[0] as $phItem) {
                                    $normP = preg_replace('/[^\d+]/', '', $phItem);
                                    if (strlen($normP) >= 7 && !in_array($normP, $collectedPhones, true)) {
                                        $collectedPhones[] = $normP;
                                    }
                                }
                            }
                        }
                    }
                    if (!empty($collectedPhones)) {
                        $foundVal = implode(' / ', $collectedPhones);
                    }
                } elseif (in_array($colNorm, ['email', 'emailperusahaan', 'surel', 'mail'], true) || str_contains($colNorm, 'email') || str_contains($colNorm, 'mail')) {
                    foreach ($primaryDetails as $d) {
                        if (str_contains($d, '@') && preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $d, $mMail)) {
                            $invalidTlds = ['telp', 'faks', 'fax', 'alamat', 'web', 'wa', 'hp', 'kel', 'kec', 'kab', 'kota'];
                            $parts = explode('.', $mMail[0]);
                            $tld = strtolower(end($parts));
                            if (!in_array($tld, $invalidTlds, true)) {
                                $foundVal = $mMail[0];
                                break;
                            }
                        }
                    }
                } elseif (in_array($colNorm, ['website', 'situs', 'web', 'url', 'link'], true) || str_contains($colNorm, 'website')) {
                    foreach ($primaryDetails as $d) {
                        if (preg_match('/^(?:Website|Situs|Web|URL)\b\s*[:\.]?\s*(.+)$/iu', $d, $m)) {
                            $candidateWeb = $this->cleanAttributePrefix($m[1]);
                            if ($candidateWeb !== '' && $candidateWeb !== '-' && $candidateWeb !== '–' && !str_contains($candidateWeb, 'bps.go.id')) {
                                $foundVal = $candidateWeb;
                                break;
                            }
                        } elseif (!str_contains($d, '@') && !preg_match('/^(?:Instagram|IG|Youtube|Facebook|FB|Tiktok|Twitter)\b/iu', $d) && preg_match('/(?:https?:\/\/[^\s,]+|[a-zA-Z0-9.\-]+\.(?:com|co\.id|go\.id|sch\.id|ac\.id|or\.id|net|org|id|io)[^\s,]*)/iu', $d, $mWeb)) {
                            if (!str_contains($mWeb[0], 'bps.go.id')) {
                                $foundVal = $this->cleanAttributePrefix($mWeb[0]);
                                break;
                            }
                        }
                    }
                } elseif (in_array($colNorm, ['mediasosial', 'sosialmedia', 'sosmed', 'medsos', 'akunmediasosial', 'instagram', 'youtube', 'facebook', 'tiktok', 'twitter'], true) || str_contains($colNorm, 'mediasosial') || str_contains($colNorm, 'sosialmedia') || str_contains($colNorm, 'sosmed') || str_contains($colNorm, 'instagram') || str_contains($colNorm, 'youtube')) {
                    $socialAccounts = [];
                    foreach ($primaryDetails as $d) {
                        if (preg_match('/^(Instagram|IG|Youtube|Facebook|FB|Tiktok|Twitter)\b\s*[:\.]?\s*(.+)$/iu', trim($d), $mSoc)) {
                            $platformRaw = strtolower(trim($mSoc[1]));
                            $platformLabel = match ($platformRaw) {
                                'ig', 'instagram' => 'Instagram',
                                'youtube'         => 'Youtube',
                                'fb', 'facebook'  => 'Facebook',
                                'tiktok'          => 'Tiktok',
                                'twitter'         => 'Twitter',
                                default           => ucfirst($platformRaw),
                            };
                            // Jika kolom hanya meminta 1 platform spesifik (misal kolom 'Instagram'), filter sesuai platform
                            if (in_array($colNorm, ['instagram', 'youtube', 'facebook', 'tiktok', 'twitter'], true) && strtolower($platformLabel) !== $colNorm) {
                                continue;
                            }
                            $socVal = $this->cleanAttributePrefix($mSoc[2]);
                            $socVal = preg_replace('/\b(?:Telp|Faks|Fax|E\-?mail|Website|Whatsapp|WA|Jenis\s*komoditas)\b.*$/iu', '', $socVal);
                            $socVal = trim((string) $socVal, " \t\n\r\0\x0B.,:-–—");
                            if ($socVal !== '' && $socVal !== '-' && $socVal !== '–') {
                                if (in_array($colNorm, ['instagram', 'youtube', 'facebook', 'tiktok', 'twitter'], true)) {
                                    $socialAccounts[] = $socVal;
                                } else {
                                    $entry = "{$platformLabel}: {$socVal}";
                                    if (!in_array($entry, $socialAccounts, true)) {
                                        $socialAccounts[] = $entry;
                                    }
                                }
                            }
                        }
                    }
                    if (!empty($socialAccounts)) {
                        $foundVal = implode(', ', $socialAccounts);
                    }
                } elseif (in_array($colNorm, ['faks', 'fax', 'faksimile', 'nofaks', 'nofax'], true) || str_contains($colNorm, 'faks') || str_contains($colNorm, 'fax')) {
                    foreach ($primaryDetails as $d) {
                        if (preg_match('/^(?:Faks\.?|Fax\.?|Faksimile)\b\s*[:\.]?\s*(.+)$/iu', trim($d), $mFax)) {
                            $faxVal = $this->cleanAttributePrefix($mFax[1]);
                            $faxVal = trim((string) $faxVal, " \t\n\r\0\x0B.,:-–—");
                            if ($faxVal !== '' && $faxVal !== '-' && $faxVal !== '–') {
                                $foundVal = $faxVal;
                                break;
                            }
                        }
                    }
                } elseif (in_array($colNorm, ['kegiatan', 'komoditas', 'jeniskomoditas', 'jeniskomoditasusaha', 'produk', 'bidangusaha', 'sektor', 'subsektor', 'kategori', 'kategorikegiatan'], true) || str_contains($colNorm, 'kegiatan') || str_contains($colNorm, 'komoditas') || str_contains($colNorm, 'kategori') || str_contains($colNorm, 'subsektor')) {
                    // MODUL 4: Prioritas 1 - Nilai eksplisit di dalam blok entitas
                    foreach ($primaryDetails as $d) {
                        if (preg_match('/^(?:Jenis\s*komoditas(?:\s*\/\s*usaha)?|Komoditas(?:\s*\/\s*usaha)?|Kegiatan|Produk(?:\s+Utama)?|Usaha|Bidang(?:\s+Usaha)?|Sektor|Subsektor|Kategori(?:\s+Usaha)?|Kelompok(?:\s+Usaha)?)\b\s*[:\.]?\s*(.+)$/iu', $d, $m)) {
                            $candidateKat = $this->cleanAttributePrefix($m[1]);
                            if ($candidateKat !== '' && $candidateKat !== '-' && $candidateKat !== '–') {
                                $foundVal = $candidateKat;
                                break;
                            }
                        }
                    }
                    // MODUL 4: Prioritas 2 - Konteks subsektor/bab aktif halaman
                    if ($foundVal === null || $foundVal === '-' || $foundVal === '') {
                        if (!empty($activeSectionCtx)) {
                            $foundVal = $this->normalizeCategoryTitle($activeSectionCtx) ?? $activeSectionCtx;
                        } elseif (!empty($activeCtx) && !preg_match('/^(?:KABUPATEN|KOTA|PROVINSI|KECAMATAN|WILAYAH|DAERAH)\b/iu', $activeCtx)) {
                            $foundVal = $this->normalizeCategoryTitle($activeCtx) ?? $activeCtx;
                        }
                    }
                    // MODUL 4: Prioritas 3 - Filter kategori aktif yang dipilih user / fallback konteks grup
                    if ($foundVal === null || $foundVal === '-' || $foundVal === '') {
                        if (!empty($selectedCategoryFallback)) {
                            $foundVal = $selectedCategoryFallback;
                        } elseif (!empty($activeCtx)) {
                            $foundVal = $this->normalizeCategoryTitle($activeCtx) ?? $activeCtx;
                        }
                    }
                } elseif (in_array($colNorm, ['pemilik', 'namapemilik', 'owner', 'pimpinan', 'pengurus'], true) || str_contains($colNorm, 'pemilik') || str_contains($colNorm, 'owner')) {
                    foreach ($details as $d) {
                        if (preg_match('/^(?:Nama\s*Pemilik|Pemilik|Owner|Pimpinan|Pengurus)\b\s*[:\.]?\s*(.+)$/iu', $d, $m)) {
                            $candidateOwn = $this->cleanAttributePrefix($m[1]);
                            if ($candidateOwn !== '' && $candidateOwn !== '-' && $candidateOwn !== '–') {
                                $foundVal = $candidateOwn;
                                break;
                            }
                        }
                    }
                }
            }

            $row[$col] = ($foundVal !== null && $foundVal !== '' && $foundVal !== '–') ? $this->sanitizeCleanText($foundVal) : '-';
        }

        return $row;
    }

    /**
     * MODUL 1: Skoring Kepadatan Data Terstruktur, Penyaring Daftar Tabel/Gambar,
     * & Deteksi Halaman Awal Data (first_data_page) Berbasis Konsistensi Lintas Halaman (Multi-Page Structural Consensus)
     */
    public function classifyPdfPagesStructure(array $pagesRawLines, int $totalPages): array
    {
        $classifications = [];
        $pageMetrics = [];

        for ($p = 1; $p <= $totalPages; $p++) {
            $lines = $pagesRawLines[$p] ?? [];
            $nonEmptyLines = [];
            $totalChars = 0;
            $dotLeaderCount = 0;
            $tocKeywordCount = 0;
            $illustrationListCount = 0;
            $figureCaptionCount = 0;
            $frontMatterMatches = 0;
            $narrativeLines = 0;
            $structuredDataScore = 0;
            $tableRowLines = 0;
            $entityTableRowLines = 0;
            $numericStatRowLines = 0;

            foreach ($lines as $line) {
                $t = trim((string) $line);
                if ($t === '') continue;
                $nonEmptyLines[] = $t;
                $totalChars += mb_strlen($t);

                // Bersihkan pipa '|' sementara untuk mendeteksi judul halaman / caption yang terpecah token horizontalnya
                $tFlat = trim((string) preg_replace('/\s*\|\s*/u', ' ', $t));
                $tFlat = trim((string) preg_replace('/\s+/u', ' ', $tFlat));

                // 1. Pola Daftar Isi / Daftar Tabel / Daftar Gambar (Dot-Leaders & Judul TOC)
                if (preg_match('/(?:[\.\-_–—\s]{3,}\s*[0-9ivxlcdm]+|\.{2,}\s*[0-9ivxlcdm]*)$/iu', $t) || substr_count($t, '....') >= 1) {
                    $dotLeaderCount++;
                }
                if (preg_match('/^(?:daftar\s+(?:isi|tabel|gambar|grafik|bagan|lampiran)|table\s+of\s+contents|list\s+of\s+(?:tables|figures))\b/iu', $tFlat)) {
                    $tocKeywordCount++;
                }
                if (preg_match('/^(?:tabel|gambar|grafik|bagan|lampiran|table|figure)\s*\d+[\.\:\s]/iu', $tFlat)) {
                    $illustrationListCount++;
                    if (preg_match('/^(?:gambar|grafik|bagan|figure)\s*\d+[\.\:\s]/iu', $tFlat)) {
                        $figureCaptionCount++;
                    }
                }

                // 2. Indikator Front-Matter (Sampul, Hak Cipta, Katalog Terbitan, Penerbit, Tim Penyusun)
                if (preg_match('/\b(?:katalog\s+dalam\s+terbitan|kdt|isbn|issn|no\.\s*publikasi|katalog\s+bps|ukuran\s+buku|hak\s*cipta|all\s*rights\s*reserved|dilarang\s+(?:mengutip|memperbanyak|mengumumkan)|undang-undang\s+hak\s+cipta|dicetak\s+oleh|diterbitkan\s+oleh|tim\s+penyusun|pemeriksa\s+tabel|penyusun\s+naskah|gambar\s+kulit|desain\s+sampul|layout|freepik\.com|unsplash\.com)\b/iu', $tFlat)) {
                    $frontMatterMatches++;
                }

                // 3. Skor Atribut Kartu Profil / Direktori Berulang dengan format Label : Value
                if (preg_match('/(?:Jenis\s*komoditas(?:\/usaha)?|Telp(?:\/Fax)?\s*[:\.]|E-mail\s*[:\.]|Website\s*[:\.]|Instagram\s*[:\.]|Whatsapp\s*[:\.]|Kel\.\s*[:\.]|Kec\.\s*[:\.]|Kab\.\s*[:\.]|Alamat\s*[:\.]|Kantor\s*Pusat\s*[:\.])/iu', $t)) {
                    $structuredDataScore += 2;
                } elseif (preg_match('/(?:–\s*,\s*|,\s*)(?:Kel\.|Kec\.|Kab\.|Alamat|Telp|Email)\s*[:\.]/iu', $t)) {
                    $structuredDataScore += 2;
                }

                // 4. Baris Tabel dengan Pemisah '|' (>= 3 kolom atau memiliki header tabel, bukan watermark URL)
                $tNoUrl = trim((string) preg_replace('/\s*\|?\s*https?:\/\/\S+/iu', '', $t));
                if (str_contains($tNoUrl, '|') && substr_count($tNoUrl, '....') === 0) {
                    $parts = $this->splitPdfTableLine($tNoUrl);
                    if (count($parts) >= 3 || (count($parts) >= 2 && $this->isTableHeaderLine($tNoUrl))) {
                        $hasLongProse = false;
                        $numericOrDashCells = 0;
                        $alphaEntityCells = 0;

                        foreach ($parts as $pIdx => $prt) {
                            $prtTrim = trim($prt);
                            $w = @preg_split('/\s+/u', $prtTrim, -1, PREG_SPLIT_NO_EMPTY);
                            if (is_array($w) && count($w) >= 10) {
                                $hasLongProse = true;
                                break;
                            }
                            if ($pIdx >= 1) {
                                if (preg_match('/^(?:\(?\d+[\.,]?\d*\)?|–|-)$/u', $prtTrim)) {
                                    $numericOrDashCells++;
                                } elseif (preg_match('/[A-Za-z]{3,}/u', $prtTrim)) {
                                    $alphaEntityCells++;
                                }
                            }
                        }

                        if (!$hasLongProse) {
                            $tableRowLines++;
                            // Bedakan baris tabel rekapitulasi statistik angka (misal: "1 | Cilacap | 21 | 14 | 35") vs baris tabel entitas riil
                            if ($numericOrDashCells >= 2 && $alphaEntityCells <= 1 && !$this->isTableHeaderLine($tNoUrl)) {
                                $numericStatRowLines++;
                            } elseif ($alphaEntityCells >= 2 || $this->isTableHeaderLine($tNoUrl)) {
                                $entityTableRowLines++;
                            }
                        }
                    }
                }

                // 5. Baris Kalimat Narasi Panjang (prose tanpa titik dua atribut) atau baris tabel statistik rekapitulasi angka
                $words = @preg_split('/\s+/u', $tFlat, -1, PREG_SPLIT_NO_EMPTY);
                $wordCount = is_array($words) ? count($words) : count(explode(' ', $tFlat));
                if (($wordCount >= 10 && !str_contains($t, ':') && !str_contains($t, '|')) || preg_match('/^[A-Za-z\s\.]+\s+(?:\d+|–|-)\s+(?:\d+|–|-)\s+(?:\d+|–|-)$/u', $tFlat)) {
                    $narrativeLines++;
                }
            }

            $lineCount = count($nonEmptyLines);
            $topTextFlat = implode(' ', array_map(
                fn($l) => trim((string) preg_replace('/\s*\|\s*/u', ' ', $l)),
                array_slice($nonEmptyLines, 0, 8)
            ));

            // MODUL 1.2: Tolak Daftar Isi, Daftar Tabel, Daftar Gambar, Halaman Grafik, & Tabel Rekapitulasi Statistik
            if ($totalChars < 35 || $frontMatterMatches >= 2 || ($lineCount <= 10 && $frontMatterMatches >= 1)) {
                $classifications[$p] = 'front_matter';
            } elseif (
                $tocKeywordCount >= 1
                || $dotLeaderCount >= 2
                || $illustrationListCount >= 2
                || preg_match('/\b(?:daftar\s+(?:isi|tabel|gambar|grafik|lampiran)|table\s+of\s+contents|list\s+of\s+(?:tables|figures))\b/iu', $topTextFlat)
            ) {
                $classifications[$p] = 'toc';
            } elseif ($figureCaptionCount >= 1 && $structuredDataScore < 4 && $entityTableRowLines < 3) {
                // Halaman grafik / bagan / gambar visual (misal Gambar 1..8 pada ulasan pendahuluan)
                $classifications[$p] = 'narrative';
            } elseif ($numericStatRowLines >= 3 && $numericStatRowLines >= $entityTableRowLines && $structuredDataScore < 4) {
                // Halaman tabel rekapitulasi jumlah statistik (bukan daftar entitas)
                $classifications[$p] = 'narrative';
            } elseif ($structuredDataScore >= 4) {
                // Pola A: Kartu profil entitas direktori
                $classifications[$p] = 'data';
            } elseif ($entityTableRowLines >= 3 && $narrativeLines < 3) {
                // Pola B: Tabel entitas terstruktur dengan kolom teks sejajar
                $classifications[$p] = 'data';
            } elseif (
                $narrativeLines >= 2
                || preg_match('/\b(?:kata\s+pengantar|latar\s+belakang|metodologi|ulasan|ringkasan|penjelasan\s+teknis|ringkasan\s+eksekutif|bab\s+[0-9ivxlcdm]+\b|tabel\s+\d+\.\d+)/iu', $topTextFlat)
            ) {
                $classifications[$p] = 'narrative';
            } elseif ($structuredDataScore === 0 && $entityTableRowLines === 0 && $lineCount <= 12) {
                // Halaman pembatas bab/seksi murni yang tidak memiliki record/baris tabel
                $classifications[$p] = 'narrative';
            } elseif ($structuredDataScore >= 2 || $entityTableRowLines >= 1) {
                $classifications[$p] = 'data';
            } else {
                $classifications[$p] = ($frontMatterMatches > 0) ? 'front_matter' : 'narrative';
            }

            $pageMetrics[$p] = [
                'total_chars'        => $totalChars,
                'line_count'         => $lineCount,
                'structured_score'   => $structuredDataScore,
                'entity_table_lines' => $entityTableRowLines,
                'table_lines'        => $tableRowLines,
                'numeric_stat_lines' => $numericStatRowLines,
            ];
        }

        // MODUL 1.3: Penentuan first_data_page Berbasis Konsistensi Lintas Halaman (Multi-Page Structural Consensus)
        // Halaman P hanya sah menjadi first_data_page apabila halaman P DAN minimal 2 dari 3 halaman non-kosong berikutnya
        // sama-sama berstatus halaman data berstruktur berulang.
        $firstDataPage = 1;
        $foundFirstData = false;

        if ($totalPages >= 4) {
            for ($p = 1; $p <= $totalPages; $p++) {
                if (($classifications[$p] ?? '') !== 'data') {
                    continue;
                }
                $m = $pageMetrics[$p] ?? [];
                if (($m['structured_score'] ?? 0) < 4 && ($m['entity_table_lines'] ?? 0) < 3) {
                    continue;
                }

                // Halaman tepat berikutnya (P+1) tidak boleh berupa halaman kosong atau halaman pembatas bab ('front_matter' / 'narrative')
                if ($p + 1 <= $totalPages && ($classifications[$p + 1] ?? '') !== 'data') {
                    continue;
                }

                $checkedNext = 0;
                $dataNextHits = 0;
                for ($np = $p + 1; $np <= min($totalPages, $p + 3); $np++) {
                    $checkedNext++;
                    if (($classifications[$np] ?? '') === 'data') {
                        $dataNextHits++;
                    }
                }

                // Jika halaman P dan P+1 keduanya memiliki skor kartu profil tinggi (structured_score >= 8, misal bab 2 halaman),
                // atau minimal 2 dari 3 halaman berikutnya adalah halaman data, maka P sah sebagai first_data_page
                $nextMetric = $pageMetrics[$p + 1] ?? [];
                $isHighDensityCardPair = (($m['structured_score'] ?? 0) >= 8 && ($nextMetric['structured_score'] ?? 0) >= 8);

                if ($isHighDensityCardPair || $dataNextHits >= 2 || ($checkedNext > 0 && $dataNextHits === $checkedNext)) {
                    $firstDataPage = $p;
                    $foundFirstData = true;
                    break;
                }
            }
        }

        if (!$foundFirstData) {
            for ($p = 1; $p <= $totalPages; $p++) {
                if (($classifications[$p] ?? '') === 'data') {
                    $firstDataPage = $p;
                    $foundFirstData = true;
                    break;
                }
            }
        }

        // Pastikan seluruh halaman sebelum first_data_page yang bukan 'front_matter'/'toc' ditandai sebagai 'narrative'
        // dan halaman ekor setelah first_data_page yang memiliki minimal 1 entitas tetap berstatus 'data'
        for ($p = 1; $p < $firstDataPage; $p++) {
            if (($classifications[$p] ?? '') === 'data') {
                $classifications[$p] = 'narrative';
            }
        }
        for ($p = $firstDataPage; $p <= $totalPages; $p++) {
            $m = $pageMetrics[$p] ?? [];
            if (
                ($classifications[$p] ?? '') !== 'toc'
                && ($classifications[$p] ?? '') !== 'front_matter'
                && (($m['structured_score'] ?? 0) >= 2 || ($m['entity_table_lines'] ?? 0) >= 1)
            ) {
                $classifications[$p] = 'data';
            }
        }

        return [
            'page_classifications' => $classifications,
            'first_data_page'      => $firstDataPage,
        ];
    }

    /**
     * MODUL 3: Pola B — Hierarchical / Merged-Cell Tables
     * Pewarisan Nilai Sel Kolom Kiri ke Bawah (Vertical Cell Carry-Forward)
     * dan penghapusan baris nomor kolom seperti (1) | (2) | (3) | (4) | (5).
     */
    public function propagateTabularGroupColumns(array $lines): array
    {
        if (empty($lines)) {
            return [];
        }

        $result = [];
        $activeGroupCols = []; // colIndex => value

        foreach ($lines as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed === '') {
                $result[] = $line;
                continue;
            }

            // Jika baris bukan baris tabel (tidak memiliki pipa '|')
            if (!str_contains($trimmed, '|')) {
                // Jika baris adalah judul banner grup/wilayah baru, reset kolom grup aktif
                $grp = $this->detectGroupContextLine($trimmed);
                if ($grp !== null) {
                    $activeGroupCols = [];
                }
                $result[] = $line;
                continue;
            }

            // Buang baris nomor urut kolom: (1) | (2) | (3) | (4) atau 1 | 2 | 3 | 4
            if (preg_match('/^(?:\(?\d+\)?\s*\|\s*)+(?:\(?\d+\)?\s*)$/u', $trimmed)) {
                continue;
            }

            $parts = $this->splitPdfTableLine($trimmed);
            $colCount = count($parts);
            if ($colCount < 2) {
                $result[] = $line;
                continue;
            }

            // Jangan lakukan pewarisan pada baris header tabel atau baris total/rekapitulasi
            if ($this->isTableHeaderLine($trimmed) || $this->isStandaloneNoiseOrSummaryText($trimmed)) {
                $activeGroupCols = []; // reset agar nama header kolom tidak pernah diwariskan
                $result[] = $line;
                continue;
            }

            // Lakukan pewarisan nilai sel pada kolom sisi kiri (kolom 0 dan 1)
            $modifiedParts = $parts;
            for ($c = 0; $c < min(2, $colCount - 1); $c++) {
                $val = trim($modifiedParts[$c] ?? '');
                $isValEmpty = ($val === '' || $val === '-' || $val === '–');

                if (!$isValEmpty) {
                    $activeGroupCols[$c] = $val;
                } else {
                    // Sel kosong: jika ada nilai grup aktif dan baris memiliki data substantif di kolom lain
                    if (!empty($activeGroupCols[$c])) {
                        $hasOtherData = false;
                        for ($k = $c + 1; $k < $colCount; $k++) {
                            $otherVal = trim($modifiedParts[$k] ?? '');
                            if ($otherVal !== '' && $otherVal !== '-' && $otherVal !== '–') {
                                $hasOtherData = true;
                                break;
                            }
                        }
                        if ($hasOtherData) {
                            $modifiedParts[$c] = $activeGroupCols[$c];
                        }
                    }
                }
            }

            $result[] = implode(' | ', $modifiedParts);
        }

        return $result;
    }

    /**
     * MODUL 1: Single-Pass Full PDF Pre-Cache ke Disk
     * Buka PDF cukup 1 kali saja, ekstrak & rekonstruksi semua halaman ke disk:
     * WRITEPATH . 'cache/pdf_chunks/' . md5_file($filePath) . '/' beserta manifest.json.
     * Semua batch berikutnya 100% membaca langsung file .txt dari disk dalam < 1 milidetik.
     */
    public function ensurePdfPagesCached(string $filePath): array
    {
        if (!file_exists($filePath)) {
            return [
                'total_pages'          => 1,
                'first_data_page'      => 1,
                'page_classifications' => [],
                'cached'               => false,
                'parser_failed'        => true,
                'cache_dir'            => '',
                'page_group_contexts'  => [],
                'category_page_index'  => [],
            ];
        }

        $baseWritePath = defined('WRITEPATH') ? WRITEPATH : (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'writable' . DIRECTORY_SEPARATOR);
        $fileHash = is_file($filePath) ? (@md5_file($filePath) ?: md5($filePath)) : md5($filePath);
        $cacheDirKey = $fileHash . '_' . self::CACHE_SCHEMA_VERSION;
        $cacheDir = rtrim($baseWritePath, '/\\') . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'pdf_chunks' . DIRECTORY_SEPARATOR . $cacheDirKey . DIRECTORY_SEPARATOR;

        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }

        $manifestFile = $cacheDir . 'manifest.json';
        $pdfMtime = @filemtime($filePath) ?: 0;

        if (is_file($manifestFile) && (@filemtime($manifestFile) ?: 0) >= $pdfMtime) {
            $manifestJson = @file_get_contents($manifestFile);
            $manifest = $manifestJson ? json_decode($manifestJson, true) : null;
            if (is_array($manifest) && ($manifest['schema_version'] ?? '') === self::CACHE_SCHEMA_VERSION && !empty($manifest['total_pages'])) {
                $manifest['cached'] = true;
                $manifest['cache_dir'] = $cacheDir;
                $manifest['first_data_page'] = max(1, (int) ($manifest['first_data_page'] ?? 1));
                if (!isset($manifest['page_classifications']) || !is_array($manifest['page_classifications'])) {
                    $manifest['page_classifications'] = [];
                }
                if (!isset($manifest['page_group_contexts']) || !is_array($manifest['page_group_contexts'])) {
                    $manifest['page_group_contexts'] = [];
                    for ($p = 1; $p <= $manifest['total_pages']; $p++) {
                        $pf = $cacheDir . "page_{$p}.txt";
                        if (is_file($pf)) {
                            $fHandle = @fopen($pf, 'r');
                            if ($fHandle) {
                                $firstLine = trim((string) fgets($fHandle));
                                fclose($fHandle);
                                if (preg_match('/^\[ACTIVE_GROUP_CONTEXT:\s*(.+)\]$/i', $firstLine, $mCtx)) {
                                    $manifest['page_group_contexts'][$p] = trim($mCtx[1]);
                                }
                            }
                        }
                    }
                }
                if (!isset($manifest['category_page_index']) || !is_array($manifest['category_page_index'])) {
                    $manifest['category_page_index'] = $this->rebuildCategoryIndexFromCacheDir(
                        $cacheDir,
                        (int) ($manifest['total_pages'] ?? 1),
                        $manifest['page_group_contexts'] ?? [],
                        $manifest['page_classifications'] ?? [],
                        (int) ($manifest['first_data_page'] ?? 1)
                    );
                    @file_put_contents($manifestFile, json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_IGNORE));
                }
                return $manifest;
            }
        }

        // Jalankan ekstraksi 1-pass untuk seluruh halaman
        $totalPages = 1;
        $parserFailed = false;
        $pageGroupContexts = [];
        $classificationResult = ['page_classifications' => [], 'first_data_page' => 1];
        $documentArchetype = 'profile_cards';
        $tableSchema = [];
        $pagesRawLines = [];

        try {
            $pdf = $this->loadPdfDocumentResilient($filePath);
            $pages = @$pdf->getPages();
            $totalPages = max(1, count($pages));

            $pageTokensMap = [];
            for ($pNum = 1; $pNum <= $totalPages; $pNum++) {
                $page = $pages[$pNum - 1] ?? null;
                if ($page) {
                    $pageTokensMap[$pNum] = $this->extractPageCoordinateTokens($page);
                    $pagesRawLines[$pNum] = $this->reconstructSinglePdfPageLines($page, $pageTokensMap[$pNum]);
                } else {
                    $pageTokensMap[$pNum] = [];
                    $pagesRawLines[$pNum] = [];
                }
            }

            // Bersihkan objek PDF dari memori
            unset($pages);
            unset($pdf);

            // MODUL 1: Skoring Kepadatan Data Terstruktur & Deteksi first_data_page Berbasis Multi-Page Consensus
            $classificationResult = $this->classifyPdfPagesStructure($pagesRawLines, $totalPages);
            $firstDataPage = max(1, (int) ($classificationResult['first_data_page'] ?? 1));

            // MODUL 2: Deteksi Otomatis Arketipe Tata Letak PDF ('tabular' vs 'profile_cards')
            $archetypeInfo = $this->detectPdfDocumentArchetype($pageTokensMap, $pagesRawLines, $firstDataPage, $totalPages);
            $documentArchetype = (string) ($archetypeInfo['document_archetype'] ?? 'profile_cards');
            $tableSchema = is_array($archetypeInfo['table_schema'] ?? null) ? $archetypeInfo['table_schema'] : [];

            if ($documentArchetype === 'tabular' && !empty($tableSchema)) {
                // MODUL 3: Mesin Rekonstruksi Tabel Presisi X-Coordinate & Multi-Line Cell Merger
                $runningTableGroupContext = null;
                $runningLeftColCarry = [];
                $headerNames = array_map(fn($colDef) => (string) ($colDef['header'] ?? 'Kolom'), $tableSchema);
                $headerLineStr = implode(' | ', $headerNames);

                for ($pNum = 1; $pNum <= $totalPages; $pNum++) {
                    $pageFile = $cacheDir . "page_{$pNum}.txt";
                    $pageJsonFile = $cacheDir . "page_{$pNum}.json";
                    $pClass = $classificationResult['page_classifications'][$pNum] ?? 'narrative';

                    if ($pNum >= $firstDataPage && $pClass === 'data' && !empty($pageTokensMap[$pNum])) {
                        $tabRec = $this->reconstructTabularPageRecords(
                            $pageTokensMap[$pNum],
                            $tableSchema,
                            $runningTableGroupContext,
                            $runningLeftColCarry
                        );
                        $activeCtx = $tabRec['group_context'] ?? $runningTableGroupContext;
                        $pageGroupContexts[$pNum] = $activeCtx;

                        $formattedLines = [];
                        $formattedLines[] = "[DOCUMENT_ARCHETYPE: tabular]";
                        if (!empty($activeCtx)) {
                            $formattedLines[] = "[ACTIVE_GROUP_CONTEXT: {$activeCtx}]";
                        }
                        $formattedLines[] = "[TABLE_HEADERS: {$headerLineStr}]";
                        $formattedLines[] = $headerLineStr;

                        foreach ($tabRec['rows'] as $rowCells) {
                            $formattedLines[] = implode(' | ', $rowCells);
                        }

                        @file_put_contents($pageFile, implode("\n", $formattedLines));
                        @file_put_contents($pageJsonFile, json_encode($formattedLines, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE));
                        $pagesRawLines[$pNum] = $formattedLines;
                    } else {
                        $pageGroupContexts[$pNum] = $runningTableGroupContext;
                        $raw = $pagesRawLines[$pNum] ?? [];
                        @file_put_contents($pageFile, implode("\n", $raw));
                        @file_put_contents($pageJsonFile, json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE));
                    }
                }
            } else {
                // JALUR PROFILE CARDS: Pengelompokan Blok Entitas & Deteksi Konteks Grup + Subsektor Per Halaman
                $pageBlocksData = [];
                $runningGroupContext = null;
                $runningSectionContext = null;
                for ($pNum = 1; $pNum <= $totalPages; $pNum++) {
                    $rawLines = $pagesRawLines[$pNum] ?? [];
                    $pageBlocksData[$pNum] = $this->buildEntityBlocksFromPageLines($rawLines, $runningGroupContext, $runningSectionContext);
                }

                // Cross-Page Record Stitching (Penyambungan Entitas Terpotong Antar-Halaman)
                for ($pNum = 1; $pNum < $totalPages; $pNum++) {
                    $nextPageNum = $pNum + 1;
                    $nextOrphans = $pageBlocksData[$nextPageNum]['leading_orphans'] ?? [];
                    if (!empty($nextOrphans) && !empty($pageBlocksData[$pNum]['blocks'])) {
                        $lastBlockIdx = count($pageBlocksData[$pNum]['blocks']) - 1;
                        foreach ($nextOrphans as $orphanLine) {
                            $pageBlocksData[$pNum]['blocks'][$lastBlockIdx]['details'][] = $orphanLine;
                        }
                        $pageBlocksData[$nextPageNum]['leading_orphans'] = [];
                    }
                }

                // Tulis file cache per halaman (page_{pNum}.txt & page_{pNum}.json)
                for ($pNum = 1; $pNum <= $totalPages; $pNum++) {
                    $pageFile = $cacheDir . "page_{$pNum}.txt";
                    $pageJsonFile = $cacheDir . "page_{$pNum}.json";
                    $activeCtx = $pageBlocksData[$pNum]['group_context'] ?? null;
                    $activeSecCtx = $pageBlocksData[$pNum]['section_context'] ?? null;
                    $pageGroupContexts[$pNum] = $activeCtx;

                    $formattedLines = [];
                    if (!empty($activeCtx)) {
                        $formattedLines[] = "[ACTIVE_GROUP_CONTEXT: {$activeCtx}]";
                    }
                    if (!empty($activeSecCtx) && $activeSecCtx !== $activeCtx) {
                        $formattedLines[] = "[ACTIVE_SECTION_CONTEXT: {$activeSecCtx}]";
                    }
                    if (!empty($formattedLines)) {
                        $formattedLines[] = "";
                    }

                    $blocks = $pageBlocksData[$pNum]['blocks'] ?? [];
                    if (!empty($blocks)) {
                        $bNum = 1;
                        foreach ($blocks as $b) {
                            $formattedLines[] = "=== RECORD_BLOCK #{$bNum} ===";
                            if (!empty($b['group_context']) && $b['group_context'] !== $activeCtx) {
                                $formattedLines[] = "[GROUP_CONTEXT: {$b['group_context']}]";
                            }
                            if (!empty($b['section_context']) && $b['section_context'] !== $activeSecCtx) {
                                $formattedLines[] = "[SECTION_CONTEXT: {$b['section_context']}]";
                            }
                            $formattedLines[] = "[Baris Utama] " . $b['main'];
                            foreach ($b['details'] as $d) {
                                $formattedLines[] = "[Detail] " . $d;
                            }
                            $formattedLines[] = "";
                            $bNum++;
                        }
                    } else {
                        $raw = $pagesRawLines[$pNum] ?? [];
                        foreach ($raw as $rl) {
                            $formattedLines[] = $rl;
                        }
                    }

                    @file_put_contents($pageFile, implode("\n", $formattedLines));
                    @file_put_contents($pageJsonFile, json_encode($formattedLines, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE));

                    if (!empty($blocks)) {
                        $pagesRawLines[$pNum] = $formattedLines;
                    }
                }
            }
            unset($pageTokensMap);
        } catch (\Throwable $e) {
            $parserFailed = true;
            $totalPages = max(1, $this->estimatePdfPageCountFromRawBytes($filePath));
        }

        // MODUL 1: Text-Layer Health Check & Automatic Visual PDF Switching
        $textLayerHealth = $this->assessPdfTextLayerHealth($pagesRawLines, $totalPages, $parserFailed);
        $extractionEngine = (string) ($textLayerHealth['extraction_engine'] ?? 'text_parser');

        $pageClassifications = $classificationResult['page_classifications'] ?? [];
        $firstDataPage = max(1, (int) ($classificationResult['first_data_page'] ?? 1));

        // Jika text-layer kosong/rusak (< 30% halaman terbaca), tandai seluruh halaman 1..total_pages sebagai 'data'
        // dan gunakan 'gemini_native_pdf' agar tidak ada halaman yang terbuang akibat kegagalan baca teks lokal
        if (empty($textLayerHealth['is_healthy'])) {
            $extractionEngine = 'gemini_native_pdf';
            $documentArchetype = 'visual_pdf';
            for ($p = 1; $p <= $totalPages; $p++) {
                $pageClassifications[$p] = 'data';
            }
        }

        $categoryPageIndex = $this->buildPdfCategoryPageIndex(
            $pagesRawLines,
            $pageGroupContexts,
            $totalPages,
            $pageClassifications,
            $firstDataPage
        );

        $manifestData = [
            'schema_version'       => self::CACHE_SCHEMA_VERSION,
            'extraction_engine'    => $extractionEngine,
            'text_layer_health'    => $textLayerHealth,
            'document_archetype'   => $documentArchetype,
            'table_schema'         => $tableSchema,
            'total_pages'          => $totalPages,
            'first_data_page'      => $firstDataPage,
            'page_classifications' => $pageClassifications,
            'parser_failed'        => $parserFailed,
            'cached_at'            => date('Y-m-d H:i:s'),
            'file_hash'            => $fileHash,
            'file_size'            => @filesize($filePath) ?: 0,
            'cached'               => true,
            'cache_dir'            => $cacheDir,
            'page_group_contexts'  => $pageGroupContexts,
            'category_page_index'  => $categoryPageIndex,
        ];

        @file_put_contents($manifestFile, json_encode($manifestData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_IGNORE));

        return $manifestData;
    }

    /**
     * MODUL 1: Spatial Coordinate Table & Layout Reconstructor
     * Membangun ulang struktur visual baris & kolom PDF berbasis koordinat (X, Y) dari disk cache
     * tanpa pernah memuat Smalot\PdfParser berulang-ulang di setiap batch.
     */
    public function reconstructStructuredPdfPages(string $pdfPath, int $startPage = 1, int $endPage = 2): array
    {
        $result = [
            'structured_text'      => '',
            'plain_text'           => '',
            'pages_lines'          => [],
            'total_pages'          => 1,
            'first_data_page'      => 1,
            'page_classifications' => [],
            'alnum_count'          => 0,
            'parser_failed'        => false,
            'is_complex_card'      => false,
            'page_group_contexts'  => [],
            'category_page_index'  => [],
        ];

        if (!file_exists($pdfPath)) {
            $result['parser_failed'] = true;
            return $result;
        }

        $manifest = $this->ensurePdfPagesCached($pdfPath);
        $totalPages = max(1, (int) ($manifest['total_pages'] ?? 1));
        $cacheDir = $manifest['cache_dir'] ?? '';
        $result['total_pages'] = $totalPages;
        $result['first_data_page'] = max(1, (int) ($manifest['first_data_page'] ?? 1));
        $result['page_classifications'] = is_array($manifest['page_classifications'] ?? null) ? $manifest['page_classifications'] : [];
        $result['parser_failed'] = !empty($manifest['parser_failed']);
        $result['page_group_contexts'] = is_array($manifest['page_group_contexts'] ?? null) ? $manifest['page_group_contexts'] : [];
        $result['category_page_index'] = is_array($manifest['category_page_index'] ?? null) ? $manifest['category_page_index'] : [];

        $startPage = max(1, $startPage);
        $endPage = min($totalPages, max($startPage, $endPage));

        $chunkCacheFile = $cacheDir . "chunk_{$startPage}_{$endPage}.json";
        if (is_file($chunkCacheFile)) {
            $cachedChunk = json_decode((string) @file_get_contents($chunkCacheFile), true);
            if (is_array($cachedChunk) && !empty($cachedChunk['structured_text'])) {
                $result['structured_text'] = (string) $cachedChunk['structured_text'];
                $result['plain_text']      = (string) $cachedChunk['plain_text'];
                $result['pages_lines']     = (array) ($cachedChunk['pages_lines'] ?? []);
                $result['alnum_count']     = (int) ($cachedChunk['alnum_count'] ?? 0);
                return $result;
            }
        }

        $structuredChunks = [];
        $plainChunks = [];

        for ($pNum = $startPage; $pNum <= $endPage; $pNum++) {
            $pageFile = $cacheDir . "page_{$pNum}.txt";
            $pageLines = [];

            if (is_file($pageFile)) {
                $rawContent = (string) @file_get_contents($pageFile);
                $pageLines = explode("\n", $rawContent);
            }

            $result['pages_lines'][$pNum] = $pageLines;
            $pageText = implode("\n", $pageLines);
            $plainChunks[] = $pageText;
            $structuredChunks[] = "=== HALAMAN PDF #{$pNum} ===\n" . $pageText . "\n=== END HALAMAN PDF #{$pNum} ===";
        }

        $result['plain_text'] = implode("\n\n", $plainChunks);
        $result['structured_text'] = implode("\n\n", $structuredChunks);
        $result['alnum_count'] = (int) preg_match_all('/[a-zA-Z0-9]/u', $result['plain_text']);

        @file_put_contents($chunkCacheFile, json_encode([
            'structured_text' => $result['structured_text'],
            'plain_text'      => $result['plain_text'],
            'pages_lines'     => $result['pages_lines'],
            'alnum_count'     => $result['alnum_count'],
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE));

        return $result;
    }

    /**
     * MODUL 1: Pemuat Dokumen PDF Resilien + Dekripsi Stream Standard Security Handler (AESV2 / RC4)
     * Mendukung file PDF terkompresi/terproteksi permission kosong (misal *_compressed.pdf dengan /Encrypt /Standard)
     * secara in-memory (offset-preserving) agar Smalot\PdfParser tidak gagal dengan "Secured pdf file are currently not supported".
     */
    protected function loadPdfDocumentResilient(string $filePath): \Smalot\PdfParser\Document
    {
        $raw = (string) @file_get_contents($filePath);
        if ($raw === '') {
            throw new \RuntimeException("File PDF kosong atau gagal dibaca: {$filePath}");
        }

        if (str_contains($raw, '/Encrypt')) {
            $decryptedRaw = $this->decryptStandardSecuredPdfContent($raw);
            if (class_exists('\Smalot\PdfParser\Config')) {
                $config = new \Smalot\PdfParser\Config();
                if (method_exists($config, 'setIgnoreEncryption')) {
                    $config->setIgnoreEncryption(true);
                }
                $parser = new PdfParser([], $config);
                return @$parser->parseContent($decryptedRaw);
            }
            $parser = new PdfParser();
            return @$parser->parseContent($decryptedRaw);
        }

        $parser = new PdfParser();
        return @$parser->parseFile($filePath);
    }

    /**
     * Dekripsi Stream PDF Standard Security Handler (PDF 1.4 - 1.6, V=1/2/4, R=2/3/4, RC4 & AES-128-CBC /AESV2)
     * dengan mempertahankan 100% panjang byte setiap objek agar tabel XRef PDF tetap valid.
     */
    protected function decryptStandardSecuredPdfContent(string $raw): string
    {
        if (!preg_match('/\/Encrypt\s+(\d+)\s+(\d+)\s+R/i', $raw, $mEncRef)) {
            return $raw;
        }

        $encObjNum = (int) $mEncRef[1];
        $encGenNum = (int) $mEncRef[2];
        if (!preg_match('/\b' . $encObjNum . '\s+' . $encGenNum . '\s+obj\b([\s\S]*?)endobj/i', $raw, $mEncObj)) {
            return $raw;
        }
        $encDict = $mEncObj[1];

        // Ekstrak /O (32 byte), /P (signed 32-bit int), /R, /V, /Length, /EncryptMetadata, dan /CFM
        $oBytes = null;
        if (preg_match('/\/O\s*<([0-9A-Fa-f]{64})>/i', $encDict, $mOHex)) {
            $oBytes = hex2bin($mOHex[1]);
        } elseif (preg_match('/\/O\s*\(([\s\S]{32,64}?)\)(?=\s*\/|\s*>>)/i', $encDict, $mOStr)) {
            $oBytes = substr($this->unescapePdfLiteralBytes($mOStr[1]), 0, 32);
        }
        if ($oBytes === null || strlen($oBytes) < 32) {
            return $raw;
        }

        $pVal = preg_match('/\/P\s+(-?\d+)/i', $encDict, $mP) ? (int) $mP[1] : 0;
        $rVal = preg_match('/\/R\s+(\d+)/i', $encDict, $mR) ? (int) $mR[1] : 4;
        $vVal = preg_match('/\/V\s+(\d+)/i', $encDict, $mV) ? (int) $mV[1] : 4;
        $keyBits = preg_match('/\/Length\s+(\d+)/i', $encDict, $mLen) ? (int) $mLen[1] : ($vVal === 1 ? 40 : 128);
        $keyByteLen = max(5, min(16, intdiv($keyBits, 8)));
        $encryptMetadata = !preg_match('/\/EncryptMetadata\s+false\b/i', $encDict);
        $isAesV2 = (bool) preg_match('/\/CFM\s*\/AESV2\b/i', $encDict);

        // Ekstrak /ID [<id1><id2>] dari trailer atau XRef stream
        $id1Bytes = '';
        if (preg_match('/\/ID\s*\[\s*<([0-9A-Fa-f]+)>/i', $raw, $mIdHex)) {
            $id1Bytes = (string) hex2bin($mIdHex[1]);
        } elseif (preg_match('/\/ID\s*\[\s*\(([^)]+)\)/i', $raw, $mIdStr)) {
            $id1Bytes = $this->unescapePdfLiteralBytes($mIdStr[1]);
        }
        if ($id1Bytes === '') {
            return $raw;
        }

        // PDF Standard 32-byte Encryption Padding (Algorithm 3.2)
        $pad = "\x28\xBF\x4E\x5E\x4E\x75\x8A\x41\x64\x00\x4E\x56\xFF\xFA\x01\x08"
             . "\x2E\x2E\x00\xB6\xD0\x68\x3E\x80\x2F\x0C\xA9\xFE\x64\x53\x69\x7A";
        $pLeBytes = pack('V', $pVal & 0xFFFFFFFF);
        $md5Input = $pad . substr($oBytes, 0, 32) . $pLeBytes . $id1Bytes;
        if ($rVal >= 4 && !$encryptMetadata) {
            $md5Input .= "\xFF\xFF\xFF\xFF";
        }
        $hash = md5($md5Input, true);
        if ($rVal >= 3) {
            for ($i = 0; $i < 50; $i++) {
                $hash = md5(substr($hash, 0, $keyByteLen), true);
            }
        }
        $fileKey = substr($hash, 0, $keyByteLen);

        // Iterasi seluruh indirect object tanpa regex backtracking
        if (!preg_match_all('/\b(\d+)\s+(\d+)\s+obj\b/', $raw, $objMatches, PREG_OFFSET_CAPTURE)) {
            return $raw;
        }

        $out = '';
        $lastPos = 0;
        $objCount = count($objMatches[0]);

        for ($i = 0; $i < $objCount; $i++) {
            $objNum = (int) $objMatches[1][$i][0];
            $genNum = (int) $objMatches[2][$i][0];
            $objPos = (int) $objMatches[0][$i][1];
            $nextObjPos = ($i + 1 < $objCount) ? (int) $objMatches[0][$i + 1][1] : strlen($raw);

            $streamKwPos = strpos($raw, 'stream', $objPos);
            if ($streamKwPos === false || $streamKwPos >= $nextObjPos) {
                continue;
            }
            $endStreamKwPos = strpos($raw, 'endstream', $streamKwPos + 6);
            if ($endStreamKwPos === false || $endStreamKwPos >= $nextObjPos) {
                continue;
            }

            $dictHeader = substr($raw, $objPos, $streamKwPos - $objPos);
            if (preg_match('/\/Type\s*\/XRef\b/i', $dictHeader)) {
                continue;
            }
            if (!$encryptMetadata && preg_match('/\/Type\s*\/Metadata\b/i', $dictHeader)) {
                continue;
            }

            $dataStart = $streamKwPos + 6;
            if (($raw[$dataStart] ?? '') === "\r" && ($raw[$dataStart + 1] ?? '') === "\n") {
                $dataStart += 2;
            } elseif (($raw[$dataStart] ?? '') === "\n" || ($raw[$dataStart] ?? '') === "\r") {
                $dataStart += 1;
            }

            $dataEnd = $endStreamKwPos;
            $eolBeforeEnd = '';
            if ($dataEnd >= 2 && substr($raw, $dataEnd - 2, 2) === "\r\n") {
                $dataEnd -= 2;
                $eolBeforeEnd = "\r\n";
            } elseif ($dataEnd >= 1 && ($raw[$dataEnd - 1] === "\n" || $raw[$dataEnd - 1] === "\r")) {
                $eolBeforeEnd = $raw[$dataEnd - 1];
                $dataEnd -= 1;
            }

            $streamLen = $dataEnd - $dataStart;
            if ($streamLen <= ($isAesV2 ? 16 : 0)) {
                continue;
            }

            $streamBytes = substr($raw, $dataStart, $streamLen);
            $objKeyInput = $fileKey . substr(pack('V', $objNum), 0, 3) . substr(pack('V', $genNum), 0, 2);
            if ($isAesV2) {
                $objKeyInput .= "sAlT";
            }
            $objKeyLen = min(16, $keyByteLen + 5);
            $objKey = substr(md5($objKeyInput, true), 0, $objKeyLen);

            $plain = false;
            if ($isAesV2 && function_exists('openssl_decrypt')) {
                $iv = substr($streamBytes, 0, 16);
                $cipherText = substr($streamBytes, 16);
                $plain = @openssl_decrypt($cipherText, 'aes-128-cbc', $objKey, OPENSSL_RAW_DATA, $iv);
            } elseif (!$isAesV2) {
                $plain = $this->rc4CryptBytes($objKey, $streamBytes);
            }

            if ($plain === false || $plain === null || strlen($plain) > $streamLen) {
                continue;
            }

            $padSpaces = $streamLen - strlen($plain);
            $out .= substr($raw, $lastPos, $dataStart - $lastPos);
            $out .= $plain . $eolBeforeEnd . 'endstream' . str_repeat(' ', $padSpaces);
            $lastPos = $endStreamKwPos + 9;
        }

        $out .= substr($raw, $lastPos);
        return $out;
    }

    /**
     * Unescape literal string PDF (\n, \r, \t, \b, \f, \\, \(, \), \ddd)
     */
    protected function unescapePdfLiteralBytes(string $s): string
    {
        return (string) preg_replace_callback('/\\\\([nrtbf()\\\\]|[0-7]{1,3})/', function ($m) {
            $c = $m[1];
            return match ($c) {
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'b' => "\x08",
                'f' => "\x0C",
                '(' => '(',
                ')' => ')',
                '\\' => '\\',
                default => chr(octdec($c)),
            };
        }, $s);
    }

    /**
     * Enkripsi/Dekripsi RC4 murni untuk PDF Standard Security Handler (V=1/2, CFM=/V2)
     */
    protected function rc4CryptBytes(string $key, string $data): string
    {
        $keyLen = strlen($key);
        if ($keyLen === 0) {
            return $data;
        }
        $s = range(0, 255);
        $j = 0;
        for ($i = 0; $i < 256; $i++) {
            $j = ($j + $s[$i] + ord($key[$i % $keyLen])) & 255;
            $tmp = $s[$i];
            $s[$i] = $s[$j];
            $s[$j] = $tmp;
        }
        $i = 0;
        $j = 0;
        $dataLen = strlen($data);
        $out = '';
        for ($k = 0; $k < $dataLen; $k++) {
            $i = ($i + 1) & 255;
            $j = ($j + $s[$i]) & 255;
            $tmp = $s[$i];
            $s[$i] = $s[$j];
            $s[$j] = $tmp;
            $out .= chr(ord($data[$k]) ^ $s[($s[$i] + $s[$j]) & 255]);
        }
        return $out;
    }

    /**
     * MODUL 1: Pemeriksaan Kesehatan Lapisan Teks PDF (Text-Layer Health Check)
     * Mengukur rasio halaman yang memiliki >= 120 karakter alfanumerik valid dan rasio karakter rusak < 25%.
     * Jika text-layer kosong/rusak atau < 30% halaman terbaca, otomatis mengalihkan extraction_engine ke 'gemini_native_pdf'.
     */
    public function assessPdfTextLayerHealth(array $pagesRawLines, int $totalPages, bool $parserFailed = false): array
    {
        $totalPages = max(1, $totalPages);
        if ($parserFailed || empty($pagesRawLines)) {
            return [
                'is_healthy'          => false,
                'readable_pages'      => 0,
                'total_pages'         => $totalPages,
                'readable_page_ratio' => 0.0,
                'total_alnum_chars'   => 0,
                'extraction_engine'   => 'gemini_native_pdf',
            ];
        }

        $readablePages = 0;
        $totalAlnumChars = 0;
        $minCharsThreshold = ($totalPages <= 3) ? 60 : 120;

        for ($p = 1; $p <= $totalPages; $p++) {
            $lines = $pagesRawLines[$p] ?? [];
            $cleanLines = [];
            foreach ($lines as $l) {
                $t = trim((string) $l);
                if ($t === '' || str_starts_with($t, '[ACTIVE_') || str_starts_with($t, '[GROUP_') || str_starts_with($t, '[SECTION_') || str_starts_with($t, '=== RECORD_BLOCK') || str_starts_with($t, '[DOCUMENT_ARCHETYPE') || str_starts_with($t, '[TABLE_HEADERS')) {
                    continue;
                }
                $t = preg_replace('/^\[(?:Baris Utama|Detail)\]\s*/iu', '', $t);
                $cleanLines[] = $t;
            }
            $pageText = implode("\n", $cleanLines);
            $alnum = (int) preg_match_all('/[a-zA-Z0-9]/u', $pageText);
            $totalLen = max(1, mb_strlen($pageText, 'UTF-8'));
            $corruptChars = (int) preg_match_all('/[\x00-\x08\x0B\x0C\x0E-\x1F\x{FFFD}]/u', $pageText);
            $corruptRatio = $corruptChars / $totalLen;

            $totalAlnumChars += $alnum;
            if ($alnum >= $minCharsThreshold && $corruptRatio < 0.25) {
                $readablePages++;
            }
        }

        $readableRatio = round($readablePages / $totalPages, 4);
        $isHealthy = ($readablePages > 0) && ($totalPages < 4 || $readableRatio >= 0.30);

        return [
            'is_healthy'          => $isHealthy,
            'readable_pages'      => $readablePages,
            'total_pages'         => $totalPages,
            'readable_page_ratio' => $readableRatio,
            'total_alnum_chars'   => $totalAlnumChars,
            'extraction_engine'   => $isHealthy ? 'text_parser' : 'gemini_native_pdf',
        ];
    }

    /**
     * Membersihkan byte non-UTF8 / karakter kontrol rusak dari stream font PDF
     * serta mengonversi byte WinAnsi en-dash/em-dash (0x96/0x97) dan replacement char (\xEF\xBF\xBD) menjadi '–'
     * agar tidak pernah menyebabkan kegagalan json_encode() atau preg_*('/.../u').
     */
    public function scrubUtf8String(string $str): string
    {
        if ($str === '') {
            return '';
        }
        // Konversi byte WinAnsi 0x96 (en-dash) & 0x97 (em-dash) yang berdiri sendiri (bukan bagian dari multi-byte UTF-8)
        // menjadi UTF-8 en-dash "\xE2\x80\x93" SEBELUM mb_scrub agar mb_scrub tidak mengubahnya menjadi '?'
        $str = (string) preg_replace('/(?<![\xC2-\xF4])[\x96\x97]/', "\xE2\x80\x93", $str);
        $str = str_replace("\xEF\xBF\xBD", "\xE2\x80\x93", $str);
        if (function_exists('mb_scrub')) {
            $str = mb_scrub($str, 'UTF-8');
        } elseif (function_exists('iconv')) {
            $conv = @iconv('UTF-8', 'UTF-8//IGNORE', $str);
            if ($conv !== false) {
                $str = $conv;
            }
        } else {
            $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
        }
        $str = str_replace("\xEF\xBF\xBD", "\xE2\x80\x93", (string) $str);
        return trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $str));
    }

    /**
     * Mengekstrak array token koordinat (X, Y, font_size, text) dari objek halaman Smalot\PdfParser.
     * Mengembalikan null jika getDataTm() gagal/exception atau terlalu berat (> 1500 token),
     * dan mengembalikan [] (array kosong) jika halaman memang kosong (0 token).
     */
    protected function extractPageCoordinateTokens($page): ?array
    {
        $dataTm = [];
        try {
            if (method_exists($page, 'getDataTm')) {
                $dataTm = @$page->getDataTm();
            } else {
                return null;
            }
        } catch (\Throwable $e) {
            return null;
        }

        if (!is_array($dataTm) || count($dataTm) > 1500) {
            return null;
        }

        if (empty($dataTm)) {
            return [];
        }

        $items = [];
        foreach ($dataTm as $entry) {
            if (!is_array($entry) || count($entry) < 2) {
                continue;
            }
            $tm = $entry[0] ?? [];
            $rawStr = (string) ($entry[1] ?? '');
            $cleanStr = $this->scrubUtf8String($rawStr);
            if ($cleanStr === '') {
                continue;
            }

            $x = isset($tm[4]) ? (float) $tm[4] : 0.0;
            $y = isset($tm[5]) ? (float) $tm[5] : 0.0;
            $fontSize = isset($tm[0]) && abs((float) $tm[0]) > 1.0
                ? abs((float) $tm[0])
                : (isset($tm[3]) && abs((float) $tm[3]) > 1.0 ? abs((float) $tm[3]) : 10.0);

            $items[] = [
                'x'         => $x,
                'y'         => $y,
                'font_size' => max(7.0, min(36.0, $fontSize)),
                'text'      => $cleanStr,
            ];
        }

        return $items;
    }

    /**
     * MODUL 2: Deteksi Otomatis Arketipe Tata Letak PDF ('tabular' vs 'profile_cards')
     * Menganalisis koordinat token (X, Y) pada first_data_page hingga first_data_page + 2.
     */
    public function detectPdfDocumentArchetype(
        array $pageTokensMap,
        array $pagesRawLines,
        int $firstDataPage,
        int $totalPages
    ): array {
        $inspectEnd = min($totalPages, $firstDataPage + 2);
        $sampleTokenPages = [];
        $kvCardHits = 0;

        for ($p = $firstDataPage; $p <= $inspectEnd; $p++) {
            if (!empty($pageTokensMap[$p])) {
                $sampleTokenPages[$p] = $pageTokensMap[$p];
            }
            foreach ($pagesRawLines[$p] ?? [] as $line) {
                if (preg_match('/(?:Jenis\s*komoditas(?:\/usaha)?|Telp(?:\/Fax)?\s*[:\.]|Faks\.?\s*[:\.]|E-mail\s*[:\.]|Website\s*[:\.]|Instagram\s*[:\.]|Whatsapp\s*[:\.]|Kel\.\s*[:\.]|Kec\.\s*[:\.])/iu', (string) $line)) {
                    $kvCardHits++;
                }
            }
        }

        $tableSchema = $this->discoverTableSchemaFromTokens($sampleTokenPages);
        if (count($tableSchema) >= 3 && $kvCardHits < 8) {
            return [
                'document_archetype' => 'tabular',
                'table_schema'       => $tableSchema,
            ];
        }

        return [
            'document_archetype' => 'profile_cards',
            'table_schema'       => [],
        ];
    }

    /**
     * MODUL 2 & 3.1: Menemukan Skema Header Tabel & Batas Horizontal [x_min, x_max] Tiap Kolom dari Koordinat Token
     */
    public function discoverTableSchemaFromTokens(array $sampleTokenPages): array
    {
        if (empty($sampleTokenPages)) {
            return [];
        }

        $anchorCols = [];
        $headerBottomY = null;

        foreach ($sampleTokenPages as $pNum => $tokens) {
            if (empty($tokens) || count($tokens) < 10) {
                continue;
            }

            // 1. Cek apakah ada baris penomoran kolom tabel: (1), (2), (3), (4), (5)... pada Y yang sejajar (+-4.5pt)
            $colNumCandidates = [];
            foreach ($tokens as $tk) {
                $txt = trim((string) ($tk['text'] ?? ''));
                if (preg_match('/^\((\d{1,2})\)$/', $txt, $mNum)) {
                    $colNumCandidates[] = [
                        'num'  => (int) $mNum[1],
                        'x'    => (float) $tk['x'],
                        'y'    => (float) $tk['y'],
                        'text' => $txt,
                    ];
                }
            }

            if (count($colNumCandidates) >= 3) {
                // Kelompokkan berdasarkan Y untuk menemukan baris nomor kolom yang sejajar
                $bestCluster = [];
                foreach ($colNumCandidates as $cand) {
                    $cluster = [$cand];
                    foreach ($colNumCandidates as $other) {
                        if ($other !== $cand && abs($cand['y'] - $other['y']) <= 4.5) {
                            $cluster[] = $other;
                        }
                    }
                    if (count($cluster) > count($bestCluster)) {
                        $bestCluster = $cluster;
                    }
                }

                if (count($bestCluster) >= 3) {
                    usort($bestCluster, fn($a, $b) => $a['x'] <=> $b['x']);
                    // Deduplikasi jika ada nomor kolom di X yang hampir sama
                    $uniqueColNums = [];
                    foreach ($bestCluster as $bc) {
                        if (empty($uniqueColNums) || abs($bc['x'] - end($uniqueColNums)['x']) > 18.0) {
                            $uniqueColNums[] = $bc;
                        }
                    }

                    if (count($uniqueColNums) >= 3) {
                        $colNumY = array_sum(array_column($uniqueColNums, 'y')) / count($uniqueColNums);
                        $headerBottomY = $colNumY;
                        $colCount = count($uniqueColNums);

                        // Kumpulkan token teks header di zona tepat di atas baris (1) (2) (3) [colNumY + 2 .. colNumY + 26]
                        // (mengabaikan judul utama dokumen yang berada di Y > colNumY + 26)
                        $colHeaderTokens = array_fill(0, $colCount, []);
                        foreach ($tokens as $tk) {
                            $ty = (float) $tk['y'];
                            $tx = (float) $tk['x'];
                            $tt = trim((string) $tk['text']);
                            if ($ty > ($colNumY + 2.0) && $ty <= ($colNumY + 26.0) && !preg_match('/^\(\d+\)$/', $tt)) {
                                // Cari kolom (1)..(K) yang pusatnya paling dekat dengan pusat horizontal token ini
                                $tWidth = max(5.0, mb_strlen($tt) * ((float) ($tk['font_size'] ?? 10.0) * 0.45));
                                $tCenter = $tx + ($tWidth / 2.0);
                                $bestIdx = 0;
                                $bestDist = PHP_FLOAT_MAX;
                                foreach ($uniqueColNums as $cIdx => $cn) {
                                    $dist = abs($tCenter - $cn['x']);
                                    if ($dist < $bestDist) {
                                        $bestDist = $dist;
                                        $bestIdx = $cIdx;
                                    }
                                }
                                $colHeaderTokens[$bestIdx][] = $tk;
                            }
                        }

                        $tempCols = [];
                        foreach ($uniqueColNums as $cIdx => $cn) {
                            $hToks = $colHeaderTokens[$cIdx];
                            usort($hToks, function ($a, $b) {
                                if (abs($a['y'] - $b['y']) > 2.5) {
                                    return $b['y'] <=> $a['y'];
                                }
                                return $a['x'] <=> $b['x'];
                            });
                            $hText = trim(implode(' ', array_map(fn($t) => trim((string) $t['text']), $hToks)));
                            if ($hText === '') {
                                $hText = 'Kolom ' . ($cIdx + 1);
                            }
                            $hMinX = !empty($hToks) ? min(array_column($hToks, 'x')) : ($cn['x'] - 25.0);
                            $tempCols[] = [
                                'index'      => $cIdx,
                                'header'     => $hText,
                                'canonical'  => $this->mapToCanonicalColumnName($hText),
                                'center_x'   => (float) $cn['x'],
                                'hdr_x_min'  => (float) min($hMinX, $cn['x']),
                                'header_y'   => $colNumY,
                            ];
                        }

                        // Pastikan minimal 2 kolom memiliki kata kunci header tabel yang sah (bukan tabel angka statistik murni)
                        $joinedHeaders = implode(' | ', array_column($tempCols, 'header'));
                        if ($this->isTableHeaderLine($joinedHeaders)) {
                            $anchorCols = $tempCols;
                            break;
                        }
                    }
                }
            }

            // 2. Fallback: Tabel tanpa baris (1) (2) (3) -> Cari band Y di 35% atas halaman yang cocok dengan isTableHeaderLine()
            $yValues = array_column($tokens, 'y');
            $maxY = max($yValues);
            $minY = min($yValues);
            $topSearchMinY = $maxY - (0.35 * max(100.0, $maxY - $minY));

            $topTokens = array_values(array_filter($tokens, fn($t) => $t['y'] >= $topSearchMinY));
            usort($topTokens, fn($a, $b) => $b['y'] <=> $a['y']);

            $yBands = [];
            foreach ($topTokens as $tk) {
                $placed = false;
                foreach ($yBands as &$band) {
                    if (abs($tk['y'] - $band['y_ref']) <= 6.0) {
                        $band['items'][] = $tk;
                        $placed = true;
                        break;
                    }
                }
                unset($band);
                if (!$placed) {
                    $yBands[] = ['y_ref' => $tk['y'], 'items' => [$tk]];
                }
            }

            foreach ($yBands as $band) {
                if (count($band['items']) < 3) {
                    continue;
                }
                $bItems = $band['items'];
                usort($bItems, fn($a, $b) => $a['x'] <=> $b['x']);
                $joined = implode(' | ', array_map(fn($t) => trim((string) $t['text']), $bItems));
                if ($this->isTableHeaderLine($joined) && count($bItems) >= 3) {
                    $headerBottomY = $band['y_ref'] - 4.0;
                    $tempCols = [];
                    foreach ($bItems as $cIdx => $bi) {
                        $hText = trim((string) $bi['text']);
                        $w = max(10.0, mb_strlen($hText) * ((float) ($bi['font_size'] ?? 10.0) * 0.45));
                        $tempCols[] = [
                            'index'     => $cIdx,
                            'header'    => $hText,
                            'canonical' => $this->mapToCanonicalColumnName($hText),
                            'center_x'  => (float) $bi['x'] + ($w / 2.0),
                            'hdr_x_min' => (float) $bi['x'],
                            'header_y'  => (float) $band['y_ref'],
                        ];
                    }
                    $anchorCols = $tempCols;
                    break 2;
                }
            }
        }

        if (count($anchorCols) < 3 || $headerBottomY === null) {
            return [];
        }

        // Hitung batas horizontal [x_min, x_max] setiap kolom dari distribusi X awal token data di bawah header
        $xStartFreq = [];
        $exactMinXByBucket = [];
        foreach ($sampleTokenPages as $tokens) {
            if (empty($tokens)) continue;
            $minPageY = min(array_column($tokens, 'y'));
            foreach ($tokens as $tk) {
                $ty = (float) $tk['y'];
                $tx = (float) $tk['x'];
                $tt = trim((string) $tk['text']);
                if ($ty >= ($headerBottomY - 2.0) || $ty <= ($minPageY + 18.0) || preg_match('/^\(\d+\)$/', $tt)) {
                    continue;
                }
                $bucket = (int) round($tx);
                $xStartFreq[$bucket] = ($xStartFreq[$bucket] ?? 0) + 1;
                if (!isset($exactMinXByBucket[$bucket]) || $tx < $exactMinXByBucket[$bucket]) {
                    $exactMinXByBucket[$bucket] = $tx;
                }
            }
        }

        $colCount = count($anchorCols);
        $boundaries = [0 => 0.0];

        for ($k = 1; $k < $colCount; $k++) {
            $prevCenter = (float) $anchorCols[$k - 1]['center_x'];
            $currCenter = (float) $anchorCols[$k]['center_x'];
            $currHdrMin = (float) $anchorCols[$k]['hdr_x_min'];

            $searchMinX = $prevCenter + 12.0;
            $searchMaxX = max($currCenter, $currHdrMin) + 8.0;

            $foundLeftmostDataX = null;
            ksort($xStartFreq);
            foreach ($xStartFreq as $bucket => $freq) {
                if ($freq >= 2 && $bucket >= $searchMinX && $bucket <= $searchMaxX) {
                    $foundLeftmostDataX = $exactMinXByBucket[$bucket] ?? (float) $bucket;
                    break;
                }
            }

            if ($foundLeftmostDataX !== null) {
                $boundaries[$k] = max($boundaries[$k - 1] + 15.0, $foundLeftmostDataX - 4.0);
            } else {
                $boundaries[$k] = ($prevCenter + $currHdrMin) / 2.0;
            }
        }
        $boundaries[$colCount] = 9999.0;

        $finalSchema = [];
        for ($k = 0; $k < $colCount; $k++) {
            $finalSchema[] = [
                'index'           => $k,
                'header'          => $anchorCols[$k]['header'],
                'canonical'       => $anchorCols[$k]['canonical'],
                'center_x'        => $anchorCols[$k]['center_x'],
                'x_min'           => round($boundaries[$k], 2),
                'x_max'           => round($boundaries[$k + 1], 2),
                'header_bottom_y' => round($headerBottomY, 2),
            ];
        }

        return $finalSchema;
    }

    /**
     * MODUL 3.1: Menempatkan Token ke Indeks Kolom Tabel (0 .. N-1) Berdasarkan Batas Koordinat X
     */
    public function assignTokensToTableColumns(array $tokens, array $tableSchema): array
    {
        $assigned = [];
        $colCount = count($tableSchema);
        if ($colCount === 0) {
            return [];
        }

        foreach ($tokens as $tk) {
            $tx = (float) ($tk['x'] ?? 0.0);
            $colIdx = $colCount - 1;
            foreach ($tableSchema as $cIdx => $colDef) {
                if ($tx >= (float) $colDef['x_min'] && $tx < (float) $colDef['x_max']) {
                    $colIdx = $cIdx;
                    break;
                }
            }
            $tk['col_index'] = $colIdx;
            $assigned[] = $tk;
        }

        return $assigned;
    }

    /**
     * MODUL 3: Mesin Rekonstruksi Tabel Presisi X-Coordinate, Multi-Line Cell Merger,
     * & Pewarisan Grup Sub-Header / Kolom Kiri Hierarkis
     */
    public function reconstructTabularPageRecords(
        array $items,
        array $tableSchema,
        ?string &$runningGroupContext = null,
        array &$runningLeftColCarry = []
    ): array {
        $colCount = count($tableSchema);
        if (empty($items) || $colCount < 2) {
            return ['rows' => [], 'group_context' => $runningGroupContext];
        }

        $yValues = array_column($items, 'y');
        $minY = min($yValues);
        $maxY = max($yValues);
        $pageHeight = max(100.0, $maxY - $minY);

        // Deteksi batas bawah header tabel pada halaman ini
        $headerBottomY = (float) ($tableSchema[0]['header_bottom_y'] ?? ($maxY - 60.0));
        foreach ($items as $tk) {
            $tt = trim((string) ($tk['text'] ?? ''));
            if (preg_match('/^\([1-9]\)$/', $tt) && $tk['y'] >= ($minY + 0.65 * $pageHeight)) {
                $headerBottomY = min($headerBottomY, (float) $tk['y']);
            }
        }

        // Deteksi nomor halaman / running footer di bagian paling bawah (3.5% bawah atau <= minY + 18pt)
        $footerTopY = $minY + min(18.0, 0.04 * $pageHeight);
        $bodyTokens = [];
        foreach ($items as $tk) {
            $ty = (float) $tk['y'];
            $tt = trim((string) $tk['text']);
            if ($ty >= ($headerBottomY - 2.0)) {
                continue;
            }
            if ($ty <= $footerTopY) {
                if (
                    preg_match('/^(?:halaman\s*|hal\.?\s*|page\s*)?\d{1,4}$/iu', $tt)
                    || preg_match('/\b(?:direktori\s+industri|direktori\s+usaha|provinsi\s+|bps\.go\.id)\b/iu', $tt)
                ) {
                    continue;
                }
            }
            if (preg_match('/^\(\d{1,2}\)$/', $tt)) {
                continue;
            }
            $bodyTokens[] = $tk;
        }

        if (empty($bodyTokens)) {
            return ['rows' => [], 'group_context' => $runningGroupContext];
        }

        // 1. Petakan setiap token ke indeks kolom 0 .. K-1 berdasarkan batas koordinat X
        $colTokens = $this->assignTokensToTableColumns($bodyTokens, $tableSchema);

        // 2. Identifikasi apakah Kolom 1 (atau Kolom 0) memiliki sub-kolom nomor urut baris di tepi kirinya
        //    Contoh: Pada kolom NAMA PERUSAHAAN [125.5, 257.8), nomor urut 1..48 berada di X ~ 129.5..131.3, sedangkan nama di X ~ 141.2
        $anchorColIdx = null;
        $anchorMaxX = null;
        for ($c = 0; $c <= min(1, $colCount - 1); $c++) {
            $cMinX = (float) $tableSchema[$c]['x_min'];
            $numTokens = [];
            $textTokens = [];
            foreach ($colTokens as $ct) {
                if ($ct['col_index'] !== $c) continue;
                $txt = trim((string) $ct['text']);
                if (preg_match('/^\d{1,4}$/', $txt) && $ct['x'] <= ($cMinX + 14.0)) {
                    $numTokens[] = $ct;
                } elseif (preg_match('/[A-Za-z]{3,}/u', $txt) && $ct['x'] > ($cMinX + 7.0)) {
                    $textTokens[] = $ct;
                }
            }
            if (count($numTokens) >= 2 && count($textTokens) >= 2) {
                $minTextX = min(array_column($textTokens, 'x'));
                $maxNumX = max(array_column($numTokens, 'x'));
                if ($minTextX > ($maxNumX + 3.0)) {
                    // Jika Kolom 1 memiliki nomor urut 1, 2, 3.. (sedangkan Kolom 0 adalah kode kecamatan 010, 020..), pilih Kolom 1 sebagai jangkar baris
                    $anchorColIdx = $c;
                    $anchorMaxX = ($maxNumX + $minTextX) / 2.0;
                }
            }
        }

        // Cek juga sub-kolom kode numerik di Kolom 0 (misal kode kecamatan 010, 020, 710 di X ~ 52.3 sebelum nama kecamatan di X ~ 66.7)
        $col0CodeMaxX = null;
        if ($anchorColIdx === 1) {
            $c0Nums = [];
            $c0Texts = [];
            foreach ($colTokens as $ct) {
                if ($ct['col_index'] !== 0) continue;
                $txt = trim((string) $ct['text']);
                if (preg_match('/^\d{2,4}$/', $txt)) {
                    $c0Nums[] = $ct['x'];
                } elseif (preg_match('/[A-Za-z]{3,}/u', $txt)) {
                    $c0Texts[] = $ct['x'];
                }
            }
            if (!empty($c0Nums) && !empty($c0Texts) && min($c0Texts) > (max($c0Nums) + 3.0)) {
                $col0CodeMaxX = (max($c0Nums) + min($c0Texts)) / 2.0;
            }
        }

        // 3. MODUL 3.2 & 3.3: Pisahkan baris sub-header grup (misal KABUPATEN CILACAP) dan kelompokkan sel multi-baris ke tiap record
        $rawRecords = $this->mergeTabularMultiLineRows(
            $colTokens,
            $colCount,
            $anchorColIdx,
            $anchorMaxX,
            $col0CodeMaxX
        );

        // 4. Pewarisan Grup Sub-Header & Carry-Forward Kolom Kiri Hierarkis
        $initialGroupContext = $runningGroupContext;
        $col0HeaderNorm = strtolower((string) ($tableSchema[0]['header'] ?? ''));
        $isCol0Region = (bool) preg_match('/\b(?:kabupaten|kota|kecamatan|wilayah|daerah|provinsi)\b/iu', $col0HeaderNorm);

        $finalRows = [];
        foreach ($rawRecords as $rec) {
            if (($rec['type'] ?? '') === 'group_banner') {
                $gText = trim((string) ($rec['text'] ?? ''));
                if ($gText !== '') {
                    $runningGroupContext = $gText;
                    if ($initialGroupContext === null) {
                        $initialGroupContext = $gText;
                    }
                    // Reset sub-wilayah/kecamatan saat kabupaten/kota baru dimulai
                    $runningLeftColCarry[0] = '';
                }
                continue;
            }

            $cells = $rec['cells'] ?? array_fill(0, $colCount, '');

            // Carry-forward kolom 0 (misal Kecamatan / Kategori Kiri)
            $c0Val = trim((string) ($cells[0] ?? ''));
            if ($isCol0Region && $c0Val !== '') {
                // Bersihkan kode numerik 2-4 digit kecamatan (misal "010 DAYEUHLUHUR" atau "CILACAP 710 SELATAN")
                $c0Val = trim((string) preg_replace('/\b\d{2,4}\b/u', ' ', $c0Val));
                $c0Val = trim((string) preg_replace('/\s+/u', ' ', $c0Val));
            }
            if ($c0Val !== '' && $c0Val !== '-' && $c0Val !== '–') {
                // Jika baris di kolom 0 sendiri adalah nama KABUPATEN/KOTA sedangkan kolom lain terisi
                $detectedGrp = $this->detectGroupContextLine($c0Val);
                if ($detectedGrp !== null && preg_match('/^(?:KABUPATEN|KOTA|PROVINSI)\b/iu', $detectedGrp)) {
                    $runningGroupContext = $detectedGrp;
                    if ($initialGroupContext === null) {
                        $initialGroupContext = $detectedGrp;
                    }
                } else {
                    $runningLeftColCarry[0] = $c0Val;
                }
            }

            if ($isCol0Region) {
                $subDist = trim((string) ($runningLeftColCarry[0] ?? ''));
                $regency = trim((string) ($runningGroupContext ?? ''));
                if ($regency !== '' && $subDist !== '' && stripos($subDist, $regency) === false) {
                    $subLabel = preg_match('/^kec(?:\.|amatan)?\b/iu', $subDist) ? $subDist : "KEC. {$subDist}";
                    $cells[0] = "{$regency} - {$subLabel}";
                } elseif ($regency !== '') {
                    $cells[0] = $regency;
                } elseif ($subDist !== '') {
                    $cells[0] = $subDist;
                }
            } else {
                if (($c0Val === '' || $c0Val === '-') && !empty($runningLeftColCarry[0])) {
                    $cells[0] = $runningLeftColCarry[0];
                }
            }

            // Jika kolom TELEPON kosong tetapi tertempel di akhir kolom ALAMAT (misal "PURWOKERTO TLP. (0281) 81268"), pisahkan otomatis
            $phoneColIdx = null;
            $addrColIdx = null;
            foreach ($tableSchema as $cIdx => $colDef) {
                if ($colDef['canonical'] === 'No. Telepon / WhatsApp') {
                    $phoneColIdx = $cIdx;
                } elseif ($colDef['canonical'] === 'Alamat Lengkap') {
                    $addrColIdx = $cIdx;
                }
            }
            if ($phoneColIdx !== null && $addrColIdx !== null) {
                $pVal = trim((string) ($cells[$phoneColIdx] ?? ''));
                $aVal = trim((string) ($cells[$addrColIdx] ?? ''));
                if (($pVal === '' || $pVal === '-') && preg_match('/^(.*?)\b(?:TLP|TELP|TELEPON|HP|WA)\.?\s*[:\.]?\s*(\(?\d{3,4}\)?[\s\-]?\d{4,10})$/iu', $aVal, $mEmbPh)) {
                    $cells[$addrColIdx] = trim($mEmbPh[1], " \t\n\r\0\x0B,.");
                    $cells[$phoneColIdx] = trim(preg_replace('/[^\d\s\-]/', '', $mEmbPh[2]));
                }
            }

            // Normalisasi sel kosong menjadi '-' dan tolak baris kosong/header/total
            $nonEmptyOtherCols = 0;
            for ($c = 0; $c < $colCount; $c++) {
                $v = trim((string) preg_replace('/\s+/u', ' ', (string) ($cells[$c] ?? '')));
                $cells[$c] = ($v !== '' && $v !== '–') ? $v : '-';
                if ($c > 0 && $cells[$c] !== '-') {
                    $nonEmptyOtherCols++;
                }
            }

            if ($nonEmptyOtherCols === 0) {
                continue;
            }

            $joinedRow = implode(' | ', $cells);
            if ($this->isTableHeaderLine($joinedRow) || $this->isStandaloneNoiseOrSummaryText($joinedRow)) {
                continue;
            }

            $finalRows[] = $cells;
        }

        return [
            'rows'          => $finalRows,
            'group_context' => $initialGroupContext ?? $runningGroupContext,
        ];
    }

    /**
     * MODUL 3.2: Penggabungan Baris Multi-Line di Dalam Satu Record Tabel (mergeTabularMultiLineRows)
     * Mengelompokkan token 1-baris, 2-baris, maupun 3-baris ke dalam record yang tepat
     * berdasarkan jangkar baris (row anchor Y) dan memisahkan baris sub-header grup (KABUPATEN/KOTA).
     */
    protected function mergeTabularMultiLineRows(
        array $colTokens,
        int $colCount,
        ?int $anchorColIdx,
        ?float $anchorMaxX,
        ?float $col0CodeMaxX
    ): array {
        if (empty($colTokens)) {
            return [];
        }

        // 1. Jika tabel memiliki jangkar nomor urut baris (misal 1, 2, ..., 48 pada kolom nama perusahaan)
        $rowAnchorYs = [];
        $nonAnchorTokens = [];

        if ($anchorColIdx !== null && $anchorMaxX !== null) {
            foreach ($colTokens as $ct) {
                $txt = trim((string) $ct['text']);
                if ($ct['col_index'] === $anchorColIdx && $ct['x'] <= $anchorMaxX && preg_match('/^\d{1,4}$/', $txt)) {
                    $rowAnchorYs[] = (float) $ct['y'];
                    continue; // Nomor urut baris sudah dicatat sebagai jangkar Y, tidak dimasukkan ke teks nama perusahaan
                }
                if ($col0CodeMaxX !== null && $ct['col_index'] === 0 && $ct['x'] <= $col0CodeMaxX && preg_match('/^\d{2,4}$/', $txt)) {
                    continue; // Kode numerik kecamatan (010, 020, 710) dibersihkan dari teks nama kecamatan
                }
                $nonAnchorTokens[] = $ct;
            }
        } else {
            $nonAnchorTokens = $colTokens;
        }

        // Deduplikasi dan urutkan rowAnchorYs dari atas ke bawah (Y terbesar ke terkecil)
        if (!empty($rowAnchorYs)) {
            rsort($rowAnchorYs);
            $uniqueAnchors = [];
            foreach ($rowAnchorYs as $ay) {
                if (empty($uniqueAnchors) || abs($ay - end($uniqueAnchors)) > 6.0) {
                    $uniqueAnchors[] = $ay;
                }
            }
            $rowAnchorYs = $uniqueAnchors;
        }

        // 2. Identifikasi token sub-header grup (misal "KABUPATEN CILACAP") yang berdiri sendiri di Kolom 0
        $groupBanners = [];
        $cellTokens = [];
        foreach ($nonAnchorTokens as $tk) {
            $txt = trim((string) $tk['text']);
            if ($tk['col_index'] === 0) {
                $grp = $this->detectGroupContextLine($txt);
                if ($grp !== null && preg_match('/^(?:KABUPATEN|KOTA|PROVINSI|SUBSEKTOR|SEKTOR|BAB|BAGIAN)\b/iu', $grp)) {
                    // Pastikan tidak ada token di kolom 1..K-1 pada garis Y yang sama (+-4.5pt)
                    $hasRightTokenOnSameY = false;
                    foreach ($nonAnchorTokens as $other) {
                        if ($other['col_index'] > 0 && abs($other['y'] - $tk['y']) <= 4.5) {
                            $hasRightTokenOnSameY = true;
                            break;
                        }
                    }
                    if (!$hasRightTokenOnSameY) {
                        $groupBanners[] = [
                            'type' => 'group_banner',
                            'y'    => (float) $tk['y'],
                            'text' => $grp,
                        ];
                        continue;
                    }
                }
            }
            $cellTokens[] = $tk;
        }

        // 3A. Jika terdapat jangkar baris ($rowAnchorYs), pasangkan setiap token sel ke jangkar baris terdekat (Voronoi Y-partitioning)
        if (!empty($rowAnchorYs)) {
            $anchorCount = count($rowAnchorYs);
            $recordBuckets = array_fill(0, $anchorCount, array_fill(0, $colCount, []));

            foreach ($cellTokens as $tk) {
                $ty = (float) $tk['y'];
                $bestAIdx = 0;
                $bestDist = PHP_FLOAT_MAX;
                foreach ($rowAnchorYs as $aIdx => $ay) {
                    $dist = abs($ty - $ay);
                    if ($dist < $bestDist) {
                        $bestDist = $dist;
                        $bestAIdx = $aIdx;
                    }
                }
                if ($bestDist <= 12.5) {
                    $cIdx = (int) $tk['col_index'];
                    $recordBuckets[$bestAIdx][$cIdx][] = $tk;
                }
            }

            $events = [];
            foreach ($groupBanners as $gb) {
                $events[] = $gb;
            }
            foreach ($rowAnchorYs as $aIdx => $ay) {
                $rowCells = array_fill(0, $colCount, '');
                for ($c = 0; $c < $colCount; $c++) {
                    $toks = $recordBuckets[$aIdx][$c];
                    if (!empty($toks)) {
                        // Urutkan token di dalam sel yang sama dari baris atas ke baris bawah (Y desc), lalu kiri ke kanan (X asc)
                        usort($toks, function ($a, $b) {
                            if (abs($a['y'] - $b['y']) > 2.2) {
                                return $b['y'] <=> $a['y'];
                            }
                            return $a['x'] <=> $b['x'];
                        });
                        $rowCells[$c] = trim(implode(' ', array_map(fn($t) => trim((string) $t['text']), $toks)));
                    }
                }
                $events[] = [
                    'type'  => 'record',
                    'y'     => $ay,
                    'cells' => $rowCells,
                ];
            }

            usort($events, fn($a, $b) => $b['y'] <=> $a['y']);
            return $events;
        }

        // 3B. Fallback untuk tabel tanpa kolom nomor urut: Y-clustering (+-4.0pt) + penggabungan baris lanjutan
        $yClusters = [];
        foreach ($cellTokens as $tk) {
            $placed = false;
            foreach ($yClusters as &$cl) {
                if (abs($tk['y'] - $cl['y_ref']) <= 4.0) {
                    $cl['items'][] = $tk;
                    $cnt = count($cl['items']);
                    $cl['y_ref'] = (($cl['y_ref'] * ($cnt - 1)) + $tk['y']) / $cnt;
                    $placed = true;
                    break;
                }
            }
            unset($cl);
            if (!$placed) {
                $yClusters[] = ['y_ref' => (float) $tk['y'], 'items' => [$tk]];
            }
        }
        usort($yClusters, fn($a, $b) => $b['y_ref'] <=> $a['y_ref']);

        $mergedRecords = [];
        foreach ($yClusters as $cl) {
            $rowCells = array_fill(0, $colCount, '');
            $filledCols = 0;
            for ($c = 0; $c < $colCount; $c++) {
                $cToks = array_values(array_filter($cl['items'], fn($t) => $t['col_index'] === $c));
                if (!empty($cToks)) {
                    usort($cToks, fn($a, $b) => $a['x'] <=> $b['x']);
                    $rowCells[$c] = trim(implode(' ', array_map(fn($t) => trim((string) $t['text']), $cToks)));
                    if ($rowCells[$c] !== '') {
                        $filledCols++;
                    }
                }
            }

            if ($filledCols <= 2 && !empty($mergedRecords)) {
                $prevIdx = count($mergedRecords) - 1;
                if (abs($mergedRecords[$prevIdx]['y'] - $cl['y_ref']) <= 16.0) {
                    for ($c = 0; $c < $colCount; $c++) {
                        if ($rowCells[$c] !== '') {
                            $mergedRecords[$prevIdx]['cells'][$c] = trim($mergedRecords[$prevIdx]['cells'][$c] . ' ' . $rowCells[$c]);
                        }
                    }
                    $mergedRecords[$prevIdx]['y'] = $cl['y_ref'];
                    continue;
                }
            }

            $mergedRecords[] = [
                'type'  => 'record',
                'y'     => $cl['y_ref'],
                'cells' => $rowCells,
            ];
        }

        $events = array_merge($groupBanners, $mergedRecords);
        usort($events, fn($a, $b) => $b['y'] <=> $a['y']);
        return $events;
    }

    /**
     * Rekonstruksi 1 halaman PDF menggunakan koordinat matriks (X, Y) dari getDataTm()
     * - Y-Axis Clustering: toleransi +-4.0 pt, diurutkan dari atas ke bawah (Y terbesar ke terkecil)
     * - X-Axis Column Delimiter: diurutkan dari kiri ke kanan (X terkecil ke terbesar), sisipkan ' | ' antar-kolom
     * - Multi-Line Cell Merging: gabungkan baris lanjutan vertikal ke sel kolom yang bersesuaian
     */
    protected function reconstructSinglePdfPageLines($page, ?array $preExtractedItems = null): array
    {
        $items = ($preExtractedItems !== null) ? $preExtractedItems : $this->extractPageCoordinateTokens($page);

        // Jika halaman memang kosong (getDataTm() berhasil dan mengembalikan 0 token), jangan panggil getText()
        if (is_array($items) && empty($items)) {
            return [];
        }

        // Fallback ke getText() (maks 12.000 karakter) HANYA jika getDataTm() gagal/exception ($items === null)
        if ($items === null) {
            $rawText = '';
            try {
                $rawText = $this->scrubUtf8String((string) @$page->getText());
                $rawText = mb_substr($rawText, 0, 12000);
            } catch (\Throwable $e) {
                $rawText = '';
            }
            return $this->normalizeFallbackPageTextLines($rawText);
        }

        // MODUL 1: Deteksi Tata Letak Multi-Kolom (Gutter Splitter)
        $columnSplit = $this->splitPageTokensIntoColumns($items);
        if (!empty($columnSplit['has_columns'])) {
            $finalPageLines = [];
            if (!empty($columnSplit['top'])) {
                $topLines = $this->clusterTokensIntoLines($columnSplit['top'], true);
                $finalPageLines = array_merge($finalPageLines, $topLines);
            }
            foreach ($columnSplit['columns'] as $colTokens) {
                if (!empty($colTokens)) {
                    $colLines = $this->clusterTokensIntoLines($colTokens, true);
                    $finalPageLines = array_merge($finalPageLines, $colLines);
                }
            }
            if (!empty($columnSplit['bottom'])) {
                $bottomLines = $this->clusterTokensIntoLines($columnSplit['bottom'], true);
                $finalPageLines = array_merge($finalPageLines, $bottomLines);
            }
            return $finalPageLines;
        }

        return $this->clusterTokensIntoLines($items);
    }

    /**
     * MODUL 1: Deteksi Otomatis Tata Letak Multi-Kolom (2-Kolom / 3-Kolom) & Gutter Splitter
     * Menganalisis distribusi koordinat X dari token teks di halaman untuk menemukan celah vertikal kosong (column gutter).
     * Jika halaman 2-kolom atau 3-kolom, memisahkan token ke dalam masing-masing kolom vertikal
     * agar Kolom 1 dibaca dari atas ke bawah sampai selesai, baru kemudian Kolom 2 dibaca dari atas ke bawah.
     */
    public function splitPageTokensIntoColumns(array $items): array
    {
        if (count($items) < 8) {
            return [
                'has_columns' => false,
                'items'       => $items,
            ];
        }

        $minX = PHP_FLOAT_MAX;
        $maxX = 0.0;
        $minY = PHP_FLOAT_MAX;
        $maxY = 0.0;

        foreach ($items as $it) {
            $x = (float) ($it['x'] ?? 0.0);
            $y = (float) ($it['y'] ?? 0.0);
            $fontSize = (float) ($it['font_size'] ?? 10.0);
            $txtLen = mb_strlen((string) ($it['text'] ?? ''));
            $tokenWidth = max(5.0, $txtLen * ($fontSize * 0.48));

            $minX = min($minX, $x);
            $maxX = max($maxX, $x + $tokenWidth);
            $minY = min($minY, $y);
            $maxY = max($maxY, $y);
        }

        $pageWidth = $maxX - $minX;
        $pageHeight = $maxY - $minY;

        if ($pageWidth < 120.0 || $pageHeight < 120.0) {
            return [
                'has_columns' => false,
                'items'       => $items,
            ];
        }

        // MODUL 1.2: Margin Header/Footer Adaptif (4% paling atas & 3.5% paling bawah)
        // Jangan pernah membuang kartu/baris data yang berada dekat tepi atas atau bawah halaman.
        // Pisahkan ke $bottomItems HANYA token nomor halaman / running footer yang sejajar Y dengan nomor halaman di 3.5% bawah.
        $topMarginY = $maxY - (0.04 * $pageHeight);
        $bottomMarginY = $minY + (0.035 * $pageHeight);
        $pageNumY = null;

        foreach ($items as $it) {
            $ty = (float) ($it['y'] ?? 0.0);
            $tt = trim((string) ($it['text'] ?? ''));
            if ($ty <= $bottomMarginY && preg_match('/^(?:halaman\s*|hal\.?\s*|page\s*)?\d{1,4}$/iu', $tt)) {
                $pageNumY = ($pageNumY === null) ? $ty : min($pageNumY, $ty);
            }
        }

        $topItems = [];
        $bottomItems = [];
        $bodyItems = [];

        foreach ($items as $it) {
            $y = (float) ($it['y'] ?? 0.0);
            $x = (float) ($it['x'] ?? 0.0);
            $fontSize = (float) ($it['font_size'] ?? 10.0);
            $tt = trim((string) ($it['text'] ?? ''));
            $txtLen = mb_strlen($tt);
            $tokenWidth = max(5.0, $txtLen * ($fontSize * 0.42));

            // Hanya pisahkan ke $bottomItems jika token berada di zona 3.5% bawah (atau <= minY + 18pt) dan merupakan nomor halaman / running footer buku (BUKAN atribut entitas)
            if (($y <= $bottomMarginY || ($pageNumY !== null && $y <= ($minY + 18.0))) && !$this->isAttributeOrContinuationLine($tt)) {
                if (
                    ($pageNumY !== null && abs($y - $pageNumY) <= 4.0)
                    || preg_match('/^(?:halaman\s*|hal\.?\s*|page\s*)?\d{1,4}$/iu', $tt)
                    || preg_match('/\b(?:DIREKTORI\s+(?:USAHA|PERUSAHAAN)|PROVINSI\s+|SUBSEKTOR\s+|bps\.go\.id)\b/iu', $tt)
                ) {
                    $bottomItems[] = $it;
                    continue;
                }
            }

            // Hanya pisahkan ke $topItems / $bottomItems jika token adalah running header/footer penuh (> 72% lebar halaman) di zona 4% atas / 3.5% bawah
            if ($tokenWidth >= 0.72 * $pageWidth && !$this->isAttributeOrContinuationLine($tt)) {
                if ($y >= $topMarginY) {
                    $topItems[] = $it;
                    continue;
                }
                if ($y <= $bottomMarginY) {
                    $bottomItems[] = $it;
                    continue;
                }
            }

            $bodyItems[] = $it;
        }

        if (count($bodyItems) < 6) {
            return [
                'has_columns' => false,
                'items'       => $items,
            ];
        }

        // Cek apakah halaman ini memiliki atribut kartu profil Key: Value (mengandung ':' seperti Telp.:, E-mail:, Kel.:, Jenis komoditas:)
        $kvColonTokenCount = 0;
        foreach ($bodyItems as $bi) {
            $bTxt = trim((string) ($bi['text'] ?? ''));
            if (str_contains($bTxt, ':') && $this->isAttributeOrContinuationLine($bTxt)) {
                $kvColonTokenCount++;
            }
        }

        // Cek apakah halaman ini adalah tabel multi-kolom horizontal reguler (HANYA jika bukan halaman kartu profil Key: Value):
        // (a) Memiliki baris nomor kolom (1), (2), (3)... yang sejajar horizontal, ATAU
        // (b) Memiliki baris header tabel horizontal >= 3 kolom di bagian atas halaman.
        if ($kvColonTokenCount < 4) {
            $colNumTokensCount = 0;
            foreach ($bodyItems as $bi) {
                $bTxt = trim((string) ($bi['text'] ?? ''));
                if (preg_match('/^\(\d{1,2}\)$/', $bTxt)) {
                    $colNumTokensCount++;
                }
            }
            if ($colNumTokensCount >= 3) {
                return [
                    'has_columns' => false,
                    'items'       => $items,
                ];
            }

            $topBandTokens = array_values(array_filter($bodyItems, fn($t) => (float) $t['y'] >= ($maxY - 0.30 * $pageHeight)));
            if (count($topBandTokens) >= 3) {
                $yBands = [];
                foreach ($topBandTokens as $tb) {
                    $placed = false;
                    foreach ($yBands as &$yb) {
                        if (abs($tb['y'] - $yb['y']) <= 8.0) {
                            $yb['items'][] = $tb;
                            $placed = true;
                            break;
                        }
                    }
                    unset($yb);
                    if (!$placed) {
                        $yBands[] = ['y' => (float) $tb['y'], 'items' => [$tb]];
                    }
                }
                foreach ($yBands as $yb) {
                    if (count($yb['items']) >= 3) {
                        usort($yb['items'], fn($a, $b) => $a['x'] <=> $b['x']);
                        $joinedHeader = implode(' | ', array_map(fn($t) => trim((string) $t['text']), $yb['items']));
                        if ($this->isTableHeaderLine($joinedHeader)) {
                            return [
                                'has_columns' => false,
                                'items'       => $items,
                            ];
                        }
                    }
                }
            }
        }

        // MODUL 1: Bimodal Margin Multi-Column Splitter (2-Kolom)
        // Hitung ulang rentang horizontal ($bodyMinX, $bodyMaxX) murni dari token isi ($bodyItems)
        // agar running footer kanan pada halaman ganjil (misal di X=525) tidak mendistorsi lebar halaman.
        $bodyMinX = PHP_FLOAT_MAX;
        $bodyMaxX = 0.0;
        foreach ($bodyItems as $bi) {
            $by = (float) ($bi['y'] ?? 0.0);
            if ($by <= ($minY + 25.0) || $by >= ($maxY - 22.0)) {
                continue;
            }
            $bx = (float) ($bi['x'] ?? 0.0);
            $bfs = (float) ($bi['font_size'] ?? 10.0);
            $bLen = mb_strlen((string) ($bi['text'] ?? ''));
            $bw = max(5.0, min(240.0, $bLen * ($bfs * 0.45)));
            $bodyMinX = min($bodyMinX, $bx);
            $bodyMaxX = max($bodyMaxX, $bx + $bw);
        }
        if ($bodyMinX < PHP_FLOAT_MAX && ($bodyMaxX - $bodyMinX) >= 120.0) {
            $minX = $bodyMinX;
            $pageWidth = min(520.0, $bodyMaxX - $bodyMinX);
        }

        // 1. Analisis koordinat awal X dari seluruh baris di area body halaman:
        //    Kelompok Kiri: X berada di rentang 0% - 25% lebar halaman
        //    Kelompok Kanan: X berada di rentang 38% - 62% lebar halaman
        $leftMarginStart  = $minX;
        $leftMarginEnd    = $minX + (0.25 * $pageWidth);
        $rightMarginStart = $minX + (0.38 * $pageWidth);
        $rightMarginEnd   = $minX + (0.62 * $pageWidth);

        $leftMarginCount = 0;
        $rightMarginCount = 0;
        $rightBucketCounts = [];

        foreach ($bodyItems as $bi) {
            $bx = (float) $bi['x'];
            $bText = trim((string) ($bi['text'] ?? ''), " \t\n\r\0\x0B:.,-–—");
            if ($bx >= $leftMarginStart && $bx <= $leftMarginEnd) {
                $leftMarginCount++;
            } elseif ($bx >= $rightMarginStart && $bx <= $rightMarginEnd && mb_strlen($bText) >= 2) {
                $rightMarginCount++;
                $bucket = (int) round($bx / 2.0) * 2;
                $rightBucketCounts[$bucket] = ($rightBucketCounts[$bucket] ?? 0) + 1;
            }
        }

        $isBimodal = ($leftMarginCount >= 4 && $rightMarginCount >= 4);
        $bestGutter = null;
        $bestScore  = -9999.0;

        // Jika bimodalitas margin jelas, kunci gutterX tepat 1.5 pt di sebelah kiri margin awal Kolom 2
        if ($isBimodal && !empty($rightBucketCounts)) {
            arsort($rightBucketCounts);
            $peakBucket = (int) array_key_first($rightBucketCounts);
            $peakCount  = $rightBucketCounts[$peakBucket] ?? 0;

            if ($peakCount >= 4) {
                $exactRightStarts = [];
                foreach ($bodyItems as $bi) {
                    $bx = (float) $bi['x'];
                    $bText = trim((string) ($bi['text'] ?? ''), " \t\n\r\0\x0B:.,-–—");
                    if (mb_strlen($bText) >= 2 && abs($bx - $peakBucket) <= 2.5) {
                        $exactRightStarts[] = $bx;
                    }
                }
                if (!empty($exactRightStarts)) {
                    $rightColEdge = min($exactRightStarts);
                    $bestGutter = $rightColEdge - 1.5;
                    $bestScore = 100.0;
                }
            }
        }

        // Fallback scan di antara 42% - 56% lebar halaman jika peak belum mengunci gutterX
        if ($bestGutter === null) {
            $searchStartX = $minX + (0.42 * $pageWidth);
            $searchEndX   = $minX + (0.56 * $pageWidth);

            for ($gx = $searchStartX; $gx <= $searchEndX; $gx += 1.0) {
                $leftStarts = [];
                $rightStarts = [];
                $overlapCount = 0;

                foreach ($bodyItems as $bi) {
                    $bx = (float) $bi['x'];
                    $bFontSize = (float) ($bi['font_size'] ?? 10.0);
                    $bWidth = max(5.0, mb_strlen((string) $bi['text']) * ($bFontSize * 0.40));

                    if ($bx < $gx) {
                        $leftStarts[] = $bx;
                    } else {
                        $rightStarts[] = $bx;
                    }

                    if ($bx <= ($gx + 1.0) && ($bx + $bWidth) >= ($gx - 1.0)) {
                        $overlapCount++;
                    }
                }

                if (count($leftStarts) >= 4 && count($rightStarts) >= 4) {
                    $gap = min($rightStarts) - max($leftStarts);
                    $score = ($gap > 2.0 ? $gap * 10.0 : ($gap > 0 ? $gap * 2.0 : -abs($gap))) - ($overlapCount * 5.0);
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestGutter = $gx;
                    }
                }
            }
        }

        // Syarat 2-Kolom: Terdeteksi bimodal atau celah pemisah memisahkan token dengan baik
        if ($bestGutter !== null && ($isBimodal || $bestScore > -10.0)) {
            $leftTokens = [];
            $rightTokens = [];
            $leftChars = 0;
            $rightChars = 0;
            $leftY = [];
            $rightY = [];

            // Pisahkan 100% token body berdasarkan X < gutterX (Kolom 1) dan X >= gutterX (Kolom 2)
            foreach ($bodyItems as $bi) {
                $bx = (float) $bi['x'];
                $len = mb_strlen((string) ($bi['text'] ?? ''));
                if ($bx < $bestGutter) {
                    $leftTokens[] = $bi;
                    $leftChars += $len;
                    $leftY[] = (float) $bi['y'];
                } else {
                    $rightTokens[] = $bi;
                    $rightChars += $len;
                    $rightY[] = (float) $bi['y'];
                }
            }

            // Validasi kedua kolom: masing-masing minimal memiliki 4 token dan 25 karakter
            if (count($leftTokens) >= 4 && count($rightTokens) >= 4 && $leftChars >= 25 && $rightChars >= 25) {
                $minLeftY = !empty($leftY) ? min($leftY) : 0;
                $maxLeftY = !empty($leftY) ? max($leftY) : 0;
                $minRightY = !empty($rightY) ? min($rightY) : 0;
                $maxRightY = !empty($rightY) ? max($rightY) : 0;

                $overlapMin = max($minLeftY, $minRightY);
                $overlapMax = min($maxLeftY, $maxRightY);
                $overlapHeight = max(0.0, $overlapMax - $overlapMin);

                if ($overlapHeight >= 20.0) {
                    return [
                        'has_columns'  => true,
                        'column_count' => 2,
                        'gutter_x'     => $bestGutter,
                        'top'          => $topItems,
                        'columns'      => [$leftTokens, $rightTokens],
                        'bottom'       => $bottomItems,
                    ];
                }
            }
        }

        // Scan deteksi 3-Kolom jika 2-kolom tidak terpenuhi
        $bodySpans = [];
        foreach ($bodyItems as $bi) {
            $bx = (float) $bi['x'];
            $bFontSize = (float) ($bi['font_size'] ?? 10.0);
            $bWidth = max(5.0, mb_strlen((string) $bi['text']) * ($bFontSize * 0.40));
            $bodySpans[] = [
                'start' => $bx,
                'end'   => $bx + $bWidth,
                'y'     => (float) $bi['y'],
                'item'  => $bi,
            ];
        }

        $g1Start = $minX + (0.22 * $pageWidth);
        $g1End = $minX + (0.44 * $pageWidth);
        $g2Start = $minX + (0.56 * $pageWidth);
        $g2End = $minX + (0.78 * $pageWidth);

        $findBestGapInRange = function(float $rangeStart, float $rangeEnd) use ($bodySpans): ?float {
            $bestStart = null;
            $bestWidth = 0.0;
            $curStart = null;
            for ($x = $rangeStart; $x <= $rangeEnd; $x += 2.0) {
                $overlaps = 0;
                foreach ($bodySpans as $sp) {
                    if ($sp['start'] <= ($x + 1.0) && $sp['end'] >= ($x - 1.0)) {
                        $overlaps++;
                    }
                }
                if ($overlaps === 0) {
                    if ($curStart === null) $curStart = $x;
                } else {
                    if ($curStart !== null) {
                        $w = $x - $curStart;
                        if ($w > $bestWidth) {
                            $bestWidth = $w;
                            $bestStart = $curStart;
                        }
                        $curStart = null;
                    }
                }
            }
            if ($curStart !== null && ($rangeEnd - $curStart) > $bestWidth) {
                $bestWidth = $rangeEnd - $curStart;
                $bestStart = $curStart;
            }
            return ($bestWidth >= 7.0 && $bestStart !== null) ? ($bestStart + ($bestWidth / 2.0)) : null;
        };

        $midGutter1 = $findBestGapInRange($g1Start, $g1End);
        $midGutter2 = $findBestGapInRange($g2Start, $g2End);

        if ($midGutter1 !== null && $midGutter2 !== null && $midGutter2 > $midGutter1) {
            $col1 = [];
            $col2 = [];
            $col3 = [];
            foreach ($bodySpans as $sp) {
                $midSpan = ($sp['start'] + $sp['end']) / 2.0;
                if ($midSpan < $midGutter1) {
                    $col1[] = $sp['item'];
                } elseif ($midSpan < $midGutter2) {
                    $col2[] = $sp['item'];
                } else {
                    $col3[] = $sp['item'];
                }
            }
            if (count($col1) >= 3 && count($col2) >= 3 && count($col3) >= 3) {
                return [
                    'has_columns'  => true,
                    'column_count' => 3,
                    'gutter_x'     => [$midGutter1, $midGutter2],
                    'top'          => $topItems,
                    'columns'      => [$col1, $col2, $col3],
                    'bottom'       => $bottomItems,
                ];
            }
        }

        return [
            'has_columns' => false,
            'items'       => $items,
        ];
    }

    /**
     * Mengelompokkan sekumpulan token koordinat (X, Y) menjadi baris-baris teks terstruktur
     * Menggunakan Y-Axis Clustering (+-4.0 pt) dan X-Axis sorting & merging.
     */
    protected function clusterTokensIntoLines(array $items, bool $isSingleCardColumn = false): array
    {
        if (empty($items)) {
            return [];
        }

        // 1. Y-Axis Clustering (Toleransi +-4.0 unit poin)
        $yClusters = [];
        foreach ($items as $it) {
            $placed = false;
            foreach ($yClusters as &$cluster) {
                if (abs($it['y'] - $cluster['y_ref']) <= 4.0) {
                    $cluster['items'][] = $it;
                    // Update rata-rata Y cluster
                    $count = count($cluster['items']);
                    $cluster['y_ref'] = (($cluster['y_ref'] * ($count - 1)) + $it['y']) / $count;
                    $placed = true;
                    break;
                }
            }
            unset($cluster);

            if (!$placed) {
                $yClusters[] = [
                    'y_ref' => $it['y'],
                    'items' => [$it],
                ];
            }
        }

        // Urutkan baris dari atas ke bawah (Y terbesar ke terkecil)
        usort($yClusters, fn($a, $b) => $b['y_ref'] <=> $a['y_ref']);

        // 2. X-Axis Column Delimiter pada setiap baris
        $structuredRows = [];
        foreach ($yClusters as $cluster) {
            $rowItems = $cluster['items'];
            usort($rowItems, fn($a, $b) => $a['x'] <=> $b['x']);

            $cells = [];
            $currentCell = null;

            foreach ($rowItems as $token) {
                $tokenText = $token['text'];
                $tokenX = $token['x'];
                $charWidth = $token['font_size'] * 0.48;

                // Jika satu token sudah membawa delimiter '|' atau tab internal, pecah menjadi beberapa sel (kecuali di dalam kolom kartu profil tunggal)
                if (!$isSingleCardColumn && (str_contains($tokenText, '|') || str_contains($tokenText, "\t") || preg_match('/\s{3,}/', $tokenText))) {
                    $subParts = $this->splitPdfTableLine($tokenText);
                    if (count($subParts) > 1) {
                        if ($currentCell !== null) {
                            $cells[] = $currentCell;
                            $currentCell = null;
                        }
                        $offsetX = $tokenX;
                        foreach ($subParts as $sp) {
                            $cells[] = [
                                'x'     => $offsetX,
                                'end_x' => $offsetX + (mb_strlen($sp) * $charWidth),
                                'text'  => $sp,
                            ];
                            $offsetX += (mb_strlen($sp) * $charWidth) + 25.0;
                        }
                        continue;
                    }
                }

                if ($currentCell === null) {
                    $currentCell = [
                        'x'     => $tokenX,
                        'end_x' => $tokenX + (mb_strlen($tokenText) * $charWidth),
                        'text'  => $tokenText,
                    ];
                } else {
                    $gap = $tokenX - $currentCell['end_x'];
                    $deltaX = $tokenX - $currentCell['x'];

                    // Jarak horizontal besar menandakan perpindahan kolom tabel (hanya untuk mode non-single-card)
                    if (!$isSingleCardColumn && ($gap > 12.0 || ($deltaX > 32.0 && $gap > 6.0))) {
                        $cells[] = $currentCell;
                        $currentCell = [
                            'x'     => $tokenX,
                            'end_x' => $tokenX + (mb_strlen($tokenText) * $charWidth),
                            'text'  => $tokenText,
                        ];
                    } else {
                        // Jika $gap < -4.0 (dua baris teks di dalam 1 blok BT..ET yang berbagi koordinat Y yang sama), pisahkan dengan spasi
                        $sep = ($gap > -1.0 || $gap < -4.0) ? ' ' : '';
                        $currentCell['text'] = trim($currentCell['text'] . $sep . $tokenText);
                        $currentCell['end_x'] = max($currentCell['end_x'], $tokenX + (mb_strlen($tokenText) * $charWidth));
                    }
                }
            }

            if ($currentCell !== null) {
                $cells[] = $currentCell;
            }

            if (!empty($cells)) {
                $structuredRows[] = [
                    'y'     => $cluster['y_ref'],
                    'cells' => $cells,
                ];
            }
        }

        // 3. Penggabungan Sel Multi-Baris (Multi-Line Cell Continuation Merging)
        $mergedRows = $isSingleCardColumn ? $structuredRows : $this->mergeMultiLinePdfTableRows($structuredRows);

        $finalLines = [];
        $joinSep = $isSingleCardColumn ? ' ' : ' | ';
        foreach ($mergedRows as $mr) {
            $cellTexts = array_map(fn($c) => trim((string) $c['text']), $mr['cells']);
            $cellTexts = array_values(array_filter($cellTexts, fn($t) => $t !== ''));
            if (!empty($cellTexts)) {
                $finalLines[] = implode($joinSep, $cellTexts);
            }
        }

        return $isSingleCardColumn ? $finalLines : $this->propagateTabularGroupColumns($finalLines);
    }

    /**
     * Menggabungkan baris lanjutan vertikal (misal alamat 2-4 baris pada sel tabel yang sama)
     * ke dalam sel kolom yang bersesuaian pada baris data sebelumnya.
     */
    protected function mergeMultiLinePdfTableRows(array $structuredRows): array
    {
        if (count($structuredRows) <= 1) {
            return $structuredRows;
        }

        // Cari X-awal rata-rata dari baris tabel utama (baris yang memiliki >= 3 kolom)
        $tableLeftX = null;
        foreach ($structuredRows as $sr) {
            if (count($sr['cells']) >= 3) {
                $firstX = $sr['cells'][0]['x'];
                $tableLeftX = ($tableLeftX === null) ? $firstX : min($tableLeftX, $firstX);
            }
        }

        $output = [];
        foreach ($structuredRows as $sr) {
            $cells = $sr['cells'];
            $cellCount = count($cells);
            $joinedText = implode(' ', array_map(fn($c) => $c['text'], $cells));

            // Jangan gabungkan jika baris ini adalah header tabel, baris total/rekap, nomor halaman, atau kop surat
            $isNonMergeableLine = $this->isStandaloneNoiseOrSummaryText($joinedText);

            if (
                !$isNonMergeableLine
                && !empty($output)
                && $cellCount <= 2
            ) {
                $prevIdx = count($output) - 1;
                $prevRow = $output[$prevIdx];
                $prevCells = $prevRow['cells'];
                $prevCount = count($prevCells);
                $prevJoined = implode(' | ', array_map(fn($c) => $c['text'], $prevCells));
                $verticalDist = abs($prevRow['y'] - $sr['y']);

                // Pastikan baris sebelumnya adalah baris data tabel (bukan header tabel dan memiliki >= 3 sel)
                $prevIsHeader = $this->isTableHeaderLine($prevJoined);
                $prevIsNoise = $this->isStandaloneNoiseOrSummaryText($prevJoined);

                if ($prevCount >= 3 && !$prevIsHeader && !$prevIsNoise && $verticalDist <= 26.0) {
                    $firstCellX = $cells[0]['x'];
                    $firstCellText = trim($cells[0]['text']);

                    // Cek apakah baris ini TIDAK diawali nomor urut baru di kolom paling kiri
                    $startsNewNumberedRow = preg_match('/^\d+[\.\)]?$/', $firstCellText)
                        && ($tableLeftX === null || abs($firstCellX - $tableLeftX) <= 18.0);

                    // Baris lanjutan sel multi-baris jika:
                    // (a) Posisi X menjorok ke kolom tengah/kanan (misal kolom Alamat), ATAU
                    // (b) Hanya terdiri dari 1 sel teks lanjutan (misal "Kel. Sukamaju, Kec. Coblong" / "Kota Bandung")
                    $isIndentedContinuation = ($tableLeftX !== null && $firstCellX > ($tableLeftX + 35.0));
                    $isSingleCellContinuation = ($cellCount === 1 && !$startsNewNumberedRow);

                    if ($isIndentedContinuation || $isSingleCellContinuation) {
                        foreach ($cells as $contCell) {
                            $targetColIdx = $prevCount - 1; // Default ke kolom paling kanan (biasanya Alamat/Deskripsi)
                            $minDist = PHP_FLOAT_MAX;

                            foreach ($prevCells as $pIdx => $pCell) {
                                $dist = abs($contCell['x'] - $pCell['x']);
                                if ($dist < $minDist) {
                                    $minDist = $dist;
                                    $targetColIdx = $pIdx;
                                }
                            }

                            // Jika sel bukan menjorok secara X (misal PDF tanpa X per kolom), gabungkan ke kolom terakhir
                            if (!$isIndentedContinuation) {
                                $targetColIdx = $prevCount - 1;
                            }

                            $output[$prevIdx]['cells'][$targetColIdx]['text'] = trim(
                                $output[$prevIdx]['cells'][$targetColIdx]['text'] . ' ' . trim($contCell['text'])
                            );
                        }
                        // Update posisi Y referensi ke baris lanjutan terbaru agar baris ke-3/ke-4 juga ikut tergabung
                        $output[$prevIdx]['y'] = $sr['y'];
                        continue;
                    }
                }
            }

            $output[] = $sr;
        }

        return $output;
    }

    /**
     * Normalisasi fallback teks halaman jika getDataTm() tidak tersedia
     */
    protected function normalizeFallbackPageTextLines(string $rawText): array
    {
        $rawText = $this->scrubUtf8String($rawText);
        $rawLines = explode("\n", str_replace(["\r\n", "\r"], "\n", $rawText));
        $normalized = [];

        foreach ($rawLines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            $parts = $this->splitPdfTableLine($trimmed);
            $lineFormatted = count($parts) > 1 ? implode(' | ', $parts) : $trimmed;

            // Cek apakah baris ini merupakan lanjutan sel multi-baris dari baris tabel sebelumnya
            if (
                count($parts) === 1
                && !empty($normalized)
                && !$this->isStandaloneNoiseOrSummaryText($trimmed)
                && !$this->isTableHeaderLine($trimmed)
            ) {
                $prevLine = $normalized[count($normalized) - 1];
                $prevParts = $this->splitPdfTableLine($prevLine);
                if (count($prevParts) >= 3 && !$this->isTableHeaderLine($prevLine) && !$this->isStandaloneNoiseOrSummaryText($prevLine)) {
                    $normalized[count($normalized) - 1] = $prevLine . ' ' . $trimmed;
                    continue;
                }
            }

            $normalized[] = $lineFormatted;
        }

        return $this->propagateTabularGroupColumns($normalized);
    }

    /**
     * Deteksi apakah sebaris teks di PDF adalah baris header tabel
     */
    public function isTableHeaderLine(string $line): bool
    {
        // Baris yang mengandung pasangan label atribut kartu profil dengan titik dua ':' (misal "Telp.:", "Kel.:", "E-mail:") BUKAN header tabel
        if (preg_match('/\b(?:Telp\.?|Faks\.?|E\-?mail|Website|Instagram|Whatsapp|Youtube|Kel\.|Kec\.|Kab\.(?:\/Kota)?|Jenis\s*komoditas)\s*:/iu', $line)) {
            return false;
        }

        $parts = $this->splitPdfTableLine($line);
        if (count($parts) < 2) {
            return false;
        }

        $matchedHeaderKeys = [];
        foreach ($parts as $p) {
            if (str_contains($p, ':')) {
                continue;
            }
            $clean = strtolower(trim(preg_replace('/[^a-zA-Z0-9\s\/\.]/', '', $p)));
            if (preg_match('/^(?:no\.?|nomor|id|kode|wilayah|daerah|nama(?:\s+usaha|\s+perusahaan|\s+pemilik|\s+entitas|\s+toko|\s+lengkap)?|usaha|perusahaan|entitas|kategori(?:\s+usaha)?|sektor|subsektor|bidang|komoditas|produk(?:\s+utama)?|kegiatan|pemilik|owner|penanggung\s*jawab|pic|telepon|telpon|telp|no\.?\s*telepon|no\.?\s*telp|no\.?\s*hp|whatsapp|wa|kontak|email|e\-mail|alamat(?:\s+lengkap|\s+usaha|\s+perusahaan)?|lokasi|kota|kabupaten(?:\/kota)?(?:\s+kecamatan)?|kecamatan|provinsi|status|deskripsi|keterangan|harga|jumlah|satuan)$/iu', $clean)) {
                $matchedHeaderKeys[$clean] = true;
            } elseif (preg_match('/\b(?:komoditas|produk\s+utama|alamat\s+perusahaan|nama\s+perusahaan|kabupaten\/kota)\b/iu', $clean)) {
                $matchedHeaderKeys[$clean] = true;
            }
        }

        $headerHits = count($matchedHeaderKeys);
        return ($headerHits >= 2 && ($headerHits / count($parts)) >= 0.35) || $headerHits >= 3;
    }

    /**
     * Deteksi apakah sebaris teks adalah kop surat, judul laporan, nomor halaman, atau baris total/rekapitulasi
     */
    public function isStandaloneNoiseOrSummaryText(string $text): bool
    {
        $clean = trim($text);
        if ($clean === '') {
            return true;
        }

        // Baris dengan pemisah '|' yang memiliki >= 3 kolom data substantif (dan bukan baris Total) BUKAN standalone noise
        $parts = $this->splitPdfTableLine($clean);
        $firstPart = strtolower(trim(preg_replace('/[^a-zA-Z0-9\s]/', '', $parts[0] ?? '')));

        // 1. Baris Ringkasan / Rekapitulasi (Total, Jumlah, Grand Total, Subtotal, Rekapitulasi)
        if (preg_match('/^(?:total|grand\s*total|sub\s*total|subtotal|jumlah(?:\s+keseluruhan|\s+total|\s+data|\s+umkm|\s+entitas)?|rekapitulasi)\b/i', $clean)) {
            return true;
        }
        if (preg_match('/^(?:total|grand\s*total|subtotal|jumlah(?:\s+keseluruhan|\s+total|\s+entitas)?|rekapitulasi)$/i', $firstPart)) {
            return true;
        }

        if (count($parts) >= 3) {
            return false;
        }

        // 2. Nomor Halaman / Footer
        if (preg_match('/^(?:halaman|page|hal\.?)\s*\d+(?:\s*(?:dari|of|\/)\s*\d+)?$/i', $clean)) {
            return true;
        }

        // 3. Kop Surat / Instansi / Judul Laporan yang berdiri sendiri (1-2 kolom tanpa struktur record)
        if (preg_match('/^(?:pemerintah\s+(?:provinsi|kabupaten|kota|daerah)|kementerian\s+|dinas\s+|badan\s+|laporan\s+|daftar\s+direktori|rekapitulasi\s+data|lampiran\s+|keputusan\s+|surat\s+)/i', $clean)) {
            return true;
        }

        return false;
    }

    /**
     * TAHAP 1 (PDF): Analisis Struktur Kolom & Definisi Entitas PDF (MODUL 1 & MODUL 2)
     */
    public function analyzePdfSource(string $pdfPath, ?string $customApiKey = null): array
    {
        if (!file_exists($pdfPath)) {
            return ['status' => 'failed', 'message' => "File PDF tidak ditemukan: {$pdfPath}"];
        }

        // Pastikan cache PDF telah dibangun untuk mendapatkan first_data_page, document_archetype, dan page_classifications
        $manifest = $this->ensurePdfPagesCached($pdfPath);
        $totalPages = max(1, (int) ($manifest['total_pages'] ?? 1));
        $firstDataPage = max(1, (int) ($manifest['first_data_page'] ?? 1));
        $documentArchetype = (string) ($manifest['document_archetype'] ?? 'profile_cards');
        $tableSchema = is_array($manifest['table_schema'] ?? null) ? $manifest['table_schema'] : [];
        $pageClassifications = is_array($manifest['page_classifications'] ?? null) ? $manifest['page_classifications'] : [];
        $categoryPageIndex = is_array($manifest['category_page_index'] ?? null) ? $manifest['category_page_index'] : [];

        // 1. MODUL 1: Multi-Record Union Schema Discovery lintas 3 Halaman Data Awal (first_data_page s.d. first_data_page + 2)
        $inspectStart = $firstDataPage;
        $inspectEnd = min($totalPages, $firstDataPage + 2);
        $reconstructed = $this->reconstructStructuredPdfPages($pdfPath, $inspectStart, $inspectEnd);

        $sampleText = $reconstructed['structured_text'];
        $rawSamplePlain = $reconstructed['plain_text'];
        $alnumCount = (int) $reconstructed['alnum_count'];
        $parserFailed = (bool) ($manifest['parser_failed'] ?? false);

        // Siapkan teks tambahan dari halaman data cache berikutnya untuk mencari contoh nilai riil non-dash (!= '-')
        // apabila suatu atribut (misal Email / Website / Media Sosial) kebetulan bernilai '-' pada 3 halaman awal
        $extendedSampleChunks = [];
        $cacheDir = (string) ($manifest['cache_dir'] ?? '');
        if ($cacheDir !== '' && is_dir($cacheDir)) {
            $maxExtPage = min($totalPages, $firstDataPage + 45);
            for ($ep = $inspectEnd + 1; $ep <= $maxExtPage; $ep++) {
                $epFile = $cacheDir . "page_{$ep}.txt";
                if (is_file($epFile)) {
                    $extendedSampleChunks[] = (string) @file_get_contents($epFile);
                }
            }
        }
        $extendedSampleText = implode("\n\n", $extendedSampleChunks);

        // Pindai himpunan gabungan (union) seluruh kolom/atribut yang ada di dokumen beserta sample riil non-dash
        $unionDiscoveredFields = $this->discoverUnionPdfFields($sampleText, $extendedSampleText);

        $detectedFilters = [];
        foreach ($categoryPageIndex as $catTitle => $pages) {
            if (empty($pages)) continue;
            $minP = min($pages);
            $maxP = max($pages);
            $pageRangeStr = ($minP === $maxP) ? "Hal. {$minP}" : "Hal. {$minP} - {$maxP}";

            $isRegion = preg_match('/^(?:KABUPATEN|KOTA|PROVINSI|WILAYAH|DAERAH)\b/i', $catTitle);
            $grpName = $isRegion ? "Wilayah / Daerah PDF" : "Kategori / Subsektor Dokumen PDF";

            $detectedFilters[] = [
                'group'       => $grpName,
                'group_name'  => $grpName,
                'param_name'  => 'pdf_category',
                'param_value' => $catTitle,
                'value'       => $catTitle,
                'label'       => "{$catTitle} ({$pageRangeStr})",
                'pages'       => $pages,
            ];
        }

        $pageUrls = [];
        for ($p = 1; $p <= $totalPages; $p++) {
            $pageUrls[] = "pdf-page://{$p}";
        }

        $defaultEntityDef = $this->buildDefaultPdfEntityDefinition($rawSamplePlain);
        $fileSize = @filesize($pdfPath) ?: 0;
        $canUseVisualNative = ($fileSize > 0 && $fileSize <= (int) (18.5 * 1024 * 1024));
        $manifestEngine = (string) ($manifest['extraction_engine'] ?? 'text_parser');
        $textLayerHealth = is_array($manifest['text_layer_health'] ?? null) ? $manifest['text_layer_health'] : [];
        $extractionEngine = ($manifestEngine === 'gemini_native_pdf' && $canUseVisualNative)
            ? 'gemini_native_pdf'
            : 'text_parser';

        // MODUL 2.1: Multi-Point Document Sampling (gabungkan sampel halaman awal data + cuplikan halaman tengah dokumen)
        $midPage = max($inspectEnd + 1, min($totalPages, (int) round($totalPages * 0.50)));
        $midSampleText = '';
        if ($midPage > $inspectEnd && $midPage <= $totalPages && $cacheDir !== '') {
            $midFile = $cacheDir . "page_{$midPage}.txt";
            if (is_file($midFile)) {
                $midRaw = trim((string) @file_get_contents($midFile));
                if ($midRaw !== '') {
                    $midSampleText = "\n\n=== SAMPEL HALAMAN TENGAH DOKUMEN (HALAMAN #{$midPage}) ===\n" . mb_substr($midRaw, 0, 3500);
                }
            }
        }
        $multiPointSampleText = $sampleText . $midSampleText;

        // 2. Jalur Visual Native PDF (jika extraction_engine === 'gemini_native_pdf' atau text-layer kosong/rusak dan ukuran file <= 18.5 MB)
        if ($extractionEngine === 'gemini_native_pdf' && $canUseVisualNative && file_exists($pdfPath)) {
            $pdfBytes = @file_get_contents($pdfPath);
            if ($pdfBytes) {
                $midRangeStart = max(1, (int) floor($totalPages * 0.25));
                $midRangeEnd = min($totalPages, max($midRangeStart + 2, (int) ceil($totalPages * 0.35)));
                $prompt = "Anda adalah pakar arsitektur data dokumen PDF berstandar enterprise.\n"
                    . "Analisis dokumen PDF ini secara mendalam melalui Multi-Point Document Sampling:\n"
                    . "- Periksa Halaman Awal (Halaman 1 s.d. " . min(5, $totalPages) . ") untuk mengenali judul dokumen dan Daftar Isi (Table of Contents).\n"
                    . "- Periksa Halaman Bagian Tengah (sekitar Halaman {$midRangeStart} s.d. {$midRangeEnd} atau Halaman {$inspectStart}-{$inspectEnd}) tempat data utama berada.\n"
                    . "1. Tentukan 'detected_category': jenis dokumen / dataset utama secara spesifik dalam Bahasa Indonesia (misal: 'Direktori Perusahaan Pertanian', 'Daftar Perusahaan Industri', 'Direktori UMKM', 'Katalog Produk').\n"
                    . "2. Tentukan 'first_data_page': nomor halaman fisik PDF (integer) tempat record/entitas data utama benar-benar dimulai (setelah sampul, kata pengantar, daftar isi, daftar tabel/gambar, dan bab narasi pendahuluan).\n"
                    . "3. Tentukan 'entity_definition': penjelasan singkat mengenai apa yang menjadi 1 baris record utama pada dokumen ini.\n"
                    . "4. Tentukan 'ai_layout_blueprint': penjelasan teknis ringkas (3-5 kalimat) hasil pengamatan Anda mengenai cara membaca 1 record pada PDF ini (misal: 'Dokumen ini berupa kartu profil 2 kolom per halaman. Setiap entitas diawali nama perusahaan dengan huruf kapital, diikuti alamat, kontak, jenis komoditas, serta sub-bagian Kantor Pusat yang harus digabungkan sebagai kolom Kantor Pusat pada entitas induknya').\n"
                    . "5. Tentukan 'detected_fields': daftar lengkap seluruh kolom/atribut yang ditemukan pada entitas data (termasuk kolom bersarang seperti Kantor Pusat jika ada di kartu profil, atau seluruh kolom header jika berbentuk tabel) beserta contoh nilai riil ('sample') yang tidak kosong (!= '-'). Abaikan kolom nomor urut murni ('No' / 'No.').\n"
                    . "DILARANG memasukkan simbol markdown (**) di dalam nilai.\n\n"
                    . "Output WAJIB JSON murni:\n"
                    . "{\n"
                    . "  \"detected_category\": \"...\",\n"
                    . "  \"first_data_page\": {$firstDataPage},\n"
                    . "  \"entity_definition\": \"...\",\n"
                    . "  \"ai_layout_blueprint\": \"...\",\n"
                    . "  \"detected_fields\": [\n"
                    . "    {\"name\": \"Nama Kolom\", \"sample\": \"Contoh Nilai Riil\"}\n"
                    . "  ]\n"
                    . "}";

                $payload = [
                    'contents' => [
                        [
                            'parts' => [
                                [
                                    'inlineData' => [
                                        'mimeType' => 'application/pdf',
                                        'data'     => base64_encode($pdfBytes),
                                    ]
                                ],
                                [
                                    'text' => $prompt
                                ]
                            ]
                        ]
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature'      => 0.1,
                    ],
                ];

                $geminiResp = $this->generateContent($payload, $customApiKey);
                if ($geminiResp['success']) {
                    $parsed = json_decode($geminiResp['text'], true);
                    if (is_array($parsed) && !empty($parsed['detected_fields'])) {
                        $validFields = [];
                        foreach ($parsed['detected_fields'] as $f) {
                            $name = $this->sanitizeCleanText($f['name'] ?? '');
                            $sample = $this->cleanAttributePrefix($this->sanitizeCleanText($f['sample'] ?? '-'));
                            if ($name !== '-' && strlen($name) > 1 && !in_array(strtolower($name), ['no', 'no.'], true)) {
                                $validFields[] = ['name' => $name, 'sample' => $sample];
                            }
                        }
                        if (!empty($validFields)) {
                            $mergedUnion = array_merge($unionDiscoveredFields, $validFields);
                            $validFields = $this->normalizeAndDeduplicateColumns($mergedUnion, $rawSamplePlain);
                            $entityDef = $this->sanitizeCleanText($parsed['entity_definition'] ?? '');
                            $aiBlueprint = $this->sanitizeCleanText($parsed['ai_layout_blueprint'] ?? '');
                            if ($aiBlueprint === '-' || mb_strlen($aiBlueprint) < 15) {
                                $aiBlueprint = $this->buildDefaultAiLayoutBlueprint($documentArchetype, $validFields, $sampleText);
                            }
                            if (!empty($parsed['first_data_page']) && is_numeric($parsed['first_data_page'])) {
                                $aiFirstPage = (int) $parsed['first_data_page'];
                                if ($aiFirstPage >= 1 && $aiFirstPage <= $totalPages && empty($textLayerHealth['is_healthy'])) {
                                    $firstDataPage = $aiFirstPage;
                                }
                            }

                            $firstRawBlock = '';
                            if (preg_match('/(=== RECORD_BLOCK #1 ===[\s\S]*?)(?:=== RECORD_BLOCK #2 ===|=== END HALAMAN|$)/', $sampleText, $mBlock)) {
                                $firstRawBlock = trim($mBlock[1]);
                            }
                            $goldenJsonRow = [];
                            foreach ($validFields as $vf) {
                                $goldenJsonRow[$vf['name']] = $this->cleanAttributePrefix($vf['sample'] ?? '-');
                            }
                            $goldenSample = [
                                'raw_block' => $firstRawBlock,
                                'json_row'  => $goldenJsonRow,
                            ];

                            return [
                                'status'               => 'success',
                                'source_type'          => 'pdf',
                                'mode'                 => 'pdf_chunk',
                                'extraction_engine'    => $extractionEngine,
                                'text_layer_health'    => $textLayerHealth,
                                'document_archetype'   => $documentArchetype,
                                'table_schema'         => $tableSchema,
                                'detected_category'    => $this->sanitizeCleanText($parsed['detected_category'] ?? 'Dokumen PDF Terstruktur'),
                                'entity_definition'    => ($entityDef !== '-' && $entityDef !== '') ? $entityDef : $defaultEntityDef,
                                'ai_layout_blueprint'  => $aiBlueprint,
                                'available_filters'    => $detectedFilters,
                                'available_dropdowns'  => [],
                                'detected_filters'     => $detectedFilters,
                                'detected_dropdowns'   => [],
                                'category_page_index'  => $categoryPageIndex,
                                'detected_fields'      => $validFields,
                                'golden_sample'        => $goldenSample,
                                'first_data_page'      => $firstDataPage,
                                'page_classifications' => $pageClassifications,
                                'page_group_contexts'  => $reconstructed['page_group_contexts'] ?? [],
                                'pending_urls'         => $pageUrls,
                                'total_items_found'    => $totalPages,
                                'total_pages'          => $totalPages,
                            ];
                        }
                    }
                }
            }
        }

        // 3. Jalur Text Parser Terstruktur (Multi-Point Sampling hasil rekonstruksi koordinat X, Y)
        if (!empty(trim($multiPointSampleText))) {
            $prompt = "Anda adalah pakar arsitektur data dokumen PDF berstandar enterprise.\n"
                . "Analisis teks Halaman {$inspectStart}-{$inspectEnd} (dimulainya data riil dokumen, halaman sebelumnya adalah sampul/daftar isi) beserta cuplikan halaman tengah yang telah direkonstruksi secara spasial di bawah ini:\n"
                . "1. Tentukan 'detected_category': jenis dokumen / dataset utama secara spesifik dalam Bahasa Indonesia (misal: 'Direktori Perusahaan Pertanian', 'Daftar Perusahaan Industri', 'Direktori UMKM', 'Katalog Produk').\n"
                . "2. Tentukan 'first_data_page': nomor halaman fisik dimulainya data riil (default: {$firstDataPage}).\n"
                . "3. Tentukan 'entity_definition': penjelasan singkat mengenai apa yang menjadi 1 baris record utama pada dokumen ini, serta bagian mana yang merupakan noise yang harus diabaikan (kop surat, judul laporan, header tabel berulang, catatan kaki, baris total).\n"
                . "4. Tentukan 'ai_layout_blueprint': penjelasan teknis ringkas (3-5 kalimat) hasil pengamatan Anda mengenai cara membaca 1 record pada PDF ini (misal: 'Dokumen ini berupa kartu profil 2 kolom per halaman. Setiap entitas diawali nama perusahaan dengan huruf kapital, diikuti alamat, kontak, jenis komoditas, serta sub-bagian Kantor Pusat yang harus digabungkan sebagai kolom Kantor Pusat pada entitas induknya').\n"
                . "5. Tentukan 'detected_fields': daftar lengkap seluruh kolom spesifik yang benar-benar ada di dalam record tabel/entitas tersebut (termasuk Kantor Pusat jika ada sub-bagian Kantor Pusat) lengkap dengan contoh nilai riil ('sample') yang tidak kosong (!= '-').\n"
                . "6. Abaikan kolom nomor urut murni ('No' / 'No.').\n"
                . "DILARANG memasukkan simbol markdown (**) di dalam nilai.\n\n"
                . "Output WAJIB JSON murni:\n"
                . "{\n"
                . "  \"detected_category\": \"...\",\n"
                . "  \"first_data_page\": {$firstDataPage},\n"
                . "  \"entity_definition\": \"...\",\n"
                . "  \"ai_layout_blueprint\": \"...\",\n"
                . "  \"detected_fields\": [\n"
                . "    {\"name\": \"Nama Kolom\", \"sample\": \"Contoh Nilai Riil\"}\n"
                . "  ]\n"
                . "}\n\nKonten Terstruktur Multi-Point Sampling (Halaman {$inspectStart}-{$inspectEnd} & Tengah):\n" . substr($multiPointSampleText, 0, 15000);

            $payload = [
                'contents' => [
                    ['parts' => [['text' => $prompt]]]
                ],
                'generationConfig' => [
                    'responseMimeType' => 'application/json',
                    'temperature'      => 0.1,
                ],
            ];

            $geminiResp = $this->generateContent($payload, $customApiKey);
            if ($geminiResp['success']) {
                $parsed = json_decode($geminiResp['text'], true);
                if (is_array($parsed) && !empty($parsed['detected_fields'])) {
                    $validFields = [];
                    foreach ($parsed['detected_fields'] as $f) {
                        $name = $this->sanitizeCleanText($f['name'] ?? '');
                        $sample = $this->cleanAttributePrefix($this->sanitizeCleanText($f['sample'] ?? '-'));
                        if ($name !== '-' && strlen($name) > 1 && !in_array(strtolower($name), ['no', 'no.'], true)) {
                            $validFields[] = ['name' => $name, 'sample' => $sample];
                        }
                    }
                    if (!empty($validFields)) {
                        // MODUL 1: Gabungkan (Union) hasil Gemini dengan discoverUnionPdfFields agar 100% kolom terdeteksi lengkap
                        $mergedUnion = array_merge($unionDiscoveredFields, $validFields);
                        $validFields = $this->normalizeAndDeduplicateColumns($mergedUnion, $rawSamplePlain);
                        $entityDef = $this->sanitizeCleanText($parsed['entity_definition'] ?? '');
                        $aiBlueprint = $this->sanitizeCleanText($parsed['ai_layout_blueprint'] ?? '');
                        if ($aiBlueprint === '-' || mb_strlen($aiBlueprint) < 15) {
                            $aiBlueprint = $this->buildDefaultAiLayoutBlueprint($documentArchetype, $validFields, $sampleText);
                        }

                        $firstRawBlock = '';
                        if (preg_match('/(=== RECORD_BLOCK #1 ===[\s\S]*?)(?:=== RECORD_BLOCK #2 ===|=== END HALAMAN|$)/', $sampleText, $mBlock)) {
                            $firstRawBlock = trim($mBlock[1]);
                        }
                        $goldenJsonRow = [];
                        foreach ($validFields as $vf) {
                            $goldenJsonRow[$vf['name']] = $this->cleanAttributePrefix($vf['sample'] ?? '-');
                        }
                        $goldenSample = [
                            'raw_block' => $firstRawBlock,
                            'json_row'  => $goldenJsonRow,
                        ];

                        return [
                            'status'               => 'success',
                            'source_type'          => 'pdf',
                            'mode'                 => 'pdf_chunk',
                            'extraction_engine'    => 'text_parser',
                            'text_layer_health'    => $textLayerHealth,
                            'document_archetype'   => $documentArchetype,
                            'table_schema'         => $tableSchema,
                            'detected_category'    => $this->sanitizeCleanText($parsed['detected_category'] ?? $this->guessPdfCategoryFromText($rawSamplePlain, $pdfPath)),
                            'entity_definition'    => ($entityDef !== '-' && $entityDef !== '') ? $entityDef : $defaultEntityDef,
                            'ai_layout_blueprint'  => $aiBlueprint,
                            'available_filters'    => $detectedFilters,
                            'available_dropdowns'  => [],
                            'detected_filters'     => $detectedFilters,
                            'detected_dropdowns'   => [],
                            'category_page_index'  => $categoryPageIndex,
                            'detected_fields'      => $validFields,
                            'golden_sample'        => $goldenSample,
                            'first_data_page'      => $firstDataPage,
                            'page_classifications' => $pageClassifications,
                            'page_group_contexts'  => $reconstructed['page_group_contexts'] ?? [],
                            'pending_urls'         => $pageUrls,
                            'total_items_found'    => $totalPages,
                            'total_pages'          => $totalPages,
                        ];
                    }
                }
            }
        }

        // 4. Fallback Heuristik Union Multi-Record PDF Lokal (100% Kolom & Contoh Nilai Riil Non-Dash)
        $sampleForHeuristic = !empty(trim($sampleText)) ? $sampleText : $rawSamplePlain;
        $heuristicFields = !empty($unionDiscoveredFields)
            ? $unionDiscoveredFields
            : $this->detectHeuristicPdfFields($sampleForHeuristic);
        $dedupedHeuristic = $this->normalizeAndDeduplicateColumns($heuristicFields, $sampleForHeuristic);
        $guessedCategory = $this->guessPdfCategoryFromText($sampleForHeuristic, $pdfPath);
        $defaultAiBlueprint = $this->buildDefaultAiLayoutBlueprint($documentArchetype, $dedupedHeuristic, $sampleText);

        $firstRawBlock = '';
        if (preg_match('/(=== RECORD_BLOCK #1 ===[\s\S]*?)(?:=== RECORD_BLOCK #2 ===|=== END HALAMAN|$)/', $sampleText, $mBlock)) {
            $firstRawBlock = trim($mBlock[1]);
        }
        $goldenJsonRow = [];
        foreach ($dedupedHeuristic as $dh) {
            $goldenJsonRow[$dh['name']] = $this->cleanAttributePrefix($dh['sample'] ?? '-');
        }
        $goldenSample = [
            'raw_block' => $firstRawBlock,
            'json_row'  => $goldenJsonRow,
        ];

        return [
            'status'               => 'success',
            'source_type'          => 'pdf',
            'mode'                 => 'pdf_chunk',
            'extraction_engine'    => $extractionEngine,
            'text_layer_health'    => $textLayerHealth,
            'document_archetype'   => $documentArchetype,
            'table_schema'         => $tableSchema,
            'detected_category'    => $guessedCategory,
            'entity_definition'    => $defaultEntityDef,
            'ai_layout_blueprint'  => $defaultAiBlueprint,
            'available_filters'    => $detectedFilters,
            'available_dropdowns'  => [],
            'detected_filters'     => $detectedFilters,
            'detected_dropdowns'   => [],
            'category_page_index'  => $categoryPageIndex,
            'detected_fields'      => $dedupedHeuristic,
            'golden_sample'        => $goldenSample,
            'first_data_page'      => $firstDataPage,
            'page_classifications' => $pageClassifications,
            'page_group_contexts'  => $reconstructed['page_group_contexts'] ?? [],
            'pending_urls'         => $pageUrls,
            'total_items_found'    => $totalPages,
            'total_pages'          => $totalPages,
        ];
    }

    /**
     * MODUL 2: Membangun Cetak Biru Tata Letak (ai_layout_blueprint) Otomatis berdasarkan Arketipe & Kolom Terdeteksi
     */
    public function buildDefaultAiLayoutBlueprint(string $documentArchetype, array $detectedFields, string $sampleText = ''): string
    {
        $colNames = [];
        foreach ($detectedFields as $df) {
            $cName = is_array($df) ? (string) ($df['name'] ?? '') : (string) $df;
            if ($cName !== '' && $cName !== '-') {
                $colNames[] = $cName;
            }
        }
        $colsJoined = !empty($colNames) ? implode(', ', $colNames) : 'Nama Usaha / Entitas, Kategori, Alamat Lengkap';
        $hasKantorPusat = in_array('Kantor Pusat', $colNames, true) || preg_match('/\bKantor\s*Pusat\s*:/iu', $sampleText);

        if ($documentArchetype === 'tabular') {
            return "Dokumen ini berbentuk tabel data mendatar/hierarkis dengan struktur kolom ({$colsJoined}) yang dipisahkan secara spasial. Setiap 1 record entitas direpresentasikan oleh 1 baris data utama beserta penggabungan teks sel multi-baris secara vertikal, dengan mewarisi konteks wilayah/grup aktif ([ACTIVE_GROUP_CONTEXT]) atau sel kolom kiri yang digabung. Halaman sampul, daftar isi, daftar tabel/gambar, header tabel berulang, dan baris rekapitulasi Total/Jumlah wajib diabaikan.";
        }

        if ($documentArchetype === 'visual_pdf') {
            return "Dokumen ini diekstrak secara visual (Native PDF Vision) dengan memetakan setiap unit entitas pada halaman data ke dalam kolom ({$colsJoined}). Setiap entitas wajib menjadi 1 baris JSON utuh dengan membersihkan label atribut dan mengabaikan halaman sampul, daftar isi, header/footer halaman, serta teks narasi.";
        }

        if ($hasKantorPusat) {
            return "Dokumen ini berupa direktori kartu profil multi-kolom (2 kolom per halaman) di mana setiap entitas dibungkus dalam 1 RECORD_BLOCK dengan atribut ({$colsJoined}). Setiap entitas diawali nama perusahaan/usaha pada Baris Utama, diikuti alamat, wilayah, kontak, jenis komoditas/usaha, serta sub-bagian Kantor Pusat. Sub-bagian Kantor Pusat tidak boleh dijadikan baris entitas baru, melainkan wajib digabungkan sebagai nilai kolom Kantor Pusat pada entitas induknya.";
        }

        return "Dokumen ini berupa direktori kartu profil multi-kolom di mana setiap entitas dibungkus dalam 1 RECORD_BLOCK dengan atribut ({$colsJoined}). Setiap entitas diawali oleh Baris Utama berupa nama usaha/entitas, diikuti baris-baris Detail berformat Key: Value untuk alamat, wilayah, kontak, dan kategori/komoditas. Setiap RECORD_BLOCK wajib diekstrak menjadi tepat 1 baris data dengan membersihkan awalan label atribut.";
    }

    /**
     * Bangun entity_definition otomatis berdasarkan struktur tabel/record di halaman sampel PDF
     */
    protected function buildDefaultPdfEntityDefinition(string $sampleText): string
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $sampleText))));
        foreach ($lines as $line) {
            if ($this->isTableHeaderLine($line)) {
                $cols = $this->splitPdfTableLine($line);
                $colList = implode(', ', $cols);
                return "Setiap 1 baris record entitas pada tabel data ({$colList}). Mengabaikan kop surat, judul dokumen, header tabel yang berulang di halaman berikutnya, nomor halaman, dan baris ringkasan Total/Jumlah.";
            }
        }
        return "Setiap 1 baris/blok record entitas terstruktur di dalam dokumen PDF. Mengabaikan kop surat, judul laporan, header berulang, catatan kaki, dan baris ringkasan Total/Jumlah.";
    }

    /**
     * Estimasi jumlah halaman PDF langsung dari byte raw jika parser gagal
     */
    protected function estimatePdfPageCountFromRawBytes(string $pdfPath): int
    {
        $raw = @file_get_contents($pdfPath);
        if (!$raw) {
            return 1;
        }
        if (preg_match_all('/\/Type\s*\/Page\b(?!s)/i', $raw, $m)) {
            return max(1, count($m[0]));
        }
        return 1;
    }

    /**
     * Tebak kategori dokumen PDF dari judul/baris awal teks atau nama file
     */
    protected function guessPdfCategoryFromText(string $text, string $pdfPath = ''): string
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
        foreach (array_slice($lines, 0, 5) as $line) {
            if (str_starts_with($line, '===')) continue;
            if (mb_strlen($line) >= 6 && mb_strlen($line) <= 75 && !str_contains($line, '|') && !str_contains($line, "\t")) {
                if (preg_match('/\b(daftar|direktori|laporan|data|katalog|rekapitulasi|inventaris|koperasi|umkm|produk|keuangan|faktur)\b/iu', $line)) {
                    return $this->sanitizeCleanText($line);
                }
            }
        }

        if (preg_match('/\bumkm\b/iu', $text)) {
            return 'Daftar Direktori UMKM';
        }
        if (preg_match('/\bkoperasi\b/iu', $text)) {
            return 'Data Koperasi';
        }
        if (preg_match('/\b(produk|harga|katalog)\b/iu', $text)) {
            return 'Katalog Produk';
        }

        $baseName = trim((string) pathinfo($pdfPath, PATHINFO_FILENAME));
        if ($baseName !== '' && !preg_match('/^\d{8}_\d{6}_[a-f0-9]+$/i', $baseName)) {
            return 'Dokumen ' . str_replace(['_', '-'], ' ', $baseName);
        }

        return 'Dokumen PDF Terstruktur';
    }

    /**
     * MODUL 1: Multi-Record Union Schema Discovery pada Tahap 1
     * Memindai seluruh blok entitas (RECORD_BLOCK) dan baris tabel lintas 3 halaman data awal (15-30+ entitas)
     * untuk mengumpulkan himpunan gabungan (union) seluruh kolom/atribut yang ada di dokumen PDF
     * walaupun nilainya '-' pada record-record awal, sekaligus mencari contoh nilai riil non-dash (!= '-')
     * dari entitas mana pun yang memilikinya.
     */
    public function discoverUnionPdfFields(string $sampleText, string $extendedSampleText = ''): array
    {
        $combinedSearchText = trim($sampleText . "\n\n" . $extendedSampleText);
        if ($combinedSearchText === '') {
            return [];
        }

        // JALUR 1: Dokumen Berformat RECORD_BLOCK (Direktori Multi-Kolom / Kartu Profil / Katalog)
        if (str_contains($sampleText, '=== RECORD_BLOCK')) {
            $hasColumn = [
                'Nama Usaha / Entitas'   => true,
                'Kategori'               => false,
                'Alamat Lengkap'         => false,
                'Wilayah'                => false,
                'No. Telepon / WhatsApp' => false,
                'Email'                  => false,
                'Website'                => false,
                'Media Sosial'           => false,
                'Kantor Pusat'           => false,
            ];
            $bestSamples = [
                'Nama Usaha / Entitas'   => '-',
                'Kategori'               => '-',
                'Alamat Lengkap'         => '-',
                'Wilayah'                => '-',
                'No. Telepon / WhatsApp' => '-',
                'Email'                  => '-',
                'Website'                => '-',
                'Media Sosial'           => '-',
                'Kantor Pusat'           => '-',
            ];
            $extraCustomCols = []; // [ canonKey => ['name' => '...', 'sample' => '...'] ]

            // Parse seluruh RECORD_BLOCK dari sampleText (3 halaman awal) + extendedSampleText (untuk mencari contoh nilai non-dash)
            $primaryBlocks = preg_split('/=== RECORD_BLOCK #\d+ ===/u', $sampleText);
            $allBlocks = preg_split('/=== RECORD_BLOCK #\d+ ===/u', $combinedSearchText);

            $activeGroupCtx = null;
            $activeSectionCtx = null;
            if (preg_match('/\[ACTIVE_GROUP_CONTEXT:\s*(.+)\]/iu', $sampleText, $mG)) {
                $activeGroupCtx = trim($mG[1]);
            }
            if (preg_match('/\[ACTIVE_SECTION_CONTEXT:\s*(.+)\]/iu', $sampleText, $mS)) {
                $activeSectionCtx = trim($mS[1]);
            }

            // Langkah 1A: Deteksi keberadaan setiap label atribut pada 3 halaman data awal (walaupun nilainya '-')
            foreach ($primaryBlocks as $pBlock) {
                $pBlock = trim((string) $pBlock);
                if ($pBlock === '') {
                    continue;
                }
                if (preg_match('/\[(?:ACTIVE_)?GROUP_CONTEXT:\s*(.+)\]/iu', $pBlock)) {
                    $hasColumn['Wilayah'] = true;
                }
                if (preg_match('/\[(?:ACTIVE_)?SECTION_CONTEXT:\s*(.+)\]/iu', $pBlock)) {
                    $hasColumn['Kategori'] = true;
                }

                $lines = array_values(array_filter(array_map('trim', explode("\n", $pBlock))));
                foreach ($lines as $bl) {
                    if (!str_starts_with($bl, '[Detail]')) {
                        continue;
                    }
                    $d = trim(substr($bl, 8));
                    if ($d === '') {
                        continue;
                    }

                    if (preg_match('/^(?:Jenis\s*komoditas(?:\s*\/\s*usaha)?|Komoditas(?:\s*\/\s*usaha)?|Kategori(?:\s+Usaha)?|Subsektor|Sektor|Bidang(?:\s+Usaha)?|Produk(?:\s+Utama)?|Kegiatan|Kelompok(?:\s+Usaha)?)\b\s*[:\.]/iu', $d)) {
                        $hasColumn['Kategori'] = true;
                    } elseif (preg_match('/^(?:Kantor\s*Pusat|Headquarter|Perusahaan\s*Induk)\b\s*[:\.]/iu', $d)) {
                        $hasColumn['Kantor Pusat'] = true;
                    } elseif (
                        preg_match('/^(?:Alamat(?:\s+Lengkap)?|Lokasi)\b\s*[:\.]/iu', $d)
                        || preg_match('/\b(?:Jl\.|Kel\.|Kec\.|Kab\.|Prov\.|(?:Jalan|Kompleks|Dusun|Desa|RT\s*\d|Kelurahan|Kecamatan|Kodepos)\b)/iu', $d)
                    ) {
                        $hasColumn['Alamat Lengkap'] = true;
                        if (preg_match('/\b(?:Kab\.?\/?Kota|Kabupaten|Kota|Kec\.|Kecamatan|Provinsi)\b/iu', $d)) {
                            $hasColumn['Wilayah'] = true;
                        }
                    } elseif (preg_match('/^(?:Telp(?:\/Fax|\.?)|Telepon|HP|Handphone|WhatsApp|WA|No\.?\s*(?:HP|Telepon|Telp|WA))\b\s*[:\.]/iu', $d)) {
                        $hasColumn['No. Telepon / WhatsApp'] = true;
                    } elseif (preg_match('/^(?:E\-?mail|Email|Surel)\b\s*[:\.]/iu', $d) || str_contains($d, '@')) {
                        $hasColumn['Email'] = true;
                    } elseif (preg_match('/^(?:Website|Situs|Web|URL)\b\s*[:\.]/iu', $d)) {
                        $hasColumn['Website'] = true;
                    } elseif (preg_match('/^(?:Instagram|IG|Youtube|Facebook|FB|Tiktok|Twitter)\b\s*[:\.]/iu', $d)) {
                        $hasColumn['Media Sosial'] = true;
                    } elseif (preg_match('/^([A-Za-z][A-Za-z0-9\s\/\.]{1,28}?)\s*:\s*(.+)$/u', $d, $mKv)) {
                        $kName = trim($mKv[1], " \t\n\r\0\x0B.,:-–—");
                        $vVal = $this->cleanAttributePrefix($mKv[2]);
                        $kLower = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $kName));
                        // Lewati Faks & Kodepos jika bagian dari alamat/kontak standar, namun simpan atribut kustom tambahan jika memiliki nilai riil non-dash
                        if (!in_array($kLower, ['no', 'nomor', 'kel', 'kelurahan', 'kec', 'kecamatan', 'kab', 'kabkota', 'kabupaten', 'kota', 'prov', 'provinsi', 'kodepos', 'kode', 'faks', 'fax', 'faksimile', 'kantorpusat'], true)) {
                            if ($vVal !== '' && $vVal !== '-' && $vVal !== '–') {
                                if (!isset($extraCustomCols[$kLower])) {
                                    $extraCustomCols[$kLower] = ['name' => $kName, 'sample' => $vVal];
                                }
                            }
                        }
                    }
                }
            }

            if ($activeGroupCtx !== null) {
                $hasColumn['Wilayah'] = true;
            }
            if ($activeSectionCtx !== null) {
                $hasColumn['Kategori'] = true;
            }

            // Langkah 1B: Pindai seluruh blok (sampleText + extendedSampleText) untuk mengisi sample nilai riil non-dash (!= '-')
            $standardCols = array_keys($hasColumn);
            $curGrp = $activeGroupCtx;
            $curSec = $activeSectionCtx;

            foreach ($allBlocks as $bContent) {
                $bContent = trim((string) $bContent);
                if ($bContent === '') {
                    continue;
                }
                if (preg_match('/\[(?:ACTIVE_)?GROUP_CONTEXT:\s*(.+)\]/iu', $bContent, $mG)) {
                    $curGrp = trim($mG[1]);
                }
                if (preg_match('/\[(?:ACTIVE_)?SECTION_CONTEXT:\s*(.+)\]/iu', $bContent, $mS)) {
                    $curSec = trim($mS[1]);
                }

                $bLines = array_values(array_filter(array_map('trim', explode("\n", $bContent))));
                $mainText = '';
                $details = [];
                foreach ($bLines as $bl) {
                    if (preg_match('/^\[Baris Utama\]\s*(.+)$/iu', $bl, $mM)) {
                        $mainText = trim($mM[1]);
                    } elseif (preg_match('/^\[Detail\]\s*(.+)$/iu', $bl, $mD)) {
                        $details[] = trim($mD[1]);
                    }
                }
                if ($mainText === '') {
                    continue;
                }

                $mapped = $this->mapEntityBlockToColumns($mainText, $details, $standardCols, $curGrp, false, $curSec);
                foreach ($standardCols as $sCol) {
                    if (($bestSamples[$sCol] === '-' || $bestSamples[$sCol] === '') && isset($mapped[$sCol])) {
                        $val = trim((string) $mapped[$sCol]);
                        if ($val !== '' && $val !== '-' && $val !== '–') {
                            $bestSamples[$sCol] = $val;
                            $hasColumn[$sCol] = true;
                        }
                    }
                }

                // Cek apakah seluruh kolom yang aktif sudah memiliki contoh nilai non-dash
                $allFound = true;
                foreach ($hasColumn as $cName => $isPresent) {
                    if ($isPresent && ($bestSamples[$cName] === '-' || $bestSamples[$cName] === '')) {
                        $allFound = false;
                        break;
                    }
                }
                if ($allFound) {
                    break;
                }
            }

            $unionResult = [];
            foreach ($hasColumn as $colName => $isPresent) {
                if ($isPresent) {
                    $unionResult[] = [
                        'name'   => $colName,
                        'sample' => $bestSamples[$colName] !== '' ? $bestSamples[$colName] : '-',
                    ];
                }
            }
            foreach ($extraCustomCols as $customField) {
                $unionResult[] = $customField;
            }

            if (count($unionResult) >= 2) {
                return $unionResult;
            }
        }

        // JALUR 2: Dokumen Berformat Tabel Spasial ('|') — Cari Header Tabel & Contoh Nilai Non-Dash Lintas Seluruh Baris
        $lines = array_values(array_filter(array_map('trim', explode("\n", $combinedSearchText))));
        $cleanLines = [];
        foreach ($lines as $l) {
            if ($l === '' || str_starts_with($l, '===') || str_starts_with($l, '[') || preg_match('/^(?:halaman|page)\s+\d+/i', $l)) {
                continue;
            }
            $cleanLines[] = $l;
        }

        foreach ($cleanLines as $idx => $line) {
            if (!$this->isTableHeaderLine($line)) {
                continue;
            }
            $headerCols = $this->splitPdfTableLine($line);
            if (count($headerCols) >= 2) {
                $colSamples = array_fill(0, count($headerCols), '-');
                for ($rIdx = $idx + 1; $rIdx < count($cleanLines); $rIdx++) {
                    $rowLine = $cleanLines[$rIdx];
                    if ($this->isTableHeaderLine($rowLine) || $this->isStandaloneNoiseOrSummaryText($rowLine)) {
                        continue;
                    }
                    $rowCells = $this->splitPdfTableLine($rowLine);
                    if (count($rowCells) < 2) {
                        continue;
                    }
                    foreach ($headerCols as $cIdx => $hName) {
                        if ($colSamples[$cIdx] === '-' && isset($rowCells[$cIdx])) {
                            $vClean = $this->sanitizeCleanText($rowCells[$cIdx]);
                            if ($vClean !== '-' && $vClean !== '–' && $vClean !== '') {
                                $colSamples[$cIdx] = $vClean;
                            }
                        }
                    }
                }

                $detected = [];
                foreach ($headerCols as $cIdx => $colName) {
                    $colClean = $this->sanitizeCleanText($colName);
                    if ($colClean === '-' || in_array(strtolower($colClean), ['no', 'no.'], true)) {
                        continue;
                    }
                    $detected[] = [
                        'name'   => $colClean,
                        'sample' => $colSamples[$cIdx] ?? '-',
                    ];
                }
                if (count($detected) >= 2) {
                    return $detected;
                }
            }
        }

        return $this->detectHeuristicPdfFields($sampleText);
    }

    /**
     * Deteksi Heuristik Struktur Kolom Tabel/Daftar dari Teks Sampel PDF
     */
    public function detectHeuristicPdfFields(string $sampleText): array
    {
        // 0. Cek format RECORD_BLOCK terstruktur menggunakan Union Schema Discovery
        if (str_contains($sampleText, '=== RECORD_BLOCK')) {
            $union = $this->discoverUnionPdfFields($sampleText);
            if (count($union) >= 2) {
                return $union;
            }
        }

        $lines = array_values(array_filter(array_map('trim', explode("\n", $sampleText))));
        $cleanLines = [];
        foreach ($lines as $l) {
            if ($l === '' || str_starts_with($l, '===') || preg_match('/^(?:halaman|page)\s+\d+/i', $l)) {
                continue;
            }
            $cleanLines[] = $l;
        }

        // 1. Cek format Tabel (dipisahkan oleh '|', '\t', ';', atau >= 2 spasi)
        foreach ($cleanLines as $idx => $line) {
            $cols = $this->splitPdfTableLine($line);
            if (count($cols) >= 3) {
                // Pastikan baris ini tampak seperti header tabel (bukan nomor baris data murni)
                $headerMatches = 0;
                foreach ($cols as $c) {
                    if (preg_match('/^(?:no\.?|nama[\s\w\/]*|usaha|perusahaan|entitas|kategori|sektor|pemilik|owner|alamat[\s\w]*|telepon|telp|telpon|whatsapp|wa|no\.?\s*hp|email|e-mail|status|kota|provinsi|jabatan|harga|jumlah|keterangan|deskripsi)$/iu', trim($c))) {
                        $headerMatches++;
                    }
                }
                if ($headerMatches >= 2) {
                    $sampleValues = [];
                    // Cari baris data pertama setelah header
                    for ($nextIdx = $idx + 1; $nextIdx < count($cleanLines); $nextIdx++) {
                        $nextCols = $this->splitPdfTableLine($cleanLines[$nextIdx]);
                        if (count($nextCols) >= count($cols) - 1) {
                            $sampleValues = $nextCols;
                            break;
                        }
                    }

                    $detected = [];
                    foreach ($cols as $cIdx => $colName) {
                        $colClean = $this->sanitizeCleanText($colName);
                        if ($colClean === '-' || in_array(strtolower($colClean), ['no', 'no.'], true)) {
                            continue;
                        }
                        $sampleVal = isset($sampleValues[$cIdx]) ? $this->sanitizeCleanText($sampleValues[$cIdx]) : '-';
                        $detected[] = [
                            'name'   => $colClean,
                            'sample' => $sampleVal,
                        ];
                    }
                    if (count($detected) >= 2) {
                        return $detected;
                    }
                }
            }
        }

        // 2. Cek format Key : Value (misal laporan profil/direktori)
        $kvMap = [];
        foreach ($cleanLines as $line) {
            if (preg_match('/^([A-Za-z][A-Za-z0-9\s\/\.]{1,28})\s*:\s*(.+)$/u', $line, $m)) {
                $key = $this->sanitizeCleanText($m[1]);
                $val = $this->sanitizeCleanText($m[2]);
                if ($key !== '-' && !in_array(strtolower($key), ['no', 'no.', 'halaman', 'page'], true) && !isset($kvMap[$key])) {
                    $kvMap[$key] = ['name' => $key, 'sample' => $val];
                }
            }
        }
        if (count($kvMap) >= 2) {
            return array_values($kvMap);
        }

        // 3. Default fallback
        return [
            ['name' => 'Nama Usaha / Entitas', 'sample' => 'Contoh Entitas 1'],
            ['name' => 'Kategori', 'sample' => 'Umum'],
            ['name' => 'No. Telepon / WhatsApp', 'sample' => '-'],
            ['name' => 'Alamat Lengkap', 'sample' => '-'],
        ];
    }

    /**
     * Helper pemecah baris tabel PDF berdasarkan delimiter '|', '\t', ';', atau >= 2 spasi
     */
    public function splitPdfTableLine(string $line): array
    {
        $trimmed = trim($line);
        if ($trimmed === '') {
            return [];
        }
        if (str_contains($trimmed, '|')) {
            $parts = array_map('trim', explode('|', trim($trimmed, '| ')));
            return array_values(array_filter($parts, fn($p) => $p !== ''));
        }
        if (str_contains($trimmed, "\t")) {
            $parts = array_map('trim', explode("\t", $trimmed));
            return array_values(array_filter($parts, fn($p) => $p !== ''));
        }
        if (substr_count($trimmed, ';') >= 2) {
            $parts = array_map('trim', explode(';', $trimmed));
            return array_values(array_filter($parts, fn($p) => $p !== ''));
        }
        if (preg_match('/\s{2,}/', $trimmed)) {
            $parts = array_map('trim', preg_split('/\s{2,}/', $trimmed));
            return array_values(array_filter($parts, fn($p) => $p !== ''));
        }
        return [$trimmed];
    }

    /**
     * TAHAP 3: EKSTRAKSI BATCH HALAMAN DETAIL / DIRECT ITEMS DENGAN FUZZY KEY MAPPER
     */
    public function extractBatch(array $items, array $selectedFields, ?string $category = null, ?string $customApiKey = null): array
    {
        $this->lastError = null;
        $items = array_values(array_filter($items, 'is_array'));
        if (empty($items)) {
            return [];
        }

        $cleanCols = [];
        foreach ($selectedFields as $col) {
            $c = $this->sanitizeCleanText($col);
            if ($c !== '-' && !empty($c)) {
                $cleanCols[] = $c;
            }
        }
        if (empty($cleanCols)) {
            $cleanCols = ['Item / Nilai'];
        }

        $batchText = "";
        foreach ($items as $idx => $it) {
            $num = $idx + 1;
            $url = $it['url'] ?? '';
            $title = $it['title'] ?? '';
            $content = $it['content'] ?? '';
            $filterLabel = $it['filter_label'] ?? '';

            $batchText .= "=== ITEM #{$num} ===\n"
                . "[URL]: {$url}\n"
                . "[Judul/Nama]: {$title}\n"
                . ($filterLabel !== '' ? "[Kategori/Filter Asal]: {$filterLabel}\n" : '')
                . "[Konten Entitas]:\n{$content}\n"
                . "=== END ITEM #{$num} ===\n\n";
        }

        $colsJson = json_encode($cleanCols, JSON_UNESCAPED_UNICODE);
        $totalItems = count($items);

        $prompt = "Anda adalah mesin ekstraktor data web berpresisi tinggi.\n"
            . "Kategori Data: " . ($category ?: 'Data Terstruktur Web') . "\n"
            . "Target Kolom Terpilih: {$colsJson}\n\n"
            . "ATURAN WAJIB ISOLASI DATA (1 ITEM = TEPAT 1 OBJEK JSON):\n"
            . "Teks di bawah berisi TEPAT {$totalItems} blok entitas terpisah, diawali '=== ITEM #X ===' dan diakhiri '=== END ITEM #X ==='.\n"
            . "1. Kembalikan JSON Array datar dengan TEPAT {$totalItems} objek: [{...}, {...}, ...].\n"
            . "2. Objek ke-i HARUS TEPAT merepresentasikan entitas ITEM ke-i pada urutan yang sama.\n"
            . "3. Gunakan nama kunci persis seperti Target Kolom Terpilih di atas.\n"
            . "4. DILARANG KERAS memasukkan teks boilerplate UI navigasi, menu, footer, atau header situs sebagai nilai data!\n"
            . "5. ATURAN KONTAK: DILARANG menuliskan teks '[email protected]'. Gunakan email asli dari teks atau '[Email: ...]' yang terdeteksi, atau '-' jika tidak ada. Untuk WhatsApp / No. Telepon: ambil angka bersih dari '[WhatsApp: ...]' atau '[Telepon: ...]'.\n"
            . "6. DILARANG menggunakan sintaks markdown (**bold**, *italic*, `code`, # header) di dalam teks. Semua nilai teks harus bersih!\n"
            . "7. Jika kolom tidak ditemukan pada item tersebut, isi dengan \"-\".\n"
            . "8. JANGAN membuat objek bersarang (flat JSON only).\n\n"
            . "KONTEN ENTITAS:\n" . $batchText;

        $payload = [
            'contents' => [
                ['parts' => [['text' => $prompt]]]
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'temperature'      => 0.1,
            ],
        ];

        $geminiResp = $this->generateContent($payload, $customApiKey);

        $extractedRows = [];
        if (!empty($geminiResp['success'])) {
            $rows = $this->parseJsonRowsResilient((string) ($geminiResp['text'] ?? ''));
            $rows = array_slice($rows, 0, count($items));

            foreach ($rows as $rowIdx => $r) {
                if (is_array($r)) {
                    $itemHints = $items[$rowIdx]['hints'] ?? [];
                    $filterLabel = $items[$rowIdx]['filter_label'] ?? ($items[$rowIdx]['active_category'] ?? '');
                    $itemUrl = $items[$rowIdx]['url'] ?? '';
                    $normalized = [];
                    foreach ($cleanCols as $col) {
                        $val = $this->matchColumnValue($r, $col, $itemHints);
                        $cleanCol = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));

                        // Bind Kategori Aktif jika kolom kategori belum terisi
                        if (($val === '-' || $val === '' || $val === 'Tidak Tersedia') && !empty($filterLabel)) {
                            if (in_array($cleanCol, ['kategori', 'category', 'sektor', 'bidang', 'jenisusaha', 'bidangusaha', 'klasifikasi'], true)) {
                                $val = $filterLabel;
                            }
                        }

                        // Bind URL jika kolom URL belum terisi
                        if (($val === '-' || $val === '') && in_array($cleanCol, ['url', 'urldetail', 'link', 'tautan', 'linkdetail'], true) && !empty($itemUrl)) {
                            $val = $itemUrl;
                        }

                        $normalized[$col] = $val;
                    }
                    $extractedRows[] = $normalized;
                }
            }
        }

        // Anti-Row-Drop: Jika jumlah baris kurang atau Gemini error, gunakan PHP Local Fallback
        if (count($extractedRows) < count($items)) {
            for ($i = count($extractedRows); $i < count($items); $i++) {
                $extractedRows[] = $this->buildLocalFallbackRow($items[$i], $cleanCols);
            }
        }

        return $extractedRows;
    }

    /**
     * Fallback Ekstraktor PHP Lokal
     */
    public function buildLocalFallbackRow(array $it, array $cols): array
    {
        $hints   = is_array($it['hints'] ?? null) ? $it['hints'] : [];
        $content = (string) ($it['content'] ?? '');
        $rawTitle = $this->sanitizeCleanText($it['title'] ?? '-');
        // Bersihkan suffix nama situs setelah tanda '|' pada judul entitas (misal: "Nasi goreng aster | Data UMKM")
        if (str_contains($rawTitle, '|')) {
            $titleParts = array_map('trim', explode('|', $rawTitle));
            if (!empty($titleParts[0]) && mb_strlen($titleParts[0]) >= 2) {
                $rawTitle = $titleParts[0];
            }
        }
        $title  = $rawTitle;
        $filter = $this->sanitizeCleanText($it['filter_label'] ?? ($it['active_category'] ?? '-'));

        $email = $hints['email'] ?? null;
        if (empty($email) && preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $content, $m)) {
            $email = $m[0];
        }

        // Kumpulkan seluruh nomor telepon / WhatsApp unik pada entitas
        $phones = [];
        if (!empty($hints['whatsapp'])) {
            $p = preg_replace('/[\s\-]/', '', (string) $hints['whatsapp']);
            if ($p !== '') $phones[$p] = $p;
        }
        if (!empty($hints['phone'])) {
            $p = preg_replace('/[\s\-]/', '', (string) $hints['phone']);
            if ($p !== '') $phones[$p] = $p;
        }
        if (preg_match_all('/(?:telpon|telepon|telp|whatsapp|wa|hp|no\.?\s*hp)\s*[:\-]?\s*(\+?628[0-9\-\s]{7,13}|08[0-9\-\s]{7,13})/i', $content, $pm)) {
            foreach ($pm[1] as $rawP) {
                $p = preg_replace('/[\s\-]/', '', $rawP);
                if ($p !== '') $phones[$p] = $p;
            }
        }
        if (empty($phones) && preg_match('/(?:\+?62|0)8[0-9\-\s]{7,14}\d/', $content, $m)) {
            $p = preg_replace('/[\s\-]/', '', $m[0]);
            if ($p !== '') $phones[$p] = $p;
        }
        $phoneCombined = !empty($phones) ? implode(' / ', array_values($phones)) : null;

        // Ekstrak Nama Pemilik (hindari tertukar dengan baris "Telpon : ...")
        $owner = $hints['owner'] ?? null;
        if (empty($owner)) {
            if (preg_match('/-\s*Owner\s*([A-Z][a-zA-Z\s\.,\']{2,50})/m', $content, $om)) {
                $owner = trim($om[1]);
            } elseif (preg_match('/(?:nama\s*pemilik|pemilik\s*usaha|owner|penanggung\s*jawab|pic)\s*[:\-]\s*(?!telpon|telepon|email|mail|\d)([^\n]{3,60})/i', $content, $om)) {
                $owner = trim($om[1]);
            } elseif (preg_match('/Info\s+Usaha\s*\n+\s*([A-Z][a-zA-Z\s\.,\']{2,50})\s*\n+\s*Lihat\s+Profil/i', $content, $om)) {
                $owner = trim($om[1]);
            }
        }

        $address = $hints['address'] ?? null;
        if (empty($address)) {
            if (preg_match('/(?:alamat|address|lokasi)\s*[:\-]?\s*([^\n]{8,200})/i', $content, $m)) {
                $address = trim($m[1]);
            } elseif (preg_match('/((?:Jl\.|Jln\.|Jalan)\s[^\n]{5,200})/i', $content, $m)) {
                $address = trim($m[1]);
            }
        }

        // Ekstrak Deskripsi
        $description = null;
        if (preg_match('/Deskripsi\s+Produk\s*(?:&|dan)\s*Jasa\s*\n+\s*([^\n]{4,250})/i', $content, $dm)) {
            $description = trim($dm[1]);
        } elseif (preg_match('/(?:^|\n)Deskripsi\s*[:\-]\s*([^\n]{4,250})/i', $content, $dm)) {
            $description = trim($dm[1]);
        } elseif (preg_match('/Tentang\s+Kami\s*\n+\s*([^\n]{4,250})/i', $content, $dm)) {
            $description = trim($dm[1]);
        }

        $row = [];
        foreach ($cols as $col) {
            $c = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
            $val = '-';
            if (str_contains($c, 'email') || $c === 'mail') {
                $val = $email ?: '-';
            } elseif (str_contains($c, 'whatsapp') || str_contains($c, 'telepon') || str_contains($c, 'telpon') || str_contains($c, 'phone') || str_contains($c, 'hp') || str_contains($c, 'kontak')) {
                $val = $phoneCombined ?: '-';
            } elseif (str_contains($c, 'pemilik') || str_contains($c, 'owner') || $c === 'pic') {
                $val = $owner ?: '-';
            } elseif (str_contains($c, 'url') || str_contains($c, 'link')) {
                $val = $it['url'] ?? '-';
            } elseif (str_contains($c, 'alamat') || str_contains($c, 'lokasi') || str_contains($c, 'address')) {
                $val = $address ?: '-';
            } elseif (str_contains($c, 'deskripsi') || str_contains($c, 'keterangan')) {
                $val = $description ?: '-';
            } elseif (str_contains($c, 'kategori') || str_contains($c, 'sektor') || str_contains($c, 'bidang') || str_contains($c, 'filter') || str_contains($c, 'klasifikasi')) {
                $val = $filter;
            } elseif (str_contains($c, 'nama') || str_contains($c, 'judul') || str_contains($c, 'title') || str_contains($c, 'toko') || str_contains($c, 'usaha') || str_contains($c, 'entitas')) {
                $val = $title;
            }
            $row[$col] = $this->sanitizeCleanText($val);
        }
        return $row;
    }

    /**
     * MODUL 2: Ekstraksi Paralel Multi-Chunk via curl_multi
     * Mengirimkan hingga 3-4 chunk tugas sekaligus secara simultan ke Gemini REST API.
     * Menggunakan timeout 35s, connect timeout 10s, dan IPv4 resolution.
     */
    public function extractMultiplePdfChunksParallel(
        string $pdfPath,
        array $chunkTasks,
        array $selectedFields,
        ?string $category = null,
        ?string $customApiKey = null,
        ?string $entityDefinition = null,
        ?array $goldenSample = null,
        ?array $pageGroupContexts = null,
        ?array $selectedPdfCategories = null,
        ?string $pdfKeywordFilter = null,
        ?string $aiLayoutBlueprint = null
    ): array {
        if (!file_exists($pdfPath) || empty($chunkTasks)) {
            return [
                'chunk_results' => [],
                'all_rows'      => [],
                'total_chunks'  => 0,
            ];
        }

        $manifest = $this->ensurePdfPagesCached($pdfPath);
        $firstDataPage = max(1, (int) ($manifest['first_data_page'] ?? 1));

        $cleanCols = [];
        foreach ($selectedFields as $col) {
            $c = $this->sanitizeCleanText($col);
            if ($c !== '-' && !empty($c)) {
                $cleanCols[] = $c;
            }
        }
        if (empty($cleanCols)) {
            $cleanCols = ['Item / Nilai'];
        }

        $firstColNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) ($cleanCols[0] ?? '')));
        $noRequested = in_array($firstColNorm, ['no', 'nomor', 'id'], true);
        $colsJson = json_encode($cleanCols, JSON_UNESCAPED_UNICODE);
        $entityDefText = !empty($entityDefinition)
            ? $entityDefinition
            : "Setiap 1 baris record entitas pada tabel/daftar utama dokumen PDF.";

        if (empty($aiLayoutBlueprint)) {
            $docArchetype = (string) ($manifest['document_archetype'] ?? 'profile_cards');
            $aiLayoutBlueprint = $this->buildDefaultAiLayoutBlueprint($docArchetype, $cleanCols);
        }

        $baseInstructions = "Anda adalah mesin ekstraksi data dokumen PDF berpresisi tinggi.\n"
            . "Kategori Dokumen: " . ($category ?: 'Dokumen PDF Terstruktur') . "\n"
            . "Definisi 1 Baris Entitas (Entity Definition): {$entityDefText}\n"
            . "Target Kolom Terpilih: {$colsJson}\n\n"
            . "CETAK BIRU TATA LETAK DOKUMEN (AI LAYOUT BLUEPRINT - WAJIB DIIKUTI 100%):\n"
            . trim($aiLayoutBlueprint) . "\n\n";

        // MODUL 4: Instruksi Filter Kategori Ketat pada Prompt Gemini
        $catFilterList = [];
        if (!empty($selectedPdfCategories)) {
            foreach ($selectedPdfCategories as $sc) {
                $sc = trim((string) $sc);
                if ($sc !== '') $catFilterList[] = $sc;
            }
        }
        if (!empty($pdfKeywordFilter)) {
            $catFilterList[] = trim($pdfKeywordFilter);
        }
        $catFilterList = array_values(array_unique($catFilterList));

        if (!empty($catFilterList)) {
            $catFilterJoined = implode(', ', $catFilterList);
            $baseInstructions .= "FILTER KATEGORI AKTIF (WAJIB DIPATUHI 100%):\n"
                . "Pengguna HANYA menginginkan data yang termasuk dalam kategori/wilayah/subsektor berikut: [{$catFilterJoined}].\n"
                . "ABAIKAN DAN JANGAN EKSTRAK entitas/perusahaan yang berada di bawah judul bab/kategori lain pada halaman ini.\n"
                . "Untuk setiap entitas yang lolos filter, pastikan kolom Kategori/Subsektor/Wilayah diisi sesuai dengan kategori yang cocok tersebut.\n\n";
        }

        if (!empty($goldenSample) && !empty($goldenSample['raw_block']) && !empty($goldenSample['json_row'])) {
            $goldenRaw = trim((string) $goldenSample['raw_block']);
            $goldenJson = json_encode($goldenSample['json_row'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            $baseInstructions .= "CONTOH MAPPING GOLDEN SAMPLE (IKUTI STRUKTUR INI 100%):\n"
                . "[Input Blok Mentah]:\n{$goldenRaw}\n"
                . "[Output JSON Ideal]:\n{$goldenJson}\n\n";
        }

        $baseInstructions .= "EKSTRAKSI LENGKAP TANPA PENGECUALIAN (HIGH-RECALL):\n"
            . "Ekstrak SETIAP entitas/perusahaan/item yang ada pada halaman-halaman ini tanpa melewatkan satu pun, WALAUPUN sebagian besar kolom atributnya kosong atau bertanda '-' (misalnya tidak memiliki Email, Website, Faks, atau Telepon). Selama entitas tersebut memiliki Nama/Identitas dan minimal 1 informasi pendukung (seperti Kategori/Komoditas, Wilayah/Alamat, atau Kontak), WAJIB diekstrak menjadi 1 objek JSON lengkap dengan mengisi '-' pada kolom yang kosong.\n\n"
            . "4 ATURAN WAJIB EKSTRAKSI PDF (WAJIB DIPATUHI 100%):\n"
            . "1. 1 RECORD_BLOCK = Tepat 1 Objek JSON: Identifikasi setiap unit entitas/perusahaan/item yang berdiri sendiri pada rentang halaman target berdasarkan struktur yang sama dengan Golden Sample. Sub-bagian seperti Kantor Pusat, Cabang, atau Gudang dipetakan ke kolomnya sendiri jika diminta atau digabungkan ke detail entitas, DILARANG membuat baris entitas terpisah. Dilarang memecah satu entitas menjadi beberapa baris dan dilarang menggabungkan dua entitas berbeda menjadi satu baris.\n"
            . "2. Dilarang Keras Ekstrak Noise & Narasi: Dilarang keras mengekstrak judul dokumen, kalimat paragraf narasi/penjelasan, catatan kaki, kredit ilustrasi (seperti freepik.com), ISBN/ISSN, atau baris ringkasan Total/Jumlah.\n"
            . "3. Pembersihan Label Atribut: Hapus awalan label seperti \"Alamat :\", \"Telp :\", \"No. HP :\", \"Email :\", \"Kegiatan :\", \"Jenis komoditas/usaha :\", \"Komoditas :\", \"Pemilik :\", \"Website :\", \"Kantor Pusat :\" dari nilai sel agar kolom Excel hanya berisi data bersih (misal \"Jl. Merdeka No. 5\", BUKAN \"Alamat : Jl. Merdeka No. 5\").\n"
            . "4. Konsistensi Kolom & Prioritas Wilayah Entitas: Gunakan key persis sesuai Target Kolom Terpilih di atas dan isi \"-\" jika atribut memang tidak ada pada blok tersebut. Jika memilih kolom Wilayah / Kabupaten / Kota, UTAMAKAN mengambil nama wilayah milik entitas tersebut dari alamat/detailnya (misal 'Kab. Brebes' atau 'Kab. Semarang'). Hanya gunakan [ACTIVE_GROUP_CONTEXT] jika pada entitas tidak terdapat informasi wilayah. DILARANG memasukkan kalimat statistik, angka dalam kurung seperti '(30 unit usaha)', atau daftar gabungan beberapa kabupaten ke dalam kolom Wilayah. Kembalikan array JSON murni [ {...}, {...} ].\n";

        $apiKey = !empty($customApiKey) ? trim($customApiKey) : $this->defaultApiKey;
        $hasValidApiKey = (!empty($apiKey) && !str_contains($apiKey, 'ISI_API_KEY'));

        $chunkMeta = [];
        $curlHandles = [];
        $mh = curl_multi_init();

        foreach ($chunkTasks as $idx => $task) {
            $startPage = max(1, (int) ($task['start_page'] ?? 1));
            $endPage = max($startPage, (int) ($task['end_page'] ?? $startPage));
            $engine = (string) ($task['engine'] ?? 'text_parser');
            $chunkKey = (string) ($task['chunk_key'] ?? "pdf_{$startPage}_{$endPage}");

            // Lewati otomatis halaman sebelum first_data_page (sampul, hak cipta, TOC, narasi awal)
            if ($endPage < $firstDataPage) {
                $chunkMeta[$idx] = [
                    'task'       => $task,
                    'start_page' => $startPage,
                    'end_page'   => $endPage,
                    'chunk_key'  => $chunkKey,
                    'batch_text' => '',
                    'engine'     => $engine,
                    'active_ctx' => null,
                    'skip'       => true,
                ];
                continue;
            }

            if ($startPage < $firstDataPage) {
                $startPage = $firstDataPage;
            }

            // Selalu siapkan hasil rekonstruksi teks multi-kolom sebagai basis dan fallback lokal anti-gagal
            $reconstructed = $this->reconstructStructuredPdfPages($pdfPath, $startPage, $endPage);
            $batchText = $reconstructed['structured_text'];
            $rawPlainChunk = $reconstructed['plain_text'];
            if (empty($pageGroupContexts) && !empty($reconstructed['page_group_contexts'])) {
                $pageGroupContexts = $reconstructed['page_group_contexts'];
            }

            $alnumChunkCount = (int) preg_match_all('/[a-zA-Z0-9]/u', $rawPlainChunk);
            $useTextEngine = ($engine !== 'gemini_native_pdf') && ($alnumChunkCount >= 60) && !empty(trim($batchText));

            $chunkActiveCtx = is_array($pageGroupContexts) ? ($pageGroupContexts[$startPage] ?? ($pageGroupContexts[$startPage - 1] ?? null)) : null;
            if (empty($chunkActiveCtx) && preg_match('/\[ACTIVE_GROUP_CONTEXT:\s*(.+)\]/iu', $batchText, $mCtx)) {
                $chunkActiveCtx = trim($mCtx[1]);
            }

            $chunkMeta[$idx] = [
                'task'       => $task,
                'start_page' => $startPage,
                'end_page'   => $endPage,
                'chunk_key'  => $chunkKey,
                'batch_text' => $batchText,
                'engine'     => $engine,
                'active_ctx' => $chunkActiveCtx,
            ];

            if (!$hasValidApiKey) {
                continue;
            }

            $payload = null;
            if ($useTextEngine) {
                $ctxPromptNote = !empty($chunkActiveCtx) ? "\n[ACTIVE_GROUP_CONTEXT HALAMAN {$startPage}]: {$chunkActiveCtx}\n" : "\n";
                $prompt = $baseInstructions . $ctxPromptNote . "KONTEN TERSTRUKTUR HALAMAN {$startPage} SAMPAI {$endPage} (Pemisah Kolom ' | '):\n" . substr($batchText, 0, 32000);
                $payload = [
                    'contents' => [
                        ['parts' => [['text' => $prompt]]]
                    ],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'temperature'      => 0.1,
                        'maxOutputTokens'  => 8192,
                    ],
                ];
            } else {
                $fileSize = @filesize($pdfPath) ?: 0;
                if ($fileSize > 0 && $fileSize <= 18 * 1024 * 1024) {
                    $pdfBytes = @file_get_contents($pdfPath);
                    if ($pdfBytes) {
                        $visionPrompt = $baseInstructions
                            . (!empty($chunkActiveCtx) ? "\n[ACTIVE_GROUP_CONTEXT HALAMAN {$startPage}]: {$chunkActiveCtx}\n" : "\n")
                            . "INSTRUKSI KHUSUS NATIVE PDF VISION:\n"
                            . "Fokus HANYA pada HALAMAN {$startPage} sampai HALAMAN {$endPage} dari dokumen PDF ini.\n"
                            . "Jika halaman memiliki tata letak multi-kolom (kolom kiri dan kolom kanan), baca kolom kiri dari atas ke bawah terlebih dahulu, baru kemudian baca kolom kanan dari atas ke bawah. DILARANG mencampur teks kolom kiri dan kanan pada satu entitas.\n"
                            . "Ekstrak seluruh baris data/record terstruktur yang ada pada rentang halaman tersebut ke dalam array JSON sesuai persis daftar kolom yang diminta.";
                        $payload = [
                            'contents' => [
                                [
                                    'parts' => [
                                        ['inlineData' => ['mimeType' => 'application/pdf', 'data' => base64_encode($pdfBytes)]],
                                        ['text' => $visionPrompt]
                                    ]
                                ]
                            ],
                            'generationConfig' => [
                                'responseMimeType' => 'application/json',
                                'temperature'      => 0.1,
                                'maxOutputTokens'  => 8192,
                            ],
                        ];
                    }
                }
            }

            if ($payload !== null) {
                $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_IGNORE);
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent?key=" . urlencode($apiKey);

                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => $jsonPayload,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER     => [
                        'Content-Type: application/json',
                        'Accept: application/json',
                    ],
                    CURLOPT_CONNECTTIMEOUT => 10,
                    CURLOPT_TIMEOUT        => 35,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => 0,
                    CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                ]);

                curl_multi_add_handle($mh, $ch);
                $curlHandles[$idx] = $ch;
            }
        }

        // Eksekusi seluruh request Gemini secara paralel via curl_multi
        if (!empty($curlHandles)) {
            $active = null;
            do {
                $mrc = curl_multi_exec($mh, $active);
            } while ($mrc === CURLM_CALL_MULTI_PERFORM);

            while ($active && $mrc === CURLM_OK) {
                if (curl_multi_select($mh, 0.5) !== -1) {
                    do {
                        $mrc = curl_multi_exec($mh, $active);
                    } while ($mrc === CURLM_CALL_MULTI_PERFORM);
                }
            }
        }

        $chunkResults = [];
        $allExtractedRows = [];

        foreach ($chunkTasks as $idx => $task) {
            $meta = $chunkMeta[$idx];
            if (!empty($meta['skip'])) {
                $chunkResults[$idx] = [
                    'chunk_key'  => $meta['chunk_key'],
                    'start_page' => $meta['start_page'],
                    'end_page'   => $meta['end_page'],
                    'task'       => $meta['task'],
                    'rows'       => [],
                ];
                continue;
            }

            $ch = $curlHandles[$idx] ?? null;
            $rawResponse = '';
            $httpCode = 0;

            if ($ch !== null) {
                $rawResponse = (string) curl_multi_getcontent($ch);
                $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
            }

            $extractedChunkRows = [];

            if ($httpCode === 200 && !empty($rawResponse)) {
                $decoded = json_decode($rawResponse, true);
                $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? '';
                $rows = $this->parseJsonRowsResilient($text);

                foreach ($rows as $r) {
                    if (!is_array($r) || empty($r)) continue;
                    $cleanRow = [];
                    foreach ($cleanCols as $cIdx => $col) {
                        $val = $this->matchColumnValue($r, $col, []);
                        $val = trim(str_replace(' | ', ' ', (string) $val), " \t\n\r\0\x0B|");
                        if ($cIdx === 0 && !$noRequested) {
                            $val = preg_replace('/^\d+[\.\)]\s+/', '', $val);
                        }
                        $cleanedVal = $this->cleanAttributePrefix($val);
                        $colNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
                        if (($cleanedVal === '-' || $cleanedVal === '') && in_array($colNorm, ['wilayah', 'kabupaten', 'kota', 'provinsi', 'daerah'], true)) {
                            if (!empty($meta['active_ctx'])) {
                                $cleanedVal = $meta['active_ctx'];
                            }
                        }
                        $cleanRow[$col] = ($cleanedVal !== '' && $cleanedVal !== null) ? $this->sanitizeCleanText($cleanedVal) : '-';
                    }
                    if (!$this->isRepeatedPdfHeaderRow($cleanRow, $cleanCols) && !$this->isPdfSummaryOrNoiseRow($cleanRow)) {
                        $extractedChunkRows[] = $cleanRow;
                    }
                }
            }

            // MODUL 4.1: Zero-Drop 1-to-1 Verification antara RECORD_BLOCK Input dan Output JSON
            // Selalu bandingkan setiap RECORD_BLOCK pada halaman dengan hasil Gemini agar 0 entitas terlewat
            // dan seluruh atribut (Alamat Lengkap, No. Telepon / WhatsApp, Kategori, Wilayah, Media Sosial) terisi lengkap.
            if (!empty(trim($meta['batch_text']))) {
                $localFallbackRows = $this->buildLocalPdfFallbackRows(
                    $meta['batch_text'],
                    $cleanCols,
                    range($meta['start_page'], $meta['end_page']),
                    $meta['active_ctx'],
                    $selectedPdfCategories,
                    $pdfKeywordFilter
                );

                if (empty($extractedChunkRows)) {
                    $extractedChunkRows = $localFallbackRows;
                } elseif (!empty($localFallbackRows)) {
                    $primaryCol = $cleanCols[0] ?? 'Nama Usaha / Entitas';
                    foreach ($cleanCols as $cc) {
                        $ccNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $cc));
                        if (in_array($ccNorm, ['nama', 'namausaha', 'namaperusahaan', 'namaentitas', 'namausahaentitas', 'namatoko', 'namalembaga', 'judul'], true)) {
                            $primaryCol = $cc;
                            break;
                        }
                    }

                    $usedGeminiIndices = [];
                    $mergedChunkRows = [];

                    foreach ($localFallbackRows as $lIdx => $lRow) {
                        $lName = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) ($lRow[$primaryCol] ?? '')));
                        $matchedGIdx = null;

                        // 1. Cek kecocokan pada posisi urutan yang sama terlebih dahulu
                        if (isset($extractedChunkRows[$lIdx]) && !isset($usedGeminiIndices[$lIdx])) {
                            $gNamePos = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) ($extractedChunkRows[$lIdx][$primaryCol] ?? '')));
                            if ($lName !== '' && ($gNamePos === $lName || str_contains($gNamePos, $lName) || str_contains($lName, $gNamePos))) {
                                $matchedGIdx = $lIdx;
                            }
                        }

                        // 2. Jika tidak cocok di posisi yang sama, cari di antara baris Gemini yang belum terpakai
                        if ($matchedGIdx === null && $lName !== '') {
                            foreach ($extractedChunkRows as $gIdx => $gRowCand) {
                                if (isset($usedGeminiIndices[$gIdx])) {
                                    continue;
                                }
                                $gName = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', (string) ($gRowCand[$primaryCol] ?? '')));
                                if ($gName === $lName) {
                                    $matchedGIdx = $gIdx;
                                    break;
                                }
                            }
                        }

                        if ($matchedGIdx !== null) {
                            $usedGeminiIndices[$matchedGIdx] = true;
                            $gRow = $extractedChunkRows[$matchedGIdx];
                            foreach ($cleanCols as $cc) {
                                $gVal = trim((string) ($gRow[$cc] ?? '-'));
                                $lVal = trim((string) ($lRow[$cc] ?? '-'));
                                if (($gVal === '' || $gVal === '-' || $gVal === '–') && $lVal !== '' && $lVal !== '-' && $lVal !== '–') {
                                    $gRow[$cc] = $lVal;
                                }
                            }
                            $mergedChunkRows[] = $gRow;
                        } else {
                            // RECORD_BLOCK ini terlewat oleh Gemini -> masukkan hasil mapEntityBlockToColumns lokal secara utuh
                            $mergedChunkRows[] = $lRow;
                        }
                    }

                    // Jika bukan mode RECORD_BLOCK (misal mode tabel atau vision murni) dan Gemini menemukan baris tambahan
                    if (!str_contains($meta['batch_text'], '=== RECORD_BLOCK')) {
                        foreach ($extractedChunkRows as $gIdx => $gRow) {
                            if (!isset($usedGeminiIndices[$gIdx])) {
                                $mergedChunkRows[] = $gRow;
                            }
                        }
                    }

                    $extractedChunkRows = $mergedChunkRows;
                }
            }

            // MODUL 3.2: Auto-Vision Rescue (Jika chunk text_parser menghasilkan 0 baris & ukuran file <= 18.5 MB,
            // otomatis ulangi ekstraksi chunk tersebut melalui gemini_native_pdf sebelum menyimpan hasil batch)
            if (empty($extractedChunkRows) && ($meta['engine'] ?? 'text_parser') !== 'gemini_native_pdf' && $hasValidApiKey) {
                $fSize = @filesize($pdfPath) ?: 0;
                if ($fSize > 0 && $fSize <= (int) (18.5 * 1024 * 1024)) {
                    $pdfRawBytes = @file_get_contents($pdfPath);
                    if ($pdfRawBytes) {
                        $visionPrompt = $baseInstructions
                            . "\nFOKUS RENTANG HALAMAN (AUTO-VISION RESCUE): Ekstrak SELURUH baris data / entitas yang terdapat pada Halaman {$meta['start_page']} sampai Halaman {$meta['end_page']} dari dokumen PDF terlampir.\n";
                        if (!empty($meta['active_ctx'])) {
                            $visionPrompt .= "Konteks Grup/Wilayah Aktif dari Halaman Sebelumnya: [{$meta['active_ctx']}]\n";
                        }
                        $visionPrompt .= "Kembalikan JSON Array murni [ {...}, {...} ].";

                        $visionPayload = [
                            'contents' => [
                                [
                                    'parts' => [
                                        [
                                            'inlineData' => [
                                                'mimeType' => 'application/pdf',
                                                'data'     => base64_encode($pdfRawBytes),
                                            ],
                                        ],
                                        ['text' => $visionPrompt],
                                    ],
                                ],
                            ],
                            'generationConfig' => [
                                'responseMimeType' => 'application/json',
                                'temperature'      => 0.1,
                            ],
                        ];

                        $vResp = $this->generateContent($visionPayload, $customApiKey);
                        if (!empty($vResp['success'])) {
                            $vRows = $this->parseJsonRowsResilient((string) ($vResp['text'] ?? ''));
                            foreach ($vRows as $vr) {
                                if (!is_array($vr) || empty($vr)) continue;
                                $cleanRow = [];
                                foreach ($cleanCols as $cIdx => $col) {
                                    $val = $this->matchColumnValue($vr, $col, []);
                                    $val = trim(str_replace(' | ', ' ', (string) $val), " \t\n\r\0\x0B|");
                                    if ($cIdx === 0 && !$noRequested) {
                                        $val = preg_replace('/^\d+[\.\)]\s+/', '', $val);
                                    }
                                    $cleanedVal = $this->cleanAttributePrefix($val);
                                    $colNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
                                    if (($cleanedVal === '-' || $cleanedVal === '') && in_array($colNorm, ['wilayah', 'kabupaten', 'kota', 'provinsi', 'daerah'], true)) {
                                        if (!empty($meta['active_ctx'])) {
                                            $cleanedVal = $meta['active_ctx'];
                                        }
                                    }
                                    $cleanRow[$col] = ($cleanedVal !== '' && $cleanedVal !== null) ? $this->sanitizeCleanText($cleanedVal) : '-';
                                }
                                if (!$this->isRepeatedPdfHeaderRow($cleanRow, $cleanCols) && !$this->isPdfSummaryOrNoiseRow($cleanRow)) {
                                    $extractedChunkRows[] = $cleanRow;
                                }
                            }
                        }
                    }
                }
            }

            $chunkResults[$idx] = [
                'chunk_key'  => $meta['chunk_key'],
                'start_page' => $meta['start_page'],
                'end_page'   => $meta['end_page'],
                'task'       => $meta['task'],
                'rows'       => $extractedChunkRows,
            ];

            foreach ($extractedChunkRows as $er) {
                $allExtractedRows[] = $er;
            }
        }

        curl_multi_close($mh);

        return [
            'chunk_results' => $chunkResults,
            'all_rows'      => $allExtractedRows,
            'total_chunks'  => count($chunkTasks),
        ];
    }

    /**
     * MODUL 3: Ekstraksi Terisolasi Per Halaman (Single Chunk Wrapper)
     */
    public function extractPdfChunk(
        string $pdfPath,
        int $startPage,
        int $endPage,
        array $selectedFields,
        ?string $category = null,
        string $engine = 'text_parser',
        ?string $customApiKey = null,
        ?string $entityDefinition = null,
        ?array $goldenSample = null,
        ?array $pageGroupContexts = null,
        ?array $selectedPdfCategories = null,
        ?string $pdfKeywordFilter = null,
        ?string $aiLayoutBlueprint = null
    ): array {
        $singleTask = [
            'type'       => 'pdf_chunk',
            'start_page' => $startPage,
            'end_page'   => $endPage,
            'engine'     => $engine,
            'chunk_key'  => "pdf_{$startPage}_{$endPage}",
        ];
        $res = $this->extractMultiplePdfChunksParallel(
            $pdfPath,
            [$singleTask],
            $selectedFields,
            $category,
            $customApiKey,
            $entityDefinition,
            $goldenSample,
            $pageGroupContexts,
            $selectedPdfCategories,
            $pdfKeywordFilter,
            $aiLayoutBlueprint
        );
        return $res['all_rows'] ?? [];
    }

    /**
     * Deteksi apakah sebuah row hasil ekstraksi PDF merupakan baris ringkasan (Total / Jumlah / Rekapitulasi) atau kop surat
     */
    public function isPdfSummaryOrNoiseRow(array $row): bool
    {
        if (empty($row)) {
            return true;
        }

        $nonEmptyValues = [];
        foreach ($row as $v) {
            $s = trim((string) $v);
            if ($s !== '' && $s !== '-') {
                $nonEmptyValues[] = $s;
            }
        }

        if (empty($nonEmptyValues)) {
            return true;
        }

        $firstVal = $nonEmptyValues[0];
        $joinedVals = implode(' ', $nonEmptyValues);

        if (preg_match('/^(?:total|grand\s*total|sub\s*total|subtotal|jumlah(?:\s+keseluruhan|\s+total|\s+data|\s+umkm|\s+entitas)?|rekapitulasi)\b/i', $firstVal)) {
            return true;
        }
        if (preg_match('/^(?:total|grand\s*total|subtotal|jumlah)\s*[:=]\s*\d+/i', $joinedVals)) {
            return true;
        }
        if (preg_match('/^(?:halaman|page)\s*\d+(?:\s*(?:dari|of)\s*\d+)?$/i', $joinedVals)) {
            return true;
        }

        return false;
    }

    /**
     * Backward-compatibility wrapper untuk extractPdfBatch()
     */
    public function extractPdfBatch(string $pdfPath, array $pageUrls, array $selectedFields, ?string $category = null, ?string $customApiKey = null): array
    {
        if (empty($pageUrls) || !file_exists($pdfPath)) {
            return [];
        }

        $targetPageNumbers = [];
        foreach ($pageUrls as $pu) {
            if (preg_match('/pdf-(?:page|chunk):\/\/(\d+)(?:-(\d+))?/', (string) $pu, $m)) {
                $s = (int) $m[1];
                $e = !empty($m[2]) ? (int) $m[2] : $s;
                for ($p = $s; $p <= $e; $p++) {
                    $targetPageNumbers[] = $p;
                }
            } elseif (is_numeric($pu)) {
                $targetPageNumbers[] = (int) $pu;
            }
        }
        if (empty($targetPageNumbers)) {
            $targetPageNumbers = [1];
        }

        return $this->extractPdfChunk(
            $pdfPath,
            min($targetPageNumbers),
            max($targetPageNumbers),
            $selectedFields,
            $category,
            'text_parser',
            $customApiKey
        );
    }

    /**
     * MODUL 4.3: Deteksi & Tolak Baris Header Tabel yang Tercetak Ulang di Halaman PDF Berikutnya
     */
    public function isRepeatedPdfHeaderRow(array $row, array $selectedFields = []): bool
    {
        if (empty($row)) {
            return true;
        }

        $headerTokens = [
            'no', 'nomor', 'nama', 'namausaha', 'namausahaentitas', 'namaperusahaan', 'namaentitas', 'namatoko', 'judul',
            'kategori', 'kategoriusaha', 'klasifikasi', 'sektor', 'subkategori', 'bidangusaha',
            'pemilik', 'namapemilik', 'owner', 'penanggungjawab', 'pic',
            'telepon', 'telpon', 'telp', 'notelepon', 'nowa', 'whatsapp', 'noteleponwhatsapp', 'noteleponwa', 'nohp', 'kontak', 'phone',
            'email', 'alamatemail', 'mail', 'surel',
            'alamat', 'alamatlengkap', 'lokasi', 'alamatlokasi', 'domisili', 'kota', 'kabupaten', 'provinsi',
            'status', 'statusverifikasi', 'deskripsi', 'keterangan', 'website', 'urldetail', 'url'
        ];

        foreach ($selectedFields as $sf) {
            $colStr = is_array($sf) ? ($sf['name'] ?? '') : (string) $sf;
            $normCol = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $colStr));
            if ($normCol !== '') {
                $headerTokens[] = $normCol;
            }
        }
        $headerTokens = array_unique($headerTokens);

        $nonEmptyCount = 0;
        $headerMatchCount = 0;
        $exactColMatchCount = 0;

        foreach ($row as $colKey => $cellVal) {
            $valStr = trim((string) $cellVal);
            if ($valStr === '' || $valStr === '-') {
                continue;
            }
            $nonEmptyCount++;

            $normVal = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $valStr));
            $normKey = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $colKey));

            if ($normVal === '') {
                continue;
            }

            if (
                $normVal === $normKey
                || $this->mapToCanonicalColumnName($valStr) === $this->mapToCanonicalColumnName((string) $colKey)
            ) {
                $exactColMatchCount++;
                $headerMatchCount++;
                continue;
            }

            if (in_array($normVal, $headerTokens, true)) {
                $headerMatchCount++;
            }
        }

        if ($nonEmptyCount === 0) {
            return true;
        }

        // Jika >= 2 sel bernilai persis sama dengan nama kolomnya, atau >= 60% sel yang terisi adalah kata kunci header tabel
        if ($exactColMatchCount >= 2 || ($nonEmptyCount >= 2 && ($headerMatchCount / $nonEmptyCount) >= 0.6)) {
            return true;
        }
        if ($nonEmptyCount === 1 && $headerMatchCount === 1) {
            return true;
        }

        return false;
    }

    /**
     * Fallback Lokal Parsing PDF Multi-Halaman dengan Format RECORD_BLOCK Terpadu & Penolakan Header/Total/Kop Surat
     */
    protected function buildLocalPdfFallbackRows(
        string $batchText,
        array $cols,
        array $pageNumbers,
        ?string $activeGroupContext = null,
        ?array $selectedPdfCategories = null,
        ?string $pdfKeywordFilter = null
    ): array {
        $rows = [];
        $firstColNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) ($cols[0] ?? '')));
        $noRequested = in_array($firstColNorm, ['no', 'nomor', 'id'], true);

        // JALUR 1: Parsing Terpadu Format RECORD_BLOCK
        $selectedCategoryFallback = (!empty($selectedPdfCategories) && is_array($selectedPdfCategories)) ? trim((string) ($selectedPdfCategories[0] ?? '')) : null;

        if (str_contains($batchText, '=== RECORD_BLOCK')) {
            $rawBlocks = preg_split('/=== RECORD_BLOCK #\d+ ===/u', $batchText);
            $currentGroupContext = $activeGroupContext;
            $currentSectionContext = null;
            if (!empty($activeGroupContext) && !preg_match('/^(?:KABUPATEN|KOTA|PROVINSI|KECAMATAN|WILAYAH|DAERAH)\b/iu', $activeGroupContext)) {
                $currentSectionContext = $activeGroupContext;
            }
            if (preg_match('/\[ACTIVE_SECTION_CONTEXT:\s*(.+)\]/iu', $batchText, $mSecInit)) {
                $currentSectionContext = trim($mSecInit[1]);
            }

            foreach ($rawBlocks as $bContent) {
                $bContent = trim((string) $bContent);
                if ($bContent === '') {
                    if (preg_match('/\[ACTIVE_GROUP_CONTEXT:\s*(.+)\]/iu', $batchText, $mCtx)) {
                        $currentGroupContext = trim($mCtx[1]);
                    }
                    if (preg_match('/\[ACTIVE_SECTION_CONTEXT:\s*(.+)\]/iu', $batchText, $mSec)) {
                        $currentSectionContext = trim($mSec[1]);
                    }
                    continue;
                }

                if (preg_match('/\[(?:ACTIVE_)?GROUP_CONTEXT:\s*(.+)\]/iu', $bContent, $mCtx)) {
                    $currentGroupContext = trim($mCtx[1]);
                    if (!preg_match('/^(?:KABUPATEN|KOTA|PROVINSI|KECAMATAN|WILAYAH|DAERAH)\b/iu', $currentGroupContext)) {
                        $currentSectionContext = $currentGroupContext;
                    }
                }
                if (preg_match('/\[(?:ACTIVE_)?SECTION_CONTEXT:\s*(.+)\]/iu', $bContent, $mSec)) {
                    $currentSectionContext = trim($mSec[1]);
                }

                $bLines = array_values(array_filter(array_map('trim', explode("\n", $bContent))));
                $mainText = '';
                $details = [];

                foreach ($bLines as $bl) {
                    if (preg_match('/^\[Baris Utama\]\s*(.+)$/iu', $bl, $mM)) {
                        $mainText = trim($mM[1]);
                    } elseif (preg_match('/^\[Detail\]\s*(.+)$/iu', $bl, $mD)) {
                        $details[] = trim($mD[1]);
                    } elseif (!str_starts_with($bl, '[') && !str_starts_with($bl, '===') && $mainText === '') {
                        $mainText = $bl;
                    } elseif (!str_starts_with($bl, '[') && !str_starts_with($bl, '===')) {
                        $details[] = $bl;
                    }
                }

                if ($mainText === '') {
                    continue;
                }

                $mappedRow = $this->mapEntityBlockToColumns(
                    $mainText,
                    $details,
                    $cols,
                    $currentGroupContext,
                    $noRequested,
                    $currentSectionContext,
                    $selectedCategoryFallback
                );
                if (!$this->isRepeatedPdfHeaderRow($mappedRow, $cols) && !$this->isPdfSummaryOrNoiseRow($mappedRow)) {
                    $rows[] = $mappedRow;
                }
            }

            if (!empty($rows)) {
                if (!empty($selectedPdfCategories) || !empty($pdfKeywordFilter)) {
                    $catTokens = [];
                    foreach ((array) $selectedPdfCategories as $sc) {
                        $scClean = strtolower(trim((string) $sc));
                        if ($scClean !== '') {
                            $catTokens[] = $scClean;
                            if (preg_match('/(?:subsektor|kategori|bidang|sektor)\s+([a-z0-9\s]+)/i', $scClean, $mSub)) {
                                $catTokens[] = trim($mSub[1]);
                            }
                        }
                    }
                    if (!empty($pdfKeywordFilter)) {
                        $catTokens[] = strtolower(trim($pdfKeywordFilter));
                    }
                    $catTokens = array_values(array_unique(array_filter($catTokens)));

                    $filtered = [];
                    foreach ($rows as $r) {
                        $rowStr = strtolower(implode(' ', array_values($r)));
                        $match = false;
                        foreach ($catTokens as $tok) {
                            if (stripos($rowStr, $tok) !== false) {
                                $match = true;
                                break;
                            }
                        }
                        if ($match) {
                            $filtered[] = $r;
                        }
                    }
                    return $filtered;
                }
                if (!empty($rows) && (!empty($selectedPdfCategories) || !empty($pdfKeywordFilter))) {
            $catTokens = [];
            foreach ((array) $selectedPdfCategories as $sc) {
                $scClean = strtolower(trim((string) $sc));
                if ($scClean !== '') {
                    $catTokens[] = $scClean;
                    if (preg_match('/(?:subsektor|kategori|bidang|sektor)\s+([a-z0-9\s]+)/i', $scClean, $mSub)) {
                        $catTokens[] = trim($mSub[1]);
                    }
                }
            }
            if (!empty($pdfKeywordFilter)) {
                $catTokens[] = strtolower(trim($pdfKeywordFilter));
            }
            $catTokens = array_values(array_unique(array_filter($catTokens)));

            $filtered = [];
            foreach ($rows as $r) {
                $rowStr = strtolower(implode(' ', array_values($r)));
                $match = false;
                foreach ($catTokens as $tok) {
                    if (stripos($rowStr, $tok) !== false) {
                        $match = true;
                        break;
                    }
                }
                if ($match) {
                    $filtered[] = $r;
                }
            }
            return $filtered;
        }

        return $rows;
            }
        }

        // JALUR 2: Fallback & Pemetaan Deterministik Baris Tabel Spasial ('tabular')
        $lines = array_values(array_filter(array_map('trim', explode("\n", $batchText))));
        $detectedTableHeaders = [];

        foreach ($lines as $line) {
            if (preg_match('/^\[TABLE_HEADERS:\s*(.+)\]$/iu', $line, $mTh)) {
                $detectedTableHeaders = $this->splitPdfTableLine(trim($mTh[1]));
                continue;
            }
            if (preg_match('/^\[ACTIVE_GROUP_CONTEXT:\s*(.+)\]$/iu', $line, $mGc)) {
                $activeGroupContext = trim($mGc[1]);
                continue;
            }
            if (
                mb_strlen($line) < 3
                || str_starts_with($line, '===')
                || str_starts_with($line, '[')
                || preg_match('/^(?:halaman|page)\s+\d+(?:\s+dari\s+\d+)?$/i', $line)
                || preg_match('/^[\-\=\_\*\s]+$/', $line)
            ) {
                continue;
            }

            if ($this->isTableHeaderLine($line)) {
                if (empty($detectedTableHeaders)) {
                    $detectedTableHeaders = $this->splitPdfTableLine($line);
                }
                continue;
            }

            if ($this->isStandaloneNoiseOrSummaryText($line)) {
                continue;
            }

            $detectedGroup = $this->detectGroupContextLine($line);
            if ($detectedGroup !== null) {
                $activeGroupContext = $detectedGroup;
                continue;
            }

            $parts = $this->splitPdfTableLine($line);

            // Jika baris hanya 1 bagian (lanjutan sel multi-baris yang belum tergabung) dan sudah ada baris data sebelumnya
            if (count($parts) === 1 && count($cols) >= 2 && !empty($rows)) {
                $lastIdx = count($rows) - 1;
                $lastColName = $cols[count($cols) - 1];
                $prevVal = $rows[$lastIdx][$lastColName] ?? '-';
                $contText = $this->cleanAttributePrefix($this->sanitizeCleanText($parts[0]));
                if ($contText !== '-') {
                    $rows[$lastIdx][$lastColName] = ($prevVal !== '-' && $prevVal !== '')
                        ? trim($prevVal . ' ' . $contText)
                        : $contText;
                }
                continue;
            }

            // Lewati judul dokumen / kop surat yang hanya memiliki < 2 kolom saat tabel meminta >= 2 kolom
            if (count($parts) < 2 && count($cols) >= 2) {
                continue;
            }

            // MODUL 4.2: Pemetaan Baris Tabel Presisi berdasarkan Skema Header (mapTabularRowToColumns)
            if (!empty($detectedTableHeaders) && count($parts) === count($detectedTableHeaders)) {
                $row = $this->mapTabularRowToColumns($detectedTableHeaders, $parts, $cols, $activeGroupContext, $noRequested);
            } else {
                if (
                    count($parts) > count($cols)
                    && !$noRequested
                    && preg_match('/^(?:\d+[\.\)]?|no\.?)$/i', $parts[0])
                ) {
                    array_shift($parts);
                }

                $row = [];
                foreach ($cols as $idx => $col) {
                    $rawVal = $parts[$idx] ?? '-';
                    if ($idx === 0 && !$noRequested) {
                        $rawVal = preg_replace('/^\d+[\.\)]\s+/', '', (string) $rawVal);
                    }
                    $cleanVal = $this->cleanAttributePrefix((string) $rawVal);
                    $colNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
                    if (($cleanVal === '-' || $cleanVal === '') && in_array($colNorm, ['wilayah', 'kabupaten', 'kota', 'provinsi', 'daerah'], true)) {
                        if (!empty($activeGroupContext)) {
                            $cleanVal = $activeGroupContext;
                        }
                    }
                    $row[$col] = $this->sanitizeCleanText($cleanVal);
                }
            }

            // Filter anti-header tabel berulang & baris ringkasan Total/Jumlah
            if ($this->isRepeatedPdfHeaderRow($row, $cols) || $this->isPdfSummaryOrNoiseRow($row)) {
                continue;
            }

            $rows[] = $row;
        }

        if (!empty($rows) && (!empty($selectedPdfCategories) || !empty($pdfKeywordFilter))) {
            $catTokens = [];
            foreach ((array) $selectedPdfCategories as $sc) {
                $scClean = strtolower(trim((string) $sc));
                if ($scClean !== '') {
                    $catTokens[] = $scClean;
                    if (preg_match('/(?:subsektor|kategori|bidang|sektor)\s+([a-z0-9\s]+)/i', $scClean, $mSub)) {
                        $catTokens[] = trim($mSub[1]);
                    }
                }
            }
            if (!empty($pdfKeywordFilter)) {
                $catTokens[] = strtolower(trim($pdfKeywordFilter));
            }
            $catTokens = array_values(array_unique(array_filter($catTokens)));

            $filtered = [];
            foreach ($rows as $r) {
                $rowStr = strtolower(implode(' ', array_values($r)));
                $match = false;
                foreach ($catTokens as $tok) {
                    if (stripos($rowStr, $tok) !== false) {
                        $match = true;
                        break;
                    }
                }
                if ($match) {
                    $filtered[] = $r;
                }
            }
            return $filtered;
        }

        return $rows;
    }

    /**
     * Sanitasi teks bersih
     */
    public function sanitizeCleanText($val): string
    {
        if ($val === null) {
            return '-';
        }
        if (is_array($val)) {
            $flat = [];
            array_walk_recursive($val, function ($v) use (&$flat) {
                if (is_scalar($v) && trim((string) $v) !== '') {
                    $flat[] = trim((string) $v);
                }
            });
            $val = implode(', ', $flat);
        } elseif (is_bool($val)) {
            $val = $val ? 'Ya' : 'Tidak';
        } elseif (is_object($val)) {
            $val = json_encode($val, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE) ?: '';
        }

        $str = $this->scrubUtf8String((string) $val);
        if ($str === '' || in_array(strtolower($str), ['null', 'none', 'undefined', 'n/a', 'na', '-', '--'], true)) {
            return '-';
        }

        $str = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\)]+)\)/', '$1 ($2)', $str);
        $str = strip_tags($str);
        $str = str_replace('__', '', $str);
        $str = preg_replace('/[*`#~]/', '', $str);
        $lines = array_filter(array_map('trim', explode("\n", $str)));
        $str = implode("\n", $lines);

        if ($this->isUiNoise($str)) {
            return '-';
        }

        $str = trim(preg_replace('/^[\s:\-\–\—\•]+|[\s:\-\–\—\•]+$/u', '', $str));

        return $str !== '' ? $str : '-';
    }

    /**
     * Memeriksa apakah teks merupakan teks kontrol UI form / navigasi
     */
    public function isUiNoise(string $text): bool
    {
        $patterns = [
            '/^cari\s+(?:usaha|produk|toko|layanan|jasa|data|item)/i',
            '/^semua\s+(?:kategori|sub\s*kategori|provinsi|kabupaten|kota|daerah|wilayah|indonesia)/i',
            '/^seluruh\s+indonesia/i',
            '/^pilih\s+(?:kategori|sub\s*kategori|provinsi|kota|wilayah|opsi)/i',
            '/^masukkan\s+(?:kata\s+kunci|nama|pencarian)/i',
            '/^(?:semua|all|filter|reset|cari|search|pilih|menu|navigasi)$/i',
        ];

        $clean = strtolower(trim($text));
        foreach ($patterns as $p) {
            if (preg_match($p, $clean)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Prompt Deteksi Skema & Atribut Universal (100% Website-Agnostic)
     */
    protected function buildUniversalAnalyzePrompt(string $contentSample, array $filters, array $dropdowns): string
    {
        $filtersJson = json_encode($filters, JSON_UNESCAPED_UNICODE);
        $dropdownsJson = json_encode($dropdowns, JSON_UNESCAPED_UNICODE);

        return "Anda adalah pakar arsitektur data dan deteksi skema web berstandar industri.\n"
            . "Analisis sampel konten halaman website berikut secara teliti:\n\n"
            . "INFORMASI FILTER & DROPDOWN AKTIF:\n"
            . "- Opsi Filter: {$filtersJson}\n"
            . "- Dropdown Terdeteksi: {$dropdownsJson}\n\n"
            . "PANDUAN & ATURAN ANALISIS DETAIL (100% AKURAT & WEBSITE-AGNOSTIC):\n"
            . "1. Tentukan kategori / domain data secara spesifik dalam Bahasa Indonesia (misal: 'Direktori Profil Usaha / UMKM', 'Katalog Produk', 'Data Kontak Entitas', 'Direktori Layanan Publik', dll. SESUAI dengan isi aktual halaman).\n"
            . "2. PERIKSA SECARA MENDALAM BAGIAN 'CONTOH 1 HALAMAN DETAIL LENGKAP ENTITAS ASLI (DEEP-PEEK)'. Temukan SELURUH kolom/atribut spesifik yang benar-benar tampil pada profil entitas tersebut! Contoh atribut nyata:\n"
            . "   - Nama Usaha / Entitas / Judul\n"
            . "   - Kategori / Klasifikasi\n"
            . "   - Sub Kategori\n"
            . "   - Status Verifikasi / Legalitas\n"
            . "   - Nama Pemilik / Owner / Penanggung Jawab\n"
            . "   - No. Telepon / WhatsApp\n"
            . "   - Email\n"
            . "   - Alamat Lengkap\n"
            . "   - Wilayah (Provinsi / Kota / Kecamatan / Kelurahan)\n"
            . "   - Deskripsi / Produk Utama\n"
            . "   - Website / Media Sosial\n"
            . "   - URL Detail\n"
            . "3. DILARANG KERAS hanya memunculkan 3 kolom generik ('Nama / Judul', 'Kategori', 'Deskripsi') jika pada halaman detail terdapat informasi kontak, alamat, atau atribut lainnya! Ekstrak SEMUA field yang terlihat pada sampel profil.\n"
            . "4. DILARANG KERAS memasukkan teks boilerplate kontrol UI (seperti 'Search', 'Menu', 'Home', 'Filter Kategori', 'Next', 'Previous', disclaimer footer) sebagai nama kolom atau nilai sampel!\n"
            . "5. Untuk SETIAP kolom, WAJIB sertakan contoh nilai nyata ('sample') yang bersih dari simbol markdown (**...**) dan benar-benar ada pada sampel teks profil di bawah!\n\n"
            . "Output WAJIB berupa JSON murni dengan format:\n"
            . "{\n"
            . "  \"detected_category\": \"Kategori Data Nyata\",\n"
            . "  \"available_filters\": [\"Filter 1\", \"Filter 2\"],\n"
            . "  \"detected_fields\": [\n"
            . "    {\"name\": \"Nama Kolom\", \"sample\": \"Contoh Nilai Nyata\"}\n"
            . "  ]\n"
            . "}\n\n"
            . "Sampel Konten Halaman:\n" . substr($contentSample, 0, 14000);
    }

    /**
     * Fallback Heuristik Kolom Universal
     */
    protected function getUniversalHeuristicFields(?array $sampleDetail, array $mainSummary): array
    {
        $fields = [];
        $sampleText = ($sampleDetail['content'] ?? '') . "\n" . ($mainSummary['text'] ?? '');

        $title = $sampleDetail['title'] ?? ($mainSummary['title'] ?? 'Item Entitas');
        $fields[] = ['name' => 'Nama / Judul', 'sample' => $title];

        $hints = $sampleDetail['hints'] ?? ($mainSummary['hints'] ?? []);
        if (!empty($hints['email'])) {
            $fields[] = ['name' => 'Email', 'sample' => $hints['email']];
        }
        if (!empty($hints['whatsapp'])) {
            $fields[] = ['name' => 'WhatsApp', 'sample' => $hints['whatsapp']];
        }
        if (!empty($hints['phone'])) {
            $fields[] = ['name' => 'No. Telepon', 'sample' => $hints['phone']];
        }

        if (preg_match_all('/^([A-Z][a-zA-Z0-9\s]{2,30}):\s*([^\n]{3,100})/m', $sampleText, $matches, PREG_SET_ORDER)) {
            $seenLabels = [];
            foreach ($matches as $m) {
                $lbl = trim($m[1]);
                $val = trim($m[2]);
                $lblLow = strtolower($lbl);
                if (!isset($seenLabels[$lblLow]) && !$this->isUiNoise($lbl) && !$this->isUiNoise($val)) {
                    $seenLabels[$lblLow] = true;
                    $fields[] = ['name' => $lbl, 'sample' => $val];
                }
                if (count($fields) >= 8) break;
            }
        }

        if (count($fields) < 4) {
            $fields[] = ['name' => 'Kategori / Klasifikasi', 'sample' => 'Umum'];
            $fields[] = ['name' => 'Alamat / Lokasi', 'sample' => '-'];
            $fields[] = ['name' => 'Deskripsi', 'sample' => 'Rincian informasi data'];
        }

        if (!empty($sampleDetail['url'])) {
            $fields[] = ['name' => 'URL Detail', 'sample' => $sampleDetail['url']];
        }

        return $fields;
    }

    /**
     * MODUL 2: Kamus Normalisasi Sinonim Kolom Universal (Canonical Column Mapper)
     */
    public function mapToCanonicalColumnName(string $rawName): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $rawName));
        $compact = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $clean));

        if ($compact === '') {
            return '';
        }

        // 1. Email
        if (in_array($compact, ['email', 'mail', 'alamatemail', 'emailaddress', 'surel', 'kontakemail'], true)) {
            return 'Email';
        }

        // 2. No. Telepon / WhatsApp
        if (
            in_array($compact, ['whatsapp', 'wa', 'nowa', 'nomorwhatsapp', 'telpon', 'telepon', 'notelepon', 'nomortelepon', 'nohp', 'nomorhp', 'handphone', 'kontak', 'phone', 'phonenumber', 'telp', 'notelp', 'noteleponwhatsapp', 'teleponwhatsapp', 'noteleponwa', 'teleponwa', 'notelpwa', 'telponwa', 'nohpwa', 'kontaktelepon', 'kontakwa'], true)
            || preg_match('/^(?:no(?:mor)?\s*)?(?:telp(?:on)?|telepon|whatsapp|wa|hp|handphone|phone)(?:\s*[\/&-]\s*(?:telp(?:on)?|telepon|whatsapp|wa|hp|handphone|phone))*$/i', $clean)
        ) {
            return 'No. Telepon / WhatsApp';
        }

        // 3. Nama Usaha / Entitas
        if (in_array($compact, ['nama', 'namajudul', 'judul', 'title', 'namausaha', 'namaperusahaan', 'namaentitas', 'namatoko', 'namausahatoko', 'namausahaentitas'], true)) {
            return 'Nama Usaha / Entitas';
        }

        // 4. Alamat Lengkap
        if (in_array($compact, ['alamat', 'alamatlengkap', 'alamatperusahaan', 'lokasi', 'alamatlokasi', 'alamatusaha', 'alamatkantor', 'address', 'domisili'], true)) {
            return 'Alamat Lengkap';
        }

        // 5. Nama Pemilik
        if (in_array($compact, ['owner', 'pemilik', 'namapemilik', 'infopemilik', 'pic', 'penanggungjawab', 'pemilikusaha'], true)) {
            return 'Nama Pemilik';
        }

        // 6. Kategori & Produk Utama
        if (in_array($compact, ['produkutama', 'produksiutama', 'produk'], true)) {
            return 'Produk Utama';
        }
        if (in_array($compact, ['kategori', 'kategoriusaha', 'kategoriklasifikasi', 'klasifikasi', 'sektor', 'subsektor', 'bidang', 'bidangusaha', 'jenisusaha', 'jeniskomoditas', 'jeniskomoditasusaha', 'komoditas', 'komoditasusaha', 'kategorikegiatan'], true)) {
            return 'Kategori';
        }

        // 7. Sub Kategori
        if (in_array($compact, ['subkategori'], true)) {
            return 'Sub Kategori';
        }

        // 8. Status
        if (in_array($compact, ['status', 'statusverifikasi', 'verifikasi'], true)) {
            return 'Status';
        }

        // 9. Website
        if (in_array($compact, ['website', 'web', 'situs', 'situsweb'], true)) {
            return 'Website';
        }

        // 9b. Media Sosial
        if (in_array($compact, ['mediasosial', 'sosialmedia', 'sosmed', 'medsos', 'akunmediasosial', 'instagram', 'youtube', 'facebook', 'tiktok'], true)) {
            return 'Media Sosial';
        }

        // 9c. Wilayah
        if (in_array($compact, ['wilayah', 'kabupatenkota', 'kabupatenkotakecamatan', 'kabkotakecamatan', 'kabkota', 'kecamatan', 'daerah'], true)) {
            return 'Wilayah';
        }

        // 9d. Kantor Pusat
        if (in_array($compact, ['kantorpusat', 'namakantorpusat', 'alamatkantorpusat', 'kantorinduk', 'perusahaaninduk', 'headquarter', 'headquarters', 'hq'], true)) {
            return 'Kantor Pusat';
        }

        // 10. Deskripsi
        if (in_array($compact, ['deskripsi', 'deskripsiusaha', 'deskripsiproduk', 'deskripsiprodukjasa', 'deskripsidetail', 'tentangkami', 'keterangan'], true)) {
            return 'Deskripsi';
        }

        // 11. URL Detail
        if (in_array($compact, ['url', 'urldetail', 'link', 'linkdetail', 'tautan', 'tautandetail', 'permalink'], true)) {
            return 'URL Detail';
        }

        return $clean;
    }

    /**
     * MODUL 4.2: Pemetaan Baris Tabel (Header + Sel Data) ke Kolom Target ($cols)
     */
    public function mapTabularRowToColumns(
        array $tableHeaders,
        array $rowCells,
        array $targetCols,
        ?string $activeGroupContext = null,
        bool $noRequested = false
    ): array {
        $headerCanonMap = [];
        $headerNormMap = [];
        foreach ($tableHeaders as $hIdx => $hName) {
            $hCanon = $this->mapToCanonicalColumnName((string) $hName);
            $hNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $hName));
            $headerCanonMap[$hIdx] = $hCanon;
            $headerNormMap[$hIdx] = $hNorm;
        }

        $row = [];
        foreach ($targetCols as $tIdx => $col) {
            $colCanon = $this->mapToCanonicalColumnName((string) $col);
            $colNorm = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $col));
            $matchedCellIdx = null;

            // 1. Exact atau canonical match terhadap header tabel
            foreach ($tableHeaders as $hIdx => $hName) {
                if (
                    $headerNormMap[$hIdx] === $colNorm
                    || ($colCanon !== '' && $headerCanonMap[$hIdx] === $colCanon)
                ) {
                    $matchedCellIdx = $hIdx;
                    break;
                }
            }

            // 2. Sinonim lintas Produk Utama <-> Kategori / Komoditas
            if ($matchedCellIdx === null && in_array($colCanon, ['Kategori', 'Produk Utama'], true)) {
                foreach ($headerCanonMap as $hIdx => $hCanon) {
                    if (in_array($hCanon, ['Kategori', 'Produk Utama'], true) || preg_match('/\b(?:produk|komoditas|kategori|sektor|jenis)\b/iu', (string) $tableHeaders[$hIdx])) {
                        $matchedCellIdx = $hIdx;
                        break;
                    }
                }
            }

            // 3. Fallback posisi jika jumlah kolom target sama dengan jumlah kolom tabel
            if ($matchedCellIdx === null && count($targetCols) === count($tableHeaders) && isset($rowCells[$tIdx])) {
                $matchedCellIdx = $tIdx;
            }

            $rawVal = ($matchedCellIdx !== null && isset($rowCells[$matchedCellIdx])) ? $rowCells[$matchedCellIdx] : '-';
            $cleanVal = $this->cleanAttributePrefix((string) $rawVal);
            if (($cleanVal === '-' || $cleanVal === '') && in_array($colCanon, ['Wilayah'], true) && !empty($activeGroupContext)) {
                $cleanVal = $activeGroupContext;
            }
            $row[$col] = $this->sanitizeCleanText($cleanVal);
        }

        return $row;
    }

    /**
     * Bobot Urutan Kolom Eksekutif
     * Urutan: Nama Usaha / Entitas -> Kategori -> Produk Utama -> Sub Kategori -> Status -> Nama Pemilik ->
     * No. Telepon / WhatsApp -> Email -> Website -> Media Sosial -> Alamat Lengkap -> Wilayah -> Deskripsi -> Atribut Lain -> URL Detail
     */
    public function getExecutiveColumnWeight(string $colName, int $originalIndex = 0): int
    {
        $canonical = $this->mapToCanonicalColumnName($colName);
        return match ($canonical) {
            'Nama Usaha / Entitas'   => 10,
            'Kategori'               => 20,
            'Produk Utama'           => 25,
            'Sub Kategori'           => 30,
            'Status'                 => 40,
            'Nama Pemilik'           => 50,
            'No. Telepon / WhatsApp' => 60,
            'Email'                  => 70,
            'Website'                => 80,
            'Media Sosial'           => 85,
            'Alamat Lengkap'         => 90,
            'Wilayah'                => 95,
            'Kantor Pusat'           => 98,
            'Deskripsi'              => 100,
            'URL Detail'             => 9999,
            default                  => 500 + $originalIndex,
        };
    }

    /**
     * MODUL 2: Deduplikasi Semantik Kolom & Pengurutan Eksekutif
     * Menerima array of objects [['name' => '...', 'sample' => '...']] maupun array of strings ['Email', 'Mail', ...]
     */
    public function normalizeAndDeduplicateColumns(array $fields, string $sampleContextText = ''): array
    {
        if (empty($fields)) {
            return [];
        }

        $isStringArray = isset($fields[0]) && is_string($fields[0]);
        $canonicalMap = []; // [ canonicalName => ['name' => canonicalName, 'sample' => '...', 'order' => int] ]
        $extraPhoneSamples = [];

        foreach ($fields as $idx => $item) {
            $rawName = is_array($item) ? (string) ($item['name'] ?? ($item['label'] ?? '')) : (string) $item;
            $rawSample = is_array($item) ? (string) ($item['sample'] ?? '-') : '-';

            $rawName = trim($rawName);
            if ($rawName === '' || $rawName === '-') {
                continue;
            }

            // Bersihkan wrapper kurung siku pada sample seperti "[Email: foo@bar.com]" -> "foo@bar.com"
            if (preg_match('/^\[(?:Email|WhatsApp|Telepon|Telpon|Mail)\s*:\s*([^\]]+)\]$/i', trim($rawSample), $m)) {
                $rawSample = trim($m[1]);
            }
            $rawSample = $this->cleanAttributePrefix($rawSample);

            $canonical = $this->mapToCanonicalColumnName($rawName);
            if ($canonical === '') {
                continue;
            }

            // Kasus khusus: jika kolom Nama Pemilik / Info Pemilik berisi sample "Telpon :62895..."
            if ($canonical === 'Nama Pemilik' && preg_match('/^(?:telpon|telepon|telp|wa|whatsapp|hp)\s*[:\-]?\s*(\+?\d[\d\-\s]{6,15})/i', trim($rawSample), $pm)) {
                $extractedPhone = preg_replace('/[\s\-]/', '', $pm[1]);
                if ($extractedPhone !== '') {
                    $extraPhoneSamples[$extractedPhone] = $extractedPhone;
                }
                // Cari nama pemilik asli dari konteks teks halaman
                $realOwner = '-';
                if ($sampleContextText !== '') {
                    if (preg_match('/-\s*Owner\s*([A-Z][a-zA-Z\s\.,\']{2,50})/m', $sampleContextText, $om)) {
                        $realOwner = trim($om[1]);
                    } elseif (preg_match('/Info\s+Usaha\s*\n+\s*([A-Z][a-zA-Z\s\.,\']{2,50})\s*\n+\s*Lihat\s+Profil/i', $sampleContextText, $om)) {
                        $realOwner = trim($om[1]);
                    } elseif (preg_match('/(?:nama\s*pemilik|pemilik\s*usaha|owner)\s*[:\-]\s*(?!telpon|telepon|email|mail|\d)([^\n]{3,50})/i', $sampleContextText, $om)) {
                        $realOwner = trim($om[1]);
                    }
                }
                $rawSample = $realOwner;
            }

            // Bersihkan suffix nama situs setelah '|' pada sample Nama Usaha / Entitas
            if ($canonical === 'Nama Usaha / Entitas' && str_contains($rawSample, '|')) {
                $parts = array_map('trim', explode('|', $rawSample));
                if (!empty($parts[0]) && mb_strlen($parts[0]) >= 2) {
                    $rawSample = $parts[0];
                }
            }

            if (!isset($canonicalMap[$canonical])) {
                $canonicalMap[$canonical] = [
                    'name'   => $canonical,
                    'sample' => $rawSample !== '' ? $rawSample : '-',
                    'weight' => $this->getExecutiveColumnWeight($canonical, (int) $idx),
                ];
            } else {
                $existingSample = $canonicalMap[$canonical]['sample'];
                if ($canonical === 'No. Telepon / WhatsApp') {
                    // Gabungkan dua nomor berbeda dengan ' / '
                    $phones = [];
                    foreach (explode('/', $existingSample . ' / ' . $rawSample) as $pPart) {
                        $pClean = trim(preg_replace('/^(?:telpon|telepon|wa|whatsapp)\s*[:\-]?\s*/i', '', trim($pPart)));
                        if ($pClean !== '' && $pClean !== '-') {
                            $phones[$pClean] = $pClean;
                        }
                    }
                    if (!empty($phones)) {
                        $canonicalMap[$canonical]['sample'] = implode(' / ', array_values($phones));
                    }
                } elseif (($existingSample === '-' || $existingSample === '') && $rawSample !== '-' && $rawSample !== '') {
                    $canonicalMap[$canonical]['sample'] = $rawSample;
                }
            }
        }

        // Tambahkan extraPhoneSamples ke kolom No. Telepon / WhatsApp jika ada
        if (!empty($extraPhoneSamples) && isset($canonicalMap['No. Telepon / WhatsApp'])) {
            $phones = [];
            foreach (explode('/', $canonicalMap['No. Telepon / WhatsApp']['sample']) as $pPart) {
                $pClean = trim($pPart);
                if ($pClean !== '' && $pClean !== '-') {
                    $phones[$pClean] = $pClean;
                }
            }
            foreach ($extraPhoneSamples as $ep) {
                $phones[$ep] = $ep;
            }
            $canonicalMap['No. Telepon / WhatsApp']['sample'] = implode(' / ', array_values($phones));
        }

        // Urutkan berdasarkan bobot eksekutif
        $list = array_values($canonicalMap);
        usort($list, fn($a, $b) => $a['weight'] <=> $b['weight']);

        if ($isStringArray) {
            return array_map(fn($item) => $item['name'], $list);
        }

        return array_map(fn($item) => [
            'name'   => $item['name'],
            'sample' => $item['sample'],
        ], $list);
    }

    /**
     * Tebak kategori umum dari judul halaman
     */
    protected function guessCategoryFromTitle(string $title): string
    {
        $title = trim(preg_replace('/\s+/', ' ', $title));
        if (empty($title) || $title === 'Item Detail') {
            return 'Data Terstruktur Web';
        }
        return "Direktori & Data Terstruktur ({$title})";
    }
}
