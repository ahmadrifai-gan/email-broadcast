<?php

namespace App\Libraries;

use DOMDocument;
use DOMXPath;
use DOMNode;
use DOMElement;

/**
 * Universal Pure PHP Web Crawler Service
 * 100% PHP 8.2+ / CodeIgniter 4 (Zero Python, Zero CLI)
 * Features Universal Repeating Structure Detector (Dual-Mode: Master->Detail & Direct Extraction)
 */
class WebCrawlerService
{
    protected string $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
    protected ?string $cookieFile = null;
    protected string $cookieDir = '';
    protected int $timeout = 12;
    protected array $downloadedScriptsCache = [];

    public function __construct()
    {
        $this->initCookieFile();
    }

    /**
     * Mengembalikan file cookie jar persisten.
     * Jika $url diberikan, gunakan file cookie spesifik domain di writable/cache/cookies/{domain_hash}.txt
     * agar session cookie / token anti-bot per situs tersimpan secara terisolasi dan otomatis dikirim ulang.
     */
    public function getCookieFile(?string $url = null): string
    {
        if (empty($this->cookieFile) || empty($this->cookieDir)) {
            $this->initCookieFile();
        }

        if ($url !== null && trim($url) !== '') {
            $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?? ''));
            if ($host !== '') {
                $cleanHost = preg_replace('/^www\./i', '', $host);
                $domainHash = md5($cleanHost ?: $host);
                return $this->cookieDir . DIRECTORY_SEPARATOR . $domainHash . '.txt';
            }
        }

        return $this->cookieFile;
    }

    protected function initCookieFile(): void
    {
        $baseWritePath = defined('WRITEPATH') ? WRITEPATH : (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'writable' . DIRECTORY_SEPARATOR);
        $cacheDir = rtrim($baseWritePath, '/\\') . DIRECTORY_SEPARATOR . 'cache';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0777, true);
        }
        $this->cookieDir = $cacheDir . DIRECTORY_SEPARATOR . 'cookies';
        if (!is_dir($this->cookieDir)) {
            @mkdir($this->cookieDir, 0777, true);
        }
        $this->cookieFile = $cacheDir . DIRECTORY_SEPARATOR . 'crawler_cookies.txt';
    }

    /**
     * MODUL 1.1: Browser-Grade Stealth HTTP Client & Persistent Per-Domain Cookie Session
     * Mengirimkan profil header browser modern lengkap (Chrome 131+) dengan HTTP/2 TLS & ALPN,
     * mendukung dekompresi otomatis (gzip, deflate, br), menyimpan cookie sesi per domain,
     * melakukan Homepage Session Warm-Up otomatis pada jalur dalam, serta mendeteksi tantangan anti-bot/CAPTCHA.
     */
    public function fetchUrlStealth(string $url, array $options = []): array
    {
        $isAjax = !empty($options['is_ajax']) || !empty($options['accept_json']);
        $method = strtoupper((string) ($options['method'] ?? 'GET'));
        $payload = $options['payload'] ?? [];
        $maxRetries = isset($options['max_retries']) ? max(0, (int) $options['max_retries']) : 2;
        $cookiePath = $this->getCookieFile($url);

        $parsedUrl = parse_url($url);
        $origin = ($parsedUrl['scheme'] ?? 'https') . '://' . ($parsedUrl['host'] ?? '');
        if (!empty($parsedUrl['port'])) {
            $origin .= ':' . $parsedUrl['port'];
        }
        $pathPart = $parsedUrl['path'] ?? '/';
        $isDeepPath = ($pathPart !== '' && $pathPart !== '/');

        // Auto Homepage Session Warm-Up jika mengakses jalur dalam dan file cookie domain belum ada
        $hasWarmedUp = !empty($options['_warmed_up']);
        if ($isDeepPath && !$hasWarmedUp && empty($options['skip_warmup']) && (!is_file($cookiePath) || @filesize($cookiePath) <= 0)) {
            $this->warmUpDomainSession($url, $cookiePath);
            $hasWarmedUp = true;
        }

        $referer = !empty($options['referer']) ? (string) $options['referer'] : ($origin . '/');

        $defaultAccept = $isAjax
            ? 'application/json, text/plain, */*'
            : 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8';

        $headers = [
            'Accept: ' . ($options['accept'] ?? $defaultAccept),
            'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
            'Sec-Ch-Ua: "Google Chrome";v="131", "Chromium";v="131", "Not_A Brand";v="24"',
            'Sec-Ch-Ua-Mobile: ?0',
            'Sec-Ch-Ua-Platform: "Windows"',
            'Sec-Fetch-Dest: ' . ($isAjax ? 'empty' : 'document'),
            'Sec-Fetch-Mode: ' . ($isAjax ? 'cors' : 'navigate'),
            'Sec-Fetch-Site: ' . (($hasWarmedUp || !empty($options['referer'])) ? 'same-origin' : 'none'),
            'Referer: ' . $referer,
            'Cache-Control: no-cache',
            'Pragma: no-cache',
        ];

        if (!$isAjax) {
            $headers[] = 'Sec-Fetch-User: ?1';
            $headers[] = 'Upgrade-Insecure-Requests: 1';
        } else {
            $headers[] = 'X-Requested-With: XMLHttpRequest';
        }

        if (!empty($options['headers']) && is_array($options['headers'])) {
            foreach ($options['headers'] as $customHeader) {
                if (is_string($customHeader) && trim($customHeader) !== '') {
                    $headers[] = $customHeader;
                }
            }
        }

        $attempt = 0;
        $html = '';
        $httpCode = 0;
        $finalUrl = $url;
        $error = '';
        $contentType = '';

        while ($attempt <= $maxRetries) {
            $attempt++;
            $ch = curl_init();
            $curlOpts = [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_TIMEOUT        => $options['timeout'] ?? $this->timeout,
                CURLOPT_CONNECTTIMEOUT => $options['connect_timeout'] ?? 5,
                CURLOPT_USERAGENT      => $options['user_agent'] ?? $this->userAgent,
                CURLOPT_COOKIEJAR      => $cookiePath,
                CURLOPT_COOKIEFILE     => $cookiePath,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_ENCODING       => '', // gzip, deflate, br otomatis
                CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                CURLOPT_HTTP_VERSION   => defined('CURL_HTTP_VERSION_2TLS') ? CURL_HTTP_VERSION_2TLS : CURL_HTTP_VERSION_1_1,
                CURLOPT_REFERER        => $referer,
                CURLOPT_HTTPHEADER     => $headers,
            ];
            if (defined('CURLOPT_SSL_ENABLE_ALPN')) {
                $curlOpts[CURLOPT_SSL_ENABLE_ALPN] = true;
            }

            if ($method === 'POST' || $method === 'POST_FORM') {
                $curlOpts[CURLOPT_POST] = true;
                $curlOpts[CURLOPT_POSTFIELDS] = is_array($payload) ? http_build_query($payload) : (string) $payload;
            } elseif ($method === 'POST_JSON') {
                $curlOpts[CURLOPT_POST] = true;
                $curlOpts[CURLOPT_POSTFIELDS] = is_array($payload) ? json_encode($payload, JSON_UNESCAPED_UNICODE) : (string) $payload;
            }

            curl_setopt_array($ch, $curlOpts);

            $execResult = curl_exec($ch);
            $html = is_string($execResult) ? $execResult : '';
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL) ?: $url;
            $contentType = (string) (curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: '');
            $error = curl_error($ch);
            curl_close($ch);

            // Deteksi apakah respons merupakan halaman tantangan anti-bot / CAPTCHA aktif
            if ($this->isAntiBotOrCaptchaChallenge($html, $httpCode)) {
                return [
                    'status'                => $httpCode ?: 403,
                    'html'                  => $html,
                    'final_url'             => $finalUrl,
                    'content_type'          => $contentType,
                    'error'                 => 'Situs target dilindungi tantangan verifikasi anti-bot / CAPTCHA aktif.',
                    'is_antibot_challenged' => true,
                    'cookie_file'           => $cookiePath,
                ];
            }

            // Jika berhasil (HTTP 2xx/3xx), hentikan loop retry
            if ($httpCode >= 200 && $httpCode < 400 && $html !== '') {
                break;
            }

            // Jika mendapat 403 pada jalur dalam dan belum melakukan warm-up di sesi ini, lakukan warm-up 1x
            if ($httpCode === 403 && $isDeepPath && !$hasWarmedUp && empty($options['skip_warmup'])) {
                $this->warmUpDomainSession($url, $cookiePath);
                $hasWarmedUp = true;
                continue;
            }

            if (in_array($httpCode, [429, 503, 502, 504, 0], true) && $attempt <= $maxRetries) {
                usleep(300000 * $attempt);
                continue;
            }

            break;
        }

        return [
            'status'                => $httpCode,
            'html'                  => $html,
            'final_url'             => $finalUrl,
            'content_type'          => $contentType,
            'error'                 => $error,
            'is_antibot_challenged' => $this->isAntiBotOrCaptchaChallenge($html, $httpCode),
            'cookie_file'           => $cookiePath,
        ];
    }

    /**
     * MODUL 1 (Lapis 1): Homepage Session Warm-Up
     * Mengunjungi halaman akar domain terlebih dahulu untuk menginisialisasi cookie sesi standar
     * ke writable/cache/cookies/{domain_hash}.txt sebelum meminta jalur dalam.
     */
    public function warmUpDomainSession(string $url, ?string $cookiePath = null): bool
    {
        $parsed = parse_url($url);
        if (empty($parsed['host'])) {
            return false;
        }
        $originUrl = ($parsed['scheme'] ?? 'https') . '://' . $parsed['host'] . (!empty($parsed['port']) ? ':' . $parsed['port'] : '') . '/';
        $cookieFile = $cookiePath ?: $this->getCookieFile($url);

        $ch = curl_init($originUrl);
        $opts = [
            CURLOPT_URL            => $originUrl,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_USERAGENT      => $this->userAgent,
            CURLOPT_COOKIEJAR      => $cookieFile,
            CURLOPT_COOKIEFILE     => $cookieFile,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_ENCODING       => '',
            CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
            CURLOPT_HTTP_VERSION   => defined('CURL_HTTP_VERSION_2TLS') ? CURL_HTTP_VERSION_2TLS : CURL_HTTP_VERSION_1_1,
            CURLOPT_HTTPHEADER     => [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
                'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
                'Sec-Ch-Ua: "Google Chrome";v="131", "Chromium";v="131", "Not_A Brand";v="24"',
                'Sec-Ch-Ua-Mobile: ?0',
                'Sec-Ch-Ua-Platform: "Windows"',
                'Sec-Fetch-Dest: document',
                'Sec-Fetch-Mode: navigate',
                'Sec-Fetch-Site: none',
                'Sec-Fetch-User: ?1',
                'Upgrade-Insecure-Requests: 1',
            ],
        ];
        if (defined('CURLOPT_SSL_ENABLE_ALPN')) {
            $opts[CURLOPT_SSL_ENABLE_ALPN] = true;
        }
        curl_setopt_array($ch, $opts);
        @curl_exec($ch);
        curl_close($ch);

        usleep(350000);
        return true;
    }

    /**
     * Deteksi apakah halaman yang dikembalikan server merupakan tantangan CAPTCHA / anti-bot aktif
     * (seperti Cloudflare Turnstile / "Just a moment..." / "Verify you are human" / reCAPTCHA / hCaptcha).
     */
    public function isAntiBotOrCaptchaChallenge(string $html, int $httpCode = 0): bool
    {
        if ($html === '') {
            return false;
        }
        if (in_array($httpCode, [403, 503, 429], true)) {
            if (preg_match('/<title>\s*(?:Just a moment\.\.\.|Attention Required!\s*\|\s*Cloudflare|Access Denied|Security Verification)\s*<\/title>/is', $html)) {
                return true;
            }
            if (preg_match('/(?:cf-browser-verification|cf_chl_opt|cf-turnstile|Performing security verification|Verify you are human|Enable JavaScript and cookies to continue)/i', $html)) {
                return true;
            }
        }
        return false;
    }

    /**
     * MODUL 1 (Lapis 2): Same-Origin Sitemap & Public Hierarchy Probe
     * Memeriksa robots.txt dan sitemap.xml pada domain yang sama untuk menemukan struktur kategori publik.
     */
    public function probeSameOriginApiAndSitemap(string $url, int $maxUrls = 40): array
    {
        $parsed = parse_url($url);
        if (empty($parsed['host'])) {
            return [];
        }
        $origin = ($parsed['scheme'] ?? 'https') . '://' . $parsed['host'] . (!empty($parsed['port']) ? ':' . $parsed['port'] : '');
        $discoveredUrls = [];

        foreach (['/sitemap.xml', '/sitemap_index.xml'] as $smPath) {
            $smRes = $this->fetchUrlStealth($origin . $smPath, [
                'timeout'     => 6,
                'max_retries' => 0,
                'skip_warmup' => true,
            ]);
            if (($smRes['status'] ?? 0) === 200 && !empty($smRes['html']) && empty($smRes['is_antibot_challenged'])) {
                if (preg_match_all('/<loc>\s*(https?:\/\/[^<\s]+)\s*<\/loc>/i', $smRes['html'], $mLoc)) {
                    foreach ($mLoc[1] as $locUrl) {
                        $locUrl = trim($locUrl);
                        if (!str_ends_with(strtolower($locUrl), '.xml') && !$this->isSystemUrl($locUrl, $url)) {
                            $discoveredUrls[] = $locUrl;
                            if (count($discoveredUrls) >= $maxUrls) {
                                break 2;
                            }
                        }
                    }
                }
            }
        }

        return array_values(array_unique($discoveredUrls));
    }

    /**
     * 1. Smart HTTP Fetcher via cURL (Fast, Resilient, Anti-Block)
     * Mendelegasikan ke fetchUrlStealth() dengan tetap mempertahankan tanda tangan method fetchUrl()
     */
    public function fetchUrl(string $url, array $options = []): array
    {
        return $this->fetchUrlStealth($url, $options);
    }

    /**
     * URL RESOLVER (STANDAR RFC 3986):
     * Mem-parsing $baseUrl dengan parse_url() dan membuang query string (?kategori=..., ?page=...)
     * dari $baseUrl sebelum menggabungkan path relatif.
     * Path relatif digabungkan ke root/direktori domain, tidak pernah ditempelkan di belakang query.
     */
    public function resolveUrl(string $arg1, string $arg2): string
    {
        $arg1IsAbsolute = (bool) preg_match('#^https?://#i', $arg1);
        $arg2IsAbsolute = (bool) preg_match('#^https?://#i', $arg2);

        if (!$arg1IsAbsolute && $arg2IsAbsolute) {
            $baseUrl = $arg2;
            $relativeUrl = $arg1;
        } else {
            $baseUrl = $arg1;
            $relativeUrl = $arg2;
        }

        $relativeUrl = trim($relativeUrl);
        if ($relativeUrl === '') {
            return $baseUrl;
        }

        if (preg_match('#^https?://#i', $relativeUrl)) {
            return $relativeUrl;
        }

        if (str_starts_with($relativeUrl, '//')) {
            $scheme = parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https';
            return $scheme . ':' . $relativeUrl;
        }

        if (preg_match('#^(javascript|mailto|tel|data):#i', $relativeUrl) || str_starts_with($relativeUrl, '#')) {
            return $relativeUrl;
        }

        $baseParsed = parse_url($baseUrl);
        if (!$baseParsed || !isset($baseParsed['host'])) {
            return $relativeUrl;
        }

        $scheme   = $baseParsed['scheme'] ?? 'http';
        $host     = $baseParsed['host'];
        $port     = isset($baseParsed['port']) ? ':' . $baseParsed['port'] : '';
        $user     = isset($baseParsed['user']) ? $baseParsed['user'] . (isset($baseParsed['pass']) ? ':' . $baseParsed['pass'] : '') . '@' : '';
        $basePath = $baseParsed['path'] ?? '/';

        if (str_starts_with($relativeUrl, '?')) {
            return "{$scheme}://{$user}{$host}{$port}{$basePath}{$relativeUrl}";
        }

        if (str_starts_with($relativeUrl, '/')) {
            return "{$scheme}://{$user}{$host}{$port}/" . ltrim($relativeUrl, '/');
        }

        $dir = preg_replace('#/[^/]*$#', '', $basePath);
        if ($dir === '' || $dir === '\\') {
            $dir = '';
        }

        $rawCombinedPath = $dir . '/' . $relativeUrl;
        $segments = explode('/', str_replace('\\', '/', $rawCombinedPath));
        $stack = [];
        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($stack);
            } else {
                $stack[] = $seg;
            }
        }

        $normalizedPath = '/' . implode('/', $stack);
        return "{$scheme}://{$user}{$host}{$port}{$normalizedPath}";
    }

    /**
     * Dekode string heksadesimal proteksi email Cloudflare menggunakan algoritma XOR
     */
    public function decodeCloudflareEmail(string $hex): string
    {
        $hex = trim($hex);
        if (strlen($hex) < 4) {
            return '';
        }
        $key = hexdec(substr($hex, 0, 2));
        $email = '';
        for ($i = 2; $i < strlen($hex); $i += 2) {
            $email .= chr(hexdec(substr($hex, $i, 2)) ^ $key);
        }
        return trim($email);
    }

    /**
     * PEMBERSIHAN DOM TERKENDALI:
     * Hapus elemen non-konten global (<header>, <nav>, <footer>, <aside>, <script>, <style>, <svg>, <noscript>).
     * DILARANG KERAS MENGHAPUS <form>, <main>, <section>, <article>, <table>, atau kontainer daftar
     * karena pada banyak website direktori/katalog, kontainer kartu dibungkus di dalam elemen <form>!
     */
    public function stripNoiseFromDOM(DOMXPath $xpath, bool $stripForms = false): void
    {
        // Hanya hapus noise global non-konten (Modul 1 & Modul 3)
        $noiseTags = ['header', 'nav', 'footer', 'aside', 'script', 'style', 'noscript', 'svg', 'iframe'];
        if ($stripForms) {
            // HANYA hapus kontrol input form, JANGAN PERNAH menghapus tag <form>!
            $noiseTags[] = 'select';
            $noiseTags[] = 'option';
            $noiseTags[] = 'input';
            $noiseTags[] = 'textarea';
            $noiseTags[] = 'button';
        }

        foreach ($noiseTags as $tag) {
            $nodes = $xpath->query("//{$tag}");
            if ($nodes) {
                $toRemove = [];
                foreach ($nodes as $node) {
                    $toRemove[] = $node;
                }
                foreach ($toRemove as $node) {
                    $node->parentNode?->removeChild($node);
                }
            }
        }

        // Hapus elemen dengan role ARIA navigasi/banner/footer dan boilerplate (tanpa pernah menghapus <form>, <main>, <article>, <table>)
        $noiseQueries = [
            '//*[@role="navigation" or @role="banner" or @role="contentinfo"]',
            '//*[contains(@class, "breadcrumb") or contains(@class, "Breadcrumb")]',
            '//div[contains(@class, "cookie-banner") or contains(@class, "cookie-consent") or contains(@class, "modal-backdrop") or contains(@class, "ad-banner") or contains(@id, "site-footer") or contains(@id, "site-header") or contains(@class, "sidebar-footer") or contains(@class, "language-switcher") or contains(@class, "lang-switch") or contains(@class, "social-share") or contains(@class, "advertisement") or contains(@class, "navbar") or contains(@class, "top-bar")]',
        ];

        foreach ($noiseQueries as $q) {
            $nodes = $xpath->query($q);
            if ($nodes) {
                $toRemove = [];
                foreach ($nodes as $node) {
                    $tagName = strtolower($node->nodeName);
                    if (in_array($tagName, ['form', 'main', 'article', 'table', 'body', 'html'], true)) {
                        continue;
                    }
                    if ($xpath->query('.//form | .//table', $node)->length > 0) {
                        continue;
                    }
                    $toRemove[] = $node;
                }
                foreach ($toRemove as $node) {
                    $node->parentNode?->removeChild($node);
                }
            }
        }
    }

    /**
     * MODUL 3.1: Main Content Isolation & Breadcrumb/Heading Context Extractor
     * 1. Mengekstrak konteks kategori/wilayah aktif dari jejak breadcrumb (nav[aria-label*="breadcrumb"], .breadcrumb)
     *    dan heading utama (<h1>) SEBELUM elemen boilerplate dihapus.
     * 2. Menghapus seluruh elemen non-konten (<nav>, <header>, <footer>, <aside>, <script>, <style>, <noscript>,
     *    role="navigation", role="banner", role="contentinfo", serta class/id boilerplate seperti navbar, menu,
     *    sidebar, footer, breadcrumb, cookie, modal, language-switcher, social-share, advertisement) tanpa pernah
     *    menghapus elemen <form> pembungkus kartu.
     */
    public function extractMainContentDom(string $html, string $url = ''): array
    {
        $dom = $this->createDOMDocument($html);
        if (!$dom) {
            return [
                'dom'             => null,
                'xpath'           => null,
                'clean_html'      => '',
                'active_category' => null,
                'breadcrumb'      => [],
                'heading'         => '',
            ];
        }

        $xpath = new DOMXPath($dom);

        // 1. Ekstrak Breadcrumb sebelum <nav> / .breadcrumb dihapus
        $breadcrumbItems = [];
        $bcNodes = $xpath->query('//nav[contains(translate(@aria-label, "BREADCRUMB", "breadcrumb"), "breadcrumb")]//*[self::a or self::span or self::li] | //*[contains(translate(@class, "BREADCRUMB", "breadcrumb"), "breadcrumb")]//*[self::a or self::span or self::li]');
        $ignoredBcLabels = ['home', 'beranda', 'halaman utama', 'index', 'main', 'directory', 'direktori', 'katalog', 'catalog', 'en', 'id', '›', '»', '/', '>', '-'];
        if ($bcNodes) {
            foreach ($bcNodes as $bcn) {
                // Hindari mengambil <li> induk yang menggabungkan seluruh sub-elemen jika sudah ada child <a>/<span>
                if (strtolower($bcn->nodeName) === 'li' && $xpath->query('.//a | .//span', $bcn)->length > 0) {
                    continue;
                }
                $txt = trim(preg_replace('/\s+/', ' ', $bcn->textContent));
                $txtClean = trim($txt, " \t\n\r\0\x0B/›»>-|");
                if ($txtClean !== '' && mb_strlen($txtClean) >= 2 && mb_strlen($txtClean) <= 80 && !in_array(strtolower($txtClean), $ignoredBcLabels, true)) {
                    if (!in_array($txtClean, $breadcrumbItems, true)) {
                        $breadcrumbItems[] = $txtClean;
                    }
                }
            }
        }

        // 2. Ekstrak Heading Utama (<h1>) di area konten
        $h1Text = '';
        $h1Nodes = $xpath->query('//main//h1 | //article//h1 | //div[contains(@class, "content") or contains(@class, "main")]//h1 | //h1');
        if ($h1Nodes && $h1Nodes->length > 0) {
            foreach ($h1Nodes as $h1) {
                $candidateH1 = trim(preg_replace('/\s+/', ' ', $h1->textContent));
                if ($candidateH1 !== '' && mb_strlen($candidateH1) >= 2 && mb_strlen($candidateH1) <= 100 && !in_array(strtolower($candidateH1), $ignoredBcLabels, true)) {
                    $h1Text = $candidateH1;
                    break;
                }
            }
        }

        // Tentukan active_category dari breadcrumb spesifik terakhir atau heading H1
        $activeCategory = null;
        if (!empty($breadcrumbItems)) {
            $activeCategory = end($breadcrumbItems);
        } elseif ($h1Text !== '' && !preg_match('/^(?:selamat\s+datang|welcome|pencarian|search\s+results?|hasil\s+pencarian|404|error)\b/iu', $h1Text)) {
            $activeCategory = $h1Text;
        }

        // 3. Pangkas elemen non-konten (Boilerplate DOM Pruning)
        $this->stripNoiseFromDOM($xpath, false);

        // Hapus tambahan elemen menu/sidebar/footer spesifik yang tidak membungkus form/kartu/tabel
        $extraPruneQueries = [
            '//div[contains(@class, "sidebar") or contains(@class, "footer") or contains(@class, "cookie") or contains(@class, "language-switcher") or contains(@class, "social-share") or contains(@class, "advertisement") or contains(@class, "uk-navbar") or contains(@class, "uk-offcanvas") or contains(@class, "uk-modal") or contains(@id, "sidebar") or contains(@id, "footer")] | //ul[contains(@class, "uk-navbar") or contains(@class, "uk-nav-navbar") or contains(@class, "uk-nav-offcanvas") or contains(@class, "uk-nav-sub") or contains(@class, "uk-subnav") or contains(@class, "navbar-nav")]',
        ];
        foreach ($extraPruneQueries as $eq) {
            $pNodes = $xpath->query($eq);
            if ($pNodes) {
                $toRem = [];
                foreach ($pNodes as $pn) {
                    if ($xpath->query('.//form | .//table', $pn)->length > 0) {
                        continue;
                    }
                    $toRem[] = $pn;
                }
                foreach ($toRem as $pn) {
                    $pn->parentNode?->removeChild($pn);
                }
            }
        }

        $cleanHtml = $dom->saveHTML() ?: '';

        return [
            'dom'             => $dom,
            'xpath'           => $xpath,
            'clean_html'      => $cleanHtml,
            'active_category' => $activeCategory,
            'breadcrumb'      => $breadcrumbItems,
            'heading'         => $h1Text,
        ];
    }

    /**
     * MODUL 2 (Archetype 2): Ekstraktor Tautan Sub-Kategori / Direktori Sektor pada Halaman Category Hub
     * Mengambil tautan sub-kategori yang bersih dari area konten utama (bukan link footer/login/bahasa)
     * sebagai detected_filters agar dapat ditelusuri otomatis sambil mewariskan nama kategori.
     */
    public function extractCategoryHubLinks(string $html, string $baseUrl): array
    {
        $isolated = $this->extractMainContentDom($html, $baseUrl);
        $dom = $isolated['dom'];
        $xpath = $isolated['xpath'];
        if (!$dom || !$xpath) {
            return [];
        }

        $baseParsed = parse_url($baseUrl);
        $baseHost = strtolower($baseParsed['host'] ?? '');
        $basePath = trim($baseParsed['path'] ?? '', '/');
        $baseDepth = $basePath === '' ? 0 : count(explode('/', $basePath));

        $navNoiseLabels = [
            'home', 'beranda', 'about', 'about us', 'tentang', 'tentang kami', 'contact', 'contact us',
            'hubungi kami', 'kontak', 'login', 'sign in', 'masuk', 'register', 'sign up', 'daftar',
            'privacy policy', 'kebijakan privasi', 'terms', 'terms of service', 'syarat & ketentuan',
            'sitemap', 'peta situs', 'next', 'previous', 'prev', 'read more', 'selengkapnya',
            'search', 'cari', 'faq', 'bantuan', 'help', 'disclaimer', 'cookie policy', 'all', 'semua',
            'english', 'indonesia', 'italiano', 'deutsch', 'francais', 'espanol',
            'forgot your password', 'forgot your username', 'create an account', 'my account', 'welcome'
        ];

        $categoryLinks = [];
        $seenUrls = [];

        $aNodes = $xpath->query('//main//a[@href] | //article//a[@href] | //body//a[@href] | //a[@href]');
        if (!$aNodes) {
            return [];
        }

        foreach ($aNodes as $a) {
            if (!($a instanceof DOMElement)) {
                continue;
            }
            $rawHref = trim($a->getAttribute('href'));
            if ($rawHref === '' || str_starts_with($rawHref, '#') || str_starts_with($rawHref, 'javascript:') || str_starts_with($rawHref, 'mailto:') || str_starts_with($rawHref, 'tel:')) {
                continue;
            }

            $absUrl = $this->resolveUrl($baseUrl, $rawHref);
            if (isset($seenUrls[$absUrl]) || rtrim($absUrl, '/') === rtrim($baseUrl, '/')) {
                continue;
            }

            $p = parse_url($absUrl);
            $host = strtolower($p['host'] ?? '');
            if ($host === '' || ($host !== $baseHost && !str_ends_with($host, '.' . $baseHost))) {
                continue;
            }

            if ($this->isSystemUrl($absUrl, $baseUrl)) {
                continue;
            }

            $path = trim($p['path'] ?? '', '/');
            $query = strtolower($p['query'] ?? '');
            if ($path === '') {
                continue;
            }

            // Tolak rute autentikasi/akun CMS (misal /component/users, ?view=reset, ?view=remind, ?view=registration, /user/, /account/)
            if (preg_match('/(?:component\/users|\/users?\/|\/accounts?\/|\/members?\/|\/auth\/|\/profile\/edit|\/password|\/recover|\/remind)/i', $path)
                || preg_match('/(?:view=reset|view=remind|view=registration|view=login|task=user|action=login|action=register)/i', $query)) {
                continue;
            }

            // Hindari tautan paginasi murni
            if (preg_match('/(?:^|\/)page\/\d+$/i', $path) || preg_match('/(?:^|&)(?:page|p|hal|halaman)=\d+/i', $query)) {
                continue;
            }

            // Ambil teks label kategori dari teks link, title, atau alt gambar di dalamnya
            $label = trim(preg_replace('/\s+/', ' ', $a->textContent));
            if ($label === '') {
                $label = trim($a->getAttribute('title') ?: $a->getAttribute('aria-label'));
            }
            if ($label === '') {
                $imgNode = $xpath->query('.//img[@alt]', $a)->item(0);
                if ($imgNode instanceof DOMElement) {
                    $label = trim($imgNode->getAttribute('alt'));
                }
            }
            // Bersihkan angka jumlah item di dalam kurung pada nama kategori, misal "Pertanian (120)" -> "Pertanian"
            $cleanLabel = trim(preg_replace('/\s*\(\d[\d.,]*\)\s*$/u', '', $label));
            $cleanLabel = trim($cleanLabel, " \t\n\r\0\x0B-–—›»>|:");

            if ($cleanLabel === '' || mb_strlen($cleanLabel) < 2 || mb_strlen($cleanLabel) > 65) {
                continue;
            }
            // Tolak kalimat tanya/seru/CTA promosi atau label akun/login
            if (str_contains($cleanLabel, '?') || str_contains($cleanLabel, '!') || preg_match('/\b(?:forgot|password|username|create\s+an?\s+account|sign\s*in|sign\s*up|log\s*in|log\s*out|welcome|discover\s+now|join\s+our|click\s+here|read\s+more|subscribe|newsletter|cookie|privacy|terms|disclaimer|advertising|advertise)\b/iu', $cleanLabel)) {
                continue;
            }
            $wordCount = count(preg_split('/\s+/u', $cleanLabel) ?: []);
            if ($wordCount > 7) {
                continue;
            }
            if (in_array(strtolower($cleanLabel), $navNoiseLabels, true) || preg_match('/^\d+$/', $cleanLabel)) {
                continue;
            }

            // Periksa kedalaman path & ciri tautan kategori/sub-direktori
            $segments = array_values(array_filter(explode('/', $path), fn($s) => $s !== ''));
            $segCount = count($segments);

            // Tautan kategori umumnya memiliki kedalaman 1 s.d. baseDepth + 2 segmen, atau memuat parameter/segmen kategori/sektor
            $isCategoryPath = false;
            if ($segCount >= 1 && $segCount <= max(3, $baseDepth + 2)) {
                $isCategoryPath = true;
            }
            if (preg_match('/(?:kategori|category|categories|sektor|sector|subsektor|komoditas|commodity|directory|direktori|bidang|jenis|catalog|katalog)/i', $absUrl)) {
                $isCategoryPath = true;
            }
            // Jika URL adalah halaman profil entitas individual dengan ID numerik spesifik (misal /detail/12345), bukan hub kategori
            if (preg_match('/\/(?:detail|profil|profile|view|item)\/\d+/i', $path)) {
                $isCategoryPath = false;
            }

            if (!$isCategoryPath) {
                continue;
            }

            $seenUrls[$absUrl] = true;
            $categoryLinks[] = [
                'label'           => $cleanLabel,
                'value'           => $absUrl,
                'param'           => '_category_url',
                'param_name'      => '_category_url',
                'param_value'     => $absUrl,
                'group'           => 'Kategori / Sub-Direktori',
                'group_name'      => 'Kategori / Sub-Direktori',
                'group_param'     => '_category_url',
                'hidden_inputs'   => [],
                'form_action'     => $absUrl,
                'target_url'      => $absUrl,
                'query_url'       => $absUrl,
                'method'          => 'GET',
                'params'          => ['_category_url' => $absUrl],
                'active_category' => $cleanLabel,
            ];
        }

        return array_slice($categoryLinks, 0, 80);
    }

    /**
     * MODUL 2 (Archetype 3): Ekstraktor Baris Tabel (<table> >= 3 baris) & Kartu Berulang Inline
     * Mengekstrak entitas langsung dari halaman listing tanpa harus mengunjungi halaman detail terpisah,
     * sambil mewariskan active_category ke kolom Kategori.
     */
    public function extractStructuredTableOrCardItems(DOMDocument $dom, DOMXPath $xpath, string $baseUrl, ?string $activeCategory = null): array
    {
        $items = [];

        // 1. Pindai Tabel Data (<table> dengan >= 3 baris data)
        $tables = $xpath->query('//table');
        if ($tables && $tables->length > 0) {
            foreach ($tables as $table) {
                $rows = $xpath->query('.//tr', $table);
                if (!$rows || $rows->length < 3) {
                    continue;
                }

                $headers = [];
                $dataStartIndex = 0;

                // Cek header dari <thead> atau baris pertama <tr> yang memiliki <th>
                $thNodes = $xpath->query('.//thead//tr[1]/th | .//thead//tr[1]/td | .//tr[1]/th', $table);
                if ($thNodes && $thNodes->length >= 2) {
                    foreach ($thNodes as $idx => $th) {
                        $hText = trim(preg_replace('/\s+/', ' ', $th->textContent));
                        $headers[$idx] = $hText !== '' ? $hText : ('Kolom_' . ($idx + 1));
                    }
                    $dataStartIndex = 1;
                } else {
                    $firstRowCells = $xpath->query('.//tr[1]/td', $table);
                    if ($firstRowCells && $firstRowCells->length >= 2) {
                        foreach ($firstRowCells as $idx => $td) {
                            $hText = trim(preg_replace('/\s+/', ' ', $td->textContent));
                            $headers[$idx] = ($hText !== '' && mb_strlen($hText) <= 40) ? $hText : ('Kolom_' . ($idx + 1));
                        }
                        $dataStartIndex = 1;
                    }
                }

                for ($rIdx = $dataStartIndex; $rIdx < $rows->length; $rIdx++) {
                    $tr = $rows->item($rIdx);
                    if (!$tr) continue;
                    $cells = $xpath->query('./td', $tr);
                    if (!$cells || $cells->length < 2) {
                        continue;
                    }

                    $rowAssoc = [];
                    $primaryTitle = '';
                    $rowLink = '';

                    foreach ($cells as $cIdx => $td) {
                        $colName = $headers[$cIdx] ?? ('Kolom_' . ($cIdx + 1));
                        $cellVal = trim(preg_replace('/\s+/', ' ', $this->nodeToCleanText($td)));
                        $rowAssoc[$colName] = $cellVal !== '' ? $cellVal : '-';

                        if ($primaryTitle === '' && $cellVal !== '' && !preg_match('/^\d+[.)]?$/', $cellVal)) {
                            $primaryTitle = $cellVal;
                        }
                        if ($rowLink === '') {
                            $aNode = $xpath->query('.//a[@href]', $td)->item(0);
                            if ($aNode instanceof DOMElement) {
                                $href = trim($aNode->getAttribute('href'));
                                if ($href !== '' && !str_starts_with($href, '#') && !str_starts_with($href, 'javascript:')) {
                                    $rowLink = $this->resolveUrl($baseUrl, $href);
                                }
                            }
                        }
                    }

                    if ($primaryTitle === '') {
                        continue;
                    }

                    if (!empty($activeCategory) && !isset($rowAssoc['Kategori']) && !isset($rowAssoc['Sektor'])) {
                        $rowAssoc['Kategori'] = $activeCategory;
                    }
                    if ($rowLink !== '' && !isset($rowAssoc['Website']) && !isset($rowAssoc['URL'])) {
                        $rowAssoc['URL / Link Sumber'] = $rowLink;
                    }

                    $items[] = [
                        'type'             => 'direct_item',
                        'source_archetype' => 'inline_cards_or_table',
                        'title'            => $primaryTitle,
                        'content'          => json_encode($rowAssoc, JSON_UNESCAPED_UNICODE),
                        'json_record'      => $rowAssoc,
                        'active_category'  => $activeCategory,
                        'filter_label'     => $activeCategory,
                        'hints'            => [
                            'category' => $activeCategory,
                        ],
                        'url'              => $baseUrl,
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * DEKODER EMAIL TERPROTEKSI & KONTAK TERSEMBUNYI (KHUSUS AREA KONTEN):
     * Mengubah data-cfemail, mailto:, wa.me, api.whatsapp.com, tel: menjadi teks eksplisit.
     */
    public function decodeProtectedContactsInDOM(DOMDocument $dom, DOMXPath $xpath): array
    {
        $hints = [];

        // 1. Dekode Cloudflare data-cfemail
        $cfEmailNodes = $xpath->query('//*[@data-cfemail]');
        if ($cfEmailNodes) {
            $toReplace = [];
            foreach ($cfEmailNodes as $node) {
                $hex = $node->getAttribute('data-cfemail');
                $email = $this->decodeCloudflareEmail($hex);
                if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $hints['email'] = $email;
                    $toReplace[] = [$node, " [Email: {$email}] "];
                }
            }
            foreach ($toReplace as [$node, $txt]) {
                $textNode = $dom->createTextNode($txt);
                $node->parentNode?->replaceChild($textNode, $node);
            }
        }

        // 2. Dekode link /cdn-cgi/l/email-protection#
        $cfLinks = $xpath->query('//a[contains(@href, "/cdn-cgi/l/email-protection#")]');
        if ($cfLinks) {
            $toReplace = [];
            foreach ($cfLinks as $link) {
                $href = $link->getAttribute('href');
                if (preg_match('/\/cdn-cgi\/l\/email-protection#([a-fA-F0-9]+)/i', $href, $m)) {
                    $email = $this->decodeCloudflareEmail($m[1]);
                    if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        $hints['email'] = $email;
                        $toReplace[] = [$link, " [Email: {$email}] "];
                    }
                }
            }
            foreach ($toReplace as [$node, $txt]) {
                $textNode = $dom->createTextNode($txt);
                $node->parentNode?->replaceChild($textNode, $node);
            }
        }

        // 3. Konversi tautan mailto:
        $mailLinks = $xpath->query('//a[starts-with(@href, "mailto:")]');
        if ($mailLinks) {
            $toReplace = [];
            foreach ($mailLinks as $link) {
                $href = $link->getAttribute('href');
                $email = trim(str_replace('mailto:', '', $href), " \t\n\r\0\x0B\"'?");
                if (!empty($email)) {
                    if (!isset($hints['email'])) {
                        $hints['email'] = $email;
                    }
                    $toReplace[] = [$link, " [Email: {$email}] "];
                }
            }
            foreach ($toReplace as [$node, $txt]) {
                $textNode = $dom->createTextNode($txt);
                $node->parentNode?->replaceChild($textNode, $node);
            }
        }

        // 4. Konversi tautan WhatsApp (wa.me atau api.whatsapp.com)
        $waLinks = $xpath->query('//a[contains(@href, "wa.me") or contains(@href, "api.whatsapp.com")]');
        if ($waLinks) {
            $toReplace = [];
            foreach ($waLinks as $link) {
                $href = $link->getAttribute('href');
                if (preg_match('/(?:wa\.me\/|phone=)(\+?\d+)/', $href, $m)) {
                    $wa = $m[1];
                    if (!isset($hints['whatsapp'])) {
                        $hints['whatsapp'] = $wa;
                    }
                    $toReplace[] = [$link, " [WhatsApp: {$wa}] "];
                }
            }
            foreach ($toReplace as [$node, $txt]) {
                $textNode = $dom->createTextNode($txt);
                $node->parentNode?->replaceChild($textNode, $node);
            }
        }

        // 5. Konversi tautan tel:
        $telLinks = $xpath->query('//a[starts-with(@href, "tel:")]');
        if ($telLinks) {
            $toReplace = [];
            foreach ($telLinks as $link) {
                $href = $link->getAttribute('href');
                $tel = trim(str_replace('tel:', '', $href));
                if (!empty($tel)) {
                    if (!isset($hints['phone'])) {
                        $hints['phone'] = $tel;
                    }
                    $toReplace[] = [$link, " [Telepon: {$tel}] "];
                }
            }
            foreach ($toReplace as [$node, $txt]) {
                $textNode = $dom->createTextNode($txt);
                $node->parentNode?->replaceChild($textNode, $node);
            }
        }

        // 6. Konversi atribut kontak tersembunyi ("Click to view" / data-campo / data-email / data-phone / data-tel / data-contact)
        $hiddenContactNodes = $xpath->query('//*[@data-campo or @data-email or @data-phone or @data-tel or @data-contact or @data-mail]');
        if ($hiddenContactNodes) {
            $toReplace = [];
            foreach ($hiddenContactNodes as $hcNode) {
                if (!($hcNode instanceof DOMElement)) {
                    continue;
                }
                foreach (['data-campo', 'data-email', 'data-phone', 'data-tel', 'data-contact', 'data-mail'] as $attrKey) {
                    if (!$hcNode->hasAttribute($attrKey)) {
                        continue;
                    }
                    $rawVal = trim($hcNode->getAttribute($attrKey));
                    if ($rawVal === '') {
                        continue;
                    }
                    if (filter_var($rawVal, FILTER_VALIDATE_EMAIL)) {
                        if (!isset($hints['email'])) {
                            $hints['email'] = $rawVal;
                        }
                        $toReplace[] = [$hcNode, " [Email: {$rawVal}] "];
                        break;
                    } elseif (preg_match('/^\+?[0-9][0-9\s\-\(\)\.]{6,18}[0-9]$/', $rawVal)) {
                        $cleanTel = preg_replace('/[^\d+]/', '', $rawVal);
                        if (!isset($hints['phone'])) {
                            $hints['phone'] = $cleanTel;
                        }
                        $toReplace[] = [$hcNode, " [Telepon: {$cleanTel}] "];
                        break;
                    }
                }
            }
            foreach ($toReplace as [$node, $txt]) {
                $textNode = $dom->createTextNode($txt);
                $node->parentNode?->replaceChild($textNode, $node);
            }
        }

        return $hints;
    }

    /**
     * Membersihkan HTML halaman menjadi teks ringkas & terstruktur murni
     */
    public function cleanPageToStructuredText(string $html, string $url, int $maxChars = 12000): array
    {
        $dom = $this->createDOMDocument($html);
        if (!$dom) {
            $plain = strip_tags($html);
            return [
                'title' => 'Detail Item',
                'text'  => mb_substr(preg_replace('/\s+/', ' ', $plain), 0, $maxChars),
                'hints' => [],
            ];
        }

        $xpath = new DOMXPath($dom);

        // Ambil judul halaman
        $titleNode = $xpath->query('//h1 | //title')->item(0);
        $title = $titleNode ? trim(preg_replace('/\s+/', ' ', $titleNode->textContent)) : 'Item Detail';

        // 1. Hapus noise global & elemen form/select agar teks detail bebas dari opsi filter
        $this->stripNoiseFromDOM($xpath, true);

        // 2. Dekode kontak di konten tersisa
        $hints = $this->decodeProtectedContactsInDOM($dom, $xpath);

        $mainNode = $xpath->query('//main | //article | //div[contains(@class, "detail") or contains(@class, "content") or contains(@class, "profile") or contains(@class, "main")]')->item(0);
        $targetNode = $mainNode ?: $dom->getElementsByTagName('body')->item(0);

        $text = $targetNode ? $this->nodeToCleanText($targetNode) : '';

        $hintHeader = "";
        if (!empty($hints)) {
            $parts = [];
            if (!empty($hints['whatsapp'])) $parts[] = "WhatsApp: " . $hints['whatsapp'];
            if (!empty($hints['phone']))    $parts[] = "Telepon: " . $hints['phone'];
            if (!empty($hints['email']))    $parts[] = "Email: " . $hints['email'];
            $hintHeader = "[Petunjuk Kontak Terdeteksi: " . implode(" | ", $parts) . "]\n";
        }

        $priorityLines = ["[Judul]: {$title}"];
        $otherLines = [];

        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (preg_match('/\[(?:Email|WhatsApp|Telepon):|alamat|address|lokasi|jl\.|jalan|telp|telepon|whatsapp|email|pemilik|owner|kategori|status|^[^:]{2,40}:\s*\S/i', $line)) {
                $priorityLines[] = $line;
            } else {
                $otherLines[] = $line;
            }
        }

        $body = implode("\n", array_unique($priorityLines)) . "\n" . implode("\n", $otherLines);
        $remaining = max(500, $maxChars - mb_strlen($hintHeader));
        $finalText = $hintHeader . mb_substr($body, 0, $remaining);

        return [
            'title' => $title,
            'text'  => $finalText,
            'hints' => $hints,
        ];
    }

    /**
     * Konversi DOM node menjadi teks bersih tanpa tag HTML
     */
    public function nodeToCleanText(DOMNode $node): string
    {
        $text = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $t = trim($child->textContent);
                if ($t !== '') {
                    $text .= $t . ' ';
                }
            } elseif ($child->nodeType === XML_ELEMENT_NODE) {
                $tag = strtolower($child->nodeName);
                if (in_array($tag, ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'tr', 'li', 'br', 'td', 'th', 'section', 'article'], true)) {
                    $text .= "\n" . $this->nodeToCleanText($child) . "\n";
                } else {
                    $text .= $this->nodeToCleanText($child);
                }
            }
        }

        $lines = array_filter(array_map('trim', explode("\n", $text)));
        return implode("\n", $lines);
    }

    /**
     * Buat instance DOMDocument yang aman
     */
    protected function createDOMDocument(string $html): ?DOMDocument
    {
        if (empty(trim($html))) {
            return null;
        }

        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $htmlWithMeta = '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">' . $html;
        $dom->loadHTML($htmlWithMeta, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        return $dom;
    }

    /**
     * Membangun URL dengan query parameter filter
     */
    public function buildFilterUrl(string $baseUrl, string $paramName, string $paramValue): string
    {
        return $this->buildMultiParamFilterUrl($baseUrl, [$paramName => $paramValue]);
    }

    /**
     * Membangun URL filter dengan banyak parameter sekaligus (menggabungkan hidden inputs + pilihan filter lintas grup)
     */
    public function buildMultiParamFilterUrl(string $baseUrl, array $params = []): string
    {
        $parsed = parse_url($baseUrl);
        $scheme = $parsed['scheme'] ?? 'http';
        $host   = $parsed['host'] ?? '';
        $port   = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        $path   = $parsed['path'] ?? '/';

        $queryParams = [];
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $queryParams);
        }

        foreach ($params as $k => $v) {
            if ($v !== null && $v !== '') {
                $queryParams[$k] = $v;
            }
        }

        $newQuery = http_build_query($queryParams);
        return "{$scheme}://{$host}{$port}{$path}" . (!empty($newQuery) ? "?{$newQuery}" : '');
    }

    /**
     * Membangun URL pagination halaman ke-N
     */
    public function buildPageUrl(string $baseUrl, int $page): string
    {
        $parsed = parse_url($baseUrl);
        $scheme = $parsed['scheme'] ?? 'http';
        $host   = $parsed['host'] ?? '';
        $port   = isset($parsed['port']) ? ':' . $parsed['port'] : '';
        $path   = $parsed['path'] ?? '/';

        $queryParams = [];
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $queryParams);
        }

        if (isset($queryParams['p'])) {
            $queryParams['p'] = $page;
        } elseif (isset($queryParams['halaman'])) {
            $queryParams['halaman'] = $page;
        } elseif (isset($queryParams['hal'])) {
            $queryParams['hal'] = $page;
        } elseif (isset($queryParams['_last_id'])) {
            $queryParams['_last_id'] = $page;
        } else {
            $queryParams['page'] = $page;
        }

        $newQuery = http_build_query($queryParams);
        return "{$scheme}://{$host}{$port}{$path}?{$newQuery}";
    }

    /**
     * POLA D: Deteksi dan Ekstraksi Data JSON Tersembunyi (SPA Modern / Next.js / Inertia / LD+JSON)
     */
    public function extractHiddenJson(string $html): array
    {
        $extracted = [];

        // 1. Schema.org LD+JSON
        if (preg_match_all('/<script\b[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $matches)) {
            foreach ($matches[1] as $jsonStr) {
                $decoded = json_decode(trim($jsonStr), true);
                if (!empty($decoded)) {
                    $extracted['ld_json'][] = $decoded;
                }
            }
        }

        // 2. Next.js __NEXT_DATA__
        if (preg_match('/<script\b[^>]*id=["\']__NEXT_DATA__["\'][^>]*>(.*?)<\/script>/is', $html, $matches)) {
            $decoded = json_decode(trim($matches[1]), true);
            if (!empty($decoded)) {
                $extracted['next_data'] = $decoded;
            }
        }

        // 3. Inertia.js data-page
        if (preg_match('/<div\b[^>]*id=["\']app["\'][^>]*data-page=["\'](.*?)["\']/is', $html, $matches)) {
            $raw = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $decoded = json_decode($raw, true);
            if (!empty($decoded)) {
                $extracted['inertia_data'] = $decoded;
            }
        }

        // 4. Inline JSON State
        if (preg_match('/window\.(?:__INITIAL_STATE__|__DATA__|pageData)\s*=\s*(\{.*?\});/is', $html, $matches)) {
            $decoded = json_decode(trim($matches[1]), true);
            if (!empty($decoded)) {
                $extracted['inline_state'] = $decoded;
            }
        }

        return $extracted;
    }

    /**
     * MODUL 1: ANTI-STATIC GUARD & BLACKLIST RUTE SISTEM
     * Menolak root homepage (/), halaman statis, disclaimer, terms, privacy, auth, cart, asset, dll.
     */
    public function isSystemUrl(string $url, ?string $baseUrl = null): bool
    {
        $url = trim($url);
        if ($url === '' || $url === '#' || str_starts_with($url, 'javascript:') || str_starts_with($url, 'mailto:') || str_starts_with($url, 'tel:')) {
            return true;
        }

        $p = parse_url($url);
        $path = $p['path'] ?? '/';
        $pathLower = strtolower($path);
        $cleanPath = trim($pathLower, '/');

        // 1. Root homepage check (/, /index.php, /index.html, /home, /beranda)
        if ($cleanPath === '' || in_array($cleanPath, ['index.php', 'index.html', 'index.htm', 'home', 'beranda'], true)) {
            return true;
        }

        // 2. Jika sama persis dengan base URL tanpa parameter pembeda yang valid
        if ($baseUrl !== null) {
            $baseP = parse_url($baseUrl);
            $basePath = trim(strtolower($baseP['path'] ?? '/'), '/');
            if ($cleanPath === $basePath && empty($p['query'])) {
                return true;
            }
        }

        // 3. Blacklist segmen halaman statis & sistem
        $blacklistSegments = [
            'halaman', 'page', 'pages', 'disklaimer', 'disclaimer',
            'privacy', 'kebijakan', 'terms', 'syarat', 'ketentuan',
            'about', 'tentang', 'tentang-kami', 'about-us',
            'kontak', 'contact', 'contact-us', 'hubungi', 'hubungi-kami',
            'faq', 'help', 'bantuan', 'panduan', 'guide', 'support',
            'login', 'signin', 'masuk', 'auth',
            'register', 'signup', 'daftar', 'registrasi',
            'logout', 'keluar', 'signout',
            'cart', 'keranjang', 'troli', 'checkout', 'bayar', 'pembayaran',
            'sitemap', 'feed', 'rss', 'search', 'cari', 'tag', 'tags',
            'wp-admin', 'wp-content', 'wp-includes', 'cdn-cgi', 'assets', 'static',
            'css', 'js', 'fonts', 'images', 'img', 'media'
        ];

        $segments = explode('/', $cleanPath);
        foreach ($segments as $seg) {
            if (in_array($seg, $blacklistSegments, true)) {
                return true;
            }
        }

        // 4. Regex checking untuk kombinasi kata sistem di seluruh URL
        $systemPatterns = [
            '/\/(halaman|pages?|disklaimer|disclaimer|privacy|kebijakan|terms|syarat|about|tentang|kontak|contact|faq|login|register|daftar|masuk|cart|keranjang)\b/i',
            '/\b(disklaimer|disclaimer|privacy-policy|terms-of-service|kebijakan-privasi|syarat-ketentuan|syarat-dan-ketentuan|lost-password|lost-user-name|forgot-password|reset-password|create-an-account|legal-notice|privacy-notice|privacy-data-processing|conditions-of-use|terms-of-use|informative-website-cookies|cookie-policy|where-we-are|profile-comparison|companies-accepted-on-|advertising-for-|free-advertising|visibility-services|communication-services|strategic-management|make-your-[a-z0-9\-]+-visible)\b/i',
            '/\.(jpg|jpeg|png|gif|svg|webp|ico|css|js|pdf|zip|rar|tar|gz|mp3|mp4|avi|woff|woff2|ttf|eot)$/i',
            '/[?&](?:page|p|halaman|offset)=\d+/i', // pagination links are not detail pages
        ];

        foreach ($systemPatterns as $pat) {
            if (preg_match($pat, $url)) {
                return true;
            }
        }

        return false;
    }

    /**
     * PERBAIKAN 1: LARANGAN MUTLAK MENGANGGAP LINK FILTER SEBAGAI HALAMAN DETAIL
     * Memeriksa apakah URL merupakan link filter, urut, pencarian, atau paginasi daftar.
     * Tautan semacam ?filterkategori=1, ?filterprovinsi=11, ?page=2, ?_on_filter=true dll. WAJIB ditolak sebagai detail.
     * DILARANG KERAS menolak URL hanya karena slug/judul entitas memuat kata 'jasa', 'kota', 'kategori' dll.
     */
    public function isFilterOrListingUrl(string $url, ?string $baseUrl = null): bool
    {
        $p = parse_url($url);
        $query = strtolower($p['query'] ?? '');
        $path = strtolower(trim($p['path'] ?? '', '/'));
        $segments = array_values(array_filter(explode('/', $path), fn($s) => $s !== ''));
        $numSegments = count($segments);
        $firstSeg = !empty($segments) ? strtolower($segments[0]) : '';

        // Deteksi apakah ada segmen dengan ID angka atau kode item bernomor
        $hasNumericOrItemCode = false;
        foreach ($segments as $seg) {
            if (preg_match('/^\d+$/', $seg) || (preg_match('/\d/', $seg) && strlen($seg) >= 2) || preg_match('/^[a-f0-9]{16,36}$/i', $seg)) {
                $hasNumericOrItemCode = true;
                break;
            }
        }

        // 1. Cek Taksonomi Murni 1-2 Level TANPA ID Angka (misal /provinsi/sumatera-utara, /kategori/jasa, /kota/medan)
        $taxonomyPrefixes = ['kategori', 'category', 'wilayah', 'provinsi', 'kota', 'kabupaten', 'kecamatan', 'kelurahan', 'sektor', 'filter', 'tags', 'tag', 'status'];
        if (in_array($firstSeg, $taxonomyPrefixes, true) && $numSegments <= 2 && !$hasNumericOrItemCode) {
            return true;
        }

        // 1b. Cek Halaman Kategori / Seksi Tingkat Pertama atau Rute /table/ di bawah prefix bahasa 2-huruf TANPA ID Angka (misal /en/fresh-fruit, /en/table/fruits-and-vegetables/fruits/)
        $langPrefixes = ['en', 'id', 'it', 'de', 'fr', 'es', 'nl', 'pt', 'ru', 'zh', 'ja'];
        if (in_array($firstSeg, $langPrefixes, true) && !$hasNumericOrItemCode) {
            if ($numSegments === 2 || in_array('table', $segments, true) || in_array('category', $segments, true) || in_array('categories', $segments, true)) {
                return true;
            }
        }

        // 2. Identifikasi apakah URL memiliki ID atau Slug Entitas Spesifik
        $hasEntityIdentifier = false;
        foreach ($segments as $seg) {
            $decoded = rawurldecode($seg);
            // Angka ID tunggal (misal 773, 12, 101)
            if (preg_match('/^\d+$/', $seg)) {
                $hasEntityIdentifier = true;
                break;
            }
            // Kode item alfanumerik memuat angka (misal item-123, prod_456, p101, umkm773)
            if (preg_match('/^[a-zA-Z0-9_\-\.%]*\d+[a-zA-Z0-9_\-\.%]*$/', $seg) && strlen($seg) >= 2) {
                $hasEntityIdentifier = true;
                break;
            }
            // Slug entitas multi-kata (misal Jasa-Sumur-Bor, Kota-Batik, warung-padang-barokah)
            if (preg_match('/^[a-zA-Z0-9]+(?:[-_][a-zA-Z0-9]+)+$/', $seg) && strlen($seg) >= 4) {
                $hasEntityIdentifier = true;
                break;
            }
            // Hash / UUID
            if (preg_match('/^[a-f0-9]{16,36}$/i', $seg)) {
                $hasEntityIdentifier = true;
                break;
            }
        }

        // Cek apakah query memiliki parameter ID entitas tunggal (misal ?id=123, ?item_id=45)
        $hasEntityQueryId = false;
        if (!empty($query)) {
            parse_str($query, $queryParams);
            foreach (['id', 'item_id', 'product_id', 'umkm_id', 'profil_id', 'detail_id', 'entry_id', 'item', 'detail'] as $idKey) {
                if (!empty($queryParams[$idKey]) && (is_numeric($queryParams[$idKey]) || strlen($queryParams[$idKey]) >= 2)) {
                    $hasEntityQueryId = true;
                    break;
                }
            }
        }

        // Cek parameter paginasi atau multiple filter flag pada query
        $hasPaginationOrMultiFilter = false;
        if (!empty($query)) {
            parse_str($query, $params);
            foreach (array_keys($params) as $pk) {
                $pkLow = strtolower(trim((string) $pk));
                if (
                    in_array($pkLow, ['page', 'p', 'pg', 'halaman', 'offset', 'limit', 'start', 'per_page', 'sort', 'order', 'orderby', 'by', 'dir'], true) ||
                    str_starts_with($pkLow, 'filter') ||
                    str_starts_with($pkLow, '_filter') ||
                    str_starts_with($pkLow, '_on_filter') ||
                    str_contains($pkLow, '_kategori_id') ||
                    str_contains($pkLow, '_provinsi_id') ||
                    str_contains($pkLow, '_kota_id')
                ) {
                    $hasPaginationOrMultiFilter = true;
                    break;
                }
            }
        }

        // Jika URL memiliki ID/slug entitas dan BUKAN link paginasi/multi-filter,
        // maka ini PASTI URL Detail Entitas yang sah, BUKAN link filter/listing!
        if (($hasEntityIdentifier || $hasEntityQueryId) && !$hasPaginationOrMultiFilter) {
            return false;
        }

        // 2. Cek Parameter Query Filter / Listing / Paginasi (Hanya untuk URL tanpa ID entitas)
        if (!empty($query)) {
            parse_str($query, $params);
            foreach (array_keys($params) as $pk) {
                $pkLow = strtolower(trim((string) $pk));
                if (
                    str_starts_with($pkLow, 'filter') ||
                    str_starts_with($pkLow, '_filter') ||
                    str_contains($pkLow, 'kategori') ||
                    str_contains($pkLow, 'categor') ||
                    str_contains($pkLow, 'provinsi') ||
                    str_contains($pkLow, 'province') ||
                    str_contains($pkLow, 'kota') ||
                    str_contains($pkLow, 'city') ||
                    str_contains($pkLow, 'kabupaten') ||
                    str_contains($pkLow, 'kecamatan') ||
                    str_contains($pkLow, 'kelurahan') ||
                    str_contains($pkLow, 'wilayah') ||
                    str_contains($pkLow, 'region') ||
                    str_contains($pkLow, 'sektor') ||
                    str_contains($pkLow, 'sector') ||
                    str_contains($pkLow, 'jenis') ||
                    str_contains($pkLow, 'type') ||
                    str_contains($pkLow, 'status') ||
                    str_contains($pkLow, 'verifikasi') ||
                    in_array($pkLow, [
                        '_on_filter', 'on_filter', 'search', 'cari', 'q', 'keyword', 's',
                        'page', 'p', 'pg', 'halaman', 'offset', 'limit', 'start', 'per_page',
                        'sort', 'order', 'orderby', 'by', 'dir'
                    ], true)
                ) {
                    return true;
                }
            }
        }

        // 3. Cek Path Direktori Kategori / Wilayah / Katalog Murni TANPA ID Entitas
        if ($path === '' || in_array($path, ['index.php', 'index.html', 'home', 'beranda'], true)) {
            return true;
        }

        // Path katalog / direktori murni (misal /katalog, /direktori, /katalog/list, /search)
        if (preg_match('/^(?:[a-zA-Z0-9_\-]+\/)*(?:katalog|direktori|directory|catalog|search|cari|list|daftar|filter)\/?$/i', $path)) {
            return true;
        }

        // Path taksonomi murni 1-2 level tanpa ID (misal /kategori, /kategori/jasa, /provinsi/sumut, /kota/medan)
        if (preg_match('/^(?:kategori|category|wilayah|provinsi|kota|kabupaten|kecamatan|kelurahan|sektor|filter|tags?)(?:\/[a-zA-Z0-9_\-]+)?\/?$/i', $path)) {
            return true;
        }

        // Halaman statis / sistem publik murni tanpa ID
        if (preg_match('/^(?:login|register|daftar|masuk|kontak|contact|about|tentang|halaman\/?.*|disklaimer|disclaimer|privacy|kebijakan|terms|syarat|faq)\/?$/i', $path)) {
            return true;
        }

        // 4. Jika path identik dengan baseUrl dan memiliki query string
        if ($baseUrl !== null) {
            $baseP = parse_url($baseUrl);
            $basePath = strtolower(trim($baseP['path'] ?? '', '/'));
            if ($path === $basePath && !empty($query)) {
                return true;
            }
        }

        return false;
    }

    /**
     * PERBAIKAN 1: IDENTIFIKASI URL HALAMAN DETAIL ENTITAS
     * URL halaman detail entitas merujuk pada profil/item spesifik (bersegmen ID/slug entitas)
     * dan BUKAN homepage, halaman statis, maupun link filter/listing.
     */
    public function isEntityDetailUrl(string $url, ?string $baseUrl = null): bool
    {
        // 1. Tolak jika merupakan link sistem / statis / asset
        if ($this->isSystemUrl($url, $baseUrl)) {
            return false;
        }

        // 2. Tolak mutlak jika merupakan link filter / listing / paginasi
        if ($this->isFilterOrListingUrl($url, $baseUrl)) {
            return false;
        }

        $p = parse_url($url);
        $path = trim($p['path'] ?? '', '/');
        $query = $p['query'] ?? '';

        // Jika ada base URL, pastikan host sama
        if ($baseUrl !== null) {
            $baseP = parse_url($baseUrl);
            if (!empty($baseP['host']) && !empty($p['host']) && strcasecmp($baseP['host'], $p['host']) !== 0) {
                return false;
            }
            $basePath = trim($baseP['path'] ?? '', '/');
            if ($path === $basePath && empty($query)) {
                return false;
            }
        }

        // Pola A: Parameter query khusus ID entitas tunggal (misal /detail.php?id=123, ?item_id=45, ?detail=...)
        if (!empty($query)) {
            parse_str($query, $qParams);
            foreach (['id', 'item_id', 'product_id', 'umkm_id', 'profil_id', 'detail_id', 'entry_id', 'item', 'detail', 'p'] as $idKey) {
                if (isset($qParams[$idKey]) && (is_numeric($qParams[$idKey]) || strlen((string) $qParams[$idKey]) >= 1)) {
                    return true;
                }
            }
        }

        if ($path === '') {
            return false;
        }

        $segments = array_values(array_filter(explode('/', $path), fn($s) => $s !== ''));
        $numSegments = count($segments);
        if ($numSegments === 0) {
            return false;
        }

        $lastSegment = strtolower(end($segments));
        $lastSegmentDecoded = rawurldecode($lastSegment);

        // Tolak jika segmen terakhir adalah kata daftar umum
        if (in_array($lastSegment, ['cari', 'search', 'filter', 'list', 'index', 'all', 'semua', 'katalog', 'direktori', 'daftar'], true)) {
            return false;
        }

        $hasNumericId = false;
        $hasAlnumId = false;
        $hasSlugOrHash = false;
        $hasEntityKeyword = false;

        $entityKeywords = [
            'umkm', 'usaha', 'produk', 'product', 'detail', 'profil', 'profile', 'toko',
            'store', 'shop', 'item', 'view', 'show', 'company', 'biz', 'entry', 'p',
            'entity', 'katalog', 'catalog', 'direktori', 'directory', 'listing', 'post',
            'article', 'merchant', 'vendor', 'business', 'jasa', 'layanan', 'member', 'user',
            'kategori', 'category', 'kota', 'city', 'kabupaten', 'provinsi'
        ];

        foreach ($segments as $seg) {
            $decodedSeg = rawurldecode($seg);
            $sLower = strtolower($decodedSeg);
            if (in_array($sLower, $entityKeywords, true)) {
                $hasEntityKeyword = true;
            }
            if (preg_match('/^\d+$/', $seg)) {
                $hasNumericId = true;
            }
            if (preg_match('/^[a-zA-Z0-9_\-\.%]*\d+[a-zA-Z0-9_\-\.%]*$/', $seg) && strlen($seg) >= 2) {
                $hasAlnumId = true;
            }
            // Dukung MixedCase, hyphens, underscores, dots, percent-encoding, dan UUID/hash
            if (
                preg_match('/^[a-zA-Z0-9_\.%]+(?:[-_\.][a-zA-Z0-9_\.%]+)+$/', $seg) ||
                preg_match('/^[a-zA-Z0-9_\.\s]+(?:[-_\.\s][a-zA-Z0-9_\.\s]+)+$/', $decodedSeg) ||
                preg_match('/^[a-f0-9]{16,36}$/i', $seg) ||
                (strlen($decodedSeg) >= 4 && preg_match('/[a-zA-Z]/', $decodedSeg) && preg_match('/[\s\-_\.]/', $decodedSeg))
            ) {
                $hasSlugOrHash = true;
            }
        }

        // Pola B: URL dengan Angka ID atau Alphanumeric Item Code (misal /entity/123, /kategori/entity/123/slug, /detail/item-123)
        if ($hasNumericId || $hasAlnumId) {
            return true;
        }

        // Pola C: URL dengan Keyword Entitas dan Slug/Hash atau segmen >= 2
        if ($hasEntityKeyword && ($hasSlugOrHash || ($numSegments >= 2 && strlen($lastSegmentDecoded) >= 3))) {
            return true;
        }

        // Pola D: 2 segmen atau lebih dengan slug unik / MixedCase
        if ($numSegments >= 2 && $hasSlugOrHash) {
            return true;
        }

        // Pola E: 2 segmen atau lebih dengan segmen terakhir alfanumerik (>= 3 karakter)
        if ($numSegments >= 2 && strlen($lastSegmentDecoded) >= 3 && !in_array($lastSegment, ['all', 'index', 'list', 'cari', 'search', 'filter', 'items'], true)) {
            $prevSegment = strtolower($segments[$numSegments - 2]);
            if (in_array($prevSegment, $entityKeywords, true) || preg_match('/^\d+$/', $prevSegment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * MODUL 1: STRUCTURAL URL PATTERN CLUSTERING
     * Mengonversi URL internal menjadi pola struktural unik (URL Signature)
     * Contoh: /umkm/773/toko-banua -> /umkm/{num}/{slug}
     *         /produk/detail/12   -> /produk/detail/{num}
     */
    public function getStructuralSignature(string $url): string
    {
        $p = parse_url($url);
        $path = trim($p['path'] ?? '', '/');
        if ($path === '') {
            return '/';
        }

        $rawSegments = explode('/', $path);
        $sigSegments = [];
        foreach ($rawSegments as $seg) {
            $seg = trim($seg);
            if ($seg === '') continue;

            $decodedSeg = rawurldecode($seg);

            // 1. Murni angka (ID numerik) -> {num}
            if (preg_match('/^\d+$/', $seg)) {
                $sigSegments[] = '{num}';
            }
            // 2. UUID atau Hash Hex (32-36 karakter) -> {id}
            elseif (preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $seg) || preg_match('/^[a-f0-9]{24,32}$/i', $seg)) {
                $sigSegments[] = '{id}';
            }
            // 3. Slug dengan strip/underscore/dot/percent/spasi (misal: "Toko-Banua", "Nama_Produk", "cv.karya-mandiri", "Warung%20Kopi") -> {slug}
            elseif (preg_match('/^[a-zA-Z0-9_\.%]+(?:[-_\.][a-zA-Z0-9_\.%]+)+$/', $seg) || preg_match('/^[a-zA-Z0-9_\.\s]+(?:[-_\.\s][a-zA-Z0-9_\.\s]+)+$/', $decodedSeg)) {
                $sigSegments[] = '{slug}';
            }
            // 4. Token acak alfanumerik panjang (misal hash ID) -> {hash}
            elseif (strlen($seg) >= 12 && preg_match('/[a-z]/i', $seg) && preg_match('/\d/', $seg)) {
                $sigSegments[] = '{hash}';
            }
            // 5. Nama segmen statis (misal: "umkm", "produk", "detail", "item")
            else {
                $sigSegments[] = strtolower($seg);
            }
        }

        $sig = '/' . implode('/', $sigSegments);

        // Jika URL menggunakan parameter query dinamis (misal: ?id=123 atau ?item=xyz)
        if (!empty($p['query'])) {
            parse_str($p['query'], $queryParams);
            ksort($queryParams);
            $querySig = [];
            foreach ($queryParams as $qk => $qv) {
                $qkLower = strtolower($qk);
                if (in_array($qkLower, ['page', 'p', 'offset', 'limit', 'lang', 'ref'], true)) {
                    continue;
                }
                if (is_numeric($qv)) {
                    $querySig[] = "{$qkLower}={num}";
                } elseif (is_string($qv) && strlen($qv) > 0) {
                    $querySig[] = "{$qkLower}={val}";
                }
            }
            if (!empty($querySig)) {
                $sig .= '?' . implode('&', $querySig);
            }
        }

        return $sig;
    }

    /**
     * MODUL 1: Mengelompokkan tautan kandidat berdasarkan pola strukturalnya
     * dan HANYA memilih kelompok pola dengan jumlah kemunculan terbanyak (>= 3 item).
     * Dengan aturan ini, link statis tunggal (count 1) tidak akan pernah lolos sebagai detail_page.
     */
    public function clusterUrlsByPattern(array $candidates, int $minThreshold = 3): array
    {
        if (empty($candidates)) {
            return [];
        }

        $clusters = [];
        foreach ($candidates as $key => $item) {
            $url = is_array($item) ? ($item['url'] ?? $key) : (string) $item;
            if (empty($url) || $this->isSystemUrl($url) || $this->isFilterOrListingUrl($url)) {
                continue;
            }
            $sig = $this->getStructuralSignature($url);
            // Abaikan signature root '/' atau static singleton atau filter pattern
            if ($sig === '/' || $sig === '' || str_starts_with($sig, '/?filter') || str_starts_with($sig, '/?kategori')) {
                continue;
            }
            $clusters[$sig][$url] = $item;
        }

        if (empty($clusters)) {
            return [];
        }

        // Urutkan klaster berdasarkan jumlah kemunculan terbanyak
        uasort($clusters, fn($a, $b) => count($b) <=> count($a));

        $dominantSignature = array_key_first($clusters);
        $dominantCluster = $clusters[$dominantSignature];

        // Ambang batas klaster dinamis:
        // Jika kandidat <= 2, ambang batas = 1 (agar halaman filter dengan 1-2 item tidak dibuang ke 0!)
        // Jika kandidat <= 4, ambang batas = 2; selebihnya sesuai $minThreshold
        $threshold = (count($candidates) <= 2) ? 1 : ((count($candidates) <= 4) ? 2 : $minThreshold);
        if (count($dominantCluster) >= $threshold) {
            // Ambil klaster utama, dan sertakan juga klaster lain yang memiliki pola turunan identik
            $selectedUrls = $dominantCluster;
            $domPrefix = preg_replace('/\{[a-z]+\}.*$/', '', $dominantSignature);

            if (!empty($domPrefix) && $domPrefix !== '/') {
                foreach ($clusters as $sig => $clusterItems) {
                    if ($sig !== $dominantSignature && str_starts_with($sig, $domPrefix) && count($clusterItems) >= 1) {
                        $selectedUrls = array_merge($selectedUrls, $clusterItems);
                    }
                }
            }

            return $selectedUrls;
        }

        // Fallback: Jika tidak ada klaster dominan yang memenuhi ambang batas,
        // namun kandidat lolos validasi isEntityDetailUrl, kembalikan seluruh kandidat valid
        // agar tidak menghasilkan 0 data!
        $fallbackUrls = [];
        foreach ($candidates as $item) {
            $u = is_array($item) ? ($item['url'] ?? '') : (string) $item;
            if (!empty($u) && $this->isEntityDetailUrl($u) && !$this->isFilterOrListingUrl($u)) {
                $fallbackUrls[$u] = $item;
            }
        }
        if (!empty($fallbackUrls)) {
            return $fallbackUrls;
        }

        return [];
    }

    /**
     * Helper untuk mengambil judul entitas dari elemen kartu / baris
     */
    public function extractCardTitle(DOMNode $block, DOMXPath $xpath, string $default = 'Item Data'): string
    {
        $titleNode = $xpath->query('.//h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//strong | .//b | .//a[string-length(normalize-space(.)) > 2]', $block)->item(0);
        if ($titleNode) {
            $t = trim(preg_replace('/\s+/', ' ', $titleNode->textContent));
            if (!empty($t) && mb_strlen($t) >= 2) {
                return $t;
            }
        }
        return $default;
    }

    /**
     * UNIVERSAL MULTI-ATTRIBUTE CARD DETAIL-LINK EXTRACTOR & AJAX REPLAY
     * Mengekstrak seluruh tautan halaman detail entitas dari kartu, tabel, atribut data-*, onclick, maupun AJAX replay.
     */
    public function extractDetailUrlsFromListPage(
        string $html,
        string $currentListUrl,
        int $maxUrls = 100,
        int $page = 1,
        array $activeFilterParams = []
    ): array {
        // MODUL 3.1: Ekstrak konteks kategori aktif dari breadcrumb / H1 sebelum DOM dibersihkan
        $mainDomInfo = $this->extractMainContentDom($html, $currentListUrl);
        $activeCategoryContext = $mainDomInfo['active_category'] ?? null;

        $dom = $this->createDOMDocument($html);
        if (!$dom) {
            return [
                'mode'            => 'none',
                'detail_urls'     => [],
                'direct_items'    => [],
                'next_page_url'   => null,
                'active_category' => $activeCategoryContext,
            ];
        }

        $xpath = new DOMXPath($dom);

        // Hapus area non-konten dan form filter agar link filter tidak terbaca sebagai kartu
        $this->stripNoiseFromDOM($xpath, true);

        $detailUrls = [];
        $directItems = [];

        // MODUL 2 (Archetype 3): Ekstrak baris tabel terstruktur jika halaman memuat <table> dengan >= 3 baris data
        $tableItems = $this->extractStructuredTableOrCardItems($dom, $xpath, $currentListUrl, $activeCategoryContext);
        if (!empty($tableItems)) {
            $directItems = array_merge($directItems, $tableItems);
        }
        $rawCandidatesSample = [];
        $baseParsed = parse_url($currentListUrl);
        $baseHost = $baseParsed['host'] ?? '';

        // Hitung total link <a> di dalam <body> setelah pembersihan noise
        $bodyLinkNodes = $xpath->query('//body//a[@href] | //a[@href]');
        $totalBodyLinks = $bodyLinkNodes ? $bodyLinkNodes->length : 0;
        if ($bodyLinkNodes) {
            foreach ($bodyLinkNodes as $bln) {
                $h = trim($bln->getAttribute('href'));
                if (!empty($h) && !str_starts_with($h, '#') && !str_starts_with($h, 'javascript:') && !str_starts_with($h, 'mailto:') && !str_starts_with($h, 'tel:')) {
                    $rawCandidatesSample[] = $h;
                    if (count($rawCandidatesSample) >= 5) {
                        break;
                    }
                }
            }
        }

        // 1. Pindai Kontainer Kartu / Baris Berulang
        $cardBlocks = $xpath->query('//div[contains(@class, "card") or contains(@class, "item") or contains(@class, "product") or contains(@class, "profil") or contains(@class, "usaha") or contains(@class, "umkm") or contains(@class, "entry") or contains(@class, "box") or contains(@class, "col-") or contains(@class, "list-item") or contains(@class, "uk-grid") or contains(@class, "scheda") or contains(@class, "azienda")] | //article | //table//tbody/tr | //table//tr[count(td) >= 2] | //ul[contains(@class, "list") or not(@class)]/li[string-length(normalize-space(.)) > 20] | //a[contains(@class, "card") or contains(@class, "item") or contains(@class, "box") or contains(@class, "product") or contains(@class, "list") or contains(@class, "postLink")]');

        if ($cardBlocks && $cardBlocks->length > 0) {
            foreach ($cardBlocks as $idx => $block) {
                if (count($detailUrls) >= $maxUrls) {
                    break;
                }
                if ($block instanceof DOMElement && $block->nodeName === 'div' && str_contains($block->getAttribute('class'), 'uk-grid')) {
                    if ($xpath->query('.//div[contains(@class, "uk-grid")]', $block)->length > 0) {
                        continue;
                    }
                }
                $blockText = trim(preg_replace('/\s+/', ' ', $this->nodeToCleanText($block)));
                if (mb_strlen($blockText) < 15 && $block->nodeName !== 'a') {
                    continue;
                }

                $foundCardUrls = [];

                // A. Tag <a> pembungkus atau anak
                if ($block->nodeName === 'a' && $block instanceof DOMElement) {
                    $h = trim($block->getAttribute('href'));
                    if (!empty($h)) $foundCardUrls[] = $h;
                }
                $aNodes = $xpath->query('.//a[@href]', $block);
                if ($aNodes) {
                    foreach ($aNodes as $an) {
                        $h = trim($an->getAttribute('href'));
                        if (!empty($h)) $foundCardUrls[] = $h;
                    }
                }

                // B. Atribut HTML Kustom (data-href, data-url, data-link, data-target, data-permalink, data-uri, data-campo, data-path, data-route)
                $dataAttrKeys = ['data-href', 'data-url', 'data-link', 'data-target', 'data-permalink', 'data-uri', 'data-campo', 'data-path', 'data-route'];
                foreach ($dataAttrKeys as $attr) {
                    if ($block instanceof DOMElement && $block->hasAttribute($attr)) {
                        $val = trim($block->getAttribute($attr));
                        if (!empty($val)) $foundCardUrls[] = $val;
                    }
                }
                $dataNodes = $xpath->query('.//*[@data-href or @data-url or @data-link or @data-target or @data-permalink or @data-uri or @data-campo or @data-path or @data-route]', $block);
                if ($dataNodes) {
                    foreach ($dataNodes as $dn) {
                        if ($dn instanceof DOMElement) {
                            foreach ($dataAttrKeys as $attr) {
                                if ($dn->hasAttribute($attr)) {
                                    $val = trim($dn->getAttribute($attr));
                                    if (!empty($val)) $foundCardUrls[] = $val;
                                }
                            }
                        }
                    }
                }

                // C. Event Handler JavaScript Inline (onclick="window.location='...'", onclick="location.href='...'")
                $clickHandlers = [];
                if ($block instanceof DOMElement && $block->hasAttribute('onclick')) {
                    $clickHandlers[] = $block->getAttribute('onclick');
                }
                $onclickNodes = $xpath->query('.//*[@onclick]', $block);
                if ($onclickNodes) {
                    foreach ($onclickNodes as $on) {
                        if ($on instanceof DOMElement && $on->hasAttribute('onclick')) {
                            $clickHandlers[] = $on->getAttribute('onclick');
                        }
                    }
                }
                foreach ($clickHandlers as $clickJs) {
                    if (preg_match('/(?:location\.href|window\.location(?:\.href)?|location\.assign|window\.open)\s*(?:=|\()\s*[\'"]([^\'"]+)[\'"]/i', $clickJs, $m)) {
                        $foundCardUrls[] = $m[1];
                    } elseif (preg_match('/(?:href|url)\s*[:=]\s*[\'"]([^\'"]+)[\'"]/i', $clickJs, $m)) {
                        $foundCardUrls[] = $m[1];
                    }
                }

                // Validasi dan normalisasi setiap URL kandidat
                $title = $this->extractCardTitle($block, $xpath, "Item #" . ($idx + 1));
                foreach (array_unique($foundCardUrls) as $rawHref) {
                    if (empty($rawHref) || str_starts_with($rawHref, '#') || str_starts_with($rawHref, 'javascript:') || str_starts_with($rawHref, 'mailto:') || str_starts_with($rawHref, 'tel:')) {
                        continue;
                    }
                    if (count($rawCandidatesSample) < 5) {
                        $rawCandidatesSample[] = $rawHref;
                    }
                    $abs = $this->resolveUrl($currentListUrl, $rawHref);
                    $p = parse_url($abs);
                    if (($p['host'] ?? '') === $baseHost && $this->isEntityDetailUrl($abs, $currentListUrl) && !$this->isFilterOrListingUrl($abs, $currentListUrl) && rtrim($abs, '/') !== rtrim($currentListUrl, '/')) {
                        $detailUrls[$abs] = [
                            'url'   => $abs,
                            'title' => $title,
                            'score' => 25,
                        ];
                        break;
                    }
                }

                // Simpan juga sebagai entitas data langsung (Mode 1-Level)
                if (mb_strlen($blockText) >= 20) {
                    $hints = [];
                    if (preg_match('/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', $blockText, $m)) {
                        $hints['email'] = $m[0];
                    }
                    if (preg_match('/(?:\+?62|0)8[0-9\-\s]{7,14}\d/', $blockText, $m)) {
                        $hints['phone'] = preg_replace('/[\s\-]/', '', $m[0]);
                    }
                    if (!empty($activeCategoryContext) && empty($hints['category'])) {
                        $hints['category'] = $activeCategoryContext;
                    }
                    $directItems[] = [
                        'type'            => 'direct_item',
                        'title'           => $title,
                        'content'         => $blockText,
                        'active_category' => $activeCategoryContext,
                        'hints'           => $hints,
                        'url'             => $currentListUrl,
                    ];
                }
            }
        }

        // 1b. Pindai atribut HTML5 data-* yang menyimpan data JSON (misal data-items, data-markers, data-locations, data-props, data-state)
        $jsonAttrNodes = $xpath->query('//*[@data-items or @data-markers or @data-locations or @data-props or @data-state or @data-entities or @data-list]');
        if ($jsonAttrNodes) {
            foreach ($jsonAttrNodes as $jNode) {
                if ($jNode instanceof DOMElement) {
                    foreach (['data-items', 'data-markers', 'data-locations', 'data-props', 'data-state', 'data-entities', 'data-list'] as $attrKey) {
                        if ($jNode->hasAttribute($attrKey)) {
                            $rawAttr = html_entity_decode($jNode->getAttribute($attrKey), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                            $decoded = json_decode($rawAttr, true);
                            if (is_array($decoded) && !empty($decoded)) {
                                $this->extractEntitiesFromJsonList($decoded, $currentListUrl, [], $detailUrls, $directItems);
                            }
                        }
                    }
                }
            }
        }

        // 2. Fallback: Cari seluruh link <a> internal atau atribut data-href/data-campo/onclick jika kandidat kartu < 2
        if (count($detailUrls) < 2) {
            $allLinks = $xpath->query('//body//a[@href] | //a[@href] | //body//*[@data-href or @data-url or @data-link or @data-campo or @data-path or @data-route or @onclick]');
            if ($allLinks) {
                foreach ($allLinks as $link) {
                    $foundHrefs = [];
                    if ($link instanceof DOMElement) {
                        if ($link->hasAttribute('href')) $foundHrefs[] = $link->getAttribute('href');
                        if ($link->hasAttribute('data-href')) $foundHrefs[] = $link->getAttribute('data-href');
                        if ($link->hasAttribute('data-url')) $foundHrefs[] = $link->getAttribute('data-url');
                        if ($link->hasAttribute('data-link')) $foundHrefs[] = $link->getAttribute('data-link');
                        if ($link->hasAttribute('data-campo')) $foundHrefs[] = $link->getAttribute('data-campo');
                        if ($link->hasAttribute('data-path')) $foundHrefs[] = $link->getAttribute('data-path');
                        if ($link->hasAttribute('data-route')) $foundHrefs[] = $link->getAttribute('data-route');
                        if ($link->hasAttribute('onclick')) {
                            $oc = $link->getAttribute('onclick');
                            if (preg_match('/(?:location\.href|window\.location(?:\.href)?|location\.assign|window\.open)\s*(?:=|\()\s*[\'"]([^\'"]+)[\'"]/i', $oc, $m)) {
                                $foundHrefs[] = $m[1];
                            }
                        }
                    }
                    foreach ($foundHrefs as $href) {
                        $href = trim($href);
                        if (empty($href) || str_starts_with($href, '#') || str_starts_with($href, 'javascript:') || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) {
                            continue;
                        }
                        if (count($rawCandidatesSample) < 5) {
                            $rawCandidatesSample[] = $href;
                        }
                        $abs = $this->resolveUrl($currentListUrl, $href);
                        $p = parse_url($abs);
                        if (($p['host'] ?? '') === $baseHost && $this->isEntityDetailUrl($abs, $currentListUrl) && !$this->isFilterOrListingUrl($abs, $currentListUrl) && rtrim($abs, '/') !== rtrim($currentListUrl, '/')) {
                            $txt = trim(preg_replace('/\s+/', ' ', $link->textContent));
                            $detailUrls[$abs] = [
                                'url'   => $abs,
                                'title' => $txt ?: 'Detail Item',
                                'score' => 20,
                            ];
                        }
                    }
                }
            }
        }

        // 3. Fallback: Ekstraksi Data dari Embedded Script, JSON-LD, Variabel JS / Marker Peta jika kandidat < 2 (PERBAIKAN 2)
        if (count($detailUrls) < 2) {
            $embedded = $this->extractEmbeddedJsonScriptData($html, $currentListUrl);
            if (!empty($embedded['detail_urls'])) {
                foreach ($embedded['detail_urls'] as $eUrl => $eData) {
                    if (!isset($detailUrls[$eUrl]) && $this->isEntityDetailUrl($eUrl, $currentListUrl) && !$this->isFilterOrListingUrl($eUrl, $currentListUrl)) {
                        $detailUrls[$eUrl] = $eData;
                    }
                }
            }
            if (!empty($embedded['direct_items'])) {
                $directItems = array_merge($directItems, $embedded['direct_items']);
            }
        }

        // 4. Fallback AJAX Replay jika HTML statis dan embedded script belum menghasilkan detail_urls yang cukup
        $ajaxReplayStatus = '0 endpoint';
        $scannedJsFiles = [];
        $ajaxTestedLog = [];
        $ajaxTotalPage = null;
        $ajaxHasMore = null;
        if (count($detailUrls) < 2) {
            $ajaxResult = $this->discoverAndReplayAjaxEndpoint($html, $currentListUrl, null, $page, $activeFilterParams, $maxUrls);
            $ajaxReplayStatus = $ajaxResult['ajax_replay_status'] ?? '0 endpoint';
            $scannedJsFiles = $ajaxResult['scanned_js_files'] ?? [];
            $ajaxTestedLog = $ajaxResult['ajax_tested_log'] ?? [];
            $ajaxTotalPage = $ajaxResult['total_page'] ?? null;
            $ajaxHasMore = $ajaxResult['has_more_pages'] ?? null;
            if (!empty($ajaxResult['detail_urls'])) {
                foreach ($ajaxResult['detail_urls'] as $aUrl => $aData) {
                    if (!isset($detailUrls[$aUrl]) && $this->isEntityDetailUrl($aUrl, $currentListUrl) && !$this->isFilterOrListingUrl($aUrl, $currentListUrl)) {
                        $detailUrls[$aUrl] = $aData;
                    }
                }
            }
            if (!empty($ajaxResult['direct_items'])) {
                if (empty($detailUrls)) {
                    $directItems = $ajaxResult['direct_items'];
                } else {
                    $directItems = array_merge($directItems, $ajaxResult['direct_items']);
                }
            }
            if (!empty($ajaxResult['candidate_endpoints'])) {
                foreach ($ajaxResult['candidate_endpoints'] as $cep) {
                    if (count($rawCandidatesSample) < 5) {
                        $rawCandidatesSample[] = $cep;
                    }
                }
            }
        }

        // 4. Klasterisasi Pola URL
        $clustered = $this->clusterUrlsByPattern($detailUrls, 3);
        if (!empty($clustered)) {
            $detailUrls = $clustered;
        }

        // Jika setelah klasterisasi / pemfilteran kandidat detailUrls < 2
        // dan AJAX replay belum pernah dijalankan, jalankan AJAX replay sekarang!
        if (count($detailUrls) < 2 && empty($ajaxTestedLog)) {
            $ajaxResult = $this->discoverAndReplayAjaxEndpoint($html, $currentListUrl, null, $page, $activeFilterParams, $maxUrls);
            $ajaxReplayStatus = $ajaxResult['ajax_replay_status'] ?? '0 endpoint';
            $scannedJsFiles = $ajaxResult['scanned_js_files'] ?? [];
            $ajaxTestedLog = $ajaxResult['ajax_tested_log'] ?? [];
            $ajaxTotalPage = $ajaxResult['total_page'] ?? null;
            $ajaxHasMore = $ajaxResult['has_more_pages'] ?? null;
            if (!empty($ajaxResult['detail_urls'])) {
                foreach ($ajaxResult['detail_urls'] as $aUrl => $aData) {
                    if (!isset($detailUrls[$aUrl]) && $this->isEntityDetailUrl($aUrl, $currentListUrl) && !$this->isFilterOrListingUrl($aUrl, $currentListUrl)) {
                        $detailUrls[$aUrl] = $aData;
                    }
                }
            }
            if (!empty($ajaxResult['direct_items'])) {
                if (empty($detailUrls)) {
                    $directItems = $ajaxResult['direct_items'];
                } else {
                    $directItems = array_merge($directItems, $ajaxResult['direct_items']);
                }
            }
            if (!empty($ajaxResult['candidate_endpoints'])) {
                foreach ($ajaxResult['candidate_endpoints'] as $cep) {
                    if (count($rawCandidatesSample) < 5) {
                        $rawCandidatesSample[] = $cep;
                    }
                }
            }
        }

        uasort($detailUrls, fn($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));

        $finalMode = !empty($detailUrls) ? 'detail_page' : (!empty($directItems) ? 'direct_item' : 'none');

        return [
            'mode'                  => $finalMode,
            'detail_urls'           => $detailUrls,
            'direct_items'          => array_slice($directItems, 0, $maxUrls),
            'active_category'       => $activeCategoryContext,
            'raw_candidates_sample' => array_values(array_unique(array_slice($rawCandidatesSample, 0, 5))),
            'total_body_links'      => $totalBodyLinks,
            'ajax_replay_status'    => $ajaxReplayStatus,
            'scanned_js_files'      => $scannedJsFiles,
            'ajax_tested_log'       => $ajaxTestedLog,
            'total_page'            => $ajaxTotalPage,
            'has_more_pages'        => $ajaxHasMore,
        ];
    }

    /**
     * DETEKSI BLOK BERULANG (REPEATING SIBLING FINGERPRINTING) & DUAL-MODE CRAWLER:
     */
    public function detectRepeatingSiblingBlocks(DOMDocument $dom, DOMXPath $xpath, string $baseUrl): array
    {
        $html = $dom->saveHTML();
        $extracted = $this->extractDetailUrlsFromListPage($html, $baseUrl);
        return [
            'mode'         => $extracted['mode'],
            'detail_urls'  => $extracted['detail_urls'],
            'direct_items' => $extracted['direct_items'],
        ];
    }

    /**
     * MODUL 3: UNIVERSAL 4-ARCHETYPE DETECTION ENGINE
     */
    public function detectListingPatternAndDetailUrls(string $html, string $baseUrl, int $maxUrls = 100): array
    {
        // 1. Deteksi Pagination Halaman Berikutnya
        $nextPageUrl = null;
        $dom = $this->createDOMDocument($html);
        if ($dom) {
            $xpath = new DOMXPath($dom);
            $nextLinkNodes = $xpath->query('//a[@rel="next"] | //a[contains(@class, "next")] | //a[contains(@aria-label, "next") or contains(@aria-label, "selanjutnya")] | //a[normalize-space(text())="Next" or normalize-space(text())="Selanjutnya" or normalize-space(text())="Berikutnya" or normalize-space(text())="›" or normalize-space(text())="»" or normalize-space(text())=">"]');
            if ($nextLinkNodes && $nextLinkNodes->length > 0) {
                foreach ($nextLinkNodes as $nl) {
                    $href = trim($nl->getAttribute('href'));
                    if (!empty($href) && !str_starts_with($href, '#') && !str_starts_with($href, 'javascript:')) {
                        $nextPageUrl = $this->resolveUrl($baseUrl, $href);
                        break;
                    }
                }
            }

            if (!$nextPageUrl) {
                $numPageNodes = $xpath->query('//a[contains(@href, "page=2") or contains(@href, "p=2") or contains(@href, "/page/2")]');
                if ($numPageNodes && $numPageNodes->length > 0) {
                    $href = trim($numPageNodes->item(0)->getAttribute('href'));
                    $nextPageUrl = $this->resolveUrl($baseUrl, $href);
                }
            }
        }

        // 2. Ekstraksi kartu menggunakan multi-attribute scanner
        $extracted = $this->extractDetailUrlsFromListPage($html, $baseUrl, $maxUrls, 1);
        $candidates = $extracted['detail_urls'];
        $directItems = $extracted['direct_items'];
        $uniqueUrls = array_slice(array_keys($candidates), 0, $maxUrls);
        $sampleUrl = !empty($uniqueUrls) ? $uniqueUrls[0] : null;

        $finalMode = $extracted['mode'];
        $archetype = ($finalMode === 'detail_page') ? 1 : (($finalMode === 'direct_item') ? 2 : 4);
        $totalFound = ($finalMode === 'detail_page') ? count($uniqueUrls) : count($directItems);

        return [
            'archetype'          => $archetype,
            'mode'               => $finalMode,
            'detail_urls'        => $uniqueUrls,
            'direct_items'       => array_slice($directItems, 0, $maxUrls),
            'next_page_url'      => $nextPageUrl,
            'sample_detail_url'  => $sampleUrl,
            'sample_direct_item' => !empty($directItems) ? $directItems[0] : null,
            'total_found'        => $totalFound,
            'scanned_js_files'   => $extracted['scanned_js_files'] ?? [],
            'ajax_tested_log'    => $extracted['ajax_tested_log'] ?? [],
            'ajax_replay_status' => $extracted['ajax_replay_status'] ?? '0 endpoint',
        ];
    }

    /**
     * Helper ekstraksi link/URL dari nested JSON props
     */
    protected function extractUrlsFromNestedArray(array $data, string $baseUrl, array &$candidates): void
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $this->extractUrlsFromNestedArray($v, $baseUrl, $candidates);
            } elseif (is_string($v) && (str_contains($k, 'url') || str_contains($k, 'link') || str_contains($k, 'slug'))) {
                $candidateUrl = $this->resolveUrl($baseUrl, $v);
                if (filter_var($candidateUrl, FILTER_VALIDATE_URL) && !$this->isSystemUrl($candidateUrl)) {
                    $candidates[$candidateUrl] = [
                        'url'   => $candidateUrl,
                        'title' => 'Item State',
                        'score' => 18,
                    ];
                }
            }
        }
    }

    /**
     * Mengambil 1 halaman daftar (list page) dan mengekstrak item secara Dual-Mode
     */
    public function fetchListPage(string $listUrl, ?string $filterLabel = null, int $maxUrls = 100, int $page = 1, array $activeFilterParams = []): array
    {
        $targetUrl = $listUrl;
        $isPostForm = (strtoupper((string) ($activeFilterParams['_form_method'] ?? 'GET')) === 'POST');
        if (!empty($activeFilterParams['_form_action']) && filter_var($activeFilterParams['_form_action'], FILTER_VALIDATE_URL)) {
            $targetUrl = (string) $activeFilterParams['_form_action'];
        } elseif ($page > 1 && !$isPostForm) {
            $targetUrl = $this->buildPageUrl($listUrl, $page);
        }

        // Jika form pencarian membutuhkan pre-flight AJAX pembuka sesi (misal getCompaniesByModule pada direktori terpandu)
        if ($isPostForm && !empty($activeFilterParams['_preflight_ajax_url'])) {
            $preflightUrl = (string) $activeFilterParams['_preflight_ajax_url'];
            $preflightParams = is_array($activeFilterParams['_preflight_ajax_params'] ?? null) ? $activeFilterParams['_preflight_ajax_params'] : [];
            $preflightReferer = (string) ($activeFilterParams['_referer_url'] ?? $listUrl);
            // Pastikan cookie domain sudah di-warm up
            $cookiePath = $this->getCookieFile($targetUrl);
            if (!is_file($cookiePath) || @filesize($cookiePath) <= 0) {
                $this->warmUpDomainSession($targetUrl, $cookiePath);
            }
            $pfRes = $this->executeAjaxTrial(
                $preflightUrl,
                'POST_FORM',
                $preflightParams,
                [
                    'Accept: application/json, text/javascript, */*; q=0.01',
                    'X-Requested-With: XMLHttpRequest',
                    'Referer: ' . $preflightReferer,
                    'User-Agent: ' . $this->userAgent,
                ],
                $preflightReferer
            );
            if ($pfRes['http_code'] === 200 && !empty($pfRes['response'])) {
                $pfJson = json_decode($pfRes['response'], true);
                if (is_array($pfJson) && isset($pfJson['numero']) && is_array($pfJson['numero'])) {
                    $activeFilterParams['quantity'] = (string) count($pfJson['numero']);
                }
            }
        }

        if ($isPostForm) {
            $postPayload = [];
            foreach ($activeFilterParams as $pk => $pv) {
                if (!str_starts_with((string) $pk, '_')) {
                    $postPayload[$pk] = $pv;
                }
            }
            if ($page > 1 && !isset($postPayload['page'])) {
                $postPayload['page'] = $page;
            }
            $fetched = $this->fetchUrlStealth($targetUrl, [
                'method'  => 'POST_FORM',
                'payload' => $postPayload,
                'referer' => (string) ($activeFilterParams['_referer_url'] ?? $listUrl),
            ]);
        } else {
            $fetched = $this->fetchUrl($targetUrl);
        }
        if ($fetched['status'] < 200 || $fetched['status'] >= 400 || empty($fetched['html'])) {
            return [
                'success'       => false,
                'detail_items'  => [],
                'next_page_url' => null,
                'error'         => "Gagal memuat halaman: HTTP {$fetched['status']}",
                'http_code'     => (int) ($fetched['status'] ?? 0),
                'html_size'     => strlen($fetched['html'] ?? ''),
                'source_type'   => 'None',
            ];
        }

        $html = $fetched['html'];
        $finalUrl = $fetched['final_url'];

        $urlQueryParams = [];
        $parsedQuery = parse_url($finalUrl, PHP_URL_QUERY);
        if (!empty($parsedQuery)) {
            parse_str($parsedQuery, $urlQueryParams);
        }
        // Prioritas mutlak: parameter filter user ($activeFilterParams) selalu menimpa query default URL
        $activeFilterParams = array_merge($urlQueryParams, $activeFilterParams);

        // Gunakan Universal Multi-Attribute Card Scanner
        $extracted = $this->extractDetailUrlsFromListPage($html, $finalUrl, $maxUrls, $page, $activeFilterParams);
        $detectedActiveCategory = $extracted['active_category'] ?? null;
        $effectiveCategory = (!empty($filterLabel) && !in_array(strtolower(trim($filterLabel)), ['semua', 'halaman utama', 'sesuai url input', 'all', 'default'], true))
            ? $filterLabel
            : ($detectedActiveCategory ?: $filterLabel);

        $detailItems = [];
        if ($extracted['mode'] === 'detail_page') {
            foreach ($extracted['detail_urls'] as $dUrl => $dInfo) {
                $detailItems[] = [
                    'type'            => 'detail_page',
                    'url'             => is_array($dInfo) ? ($dInfo['url'] ?? $dUrl) : $dUrl,
                    'title'           => is_array($dInfo) ? ($dInfo['title'] ?? '') : '',
                    'filter_label'    => $effectiveCategory,
                    'active_category' => $effectiveCategory,
                    'filter_params'   => $activeFilterParams,
                ];
            }
        } elseif ($extracted['mode'] === 'direct_item') {
            foreach ($extracted['direct_items'] as $dItem) {
                $dItem['filter_label'] = $effectiveCategory ?: ($dItem['filter_label'] ?? null);
                $dItem['active_category'] = $effectiveCategory ?: ($dItem['active_category'] ?? null);
                $dItem['filter_params'] = $activeFilterParams;
                $detailItems[] = $dItem;
            }
        }

        // Jika halaman ini merupakan Category Hub bertingkat (belum ada item detail/direct, tapi punya sub-category links)
        $subCategoryLinks = [];
        if (empty($detailItems) && $page === 1) {
            $subCategoryLinks = $this->extractCategoryHubLinks($html, $finalUrl);
        }

        // Tentukan URL halaman berikutnya
        $nextPageUrl = null;
        $dom = $this->createDOMDocument($html);
        if ($dom) {
            $xpath = new DOMXPath($dom);
            $nextLinkNodes = $xpath->query('//a[@rel="next"] | //a[contains(@class, "next")] | //a[contains(@aria-label, "next") or contains(@aria-label, "selanjutnya")] | //a[normalize-space(text())="Next" or normalize-space(text())="Selanjutnya" or normalize-space(text())="Berikutnya" or normalize-space(text())="›" or normalize-space(text())="»" or normalize-space(text())=">"]');
            if ($nextLinkNodes && $nextLinkNodes->length > 0) {
                foreach ($nextLinkNodes as $nl) {
                    $href = trim($nl->getAttribute('href'));
                    if (!empty($href) && !str_starts_with($href, '#') && !str_starts_with($href, 'javascript:')) {
                        $nextPageUrl = $this->resolveUrl($finalUrl, $href);
                        break;
                    }
                }
            }
        }

        $totalPageFromAjax = $extracted['total_page'] ?? null;
        $reachedKnownTotalPage = ($totalPageFromAjax !== null && $page >= (int) $totalPageFromAjax);

        // Jika server sudah memberi tahu total_page dan halaman ini sudah mencapai total_page, hentikan paginasi
        if ($reachedKnownTotalPage) {
            $nextPageUrl = null;
        } elseif (!$nextPageUrl && count($detailItems) >= 2) {
            $nextPageUrl = $this->buildPageUrl($targetUrl, $page + 1);
        }

        return [
            'success'               => true,
            'mode'                  => $extracted['mode'],
            'detail_items'          => $detailItems,
            'sub_category_links'    => $subCategoryLinks,
            'active_category'       => $effectiveCategory,
            'next_page_url'         => $nextPageUrl,
            'total_found'           => count($detailItems),
            'http_code'             => (int) ($fetched['status'] ?? 200),
            'html_size'             => strlen($html),
            'source_type'           => ($extracted['mode'] === 'detail_page' ? 'HTML Cards / Links' : ($extracted['mode'] === 'direct_item' ? 'Direct Cards / JSON' : 'None')),
            'raw_candidates_sample' => $extracted['raw_candidates_sample'] ?? [],
            'total_body_links'      => $extracted['total_body_links'] ?? 0,
            'ajax_replay_status'    => $extracted['ajax_replay_status'] ?? '0 endpoint',
            'scanned_js_files'      => $extracted['scanned_js_files'] ?? [],
            'ajax_tested_log'       => $extracted['ajax_tested_log'] ?? [],
            'total_page'            => $totalPageFromAjax,
            'has_more_pages'        => $reachedKnownTotalPage ? false : ($extracted['has_more_pages'] ?? (!empty($nextPageUrl))),
        ];
    }

    /**
     * MODUL 2: Ekstraksi Mekanisme Filter Asli pada Tahap 1 (Universal Website-Agnostic)
     * Pindai kontrol filter di area konten utama: <select>, <input radio/checkbox>, <form>, dan tautan kategori
     */
    public function detectFiltersAndDropdowns(string $html, string $baseUrl): array
    {
        $dropdowns = [];
        $filterOptions = [];
        $globalHiddenInputs = [];

        $dom = $this->createDOMDocument($html);
        if (!$dom) {
            return ['available_dropdowns' => [], 'available_filters' => []];
        }

        // Pindai skrip aplikasi (inline & eksternal) untuk meresolusi nama parameter filter asli & flag trigger
        $collectedScripts = $this->collectPageScripts($html, $baseUrl);
        $jsMeta = $this->extractJsFilterMetadata($collectedScripts['script_codes'] ?? []);
        $idToParamMap = $jsMeta['id_to_param_map'] ?? [];
        if (!empty($jsMeta['filter_trigger_params'])) {
            foreach ($jsMeta['filter_trigger_params'] as $tk => $tv) {
                $globalHiddenInputs[$tk] = $tv;
            }
        }

        $xpath = new DOMXPath($dom);

        // Hapus navigasi global agar menu login / bahasa tidak terdeteksi sebagai filter (jangan hapus form filter)
        $this->stripNoiseFromDOM($xpath, false);

        // Kumpulkan hidden inputs global dari seluruh form di halaman
        $allForms = $xpath->query('//form');
        if ($allForms) {
            foreach ($allForms as $form) {
                $hNodes = $xpath->query('.//input[@type="hidden"]', $form);
                if ($hNodes) {
                    foreach ($hNodes as $hn) {
                        $hnName = trim($hn->getAttribute('name'));
                        $hnVal = trim($hn->getAttribute('value'));
                        if ($hnName !== '' && $hnVal !== '' && !preg_match('/(?:csrf|token)/i', $hnName)) {
                            $globalHiddenInputs[$hnName] = $hnVal;
                        }
                    }
                }
            }
        }

        // 1. Deteksi elemen <select> form
        $selectNodes = $xpath->query('//select');
        if ($selectNodes) {
            foreach ($selectNodes as $idx => $select) {
                $rawName = trim($select->getAttribute('name'));
                $rawId = trim($select->getAttribute('id'));
                $paramName = $rawName ?: ($rawId ?: ("filter_" . ($idx + 1)));

                // Resolusi nama parameter asli dari pemetaan JS jika <select> hanya menggunakan atribut id atau alias
                if ($rawName === '' && $rawId !== '') {
                    if (isset($idToParamMap[$rawId])) {
                        $paramName = $idToParamMap[$rawId];
                    } else {
                        $coreId = $this->extractCoreParamToken($rawId);
                        if ($coreId !== '' && isset($idToParamMap[$coreId])) {
                            $paramName = $idToParamMap[$coreId];
                        }
                    }
                } elseif ($rawName !== '' && isset($idToParamMap[$rawName])) {
                    $paramName = $idToParamMap[$rawName];
                }

                $labelNode = $xpath->query('preceding-sibling::label[1] | parent::*/label | ancestor::div[1]//label', $select)->item(0);
                $groupLabel = $labelNode ? trim($labelNode->textContent) : '';
                if ($groupLabel === '') {
                    $ph = trim($select->getAttribute('data-placeholder') ?: ($select->getAttribute('placeholder') ?: ($select->getAttribute('aria-label') ?: '')));
                    if ($ph !== '') {
                        $groupLabel = trim(preg_replace('/^(?:semua|pilih|all|select)\s+/i', '', $ph));
                    }
                }
                if ($groupLabel === '') {
                    $groupLabel = $paramName;
                }
                $groupLabel = trim(preg_replace('/\s+/', ' ', $groupLabel));

                // Temukan parent form jika ada untuk kontrak form asli
                $parentForm = $xpath->query('ancestor::form[1]', $select)->item(0);
                $formAction = $baseUrl;
                $formMethod = 'GET';
                $formHidden = $globalHiddenInputs;

                if ($parentForm instanceof DOMElement) {
                    $actionAttr = trim($parentForm->getAttribute('action'));
                    if (!empty($actionAttr)) {
                        $formAction = $this->resolveUrl($baseUrl, $actionAttr);
                    }
                    $m = strtoupper(trim($parentForm->getAttribute('method')));
                    if (!empty($m)) {
                        $formMethod = $m;
                    }
                    $hNodes = $xpath->query('.//input[@type="hidden"]', $parentForm);
                    if ($hNodes) {
                        $formHidden = $globalHiddenInputs;
                        foreach ($hNodes as $hn) {
                            $hnName = trim($hn->getAttribute('name'));
                            $hnVal = trim($hn->getAttribute('value'));
                            if ($hnName !== '' && $hnVal !== '' && !preg_match('/(?:csrf|token)/i', $hnName)) {
                                $formHidden[$hnName] = $hnVal;
                            }
                        }
                    }
                }

                $options = [];
                $validSubstantiveCount = 0;
                $cleanGroupLabel = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $groupLabel));
                $cleanParamName = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $paramName));

                // Helper deteksi opsi placeholder atau label grup dropdown bertingkat kosong (PERBAIKAN 2)
                $isPlaceholderOrGroupLabel = function(string $text, string $val) use ($cleanGroupLabel, $cleanParamName, $groupLabel): bool {
                    $t = strtolower(trim($text));
                    $v = strtolower(trim($val));

                    // 1. Value kosong, 0, #, -1, all, semua, pilih, atau null (PERBAIKAN 4)
                    if ($v === '' || $v === '0' || $v === '-1' || $v === '#' || in_array($v, ['null', 'all', 'semua', 'pilih'], true)) {
                        return true;
                    }

                    // 2. Awalan placeholder umum ("Pilih...", "Semua...", "--...", "Select...", "All...")
                    if (preg_match('/^(?:pilih|select|semua|all|\-\-|choose|\-)\b/i', $t) || preg_match('/^(?:pilih|select|semua|all|\-\-|choose|\-)\b/i', $v)) {
                        return true;
                    }

                    // 3. Opsi berlabel identik dengan nama grup (contoh: "Kelurahan/Desa" di grup "Kelurahan/Desa")
                    if (strtolower(trim($text)) === strtolower(trim($groupLabel)) || strtolower(trim($val)) === strtolower(trim($groupLabel))) {
                        return true;
                    }

                    // 4. Nama placeholder grup taksonomi / wilayah umum
                    $groupPattern = '/^(?:provinsi|kota[\/\s_\-]*kabupaten|kabupaten[\/\s_\-]*kota|kota|kabupaten|kecamatan|kelurahan[\/\s_\-]*desa|desa[\/\s_\-]*kelurahan|kelurahan|desa|wilayah|daerah|sektor|kategori|status)$/i';
                    if (preg_match($groupPattern, $t) || preg_match($groupPattern, $v)) {
                        return true;
                    }

                    // 5. Teks atau value identik dengan nama label grup atau nama parameter
                    $cleanT = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $t));
                    $cleanV = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $v));
                    if ($cleanT !== '' && ($cleanT === $cleanGroupLabel || $cleanT === $cleanParamName)) {
                        return true;
                    }
                    if ($cleanV !== '' && ($cleanV === $cleanGroupLabel || $cleanV === $cleanParamName)) {
                        return true;
                    }

                    // 6. Kombinasi kata placeholder + nama grup (misal "Pilih Provinsi", "Semua Kota/Kabupaten")
                    if (preg_match('/(?:pilih|semua|select|all)/i', $t) && preg_match('/(?:provinsi|kota|kabupaten|kecamatan|kelurahan|desa|wilayah|kategori)/i', $t)) {
                        return true;
                    }

                    return false;
                };

                $optionNodes = $xpath->query('.//option', $select);
                if ($optionNodes) {
                    foreach ($optionNodes as $opt) {
                        $optText = trim(preg_replace('/\s+/', ' ', $opt->textContent));
                        $optVal = trim($opt->getAttribute('value'));

                        // Lewati jika merupakan placeholder atau label nama grup
                        if ($isPlaceholderOrGroupLabel($optText, $optVal)) {
                            continue;
                        }

                        // Hanya sertakan jika memiliki nilai substantif riil yang berbeda dari placeholder
                        if ($optText !== '' && $optVal !== '') {
                            $validSubstantiveCount++;
                            $mergedParams = array_merge($formHidden, [$paramName => $optVal]);
                            $targetUrl = $this->buildMultiParamFilterUrl($formAction, $mergedParams);
                            $optData = [
                                'label'         => $optText,
                                'value'         => $optVal,
                                'param'         => $paramName,
                                'param_name'    => $paramName,
                                'param_value'   => $optVal,
                                'group'         => $groupLabel ?: $paramName,
                                'group_name'    => $groupLabel ?: $paramName,
                                'group_param'   => $paramName,
                                'hidden_inputs' => $formHidden,
                                'form_action'   => $formAction,
                                'target_url'    => $targetUrl,
                                'query_url'     => $targetUrl,
                                'method'        => $formMethod,
                                'params'        => $mergedParams,
                            ];
                            $options[] = $optData;
                        }
                    }
                }

                // HANYA simpan dropdown jika memiliki minimal 1 opsi substantif valid!
                // Dropdown bertingkat kosong (misal Kota/Kecamatan/Kelurahan tanpa opsi riil) DITOLAK TOTAL.
                if (!empty($options) && $validSubstantiveCount >= 1) {
                    $dropdowns[] = [
                        'name'          => $groupLabel ?: $paramName,
                        'param'         => $paramName,
                        'param_name'    => $paramName,
                        'form_action'   => $formAction,
                        'hidden_inputs' => $formHidden,
                        'options'       => array_slice($options, 0, 100),
                    ];
                    foreach ($options as $validOpt) {
                        $filterOptions[] = $validOpt;
                    }
                }
            }
        }

        // 2. Deteksi elemen filter radio/checkbox form
        $inputNodes = $xpath->query('//input[@type="radio" or @type="checkbox"]');
        if ($inputNodes) {
            $inputGroups = [];
            foreach ($inputNodes as $input) {
                $pName = trim($input->getAttribute('name'));
                $pVal = trim($input->getAttribute('value'));
                if (empty($pName) || empty($pVal) || preg_match('/^(?:csrf|token|_token)/i', $pName)) {
                    continue;
                }
                $lblNode = $xpath->query('following-sibling::label[1] | parent::label', $input)->item(0);
                $lblText = $lblNode ? trim(preg_replace('/\s+/', ' ', $lblNode->textContent)) : $pVal;

                // Parent form untuk input ini
                $parentForm = $xpath->query('ancestor::form[1]', $input)->item(0);
                $formAction = $baseUrl;
                $formMethod = 'GET';
                $formHidden = $globalHiddenInputs;

                if ($parentForm instanceof DOMElement) {
                    $actionAttr = trim($parentForm->getAttribute('action'));
                    if (!empty($actionAttr)) {
                        $formAction = $this->resolveUrl($baseUrl, $actionAttr);
                    }
                    $m = strtoupper(trim($parentForm->getAttribute('method')));
                    if (!empty($m)) {
                        $formMethod = $m;
                    }
                    $hNodes = $xpath->query('.//input[@type="hidden"]', $parentForm);
                    if ($hNodes) {
                        $formHidden = [];
                        foreach ($hNodes as $hn) {
                            $hnName = trim($hn->getAttribute('name'));
                            $hnVal = trim($hn->getAttribute('value'));
                            if ($hnName !== '' && !preg_match('/^(?:csrf_test_name|_token|csrf_token)$/i', $hnName)) {
                                $formHidden[$hnName] = $hnVal;
                            }
                        }
                    }
                }

                if ($lblText !== '' && !preg_match('/^(?:pilih|select|semua|all|\-\-)/i', $lblText)) {
                    $mergedParams = array_merge($formHidden, [$pName => $pVal]);
                    $targetUrl = $this->buildMultiParamFilterUrl($formAction, $mergedParams);
                    $optData = [
                        'label'         => $lblText,
                        'value'         => $pVal,
                        'param'         => $pName,
                        'param_name'    => $pName,
                        'param_value'   => $pVal,
                        'group'         => ucfirst($pName),
                        'group_name'    => ucfirst($pName),
                        'group_param'   => $pName,
                        'hidden_inputs' => $formHidden,
                        'form_action'   => $formAction,
                        'target_url'    => $targetUrl,
                        'query_url'     => $targetUrl,
                        'method'        => $formMethod,
                        'params'        => $mergedParams,
                    ];
                    $inputGroups[$pName][] = $optData;
                    $filterOptions[] = $optData;
                }
            }
            foreach ($inputGroups as $gName => $gOptions) {
                if (count($gOptions) >= 2) {
                    $dropdowns[] = [
                        'name'          => ucfirst($gName),
                        'param'         => $gName,
                        'param_name'    => $gName,
                        'form_action'   => $baseUrl,
                        'hidden_inputs' => $globalHiddenInputs,
                        'options'       => array_slice($gOptions, 0, 100),
                    ];
                }
            }
        }

        // 3. Deteksi elemen filter berbasis <details> / accordion (hanya jika tidak membungkus <select> atau <input> yang sudah dideteksi)
        $detailsNodes = $xpath->query('//details');
        if ($detailsNodes) {
            foreach ($detailsNodes as $details) {
                $innerFormControls = $xpath->query('.//select | .//input[@type="radio" or @type="checkbox"]', $details);
                if ($innerFormControls && $innerFormControls->length > 0) {
                    continue;
                }
                $summaryNode = $xpath->query('.//summary', $details)->item(0);
                $groupName = $summaryNode ? trim(preg_replace('/\s+/', ' ', $summaryNode->textContent)) : 'Kategori / Filter';
                $labels = $xpath->query('.//label', $details);
                $options = [];
                if ($labels) {
                    foreach ($labels as $lbl) {
                        $txt = trim(preg_replace('/\s+/', ' ', $lbl->textContent));
                        if (
                            $txt !== '' &&
                            strlen($txt) < 80 &&
                            !preg_match('/^(?:pilih|select|semua|all|\-\-)/i', $txt) &&
                            !preg_match('/^(?:provinsi|kota[\/\s_\-]*kabupaten|kabupaten[\/\s_\-]*kota|kota|kabupaten|kecamatan|kelurahan[\/\s_\-]*desa|desa[\/\s_\-]*kelurahan|kelurahan|desa|wilayah|daerah|sektor|kategori|sub\s*kategori|status)$/i', $txt)
                        ) {
                            $targetUrl = $this->buildFilterUrl($baseUrl, 'kategori', $txt);
                            $optData = [
                                'label'         => $txt,
                                'value'         => $txt,
                                'param'         => 'kategori',
                                'param_name'    => 'kategori',
                                'param_value'   => $txt,
                                'group'         => $groupName,
                                'group_name'    => $groupName,
                                'group_param'   => 'kategori',
                                'hidden_inputs' => $globalHiddenInputs,
                                'form_action'   => $baseUrl,
                                'target_url'    => $targetUrl,
                                'query_url'     => $targetUrl,
                                'method'        => 'GET',
                                'params'        => ['kategori' => $txt],
                            ];
                            $options[] = $optData;
                            $filterOptions[] = $optData;
                        }
                    }
                }
                if (!empty($options)) {
                    $dropdowns[] = [
                        'name'          => $groupName,
                        'param'         => 'kategori',
                        'param_name'    => 'kategori',
                        'form_action'   => $baseUrl,
                        'hidden_inputs' => $globalHiddenInputs,
                        'options'       => array_slice($options, 0, 50),
                    ];
                }
            }
        }

        // 4. Deteksi tautan kategori / filter langsung di area konten
        $filterLinks = $xpath->query('//a[contains(@href, "kategori") or contains(@href, "category") or contains(@href, "filter") or contains(@href, "type") or contains(@href, "sektor") or contains(@href, "wilayah") or contains(@href, "status")]');
        if ($filterLinks) {
            $existingLabels = array_column($filterOptions, 'label');
            foreach ($filterLinks as $a) {
                $text = trim(preg_replace('/\s+/', ' ', $a->textContent));
                $href = trim($a->getAttribute('href'));
                if (
                    $text !== '' &&
                    strlen($text) < 60 &&
                    !in_array($text, $existingLabels, true) &&
                    !preg_match('/^(?:semua|all|lihat|baca|next|prev)/i', $text) &&
                    !preg_match('/^(?:provinsi|kota[\/\s_\-]*kabupaten|kabupaten[\/\s_\-]*kota|kota|kabupaten|kecamatan|kelurahan|desa|wilayah|daerah|sektor|kategori|status|pilih|select)$/i', $text)
                ) {
                    $absLink = $this->resolveUrl($baseUrl, $href);
                    $filterOptions[] = [
                        'label'         => $text,
                        'value'         => $text,
                        'param'         => 'kategori',
                        'param_name'    => 'kategori',
                        'param_value'   => $text,
                        'group'         => 'Kategori / Filter Web',
                        'group_name'    => 'Kategori / Filter Web',
                        'group_param'   => 'kategori',
                        'hidden_inputs' => $globalHiddenInputs,
                        'form_action'   => $baseUrl,
                        'target_url'    => $absLink,
                        'query_url'     => $absLink,
                        'method'        => 'GET',
                        'params'        => ['filter' => $text],
                    ];
                    $existingLabels[] = $text;
                }
            }
        }

        return [
            'available_dropdowns' => $dropdowns,
            'available_filters'   => $filterOptions,
            'hidden_inputs'       => $globalHiddenInputs,
        ];
    }

    /**
     * Mengekstrak token inti (core semantic token) dari nama parameter / ID elemen form secara universal
     */
    public function extractCoreParamToken(string $paramName): string
    {
        $clean = strtolower(trim($paramName));
        if ($clean === '') {
            return '';
        }
        $clean = preg_replace('/^(?:_+|filter[-_]+|select[-_]+|dd[-_]+|cmb[-_]+|input[-_]+|txt[-_]+|field[-_]+|search[-_]+|param[-_]+|opt[-_]+)+/i', '', $clean);
        $clean = preg_replace('/(?:[-_]+id|[-_]+filter|[-_]+val|[-_]+value|[-_]+input|[-_]+select|[-_]+field|[-_]+param|[-_]+code|[-_]+kode)+$/i', '', $clean);
        return trim($clean, '_- ');
    }

    /**
     * Mengumpulkan seluruh skrip inline dan eksternal same-origin dari suatu halaman
     */
    public function collectPageScripts(string $html, string $baseUrl): array
    {
        $baseHost = parse_url($baseUrl, PHP_URL_HOST) ?? '';
        $candidateScriptUrls = [];
        $vendorPattern = '/(?:jquery|bootstrap|popper|font-?awesome|leaflet|mapbox|google|gtag|analytics|fbevents|sweetalert|select2|datatables|swiper|owl\.carousel|aos|chart(?:\.min)?\.js|moment|tinymce|lodash|alpine|vue|react)/i';

        $scriptCodes = [];
        $scannedJsFiles = [];

        if (preg_match_all('/<script\b([^>]*)>(.*?)<\/script>/is', $html, $inlineMatches, PREG_SET_ORDER)) {
            $inlineIdx = 0;
            foreach ($inlineMatches as $m) {
                $attrs = $m[1] ?? '';
                $body = trim($m[2] ?? '');

                if (preg_match('/\bsrc=[\'"]([^\'"]+)[\'"]/i', $attrs, $sm)) {
                    $src = trim($sm[1]);
                    if (!empty($src) && !str_starts_with($src, '#') && !str_starts_with($src, 'data:')) {
                        $absScriptUrl = str_starts_with($src, '//')
                            ? ((parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https') . ':' . $src)
                            : $this->resolveUrl($baseUrl, $src);
                        $srcParsed = parse_url($absScriptUrl);
                        $srcHost = $srcParsed['host'] ?? '';
                        if (!empty($srcHost) && (strcasecmp($srcHost, $baseHost) === 0 || str_ends_with(strtolower($srcHost), '.' . strtolower($baseHost)))) {
                            $scriptFileName = basename($srcParsed['path'] ?? $src);
                            if (!preg_match($vendorPattern, $src) && !preg_match($vendorPattern, $scriptFileName)) {
                                $candidateScriptUrls[$absScriptUrl] = $scriptFileName;
                            }
                        }
                    }
                }

                if (!empty($body)) {
                    $cleanBody = preg_replace('/<!--.*?-->/s', '', $body);
                    $cleanBody = preg_replace('/^\s*\/\/\s*<!\[CDATA\[|^\s*<!\[CDATA\[|\/\/\s*\]\]>\s*$|\]\]>\s*$/m', '', $cleanBody);
                    $cleanBody = trim($cleanBody);
                    if (!empty($cleanBody)) {
                        $inlineIdx++;
                        $scriptCodes[] = $cleanBody;
                        $scannedJsFiles[] = "inline-script (#{$inlineIdx})";
                    }
                }
            }
        }

        if (preg_match_all('/<script\b[^>]*\bsrc=[\'"]([^\'"]+)[\'"]/i', $html, $srcMatches)) {
            foreach ($srcMatches[1] as $src) {
                $cleanSrc = trim($src);
                if (empty($cleanSrc) || str_starts_with($cleanSrc, '#') || str_starts_with($cleanSrc, 'data:')) {
                    continue;
                }
                $absScriptUrl = str_starts_with($cleanSrc, '//')
                    ? ((parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https') . ':' . $cleanSrc)
                    : $this->resolveUrl($baseUrl, $cleanSrc);
                $srcParsed = parse_url($absScriptUrl);
                $srcHost = $srcParsed['host'] ?? '';
                if (empty($srcHost) || (strcasecmp($srcHost, $baseHost) !== 0 && !str_ends_with(strtolower($srcHost), '.' . strtolower($baseHost)))) {
                    continue;
                }
                $scriptFileName = basename($srcParsed['path'] ?? $cleanSrc);
                if (preg_match($vendorPattern, $cleanSrc) || preg_match($vendorPattern, $scriptFileName)) {
                    continue;
                }
                $candidateScriptUrls[$absScriptUrl] = $scriptFileName;
            }
        }

        $targetScriptUrls = array_slice($candidateScriptUrls, 0, 15, true);
        if (!empty($targetScriptUrls)) {
            $downloadedScripts = $this->downloadScriptsParallel($targetScriptUrls, $baseUrl);
            foreach ($downloadedScripts as $sUrl => $scriptInfo) {
                $scannedJsFiles[] = $scriptInfo['name'];
                if ($scriptInfo['http_code'] === 200 && !empty($scriptInfo['code'])) {
                    $scriptCodes[] = $scriptInfo['code'];
                }
            }
        }

        return [
            'script_codes'     => $scriptCodes,
            'scanned_js_files' => array_values(array_unique($scannedJsFiles)),
        ];
    }

    /**
     * Memindai kode JavaScript untuk menemukan key objek `data: { ... }` AJAX, parameter URL,
     * pemetaan selector ID elemen (#id) ke parameter AJAX/URL, serta flag trigger filter.
     */
    public function extractJsFilterMetadata(array $scriptCodes): array
    {
        $ajaxDataKeys = [];
        $urlParamNames = [];
        $idToParamMap = [];
        $filterTriggerParams = [];

        foreach ($scriptCodes as $js) {
            if (!is_string($js) || $js === '') {
                continue;
            }

            // 1. Pindai blok data: { ... } di dalam $.ajax / axios / fetch
            if (preg_match_all('/[\'"]?data[\'"]?\s*:\s*\{([^}]+)\}/is', $js, $dataBlocks)) {
                foreach ($dataBlocks[1] as $block) {
                    if (preg_match_all('/(?:[\'"]([a-zA-Z0-9_\-]+)[\'"]|(?<![a-zA-Z0-9_\-\[\]])([a-zA-Z0-9_]+))\s*:\s*([a-zA-Z0-9_\$\.\(\)\'"]+)/', $block, $kvMatches, PREG_SET_ORDER)) {
                        foreach ($kvMatches as $kv) {
                            $k = !empty($kv[1]) ? $kv[1] : ($kv[2] ?? '');
                            $vExpr = trim($kv[3] ?? '');
                            if ($k !== '' && !in_array(strtolower($k), ['url', 'type', 'method', 'datatype', 'async', 'cache', 'headers', 'success', 'error', 'beforesend', 'complete'], true)) {
                                $ajaxDataKeys[$k] = $vExpr;
                            }
                        }
                    }
                }
            }

            // 2. Pindai pembacaan parameter URL di JS: getURLData(..., 'param'), searchParams.get('param'), dll.
            if (preg_match_all('/(?:getURLData|getUrlParameter|getParameterByName|getQueryParam)\s*\([^,]+,\s*[\'"]([a-zA-Z0-9_\-]+)[\'"]\s*\)/i', $js, $gm)) {
                foreach ($gm[1] as $pName) {
                    $urlParamNames[$pName] = $pName;
                }
            }
            if (preg_match_all('/searchParams\.(?:get|set|has|append)\s*\(\s*[\'"]([a-zA-Z0-9_\-]+)[\'"]/i', $js, $sm)) {
                foreach ($sm[1] as $pName) {
                    $urlParamNames[$pName] = $pName;
                }
            }
            if (preg_match_all('/[\'"\?&]([a-zA-Z0-9_]{2,35})=[\'"]\s*\+\s*([a-zA-Z0-9_\$]+)/', $js, $qm, PREG_SET_ORDER)) {
                foreach ($qm as $qMatch) {
                    $pName = $qMatch[1];
                    $varName = $qMatch[2];
                    $urlParamNames[$pName] = $pName;
                    $idToParamMap[$varName] = $pName;
                }
            }

            // 3. Pindai flag trigger filter statis di JS: ['_on_filter=true'] atau '_on_filter=1'
            if (preg_match_all('/[\'"](_?[a-zA-Z0-9_]*on_?filter[a-zA-Z0-9_]*)=(true|1|yes)[\'"]/i', $js, $tm, PREG_SET_ORDER)) {
                foreach ($tm as $tMatch) {
                    $filterTriggerParams[$tMatch[1]] = $tMatch[2];
                }
            }

            // 4. Lacak deklarasi variabel dari selector ID jQuery/DOM: var x = ... $('#elem_id').val()
            $varToElemId = [];
            if (preg_match_all('/(?:var|let|const)?\s*([a-zA-Z0-9_\$]+)\s*=\s*[^;\n]*?\$\(\s*[\'"]#([a-zA-Z0-9_\-]+)[\'"]\s*\)\.val\(\)/i', $js, $vm, PREG_SET_ORDER)) {
                foreach ($vm as $vMatch) {
                    $varName = trim($vMatch[1]);
                    $elemId = trim($vMatch[2]);
                    $varToElemId[$varName] = $elemId;
                    if (isset($idToParamMap[$varName])) {
                        $idToParamMap[$elemId] = $idToParamMap[$varName];
                    }
                }
            }

            foreach ($ajaxDataKeys as $ajaxKey => $valExpr) {
                if (isset($varToElemId[$valExpr])) {
                    $elemId = $varToElemId[$valExpr];
                    $idToParamMap[$elemId] = $ajaxKey;
                }
                if (preg_match('/^[a-zA-Z0-9_]+$/', $valExpr) && $valExpr !== $ajaxKey) {
                    $idToParamMap[$valExpr] = $ajaxKey;
                }
            }
        }

        // 5. Lengkapi idToParamMap dengan pencocokan Core Token terhadap urlParamNames & ajaxDataKeys
        $allRealParams = array_unique(array_merge(array_keys($urlParamNames), array_keys($ajaxDataKeys)));
        foreach ($allRealParams as $realParam) {
            if (preg_match('/(?:csrf|token|^_?on_?filter$|^_?last_?id$|^page$|^limit$|^offset$)/i', $realParam)) {
                continue;
            }
            $core = $this->extractCoreParamToken($realParam);
            if ($core !== '') {
                if (!isset($idToParamMap[$core])) {
                    $idToParamMap[$core] = $realParam;
                }
                if (!isset($idToParamMap['filter_' . $core])) {
                    $idToParamMap['filter_' . $core] = $realParam;
                }
            }
        }

        return [
            'ajax_data_keys'        => array_keys($ajaxDataKeys),
            'url_param_names'       => array_keys($urlParamNames),
            'id_to_param_map'       => $idToParamMap,
            'filter_trigger_params' => $filterTriggerParams,
        ];
    }

    /**
     * PARALLEL INTERNAL JS SCRIPT FETCHER (`curl_multi`):
     * Mengunduh file script JS same-origin secara paralel via curl_multi (maks 15 file) dengan in-memory cache.
     *
     * @param array<string, string> $scriptUrls [ absUrl => scriptFileName ]
     * @param string $baseUrl
     * @return array<string, array{name: string, http_code: int, code: string}>
     */
    public function downloadScriptsParallel(array $scriptUrls, string $baseUrl): array
    {
        $contents = [];
        if (empty($scriptUrls)) {
            return $contents;
        }

        $urlsToFetch = [];
        foreach ($scriptUrls as $sUrl => $sName) {
            if (isset($this->downloadedScriptsCache[$sUrl])) {
                $contents[$sUrl] = $this->downloadedScriptsCache[$sUrl];
            } else {
                $urlsToFetch[$sUrl] = $sName;
            }
        }

        if (empty($urlsToFetch)) {
            return $contents;
        }

        $multiHandle = curl_multi_init();
        $curlHandles = [];

        foreach ($urlsToFetch as $sUrl => $sName) {
            $cookiePath = $this->getCookieFile($baseUrl ?: $sUrl);
            $ch = curl_init($sUrl);
            curl_setopt_array($ch, [
                CURLOPT_URL            => $sUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_COOKIEFILE     => $cookiePath,
                CURLOPT_COOKIEJAR      => $cookiePath,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_ENCODING       => '',
                CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                CURLOPT_USERAGENT      => $this->userAgent,
                CURLOPT_REFERER        => $baseUrl,
                CURLOPT_HTTPHEADER     => [
                    'Accept: application/javascript, text/javascript, */*',
                    'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
                    'Sec-Ch-Ua: "Google Chrome";v="131", "Chromium";v="131", "Not_A Brand";v="24"',
                    'Sec-Ch-Ua-Mobile: ?0',
                    'Sec-Ch-Ua-Platform: "Windows"',
                    'Sec-Fetch-Dest: script',
                    'Sec-Fetch-Mode: no-cors',
                    'Sec-Fetch-Site: same-origin',
                    'Referer: ' . $baseUrl,
                    'User-Agent: ' . $this->userAgent,
                ],
            ]);
            curl_multi_add_handle($multiHandle, $ch);
            $curlHandles[$sUrl] = $ch;
        }

        $running = null;
        do {
            $status = curl_multi_exec($multiHandle, $running);
            if ($running) {
                curl_multi_select($multiHandle, 0.05);
            }
        } while ($running > 0 && $status === CURLM_OK);

        foreach ($curlHandles as $sUrl => $ch) {
            $content = curl_multi_getcontent($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($multiHandle, $ch);
            curl_close($ch);

            $sName = $urlsToFetch[$sUrl] ?? basename($sUrl);
            $info = [
                'name'      => $sName,
                'http_code' => (int) $httpCode,
                'code'      => ($httpCode === 200 && is_string($content)) ? $content : '',
            ];
            $contents[$sUrl] = $info;
            if ($info['http_code'] === 200 && $info['code'] !== '') {
                $this->downloadedScriptsCache[$sUrl] = $info;
            }
        }
        curl_multi_close($multiHandle);

        return $contents;
    }

    /**
     * Menjalankan satu percobaan request AJAX HTTP (GET, POST_FORM, POST_JSON).
     *
     * @param string $url
     * @param string $method 'GET' | 'POST_FORM' | 'POST_JSON'
     * @param array $params
     * @param array $headers
     * @param string $baseUrl
     * @return array{http_code: int, response: string}
     */
    public function executeAjaxTrial(string $url, string $method, array $params, array $headers, string $baseUrl): array
    {
        $cookiePath = $this->getCookieFile($baseUrl ?: $url);
        $stealthHeaders = array_merge([
            'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
            'Sec-Ch-Ua: "Google Chrome";v="131", "Chromium";v="131", "Not_A Brand";v="24"',
            'Sec-Ch-Ua-Mobile: ?0',
            'Sec-Ch-Ua-Platform: "Windows"',
            'Sec-Fetch-Dest: empty',
            'Sec-Fetch-Mode: cors',
            'Sec-Fetch-Site: same-origin',
        ], $headers);

        $maxRetries = 2;
        $attempt = 0;
        $res = '';
        $httpCode = 0;

        while ($attempt <= $maxRetries) {
            $attempt++;
            $ch = curl_init();
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_COOKIEFILE     => $cookiePath,
                CURLOPT_COOKIEJAR      => $cookiePath,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_ENCODING       => '',
                CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                CURLOPT_USERAGENT      => $this->userAgent,
                CURLOPT_REFERER        => $baseUrl,
                CURLOPT_HTTPHEADER     => $stealthHeaders,
            ];

            if ($method === 'GET') {
                $opts[CURLOPT_URL] = $url;
            } elseif ($method === 'POST_FORM') {
                $opts[CURLOPT_URL] = $url;
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
            } elseif ($method === 'POST_JSON') {
                $opts[CURLOPT_URL] = $url;
                $opts[CURLOPT_POST] = true;
                $opts[CURLOPT_POSTFIELDS] = json_encode($params, JSON_UNESCAPED_UNICODE);
            }

            curl_setopt_array($ch, $opts);
            $execRes = curl_exec($ch);
            $res = is_string($execRes) ? $execRes : '';
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode >= 200 && $httpCode < 400 && $res !== '') {
                break;
            }
            if (in_array($httpCode, [429, 503], true) && $attempt <= $maxRetries) {
                usleep(250000 * $attempt);
                continue;
            }
            break;
        }

        return [
            'http_code' => $httpCode,
            'response'  => $res,
        ];
    }

    /**
     * UNIVERSAL AJAX / XHR ENDPOINT & JS TEMPLATE DISCOVERY & REPLAY
     * Mendeteksi dan mengeksekusi endpoint AJAX pemuat daftar dinamis (JSON maupun HTML snippets).
     * Menganalisis seluruh skrip internal via curl_multi paralel dan mereplay via GET, POST Form, dan POST JSON.
     */
    public function discoverAndReplayAjaxEndpoint(
        string $html,
        string $baseUrl,
        ?string $filterLabel = null,
        int $page = 1,
        array $extraFilterParams = [],
        int $maxUrls = 100
    ): array {
        $detailUrls = [];
        $directItems = [];
        $ajaxReplayStatus = '0 endpoint';
        $ajaxTestedLog = [];
        $scannedJsFiles = [];

        // 1. Ekstrak seluruh skrip inline <script>...</script> dan kandidat skrip eksternal
        $baseHost = parse_url($baseUrl, PHP_URL_HOST) ?? '';
        $candidateScriptUrls = [];
        $vendorPattern = '/(?:jquery|bootstrap|popper|font-?awesome|leaflet|mapbox|google|gtag|analytics|fbevents|sweetalert|select2|datatables|swiper|owl\.carousel|aos|chart(?:\.min)?\.js|moment|tinymce|lodash|alpine|vue|react)/i';

        $scriptCodes = [];
        if (preg_match_all('/<script\b([^>]*)>(.*?)<\/script>/is', $html, $inlineMatches, PREG_SET_ORDER)) {
            $inlineIdx = 0;
            foreach ($inlineMatches as $m) {
                $attrs = $m[1] ?? '';
                $body = trim($m[2] ?? '');

                // Deteksi atribut src jika ada di dalam tag
                if (preg_match('/\bsrc=[\'"]([^\'"]+)[\'"]/i', $attrs, $sm)) {
                    $src = trim($sm[1]);
                    if (!empty($src) && !str_starts_with($src, '#') && !str_starts_with($src, 'data:')) {
                        $absScriptUrl = str_starts_with($cleanSrc ?? $src, '//')
                            ? ((parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https') . ':' . $src)
                            : $this->resolveUrl($baseUrl, $src);
                        $srcParsed = parse_url($absScriptUrl);
                        $srcHost = $srcParsed['host'] ?? '';
                        if (!empty($srcHost) && (strcasecmp($srcHost, $baseHost) === 0 || str_ends_with(strtolower($srcHost), '.' . strtolower($baseHost)))) {
                            $scriptFileName = basename($srcParsed['path'] ?? $src);
                            if (!preg_match($vendorPattern, $src) && !preg_match($vendorPattern, $scriptFileName)) {
                                $candidateScriptUrls[$absScriptUrl] = $scriptFileName;
                            }
                        }
                    }
                }

                if (!empty($body)) {
                    $cleanBody = preg_replace('/<!--.*?-->/s', '', $body);
                    $cleanBody = preg_replace('/^\s*\/\/\s*<!\[CDATA\[|^\s*<!\[CDATA\[|\/\/\s*\]\]>\s*$|\]\]>\s*$/m', '', $cleanBody);
                    $cleanBody = trim($cleanBody);
                    if (!empty($cleanBody)) {
                        $inlineIdx++;
                        $scriptCodes[] = $cleanBody;
                        $scannedJsFiles[] = "inline-script (#{$inlineIdx})";
                    }
                }
            }
        }

        // 2. Ekstrak seluruh tag <script src="..."> (termasuk tag tanpa closing tag terpisah)
        if (preg_match_all('/<script\b[^>]*\bsrc=[\'"]([^\'"]+)[\'"]/i', $html, $srcMatches)) {
            foreach ($srcMatches[1] as $src) {
                $cleanSrc = trim($src);
                if (empty($cleanSrc) || str_starts_with($cleanSrc, '#') || str_starts_with($cleanSrc, 'data:')) {
                    continue;
                }

                $absScriptUrl = str_starts_with($cleanSrc, '//')
                    ? ((parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https') . ':' . $cleanSrc)
                    : $this->resolveUrl($baseUrl, $cleanSrc);

                $srcParsed = parse_url($absScriptUrl);
                $srcHost = $srcParsed['host'] ?? '';

                if (empty($srcHost) || (strcasecmp($srcHost, $baseHost) !== 0 && !str_ends_with(strtolower($srcHost), '.' . strtolower($baseHost)))) {
                    continue;
                }

                $scriptFileName = basename($srcParsed['path'] ?? $cleanSrc);

                if (preg_match($vendorPattern, $cleanSrc) || preg_match($vendorPattern, $scriptFileName)) {
                    continue;
                }

                $candidateScriptUrls[$absScriptUrl] = $scriptFileName;
            }
        }

        // Unduh seluruh file JS aplikasi same-origin paralel via downloadScriptsParallel (maks 15 file)
        $targetScriptUrls = array_slice($candidateScriptUrls, 0, 15, true);
        if (!empty($targetScriptUrls)) {
            $downloadedScripts = $this->downloadScriptsParallel($targetScriptUrls, $baseUrl);
            foreach ($downloadedScripts as $sUrl => $scriptInfo) {
                $scannedJsFiles[] = $scriptInfo['name'];
                if ($scriptInfo['http_code'] === 200 && !empty($scriptInfo['code'])) {
                    $scriptCodes[] = $scriptInfo['code'];
                }
            }
        }
        $scannedJsFiles = array_values(array_unique($scannedJsFiles));

        // 3. Deteksi Endpoint AJAX Kandidat & Preferensi Metode HTTP dari Form & JS
        $candidateEndpoints = [];
        $endpointPreferredMethod = []; // [ endpoint => 'GET' | 'POST' ]

        // A. Pindai atribut action pada seluruh <form> di $html
        if (preg_match_all('/<form\b([^>]*)>/i', $html, $formMatches)) {
            foreach ($formMatches[1] as $fAttrs) {
                if (preg_match('/\baction=[\'"]([^\'"]+)[\'"]/i', $fAttrs, $am)) {
                    $act = trim($am[1]);
                    if (!empty($act) && !str_starts_with($act, '#') && !str_starts_with($act, 'javascript:')) {
                        $absAct = $this->resolveUrl($baseUrl, $act);
                        $candidateEndpoints[] = $absAct;
                        if (preg_match('/\bmethod=[\'"]POST[\'"]/i', $fAttrs)) {
                            $endpointPreferredMethod[$absAct] = 'POST';
                            $endpointPreferredMethod[$act] = 'POST';
                        }
                    }
                }
            }
        }

        // B. Pindai variabel/konstanta URL di JS (misal var url = ..., const apiUrl = ..., base_url + '...')
        $varUrlPatterns = [
            '/(?:var|let|const)\s+[a-zA-Z0-9_$]*(?:url|endpoint|api|path|action|route|target)[a-zA-Z0-9_$]*\s*=\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/(?:var|let|const)\s+[a-zA-Z0-9_$]*(?:url|endpoint|api|path|action|route|target)[a-zA-Z0-9_$]*\s*=\s*(?:base_url|baseUrl|site_url|APP_URL|API_URL|urlBase|window\.location\.origin)\s*\+\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/(?:base_url|baseUrl|site_url|APP_URL|API_URL|urlBase|window\.location\.origin)\s*\+\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
        ];
        foreach ($scriptCodes as $js) {
            foreach ($varUrlPatterns as $regex) {
                if (preg_match_all($regex, $js, $vMatches)) {
                    foreach ($vMatches[1] as $vep) {
                        $cleanVep = trim($vep);
                        if (!empty($cleanVep) && !str_starts_with($cleanVep, '#') && !preg_match('/\.(css|png|jpe?g|gif|svg|woff2?|ttf|ico|map)$/i', $cleanVep)) {
                            $candidateEndpoints[] = $cleanVep;
                        }
                    }
                }
            }
        }

        // C. Standard AJAX patterns: $.ajax, $.post, $.get, fetch, axios, xhr.open, template literals
        $endpointPatterns = [
            // 1. $.ajax({ url: '...', type: 'POST' }) atau $.ajax({ 'url': '...', 'type': 'POST' })
            '/[\'"`]?(?:url|endpoint|action|href)[\'"]?\s*:\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/[\'"`]?(?:url|endpoint|action|href)[\'"]?\s*:\s*(?:base_url|baseUrl|site_url|APP_URL|API_URL|urlBase|window\.location\.origin)\s*\+\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',

            // 2. $.post(...), $.get(...), $.getJSON(...)
            '/\$\.post\s*\(\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/\$\.post\s*\(\s*(?:base_url|baseUrl|site_url|APP_URL|API_URL|urlBase|window\.location\.origin)\s*\+\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/\$\.(?:get|getJSON)\s*\(\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/\$\.(?:get|getJSON)\s*\(\s*(?:base_url|baseUrl|site_url|APP_URL|API_URL|urlBase|window\.location\.origin)\s*\+\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',

            // 3. $(...).load(...)
            '/\$\([^)]+\)\.load\s*\(\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/\$\([^)]+\)\.load\s*\(\s*(?:base_url|baseUrl|site_url)\s*\+\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',

            // 4. fetch(...), axios.get(...), axios.post(...), axios({ url: ... })
            '/fetch\s*\(\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/fetch\s*\(\s*(?:base_url|baseUrl|site_url|APP_URL|API_URL|urlBase)\s*\+\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/axios\.(?:get|post)\s*\(\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/axios\.(?:get|post)\s*\(\s*(?:base_url|baseUrl|site_url)\s*\+\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/axios\s*\(\s*\{[^}]*[\'"]?url[\'"]?\s*:\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',

            // 5. xhr.open('GET|POST', ...)
            '/xhr\.open\s*\(\s*[\'"](?:GET|POST)[\'"]\s*,\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',
            '/xhr\.open\s*\(\s*[\'"](?:GET|POST)[\'"]\s*,\s*(?:base_url|baseUrl|site_url)\s*\+\s*[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)+)[\'"`]/i',

            // 6. Template literals `${baseUrl}/...` or `/api/...`
            '/`(?:\$\{[a-zA-Z0-9_\.]+\})?(\/[a-zA-Z0-9_\-\.]+\/(?:getData[a-zA-Z0-9_\-]*|get[a-zA-Z0-9_\-]+|load[a-zA-Z0-9_\-]+|fetch[a-zA-Z0-9_\-]+|items?|list|filter|search|companies|directory|api\/[a-zA-Z0-9_\-]+|\w+))`/',

            // 7. Generic path endpoints & REST API patterns (/api/, /primary/, /v1/, /v2/, /rest/, /ajax/, /Get*, /list, /search, /companies, /directory)
            '/[\'"`](\.?(?:\/[a-zA-Z0-9_\-]+)*\/(?:getData[a-zA-Z0-9_\-]*|get[a-zA-Z0-9_\-]+|load[a-zA-Z0-9_\-]+|fetch[a-zA-Z0-9_\-]+|items?|list|filter|search|companies|directory|profiles?|api\/[a-zA-Z0-9_\-\/]+|primary\/[a-zA-Z0-9_\-\/]+|v[123]\/[a-zA-Z0-9_\-\/]+|rest\/[a-zA-Z0-9_\-\/]+|ajax\/[a-zA-Z0-9_\-\/]+))(?:\?[a-zA-Z0-9_\-=&%]+)?[\'"`]/i',
            '/[\'"`](\/(?:api|primary|rest|ajax|v1|v2)\/[a-zA-Z0-9_\-\/]+(?:\?[a-zA-Z0-9_\-=&%]+)?)[\'"`]/i',
        ];

        foreach ($scriptCodes as $js) {
            foreach ($endpointPatterns as $regex) {
                if (preg_match_all($regex, $js, $matches)) {
                    foreach ($matches[1] as $ep) {
                        $cleanEp = trim($ep);
                        if (empty($cleanEp) || str_starts_with($cleanEp, '#')) continue;
                        if (preg_match('/\.(css|png|jpe?g|gif|svg|woff2?|ttf|ico|map)$/i', $cleanEp)) continue;
                        if (preg_match('/(google|facebook|analytics|cdn|gtm|stats|clarity|hotjar|recaptcha|fonts|stripe|paypal)/i', $cleanEp)) continue;

                        $candidateEndpoints[] = $cleanEp;

                        // Deteksi preferensi method
                        if (!isset($endpointPreferredMethod[$cleanEp])) {
                            if (preg_match('/\$\.post\s*\([^)]*' . preg_quote($cleanEp, '/') . '/i', $js) || preg_match('/axios\.post\s*\([^)]*' . preg_quote($cleanEp, '/') . '/i', $js)) {
                                $endpointPreferredMethod[$cleanEp] = 'POST';
                            } elseif (preg_match('/(?:[\'"`]?(?:type|method)[\'"]?\s*:\s*[\'"`]POST[\'"`][^}]*' . preg_quote($cleanEp, '/') . '|' . preg_quote($cleanEp, '/') . '[^}]*[\'"`]?(?:type|method)[\'"]?\s*:\s*[\'"`]POST[\'"`])/is', $js)) {
                                $endpointPreferredMethod[$cleanEp] = 'POST';
                            }
                        }
                    }
                }
            }
        }

        $candidateEndpoints = array_values(array_unique($candidateEndpoints));
        // Sort candidate endpoints berdasarkan prioritas data kartu/entitas vs visual/peta
        usort($candidateEndpoints, function($a, $b) {
            $scoreEndpoint = function($url) {
                $score = 0;
                $clean = strtolower($url);
                // Aksi spesifik pengambilan data entitas
                if (preg_match('/(?:get_?data|fetch_?data|load_?data|read_?data|ambil_?data)/i', $clean)) {
                    $score += 40;
                }
                if (preg_match('/(?:list|rows|records|table|cards?|results?)/i', $clean)) {
                    $score += 20;
                }
                if (preg_match('/(?:filter|search|katalog|direktori|directory)/i', $clean)) {
                    $score += 10;
                }
                // Penalti untuk endpoint yang secara spesifik hanya mengambil koordinat / titik peta / marker
                if (preg_match('/(?:get_?lokasi|get_?markers?|get_?points?|get_?coords?|load_?map|peta_?osm|map_?marker)/i', $clean)) {
                    $score -= 30;
                } elseif (preg_match('/[a-z0-9_\-\/]*(?:lokasi|marker|map|peta)[a-z0-9_\-]*$/i', $clean)) {
                    $score -= 20;
                }
                return $score;
            };
            return $scoreEndpoint($b) <=> $scoreEndpoint($a);
        });
        $endpointsToTest = [];
        foreach ($candidateEndpoints as $ep) {
            $endpointsToTest[] = $ep;
        }
        $endpointsToTest[] = $baseUrl; // Selalu sertakan Same-URL Replay
        $endpointsToTest = array_values(array_unique($endpointsToTest));

        // 4. Deteksi CSRF Token (Meta tag, form input, atau JS)
        $csrfToken = null;
        if (preg_match('/<meta\s+name=[\'"](?:csrf-token|csrf-hash|csrf_token|_token)[\'"]\s+content=[\'"]([^\'"]+)[\'"]/i', $html, $m)) {
            $csrfToken = $m[1];
        } elseif (preg_match('/<meta\s+content=[\'"]([^\'"]+)[\'"]\s+name=[\'"](?:csrf-token|csrf-hash|csrf_token|_token)[\'"]/i', $html, $m)) {
            $csrfToken = $m[1];
        } elseif (preg_match('/<input[^>]+name=[\'"](?:_token|csrf_token|csrf_test_name|csrf_hash)[\'"][^>]+value=[\'"]([^\'"]+)[\'"]/i', $html, $m)) {
            $csrfToken = $m[1];
        } else {
            foreach ($scriptCodes as $js) {
                if (preg_match('/(?:csrf_token|csrf_hash|csrfToken|_token)\s*[:=]\s*[\'"]([a-zA-Z0-9_\-]{16,})[\'"]/i', $js, $m)) {
                    $csrfToken = $m[1];
                    break;
                }
            }
        }

        // 5. Deteksi Template URL Detail pada JS (misal: '/umkm/' + id + '/' + slug)
        $detectedPrefixes = [];
        foreach ($scriptCodes as $js) {
            // Concatenation: '/umkm/' + item.id or '/detail/' + id + '/' + slug
            if (preg_match_all('/[\'"`](\/(?:[a-zA-Z0-9_\-]+\/)*(?:umkm|usaha|produk|product|detail|profil|profile|item|toko)\/?)[\'"`]\s*\+\s*([a-zA-Z0-9_\.\$]+)/i', $js, $tplMatches)) {
                foreach ($tplMatches[1] as $pfx) {
                    $detectedPrefixes[] = rtrim($pfx, '/') . '/';
                }
            }
            // Template literal: `/umkm/${item.id}` or `/detail/${data.id}/${data.slug}`
            if (preg_match_all('/`(\/(?:[a-zA-Z0-9_\-]+\/)*(?:umkm|usaha|produk|product|detail|profil|profile|item|toko)\/?)\$\{/i', $js, $tplMatches)) {
                foreach ($tplMatches[1] as $pfx) {
                    $detectedPrefixes[] = rtrim($pfx, '/') . '/';
                }
            }
            if (preg_match_all('/`(\/(?:[a-zA-Z0-9_\-]+\/)*detail\/[a-zA-Z0-9_\-]*)\$\{/i', $js, $tplMatches)) {
                foreach ($tplMatches[1] as $pfx) {
                    $detectedPrefixes[] = rtrim($pfx, '/') . '/';
                }
            }
            // Query params template: '?id=' + id or '/detail?item_id=' + id
            if (preg_match_all('/[\'"`](\.?(?:\/[a-zA-Z0-9_\-\.]+)*\?[a-zA-Z0-9_\-]*id=)[\'"`]\s*\+/i', $js, $tplMatches)) {
                foreach ($tplMatches[1] as $pfx) {
                    $detectedPrefixes[] = $pfx;
                }
            }
            // href attribute in JS template: href="/umkm/' + id
            if (preg_match_all('/href\s*=\s*[\'"]?[\'"`](\/(?:[a-zA-Z0-9_\-]+\/)*(?:umkm|usaha|produk|product|detail|profil|profile|item|toko)\/?)[\'"`]\s*\+/i', $js, $tplMatches)) {
                foreach ($tplMatches[1] as $pfx) {
                    $detectedPrefixes[] = rtrim($pfx, '/') . '/';
                }
            }
        }
        $detectedPrefixes = array_unique($detectedPrefixes);

        // Fallback prefix dari URL saat ini jika path mengandung segmen direktori
        $parsedBaseUrl = parse_url($baseUrl);
        $basePath = trim($parsedBaseUrl['path'] ?? '', '/');
        $baseSegments = explode('/', $basePath);
        foreach ($baseSegments as $bSeg) {
            if (in_array(strtolower($bSeg), ['umkm', 'usaha', 'produk', 'product', 'detail', 'katalog', 'profil'], true)) {
                $detectedPrefixes[] = '/' . strtolower($bSeg) . '/';
            }
        }
        $detectedPrefixes = array_values(array_unique($detectedPrefixes));

        // 6. Serialisasi Lengkap Input Form + Parameter Filter Aktif & Paginasi
        $formDefaultInputs = [];
        // Pindai seluruh <input> pada $html
        if (preg_match_all('/<input\b([^>]*)>/i', $html, $inputMatches)) {
            foreach ($inputMatches[1] as $iAttr) {
                if (preg_match('/\bname=[\'"]([^\'"]+)[\'"]/i', $iAttr, $nm)) {
                    $fieldName = $nm[1];
                    $val = '';
                    if (preg_match('/\bvalue=[\'"]([^\'"]*)[\'"]/i', $iAttr, $vm)) {
                        $val = $vm[1];
                    }
                    $isRadioOrCheck = (bool) preg_match('/\btype=[\'"](?:checkbox|radio)[\'"]/i', $iAttr);
                    $isChecked = (bool) preg_match('/\bchecked\b/i', $iAttr);
                    if (!$isRadioOrCheck || $isChecked) {
                        $formDefaultInputs[$fieldName] = $val;
                    }
                }
            }
        }
        // Pindai seluruh <select> pada $html (HANYA ambil option yang benar-benar memiliki atribut selected)
        if (preg_match_all('/<select\b([^>]*)>(.*?)<\/select>/is', $html, $selectMatches, PREG_SET_ORDER)) {
            foreach ($selectMatches as $sm) {
                if (preg_match('/\bname=[\'"]([^\'"]+)[\'"]/i', $sm[1], $nm)) {
                    $fieldName = $nm[1];
                    $selectBody = $sm[2];
                    $selectedVal = '';
                    if (preg_match('/<option\b[^>]*\bselected\b[^>]*\bvalue=[\'"]([^\'"]*)[\'"]/i', $selectBody, $om)) {
                        $selectedVal = $om[1];
                    } elseif (preg_match('/<option\b[^>]*\bvalue=[\'"]([^\'"]*)[\'"][^>]*\bselected\b/i', $selectBody, $om)) {
                        $selectedVal = $om[1];
                    }
                    $formDefaultInputs[$fieldName] = $selectedVal;
                }
            }
        }

        // Ekstrak metadata parameter & struktur data: { ... } dari skrip JS
        $jsMeta = $this->extractJsFilterMetadata($scriptCodes);
        $jsAjaxKeys = $jsMeta['ajax_data_keys'] ?? [];
        $jsUrlParams = $jsMeta['url_param_names'] ?? [];
        $idToParamMap = $jsMeta['id_to_param_map'] ?? [];
        $filterTriggers = $jsMeta['filter_trigger_params'] ?? [];

        $jsBaseParams = [];
        foreach ($jsAjaxKeys as $ak) {
            $jsBaseParams[$ak] = '';
        }

        $activeParams = [];
        if (!empty($parsedBaseUrl['query'])) {
            parse_str($parsedBaseUrl['query'], $activeParams);
        }

        // Prioritas Mutlak: $extraFilterParams (pilihan user) menimpa $activeParams
        $userFilterParams = array_merge($activeParams, $extraFilterParams);

        // Jika ada filter aktif dari user, pastikan flag trigger filter (misal _on_filter=true) aktif
        $hasSubstantiveUserFilter = false;
        foreach ($userFilterParams as $uk => $uv) {
            if ($uv !== '' && $uv !== null && !in_array(strtolower((string) $uk), ['page', 'p', 'hal', 'halaman', '_last_id', 'last_id', 'limit', 'offset'], true)) {
                $hasSubstantiveUserFilter = true;
                break;
            }
        }
        if ($hasSubstantiveUserFilter && !empty($filterTriggers)) {
            foreach ($filterTriggers as $tk => $tv) {
                if (!isset($userFilterParams[$tk]) || $userFilterParams[$tk] === '') {
                    $userFilterParams[$tk] = $tv;
                }
            }
        }

        // Petakan seluruh parameter filter user ke key asli yang digunakan blok data: { ... } AJAX & URL JS
        $mappedUserParams = [];
        $allJsTargetKeys = array_unique(array_merge($jsAjaxKeys, $jsUrlParams));
        foreach ($userFilterParams as $uKey => $uVal) {
            if ($uVal === null) {
                continue;
            }
            $mappedUserParams[$uKey] = $uVal;

            if (isset($idToParamMap[$uKey])) {
                $mappedUserParams[$idToParamMap[$uKey]] = $uVal;
            }

            if (!preg_match('/(?:csrf|token|^_?on_?filter$|^_?last_?id$|^page$|^limit$|^offset$)/i', (string) $uKey)) {
                $uCore = $this->extractCoreParamToken((string) $uKey);
                if ($uCore !== '') {
                    foreach ($allJsTargetKeys as $targetKey) {
                        if (preg_match('/(?:csrf|token|^_?on_?filter$|^_?last_?id$|^page$|^limit$|^offset$)/i', $targetKey)) {
                            continue;
                        }
                        if ($this->extractCoreParamToken($targetKey) === $uCore) {
                            $mappedUserParams[$targetKey] = $uVal;
                        }
                    }
                }
            }
        }

        // Gabungkan dengan urutan prioritas: base JS < default form < mapped user filter params (User Filter SELALU MENANG)
        $mergedParams = array_merge($jsBaseParams, $formDefaultInputs, $mappedUserParams);
        $mergedParams['page'] = $page;
        $mergedParams['p'] = $page;
        $mergedParams['hal'] = $page;
        $mergedParams['halaman'] = $page;
        $mergedParams['_last_id'] = $page;
        $mergedParams['last_id'] = $page;
        $mergedParams['start'] = ($page - 1) * 10;
        $mergedParams['offset'] = ($page - 1) * 10;
        $mergedParams['limit'] = 20;
        $mergedParams['per_page'] = 20;

        // Pastikan nilai filter user tidak tertimpa oleh pagination jika nama parameternya bukan pagination
        foreach ($mappedUserParams as $mk => $mv) {
            if (!in_array(strtolower((string) $mk), ['page', 'p', 'hal', 'halaman', '_last_id', 'last_id', 'start', 'offset'], true)) {
                $mergedParams[$mk] = $mv;
            }
        }

        // Deteksi dinamis nama & nilai CSRF token dari form inputs
        foreach ($formDefaultInputs as $fKey => $fVal) {
            if (preg_match('/(?:csrf|token)/i', $fKey) && !empty($fVal)) {
                $csrfToken = $fVal;
                $mergedParams[$fKey] = $fVal;
            }
        }
        if ($csrfToken) {
            $mergedParams['csrf_test_name'] = $csrfToken;
            $mergedParams['_token'] = $csrfToken;
            $mergedParams['csrf_token'] = $csrfToken;
            $mergedParams['csrfHash'] = $csrfToken;
        }

        $totalPageFound = null;

        // 7. Multi-Method & Multi-Payload AJAX Replay Engine (GET, POST Form, POST JSON)
        foreach (array_slice($endpointsToTest, 0, 6) as $endpoint) {
            $isSameUrl = ($endpoint === $baseUrl);

            if ($isSameUrl) {
                $targetApiUrl = $baseUrl;
                $urlParts = parse_url($targetApiUrl);
                $baseWithoutQuery = ($urlParts['scheme'] ?? 'http') . '://' . ($urlParts['host'] ?? '') . ($urlParts['path'] ?? '');
                if (!empty($urlParts['port'])) {
                    $baseWithoutQuery = ($urlParts['scheme'] ?? 'http') . '://' . ($urlParts['host'] ?? '') . ':' . $urlParts['port'] . ($urlParts['path'] ?? '');
                }
                $existingQuery = [];
                if (!empty($urlParts['query'])) {
                    parse_str($urlParts['query'], $existingQuery);
                }
                $allParams = array_merge($existingQuery, $mergedParams);
                $getUrl = $baseWithoutQuery . (!empty($allParams) ? '?' . http_build_query($allParams) : '');
                $postUrl = $baseWithoutQuery;
                $epShort = 'Same-URL';
            } else {
                $targetApiUrl = (str_starts_with($endpoint, 'http://') || str_starts_with($endpoint, 'https://'))
                    ? $endpoint
                    : $this->resolveUrl($baseUrl, $endpoint);

                $urlParts = parse_url($targetApiUrl);
                $baseWithoutQuery = ($urlParts['scheme'] ?? 'http') . '://' . ($urlParts['host'] ?? '') . ($urlParts['path'] ?? '');
                if (!empty($urlParts['port'])) {
                    $baseWithoutQuery = ($urlParts['scheme'] ?? 'http') . '://' . ($urlParts['host'] ?? '') . ':' . $urlParts['port'] . ($urlParts['path'] ?? '');
                }
                $existingQuery = [];
                if (!empty($urlParts['query'])) {
                    parse_str($urlParts['query'], $existingQuery);
                }
                $allParams = array_merge($existingQuery, $mergedParams);
                $getUrl = $baseWithoutQuery . (!empty($allParams) ? '?' . http_build_query($allParams) : '');
                $postUrl = $targetApiUrl;
                $epShort = parse_url($targetApiUrl, PHP_URL_PATH) ?: $endpoint;
            }

            $preferredMethod = $endpointPreferredMethod[$endpoint] ?? 'GET';
            $trialMethods = ($preferredMethod === 'POST')
                ? ['POST_FORM', 'POST_JSON', 'GET']
                : ['GET', 'POST_FORM', 'POST_JSON'];

            foreach ($trialMethods as $method) {
                if ($method === 'GET') {
                    $headers = [
                        'Accept: application/json, text/javascript, text/html, application/xhtml+xml, */*; q=0.01',
                        'X-Requested-With: XMLHttpRequest',
                        'Referer: ' . $baseUrl,
                        'User-Agent: ' . $this->userAgent,
                    ];
                    if ($csrfToken) {
                        $headers[] = 'X-CSRF-TOKEN: ' . $csrfToken;
                        $headers[] = 'X-CSRF-TOKEN-HASH: ' . $csrfToken;
                        $headers[] = 'X-XSRF-TOKEN: ' . $csrfToken;
                    }
                    $trialResult = $this->executeAjaxTrial($getUrl, 'GET', [], $headers, $baseUrl);
                } elseif ($method === 'POST_FORM') {
                    $headers = [
                        'Content-Type: application/x-www-form-urlencoded; charset=UTF-8',
                        'Accept: application/json, text/javascript, text/html, application/xhtml+xml, */*; q=0.01',
                        'X-Requested-With: XMLHttpRequest',
                        'Referer: ' . $baseUrl,
                        'User-Agent: ' . $this->userAgent,
                    ];
                    if ($csrfToken) {
                        $headers[] = 'X-CSRF-TOKEN: ' . $csrfToken;
                        $headers[] = 'X-CSRF-TOKEN-HASH: ' . $csrfToken;
                        $headers[] = 'X-XSRF-TOKEN: ' . $csrfToken;
                    }
                    $trialResult = $this->executeAjaxTrial($postUrl, 'POST_FORM', $allParams, $headers, $baseUrl);
                } elseif ($method === 'POST_JSON') {
                    $headers = [
                        'Content-Type: application/json; charset=UTF-8',
                        'Accept: application/json, text/javascript, */*; q=0.01',
                        'X-Requested-With: XMLHttpRequest',
                        'Referer: ' . $baseUrl,
                        'User-Agent: ' . $this->userAgent,
                    ];
                    if ($csrfToken) {
                        $headers[] = 'X-CSRF-TOKEN: ' . $csrfToken;
                        $headers[] = 'X-CSRF-TOKEN-HASH: ' . $csrfToken;
                        $headers[] = 'X-XSRF-TOKEN: ' . $csrfToken;
                    }
                    $trialResult = $this->executeAjaxTrial($postUrl, 'POST_JSON', $allParams, $headers, $baseUrl);
                } else {
                    continue;
                }

                $res = $trialResult['response'];
                $httpCode = $trialResult['http_code'];
                $methodLabel = str_replace('_', ' ', $method);

                if ($httpCode !== 200 || empty($res) || trim($res) === '[]') {
                    $ajaxTestedLog[] = "{$methodLabel} {$epShort} -> HTTP {$httpCode} (0 items)";
                    continue;
                }

                // Parsing Response
                $prevDetailCount = count($detailUrls);
                $prevDirectCount = count($directItems);

                $resTrimmed = trim($res);
                $isJson = (str_starts_with($resTrimmed, '{') || str_starts_with($resTrimmed, '['));

                if ($isJson) {
                    $json = json_decode($res, true);
                    if (is_array($json)) {
                        // Format 2: JSON wrapping HTML
                        foreach (['html', 'view', 'content', 'render', 'template', 'data', 'cards', 'body', 'list_html', 'output'] as $hk) {
                            if (isset($json[$hk]) && is_string($json[$hk]) && (str_contains($json[$hk], '<') && str_contains($json[$hk], '>'))) {
                                $this->extractLinksFromHtmlSnippet($json[$hk], $baseUrl, $detailUrls);
                                $this->extractCardsFromHtmlString($json[$hk], $baseUrl, $detailUrls, $directItems);
                            }
                        }

                        // Format 3 & 4: JSON array of entities
                        $items = [];
                        $matchedItemsKey = '';
                        foreach (['data', 'items', 'rows', 'results', 'records', 'companies', 'profiles', 'emiten', 'content', 'list', 'markers', 'umkm', 'produk', 'usaha'] as $key) {
                            if (isset($json[$key]) && is_array($json[$key])) {
                                $items = $json[$key];
                                $matchedItemsKey = $key;
                                if (isset($items['data']) && is_array($items['data'])) {
                                    $items = $items['data'];
                                    $matchedItemsKey = $key . '.data';
                                } elseif (isset($items['items']) && is_array($items['items'])) {
                                    $items = $items['items'];
                                    $matchedItemsKey = $key . '.items';
                                } elseif (isset($items['results']) && is_array($items['results'])) {
                                    $items = $items['results'];
                                    $matchedItemsKey = $key . '.results';
                                }
                                break;
                            }
                        }
                        // Pindai key dinamis yang diawali data_ (seperti data_umkm, data_usaha, data_produk)
                        if (empty($items)) {
                            foreach ($json as $jk => $jv) {
                                if (is_array($jv) && (str_starts_with(strtolower($jk), 'data_') || in_array(strtolower($jk), ['entities', 'records', 'katalog', 'directory', 'companies', 'profiles'], true))) {
                                    $items = $jv;
                                    $matchedItemsKey = (string) $jk;
                                    break;
                                }
                            }
                        }
                        // Jika masih kosong, cari key apapun yang memiliki array of associative objects
                        if (empty($items)) {
                            foreach ($json as $jk => $jv) {
                                if (is_array($jv) && !empty($jv) && isset($jv[0]) && is_array($jv[0])) {
                                    $hasIdentity = false;
                                    foreach (['id', 'name', 'nama', 'title', 'nama_usaha', 'NamaEmiten', 'KodeEmiten', 'company_name', 'item_id', 'slug', 'nama_usaha_link'] as $chkKey) {
                                        if (isset($jv[0][$chkKey])) {
                                            $hasIdentity = true;
                                            break;
                                        }
                                    }
                                    if ($hasIdentity || count($jv[0]) >= 3) {
                                        $items = $jv;
                                        $matchedItemsKey = (string) $jk;
                                        break;
                                    }
                                }
                            }
                        }
                        if (empty($items) && array_is_list($json)) {
                            $items = $json;
                            $matchedItemsKey = '';
                        }

                        // Ekstraksi total_page & total_records / pagination metadata dari JSON
                        $jsonTotalRecords = $json['recordsTotal'] ?? ($json['recordsFiltered'] ?? ($json['total'] ?? ($json['totalCount'] ?? ($json['count'] ?? ($json['meta']['total'] ?? ($json['pagination']['total'] ?? null))))));
                        $jsonTotalPage = $json['total_page'] ?? ($json['total_pages'] ?? ($json['last_page'] ?? ($json['pagination']['total_pages'] ?? ($json['meta']['last_page'] ?? null))));
                        if ($jsonTotalPage !== null) {
                            $totalPageFound = (int) $jsonTotalPage;
                        } elseif ($jsonTotalRecords !== null && !empty($items)) {
                            $perPageCount = max(1, count($items));
                            $totalPageFound = (int) ceil(((int) $jsonTotalRecords) / $perPageCount);
                        }

                        if (!empty($items)) {
                            foreach ($items as $item) {
                                if (is_string($item)) {
                                    $this->extractLinksFromHtmlSnippet($item, $baseUrl, $detailUrls);
                                    $this->extractCardsFromHtmlString($item, $baseUrl, $detailUrls, $directItems);
                                } elseif (is_array($item)) {
                                    $id = $item['id'] ?? ($item['item_id'] ?? ($item['product_id'] ?? ($item['umkm_id'] ?? ($item['KodeEmiten'] ?? ($item['code'] ?? null)))));
                                    $slug = $item['slug'] ?? ($item['nama_usaha_link'] ?? ($item['alias'] ?? ($item['slug_name'] ?? '')));
                                    $title = $item['name'] ?? ($item['title'] ?? ($item['nama'] ?? ($item['nama_usaha'] ?? ($item['NamaEmiten'] ?? ($item['company_name'] ?? ($item['item_name'] ?? ($id ? "Item #{$id}" : '')))))));

                                    // Jalur A: Cek field URL detail eksplisit
                                    $foundUrl = null;
                                    foreach (['url', 'link', 'href', 'detail_url', 'permalink', 'uri', 'target_url', 'view_url'] as $uk) {
                                        if (!empty($item[$uk]) && is_string($item[$uk])) {
                                            $foundUrl = $item[$uk];
                                            break;
                                        }
                                    }

                                    $hasReconstructedDetail = false;
                                    if ($foundUrl) {
                                        $abs = $this->resolveUrl($baseUrl, $foundUrl);
                                        if ($this->isEntityDetailUrl($abs, $baseUrl) && !$this->isFilterOrListingUrl($abs, $baseUrl)) {
                                            $detailUrls[$abs] = [
                                                'url'   => $abs,
                                                'title' => $title ?: 'Item AJAX',
                                                'score' => 25,
                                            ];
                                            $hasReconstructedDetail = true;
                                        }
                                    } elseif ($id) {
                                        // Rekonstruksi dari template JS atau segmen direktori URL aktif
                                        $targetPrefixes = $detectedPrefixes;
                                        if (empty($targetPrefixes)) {
                                            $pPath = trim(parse_url($baseUrl, PHP_URL_PATH) ?? '', '/');
                                            if (!empty($pPath)) {
                                                $targetPrefixes[] = '/' . $pPath . '/';
                                            }
                                        }
                                        foreach ($targetPrefixes as $pfx) {
                                            if (str_contains($pfx, '?')) {
                                                $abs = $this->resolveUrl($baseUrl, $pfx . $id);
                                            } else {
                                                $path = rtrim($pfx, '/') . '/' . $id . ($slug ? '/' . $slug : '');
                                                $abs = $this->resolveUrl($baseUrl, $path);
                                            }
                                            if ($this->isEntityDetailUrl($abs, $baseUrl) && !$this->isFilterOrListingUrl($abs, $baseUrl)) {
                                                $detailUrls[$abs] = [
                                                    'url'   => $abs,
                                                    'title' => $title ?: "Item #{$id}",
                                                    'score' => 25,
                                                ];
                                                $hasReconstructedDetail = true;
                                                break;
                                            }
                                        }
                                    }

                                    // Cek juga jika ada cuplikan HTML di dalam item
                                    foreach (['html', 'content', 'view', 'card', 'deskripsi'] as $hk) {
                                        if (!empty($item[$hk]) && is_string($item[$hk]) && str_contains($item[$hk], '<')) {
                                            $this->extractLinksFromHtmlSnippet($item[$hk], $baseUrl, $detailUrls);
                                            $this->extractCardsFromHtmlString($item[$hk], $baseUrl, $detailUrls, $directItems);
                                        }
                                    }

                                    // Jalur B: Simpan sebagai direct_item jika memuat atribut data entitas substantif
                                    if (!empty($title) || count($item) >= 3) {
                                        $directItems[] = [
                                            'type'        => 'direct_item',
                                            'title'       => $title ?: ("Item #" . ($id ?: (count($directItems) + 1))),
                                            'content'     => json_encode($item, JSON_UNESCAPED_UNICODE),
                                            'json_record' => $item,
                                            'hints'       => [
                                                'phone'    => $item['no_hp'] ?? ($item['phone'] ?? ($item['telepon'] ?? ($item['Telepon'] ?? ($item['whatsapp'] ?? ($item['hp'] ?? null))))),
                                                'email'    => $item['email'] ?? ($item['Email'] ?? null),
                                                'whatsapp' => $item['whatsapp'] ?? ($item['wa'] ?? ($item['no_hp'] ?? null)),
                                                'address'  => $item['alamat_usaha'] ?? ($item['alamat'] ?? ($item['Alamat'] ?? ($item['address'] ?? null))),
                                                'category' => $item['nama_kategori'] ?? ($item['kategori'] ?? ($item['Sektor'] ?? ($item['SubSektor'] ?? ($item['category'] ?? ($filterLabel ?? null))))),
                                                'owner'    => $item['nama_pemilik'] ?? ($item['pemilik'] ?? ($item['owner'] ?? null)),
                                                'website'  => $item['website'] ?? ($item['Website'] ?? null),
                                            ],
                                            'url'         => $baseUrl,
                                        ];
                                    }
                                }

                                if (count($detailUrls) >= $maxUrls) {
                                    break;
                                }
                            }
                        }
                    }
                } else {
                    // Format 1: Direct HTML partial string
                    $this->extractLinksFromHtmlSnippet($res, $baseUrl, $detailUrls);
                    $this->extractCardsFromHtmlString($res, $baseUrl, $detailUrls, $directItems);
                }

                $newItemsFound = (count($detailUrls) - $prevDetailCount) + (count($directItems) - $prevDirectCount);
                if ($newItemsFound > 0) {
                    $ajaxTestedLog[] = "{$methodLabel} {$epShort} -> HTTP 200 ({$newItemsFound} items)";
                    $ajaxReplayStatus = "{$methodLabel} {$epShort} (HTTP 200, {$newItemsFound} items)";
                    break 2; // Berhasil! Keluar dari loop trials dan loop endpoints
                } else {
                    $ajaxTestedLog[] = "{$methodLabel} {$epShort} -> HTTP 200 (0 items)";
                }
            }
        }

        return [
            'detail_urls'         => $detailUrls,
            'direct_items'        => $directItems,
            'candidate_endpoints' => array_values(array_unique(array_slice($candidateEndpoints, 0, 8))),
            'ajax_replay_status'  => $ajaxReplayStatus,
            'scanned_js_files'    => array_values(array_unique($scannedJsFiles)),
            'ajax_tested_log'     => $ajaxTestedLog,
            'total_page'          => $totalPageFound,
            'has_more_pages'      => ($totalPageFound !== null ? ($page < $totalPageFound) : (count($detailUrls) >= 5 || count($directItems) >= 5)),
        ];
    }

    /**
     * Helper untuk mengekstrak link detail dan kartu dari string HTML secara universal
     */
    public function extractCardsFromHtmlString(string $html, string $baseUrl, array &$detailUrls, array &$directItems): void
    {
        $dom = $this->createDOMDocument($html);
        if (!$dom) {
            return;
        }
        $xpath = new DOMXPath($dom);
        $this->stripNoiseFromDOM($xpath, true);
        $baseHost = parse_url($baseUrl, PHP_URL_HOST) ?? '';

        // Query seluruh <a> dan elemen interaktif di dalam HTML snippet
        $nodes = $xpath->query('//a[@href] | //*[@data-href or @data-url or @data-link or @onclick]');
        if ($nodes) {
            foreach ($nodes as $node) {
                $rawUrls = [];
                if ($node instanceof DOMElement) {
                    if ($node->hasAttribute('href')) $rawUrls[] = $node->getAttribute('href');
                    if ($node->hasAttribute('data-href')) $rawUrls[] = $node->getAttribute('data-href');
                    if ($node->hasAttribute('data-url')) $rawUrls[] = $node->getAttribute('data-url');
                    if ($node->hasAttribute('data-link')) $rawUrls[] = $node->getAttribute('data-link');
                    if ($node->hasAttribute('onclick')) {
                        $oc = $node->getAttribute('onclick');
                        if (preg_match('/(?:location\.href|window\.location(?:\.href)?|location\.assign|window\.open)\s*(?:=|\()\s*[\'"]([^\'"]+)[\'"]/i', $oc, $m)) {
                            $rawUrls[] = $m[1];
                        }
                    }
                }
                foreach ($rawUrls as $raw) {
                    $raw = trim($raw);
                    if (empty($raw) || str_starts_with($raw, '#') || str_starts_with($raw, 'javascript:') || str_starts_with($raw, 'mailto:') || str_starts_with($raw, 'tel:')) {
                        continue;
                    }
                    $abs = $this->resolveUrl($baseUrl, $raw);
                    $p = parse_url($abs);
                    if (($p['host'] ?? '') === $baseHost && $this->isEntityDetailUrl($abs, $baseUrl) && !$this->isFilterOrListingUrl($abs, $baseUrl)) {
                        $txt = trim(preg_replace('/\s+/', ' ', $node->textContent));
                        if (!isset($detailUrls[$abs])) {
                            $detailUrls[$abs] = [
                                'url'   => $abs,
                                'title' => $txt ?: 'Detail Item',
                                'score' => 25,
                            ];
                        }
                    }
                }
            }
        }
    }

    /**
     * Helper untuk mengekstrak link detail dari potongan HTML (snippet)
     */
    protected function extractLinksFromHtmlSnippet(string $htmlSnippet, string $baseUrl, array &$detailUrls): void
    {
        $dom = $this->createDOMDocument($htmlSnippet);
        if (!$dom) {
            return;
        }
        $xpath = new DOMXPath($dom);
        $nodes = $xpath->query('//a[@href] | //*[@data-href or @data-url or @data-link or @onclick]');
        if ($nodes) {
            $baseHost = parse_url($baseUrl, PHP_URL_HOST) ?? '';
            foreach ($nodes as $node) {
                $candidates = [];
                if ($node instanceof DOMElement) {
                    if ($node->hasAttribute('href')) $candidates[] = $node->getAttribute('href');
                    if ($node->hasAttribute('data-href')) $candidates[] = $node->getAttribute('data-href');
                    if ($node->hasAttribute('data-url')) $candidates[] = $node->getAttribute('data-url');
                    if ($node->hasAttribute('data-link')) $candidates[] = $node->getAttribute('data-link');
                    if ($node->hasAttribute('onclick')) {
                        $oc = $node->getAttribute('onclick');
                        if (preg_match('/(?:location\.href|window\.location(?:\.href)?|location\.assign|window\.open)\s*(?:=|\()\s*[\'"]([^\'"]+)[\'"]/i', $oc, $m)) {
                            $candidates[] = $m[1];
                        }
                    }
                }
                foreach ($candidates as $href) {
                    $href = trim($href);
                    if (empty($href) || str_starts_with($href, '#') || str_starts_with($href, 'javascript:') || str_starts_with($href, 'mailto:') || str_starts_with($href, 'tel:')) {
                        continue;
                    }
                    $abs = $this->resolveUrl($baseUrl, $href);
                    $p = parse_url($abs);
                    if (($p['host'] ?? '') === $baseHost && $this->isEntityDetailUrl($abs, $baseUrl) && !$this->isFilterOrListingUrl($abs, $baseUrl)) {
                        $txt = trim(preg_replace('/\s+/', ' ', $node->textContent));
                        if (!isset($detailUrls[$abs])) {
                            $detailUrls[$abs] = [
                                'url'   => $abs,
                                'title' => $txt ?: 'Item AJAX',
                                'score' => 25,
                            ];
                        }
                    }
                }
            }
        }
    }

    /**
     * UNIVERSAL EMBEDDED JS & MAP/MARKER JSON DATA EXTRACTOR (MODUL 2)
     * Mengekstrak daftar entitas dan link detail dari variabel JS inline, data peta/marker,
     * Next.js (__NEXT_DATA__), JSON-LD (application/ld+json), atau objek JSON array di dalam <script>.
     */
    public function extractEmbeddedJsonScriptData(string $html, string $baseUrl, array $detectedPrefixes = []): array
    {
        $detailUrls = [];
        $directItems = [];

        // 1. Ekstrak seluruh isi tag <script>
        $scriptBlocks = [];
        if (preg_match_all('/<script\b[^>]*>(.*?)<\/script>/is', $html, $matches)) {
            foreach ($matches[1] as $idx => $scriptContent) {
                $trimmed = trim($scriptContent);
                if (!empty($trimmed)) {
                    $scriptBlocks[] = [
                        'tag'     => $matches[0][$idx],
                        'content' => $trimmed,
                    ];
                }
            }
        }

        if (empty($scriptBlocks)) {
            return ['detail_urls' => [], 'direct_items' => []];
        }

        // Kumpulkan template prefix URL jika belum diberikan
        if (empty($detectedPrefixes)) {
            foreach ($scriptBlocks as $sb) {
                if (preg_match_all('/[\'"`](\/(?:[a-zA-Z0-9_\-]+\/)*(?:umkm|usaha|produk|product|detail|profil|profile|item|toko)\/?)[\'"`]\s*\+\s*([a-zA-Z0-9_\.\$]+)/i', $sb['content'], $tplMatches)) {
                    foreach ($tplMatches[1] as $pfx) {
                        $detectedPrefixes[] = rtrim($pfx, '/') . '/';
                    }
                }
            }
            $detectedPrefixes = array_values(array_unique($detectedPrefixes));
        }

        // 2. Periksa JSON-LD (application/ld+json)
        foreach ($scriptBlocks as $sb) {
            if (str_contains($sb['tag'], 'application/ld+json')) {
                $json = json_decode($sb['content'], true);
                if (is_array($json)) {
                    $items = isset($json['@graph']) && is_array($json['@graph']) ? $json['@graph'] : (array_is_list($json) ? $json : [$json]);
                    foreach ($items as $item) {
                        if (is_array($item)) {
                            $url = $item['url'] ?? ($item['@id'] ?? null);
                            $name = $item['name'] ?? ($item['headline'] ?? null);
                            if ($url && is_string($url)) {
                                $abs = $this->resolveUrl($baseUrl, $url);
                                if ($this->isEntityDetailUrl($abs, $baseUrl) && !$this->isFilterOrListingUrl($abs, $baseUrl)) {
                                    $detailUrls[$abs] = ['url' => $abs, 'title' => $name ?: 'Item JSON-LD', 'score' => 25];
                                }
                            }
                        }
                    }
                }
            }
        }

        // 3. Periksa Next.js (__NEXT_DATA__)
        foreach ($scriptBlocks as $sb) {
            if (str_contains($sb['tag'], '__NEXT_DATA__')) {
                $json = json_decode($sb['content'], true);
                if (is_array($json)) {
                    $this->extractEntitiesFromJsonStructure($json, $baseUrl, $detectedPrefixes, $detailUrls, $directItems);
                }
            }
        }

        // 4. Deteksi variabel JS array of objects (Data Marker Peta, items, dataUmkm, markers, dll.)
        $varPatterns = [
            '/(?:var|let|const|window\.)?\s*([a-zA-Z0-9_\$]*(?:marker|data|item|umkm|list|record|shop|toko|product|profile|entity|point)[a-zA-Z0-9_\$]*)\s*=\s*(\[\s*\{.*?\}\s*\])\s*;/is',
            '/[\'"]?(?:data|items|markers|records|rows|results)[\'"]?\s*:\s*(\[\s*\{.*?\}\s*\])/is',
        ];

        foreach ($scriptBlocks as $sb) {
            foreach ($varPatterns as $pat) {
                if (preg_match_all($pat, $sb['content'], $vMatches)) {
                    $jsonStrings = isset($vMatches[2]) && !empty($vMatches[2]) ? $vMatches[2] : ($vMatches[1] ?? []);
                    foreach ($jsonStrings as $jsonStr) {
                        $jsonStr = trim($jsonStr);
                        $decoded = json_decode($jsonStr, true);
                        if (is_array($decoded) && !empty($decoded)) {
                            $this->extractEntitiesFromJsonList($decoded, $baseUrl, $detectedPrefixes, $detailUrls, $directItems);
                        }
                    }
                }
            }
        }

        return [
            'detail_urls'  => $detailUrls,
            'direct_items' => $directItems,
        ];
    }

    /**
     * Helper ekstraksi daftar entitas dari array of JSON objects
     */
    protected function extractEntitiesFromJsonList(array $items, string $baseUrl, array $detectedPrefixes, array &$detailUrls, array &$directItems): void
    {
        foreach ($items as $item) {
            if (!is_array($item)) continue;

            $id = $item['id'] ?? ($item['item_id'] ?? ($item['product_id'] ?? ($item['umkm_id'] ?? null)));
            $slug = $item['slug'] ?? ($item['alias'] ?? ($item['slug_name'] ?? ''));
            $title = $item['name'] ?? ($item['nama'] ?? ($item['title'] ?? ($item['nama_usaha'] ?? ($id ? "Item #{$id}" : ''))));

            // a) Cek field link / url langsung
            $foundUrl = null;
            foreach (['url', 'link', 'href', 'detail_url', 'permalink', 'uri'] as $uk) {
                if (!empty($item[$uk]) && is_string($item[$uk])) {
                    $foundUrl = $item[$uk];
                    break;
                }
            }

            if ($foundUrl) {
                $abs = $this->resolveUrl($baseUrl, $foundUrl);
                if ($this->isEntityDetailUrl($abs, $baseUrl) && !$this->isFilterOrListingUrl($abs, $baseUrl)) {
                    $detailUrls[$abs] = [
                        'url'   => $abs,
                        'title' => $title ?: 'Item Data',
                        'score' => 25,
                    ];
                }
            } elseif ($id) {
                // b) Rekonstruksi menggunakan template prefix
                foreach ($detectedPrefixes as $pfx) {
                    if (str_contains($pfx, '?')) {
                        $abs = $this->resolveUrl($baseUrl, $pfx . $id);
                    } else {
                        $path = rtrim($pfx, '/') . '/' . $id . ($slug ? '/' . $slug : '');
                        $abs = $this->resolveUrl($baseUrl, $path);
                    }
                    if ($this->isEntityDetailUrl($abs, $baseUrl) && !$this->isFilterOrListingUrl($abs, $baseUrl)) {
                        $detailUrls[$abs] = [
                            'url'   => $abs,
                            'title' => $title ?: "Item #{$id}",
                            'score' => 25,
                        ];
                        break;
                    }
                }
            }

            // c) Simpan juga sebagai direct item
            if (!empty($title)) {
                $directItems[] = [
                    'type'    => 'direct_item',
                    'title'   => $title,
                    'content' => json_encode($item, JSON_UNESCAPED_UNICODE),
                    'hints'   => [
                        'phone' => $item['phone'] ?? ($item['telepon'] ?? ($item['whatsapp'] ?? ($item['no_hp'] ?? null))),
                        'email' => $item['email'] ?? null,
                    ],
                    'url'     => $baseUrl,
                ];
            }
        }
    }

    /**
     * Helper rekursif untuk mengekstrak entitas dari objek JSON bersarang
     */
    protected function extractEntitiesFromJsonStructure(array $data, string $baseUrl, array $detectedPrefixes, array &$detailUrls, array &$directItems, int $depth = 0): void
    {
        if ($depth > 5) return;

        foreach ($data as $k => $v) {
            if (is_array($v)) {
                if (array_is_list($v) && !empty($v) && is_array($v[0]) && (isset($v[0]['id']) || isset($v[0]['nama']) || isset($v[0]['name']))) {
                    $this->extractEntitiesFromJsonList($v, $baseUrl, $detectedPrefixes, $detailUrls, $directItems);
                } else {
                    $this->extractEntitiesFromJsonStructure($v, $baseUrl, $detectedPrefixes, $detailUrls, $directItems, $depth + 1);
                }
            }
        }
    }

    /**
     * POLA E: Wrapper kompatibilitas untuk deteksi dinamis
     */
    public function discoverDynamicEndpointsAndItems(string $html, string $baseUrl, int $maxUrls = 100): array
    {
        $res = $this->discoverAndReplayAjaxEndpoint($html, $baseUrl, null, 1, [], $maxUrls);
        return $res['detail_urls'] ?? [];
    }

    /**
     * MODUL 1.2: Universal SPA State & JS Bundle API Discovery
     * 1. Mengekstrak state tertanam dari HTML (<script id="__NEXT_DATA__">, window.__NUXT__,
     *    window.__INITIAL_STATE__, window.__APOLLO_STATE__, <script type="application/ld+json">).
     * 2. Memindai skrip inline dan hingga 4 bundle JS utama same-origin (<script src="...">) untuk
     *    menemukan pola endpoint REST API (/api/, /primary/, /v1/, /v2/, /rest/, /ajax/, /Get, /list,
     *    /search, /companies, /directory) beserta parameter query-nya.
     * 3. Menguji kandidat endpoint teratas menggunakan fetchUrlStealth() / executeAjaxTrial()
     *    (Accept: application/json) untuk memverifikasi endpoint yang mengembalikan daftar objek entitas.
     */
    public function discoverSpaAndJsonEndpoints(
        string $html,
        string $baseUrl,
        array $extraFilterParams = [],
        int $page = 1,
        int $maxUrls = 100
    ): array {
        $sampleRecords = [];
        $directItems = [];
        $detailUrls = [];
        $apiEndpoint = null;
        $httpMethod = 'GET';
        $itemsKey = 'data';
        $totalRecordsKey = null;
        $totalRecords = 0;
        $paginationStyle = 'page_perpage';
        $scannedBundles = [];
        $candidateEndpoints = [];

        // 1. Periksa Embedded SPA State (__NEXT_DATA__, window.__NUXT__, window.__INITIAL_STATE__, window.__APOLLO_STATE__, application/ld+json)
        $embeddedStates = [];
        if (preg_match('/<script\b[^>]*id=[\'"]__NEXT_DATA__[\'"][^>]*>(.*?)<\/script>/is', $html, $mNext)) {
            $dec = json_decode(trim($mNext[1]), true);
            if (is_array($dec)) {
                $embeddedStates['__NEXT_DATA__'] = $dec;
            }
        }
        if (preg_match_all('/window\.(?:__NUXT__|__INITIAL_STATE__|__APOLLO_STATE__|__DATA__|pageData)\s*=\s*(\{.*?\})\s*;/is', $html, $mWin)) {
            foreach ($mWin[1] as $idx => $rawState) {
                $dec = json_decode(trim($rawState), true);
                if (is_array($dec)) {
                    $embeddedStates['window_state_' . $idx] = $dec;
                }
            }
        }
        if (preg_match_all('/<script\b[^>]*type=[\'"]application\/ld\+json[\'"][^>]*>(.*?)<\/script>/is', $html, $mLd)) {
            foreach ($mLd[1] as $idx => $rawLd) {
                $dec = json_decode(trim($rawLd), true);
                if (is_array($dec)) {
                    $embeddedStates['ld_json_' . $idx] = $dec;
                }
            }
        }

        // Cari array of entity objects di dalam embedded state
        $findEntityListInArray = function (array $node, int $depth = 0) use (&$findEntityListInArray): ?array {
            if ($depth > 6) {
                return null;
            }
            foreach (['data', 'results', 'items', 'rows', 'companies', 'records', 'profiles', 'entities', 'list', 'itemListElement'] as $prefKey) {
                if (isset($node[$prefKey]) && is_array($node[$prefKey]) && array_is_list($node[$prefKey]) && count($node[$prefKey]) >= 1 && is_array($node[$prefKey][0]) && count($node[$prefKey][0]) >= 2) {
                    return ['key' => $prefKey, 'list' => $node[$prefKey], 'container' => $node];
                }
            }
            if (array_is_list($node) && count($node) >= 1 && is_array($node[0]) && count($node[0]) >= 2) {
                return ['key' => '', 'list' => $node, 'container' => $node];
            }
            foreach ($node as $k => $v) {
                if (is_array($v)) {
                    $found = $findEntityListInArray($v, $depth + 1);
                    if ($found !== null) {
                        return $found;
                    }
                }
            }
            return null;
        };

        foreach ($embeddedStates as $stateSource => $stateData) {
            $foundList = $findEntityListInArray($stateData);
            if ($foundList !== null && !empty($foundList['list'])) {
                $sampleRecords = $foundList['list'];
                $itemsKey = $foundList['key'] ?: $stateSource;
                $totalRecords = count($sampleRecords);
                foreach ($sampleRecords as $idx => $rec) {
                    if (!is_array($rec)) continue;
                    // Untuk JSON-LD ItemListElement yang membungkus 'item'
                    if (isset($rec['item']) && is_array($rec['item'])) {
                        $rec = $rec['item'];
                        $sampleRecords[$idx] = $rec;
                    }
                    $title = $rec['name'] ?? ($rec['nama'] ?? ($rec['NamaEmiten'] ?? ($rec['nama_usaha'] ?? ($rec['title'] ?? ("Item #" . ($idx + 1))))));
                    $directItems[] = [
                        'type'        => 'direct_item',
                        'title'       => (string) $title,
                        'content'     => json_encode($rec, JSON_UNESCAPED_UNICODE),
                        'json_record' => $rec,
                        'hints'       => [],
                        'url'         => $baseUrl,
                    ];
                }
                break;
            }
        }

        // 2. Pindai Skrip Inline & Hingga 4 Bundle JS Utama Same-Origin
        $baseHost = parse_url($baseUrl, PHP_URL_HOST) ?? '';
        $vendorPattern = '/(?:jquery|bootstrap|popper|font-?awesome|leaflet|mapbox|google|gtag|analytics|fbevents|sweetalert|select2|datatables|swiper|owl\.carousel|aos|chart(?:\.min)?\.js|moment|tinymce|lodash|polyfill|vendor)/i';
        $scriptCodes = [];
        $bundleCandidates = [];

        if (preg_match_all('/<script\b([^>]*)>(.*?)<\/script>/is', $html, $inlineMatches, PREG_SET_ORDER)) {
            foreach ($inlineMatches as $m) {
                $attrs = $m[1] ?? '';
                $body = trim($m[2] ?? '');
                if (preg_match('/\bsrc=[\'"]([^\'"]+)[\'"]/i', $attrs, $sm)) {
                    $src = trim($sm[1]);
                    if ($src !== '' && !str_starts_with($src, '#') && !str_starts_with($src, 'data:')) {
                        $absSrc = $this->resolveUrl($baseUrl, $src);
                        $sHost = parse_url($absSrc, PHP_URL_HOST) ?? '';
                        if ($sHost !== '' && (strcasecmp($sHost, $baseHost) === 0 || str_ends_with(strtolower($sHost), '.' . strtolower($baseHost)))) {
                            $fName = basename(parse_url($absSrc, PHP_URL_PATH) ?: $src);
                            if (!preg_match($vendorPattern, $src) && !preg_match($vendorPattern, $fName)) {
                                $bundleCandidates[$absSrc] = $fName;
                            }
                        }
                    }
                }
                if ($body !== '') {
                    $scriptCodes[] = $body;
                }
            }
        }

        // Ambil maksimal 4 bundle JS utama same-origin
        $topFourBundles = array_slice($bundleCandidates, 0, 4, true);
        if (!empty($topFourBundles)) {
            $downloaded = $this->downloadScriptsParallel($topFourBundles, $baseUrl);
            foreach ($downloaded as $bUrl => $bInfo) {
                $scannedBundles[] = $bInfo['name'];
                if ($bInfo['http_code'] === 200 && !empty($bInfo['code'])) {
                    $scriptCodes[] = $bInfo['code'];
                }
            }
        }

        // Pola REST API Endpoint (/api/, /primary/, /v1/, /v2/, /rest/, /ajax/, /Get*, /list, /search, /companies, /directory)
        $restPatterns = [
            '/[\'"`](\/(?:api|primary|v1|v2|rest|ajax)\/[a-zA-Z0-9_\-\/\.]*[a-zA-Z0-9_\-](?:\?[a-zA-Z0-9_\-=&%]+)?)[\'"`]/i',
            '/[\'"`](\.?(?:\/[a-zA-Z0-9_\-]+)*\/(?:Get[A-Z][a-zA-Z0-9_\-]*|get_?data[a-zA-Z0-9_\-]*|companies|directory|profiles?|items?|list|search|records?)(?:\?[a-zA-Z0-9_\-=&%]+)?)[\'"`]/',
        ];

        foreach ($scriptCodes as $jsCode) {
            foreach ($restPatterns as $pat) {
                if (preg_match_all($pat, $jsCode, $mEp)) {
                    foreach ($mEp[1] as $rawEp) {
                        $cleanEp = trim($rawEp);
                        if ($cleanEp === '' || preg_match('/\.(?:css|png|jpe?g|gif|svg|woff2?|ttf|ico|map|vue|jsx?|tsx?|html?)$/i', strtok($cleanEp, '?'))) {
                            continue;
                        }
                        if (preg_match('/(?:google|facebook|analytics|cdn|gtm|recaptcha|fonts|stripe|login|logout|auth|csrf)/i', $cleanEp)) {
                            continue;
                        }
                        $candidateEndpoints[] = $cleanEp;
                    }
                }
            }
        }
        $candidateEndpoints = array_values(array_unique($candidateEndpoints));

        // Urutkan kandidat endpoint agar endpoint profil/perusahaan/data berada di urutan teratas
        usort($candidateEndpoints, function ($a, $b) {
            $score = function ($ep) {
                $s = 0;
                if (preg_match('/(?:GetCompany|GetProfile|get_?data|companies|directory|profiles|records|emiten|list)/i', $ep)) {
                    $s += 50;
                }
                if (preg_match('/^\/(?:primary|api|v1|v2|rest)\//i', $ep)) {
                    $s += 30;
                }
                return $s;
            };
            return $score($b) <=> $score($a);
        });

        // 3. Uji kandidat endpoint teratas menggunakan executeAjaxTrial / fetchUrlStealth
        foreach (array_slice($candidateEndpoints, 0, 5) as $candEp) {
            $absEp = (str_starts_with($candEp, 'http://') || str_starts_with($candEp, 'https://'))
                ? $candEp
                : $this->resolveUrl($baseUrl, $candEp);

            $epParts = parse_url($absEp);
            $epBase = ($epParts['scheme'] ?? 'https') . '://' . ($epParts['host'] ?? '');
            if (!empty($epParts['port'])) {
                $epBase .= ':' . $epParts['port'];
            }
            $epBase .= ($epParts['path'] ?? '/');

            $epQuery = [];
            if (!empty($epParts['query'])) {
                parse_str($epParts['query'], $epQuery);
            }

            // Deteksi gaya parameter paginasi dari query/JS
            $testParams = array_merge($epQuery, $extraFilterParams);
            if (isset($testParams['indexFrom']) || isset($testParams['pageSize']) || preg_match('/(?:indexFrom|pageSize)/i', $candEp)) {
                $paginationStyle = 'index_pagesize';
                $testParams['indexFrom'] = $testParams['indexFrom'] ?? (($page - 1) * 100);
                $testParams['pageSize'] = $testParams['pageSize'] ?? 100;
            } elseif (isset($testParams['start']) || isset($testParams['length'])) {
                $paginationStyle = 'start_length';
                $testParams['start'] = $testParams['start'] ?? (($page - 1) * 50);
                $testParams['length'] = $testParams['length'] ?? 50;
            } elseif (isset($testParams['offset']) || isset($testParams['limit'])) {
                $paginationStyle = 'offset_limit';
                $testParams['offset'] = $testParams['offset'] ?? (($page - 1) * 50);
                $testParams['limit'] = $testParams['limit'] ?? 50;
            } else {
                $testParams['page'] = $testParams['page'] ?? $page;
            }

            $testUrl = $epBase . (!empty($testParams) ? ('?' . http_build_query($testParams)) : '');
            $headers = [
                'Accept: application/json, text/plain, */*',
                'X-Requested-With: XMLHttpRequest',
                'Referer: ' . $baseUrl,
                'User-Agent: ' . $this->userAgent,
            ];

            $trial = $this->executeAjaxTrial($testUrl, 'GET', [], $headers, $baseUrl);
            if ($trial['http_code'] === 200 && !empty($trial['response'])) {
                $trimmed = trim($trial['response']);
                if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                    $decoded = json_decode($trimmed, true);
                    if (is_array($decoded)) {
                        $found = $findEntityListInArray($decoded);
                        if ($found !== null && !empty($found['list'])) {
                            $apiEndpoint = $epBase;
                            $httpMethod = 'GET';
                            $itemsKey = $found['key'];
                            $sampleRecords = $found['list'];
                            $container = $found['container'];

                            foreach (['recordsTotal', 'recordsFiltered', 'total', 'totalCount', 'count'] as $tk) {
                                if (isset($decoded[$tk]) && is_numeric($decoded[$tk])) {
                                    $totalRecordsKey = $tk;
                                    $totalRecords = (int) $decoded[$tk];
                                    break;
                                }
                                if (isset($container[$tk]) && is_numeric($container[$tk])) {
                                    $totalRecordsKey = $tk;
                                    $totalRecords = (int) $container[$tk];
                                    break;
                                }
                            }
                            if ($totalRecordsKey === null) {
                                if (isset($decoded['meta']['total']) && is_numeric($decoded['meta']['total'])) {
                                    $totalRecordsKey = 'meta.total';
                                    $totalRecords = (int) $decoded['meta']['total'];
                                } elseif (isset($decoded['pagination']['total']) && is_numeric($decoded['pagination']['total'])) {
                                    $totalRecordsKey = 'pagination.total';
                                    $totalRecords = (int) $decoded['pagination']['total'];
                                } else {
                                    $totalRecords = count($sampleRecords);
                                }
                            }

                            if ($totalRecordsKey === 'recordsTotal' && $paginationStyle === 'page_perpage' && !isset($epQuery['indexFrom'])) {
                                $paginationStyle = isset($decoded['ResultCount']) || isset($testParams['pageSize']) ? 'index_pagesize' : 'start_length';
                            }

                            $directItems = [];
                            foreach ($sampleRecords as $idx => $rec) {
                                if (!is_array($rec)) continue;
                                $id = $rec['id'] ?? ($rec['KodeEmiten'] ?? ($rec['item_id'] ?? ($idx + 1)));
                                $title = $rec['name'] ?? ($rec['nama'] ?? ($rec['NamaEmiten'] ?? ($rec['nama_usaha'] ?? ($rec['company_name'] ?? ($rec['title'] ?? "Item #{$id}")))));
                                $directItems[] = [
                                    'type'        => 'direct_item',
                                    'title'       => (string) $title,
                                    'content'     => json_encode($rec, JSON_UNESCAPED_UNICODE),
                                    'json_record' => $rec,
                                    'hints'       => [
                                        'phone'    => $rec['Telepon'] ?? ($rec['telepon'] ?? ($rec['phone'] ?? ($rec['no_hp'] ?? null))),
                                        'email'    => $rec['Email'] ?? ($rec['email'] ?? null),
                                        'address'  => $rec['Alamat'] ?? ($rec['alamat'] ?? ($rec['address'] ?? null)),
                                        'category' => $rec['Sektor'] ?? ($rec['kategori'] ?? ($rec['category'] ?? null)),
                                        'website'  => $rec['Website'] ?? ($rec['website'] ?? null),
                                    ],
                                    'url'         => $baseUrl,
                                ];
                            }
                            break;
                        }
                    }
                }
            }
        }

        $isApiJsonDriven = !empty($sampleRecords) && count($sampleRecords) >= 1;

        return [
            'is_api_json_driven'  => $isApiJsonDriven,
            'api_endpoint'        => $apiEndpoint,
            'http_method'         => $httpMethod,
            'items_key'           => $itemsKey,
            'total_records_key'   => $totalRecordsKey,
            'total_records'       => $totalRecords,
            'pagination_style'    => $paginationStyle,
            'sample_records'      => array_slice($sampleRecords, 0, $maxUrls),
            'direct_items'        => array_slice($directItems, 0, $maxUrls),
            'detail_urls'         => $detailUrls,
            'candidate_endpoints' => $candidateEndpoints,
            'scanned_bundles'     => $scannedBundles,
            'api_pagination_meta' => $isApiJsonDriven ? [
                'api_endpoint'      => $apiEndpoint,
                'http_method'       => $httpMethod,
                'items_key'         => $itemsKey,
                'total_records_key' => $totalRecordsKey,
                'total_records'     => $totalRecords,
                'pagination_style'  => $paginationStyle,
                'page_size'         => count($sampleRecords) > 0 ? count($sampleRecords) : 50,
            ] : null,
        ];
    }

    /**
     * MODUL 2: Adaptive Multi-Flow Website Archetype Router
     * Mengklasifikasikan halaman web secara otomatis ke dalam salah satu dari 4 arketipe universal:
     * 1. api_json_driven             : SPA / DataTables / REST JSON API
     * 2. hierarchical_hub_to_listing : Direktori / Portal Kategori Bertingkat (Category Hub -> Listing -> Entity)
     * 3. inline_cards_or_table       : Tabel Data / Kartu Entitas Langsung di Halaman Listing
     * 4. list_to_detail_ssr          : Direktori Klasik List-to-Detail (Server-Side Rendered)
     */
    public function detectWebsiteFlowArchetype(
        string $html,
        string $finalUrl,
        array $listingData = [],
        array $filterData = [],
        array $spaData = []
    ): array {
        $detailUrls = $listingData['detail_urls'] ?? [];
        $directItems = $listingData['direct_items'] ?? [];
        $existingFilters = $filterData['available_filters'] ?? [];

        // 1. Cek Archetype 1: api_json_driven
        if (!empty($spaData['is_api_json_driven']) && !empty($spaData['sample_records'])) {
            return [
                'web_flow_archetype'   => 'api_json_driven',
                'mode'                 => 'direct_item',
                'hub_category_filters' => $existingFilters,
                'direct_items'         => $spaData['direct_items'] ?? $directItems,
                'detail_urls'          => $detailUrls,
                'sample_records'       => $spaData['sample_records'],
                'api_pagination_meta'  => $spaData['api_pagination_meta'] ?? null,
            ];
        }

        // Cek juga jika directItems dari AJAX Replay merupakan record JSON API terstruktur (bukan dari tabel HTML inline)
        if (empty($detailUrls) && !empty($directItems)) {
            $firstDirect = $directItems[0] ?? [];
            $isHtmlTableOrCard = (($firstDirect['source_archetype'] ?? '') === 'inline_cards_or_table');
            $firstContent = (string) ($firstDirect['content'] ?? '');
            if (!$isHtmlTableOrCard && (isset($firstDirect['json_record']) || (str_starts_with(trim($firstContent), '{') && str_ends_with(trim($firstContent), '}')))) {
                $decodedRec = $firstDirect['json_record'] ?? json_decode($firstContent, true);
                if (is_array($decodedRec) && count($decodedRec) >= 3 && !isset($decodedRec['Kolom_1'])) {
                    return [
                        'web_flow_archetype'   => 'api_json_driven',
                        'mode'                 => 'direct_item',
                        'hub_category_filters' => $existingFilters,
                        'direct_items'         => $directItems,
                        'detail_urls'          => [],
                        'sample_records'       => array_values(array_filter(array_map(fn($it) => $it['json_record'] ?? json_decode((string) ($it['content'] ?? ''), true), array_slice($directItems, 0, 20)), 'is_array')),
                        'api_pagination_meta'  => null,
                    ];
                }
            }
        }

        // 2. Cek Archetype 4: list_to_detail_ssr (Memiliki tautan halaman profil/detail entitas yang valid)
        if (!empty($detailUrls) && count($detailUrls) >= 2) {
            return [
                'web_flow_archetype'   => 'list_to_detail_ssr',
                'mode'                 => 'detail_page',
                'hub_category_filters' => $existingFilters,
                'direct_items'         => $directItems,
                'detail_urls'          => $detailUrls,
                'sample_records'       => [],
                'api_pagination_meta'  => null,
            ];
        }

        // 3. Cek Archetype 3 vs Archetype 2:
        // Periksa apakah halaman memiliki tabel data (>= 3 baris) atau kartu entitas yang memuat atribut kontak/alamat nyata
        $hasSubstantiveInlineEntities = false;
        if (count($directItems) >= 3) {
            $cardsWithAttributes = 0;
            foreach (array_slice($directItems, 0, 10) as $di) {
                $cText = (string) ($di['content'] ?? '');
                $hints = $di['hints'] ?? [];
                if (!empty($hints['phone']) || !empty($hints['email']) || !empty($hints['address']) || isset($di['json_record']) || preg_match('/(?:jl\.|jalan|alamat|address|telp|phone|whatsapp|email|@|rp\s*\d)/iu', $cText)) {
                    $cardsWithAttributes++;
                }
            }
            if ($cardsWithAttributes >= 2) {
                $hasSubstantiveInlineEntities = true;
            }
        }

        if ($hasSubstantiveInlineEntities) {
            return [
                'web_flow_archetype'   => 'inline_cards_or_table',
                'mode'                 => 'direct_item',
                'hub_category_filters' => $existingFilters,
                'direct_items'         => $directItems,
                'detail_urls'          => $detailUrls,
                'sample_records'       => [],
                'api_pagination_meta'  => null,
            ];
        }

        // 4. Cek Archetype 2: hierarchical_hub_to_listing / deep_category_tree (Halaman Hub Kategori / Portal Direktori Bertingkat)
        $hubCategoryLinks = $this->extractCategoryHubLinks($html, $finalUrl);
        if (count($hubCategoryLinks) >= 3) {
            $mergedFilters = !empty($existingFilters) ? $existingFilters : $hubCategoryLinks;
            return [
                'web_flow_archetype'   => 'hierarchical_hub_to_listing',
                'mode'                 => !empty($detailUrls) ? 'detail_page' : 'direct_item',
                'hub_category_filters' => $mergedFilters,
                'direct_items'         => $directItems,
                'detail_urls'          => $detailUrls,
                'sample_records'       => [],
                'api_pagination_meta'  => null,
            ];
        }

        // Fallback default
        $fallbackArchetype = !empty($detailUrls) ? 'list_to_detail_ssr' : 'inline_cards_or_table';
        return [
            'web_flow_archetype'   => $fallbackArchetype,
            'mode'                 => !empty($detailUrls) ? 'detail_page' : 'direct_item',
            'hub_category_filters' => $existingFilters,
            'direct_items'         => $directItems,
            'detail_urls'          => $detailUrls,
            'sample_records'       => [],
            'api_pagination_meta'  => null,
        ];
    }

    /**
     * Helper paralel curl_multi untuk mengunduh halaman kategori (Depth 1 / Depth 2) secara cepat
     */
    public function fetchRawPagesParallel(array $urls, int $timeout = 8): array
    {
        $urls = array_values(array_unique(array_filter($urls, fn($u) => is_string($u) && filter_var($u, FILTER_VALIDATE_URL))));
        if (empty($urls)) {
            return [];
        }

        $mh = curl_multi_init();
        $handles = [];

        foreach ($urls as $url) {
            $cookiePath = $this->getCookieFile($url);
            $ch = curl_init();
            $opts = [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 4,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_USERAGENT      => $this->userAgent,
                CURLOPT_COOKIEJAR      => $cookiePath,
                CURLOPT_COOKIEFILE     => $cookiePath,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_ENCODING       => '',
                CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                CURLOPT_HTTP_VERSION   => defined('CURL_HTTP_VERSION_2TLS') ? CURL_HTTP_VERSION_2TLS : CURL_HTTP_VERSION_1_1,
                CURLOPT_HTTPHEADER     => [
                    'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
                    'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
                    'Sec-Ch-Ua: "Google Chrome";v="131", "Chromium";v="131", "Not_A Brand";v="24"',
                    'Sec-Ch-Ua-Mobile: ?0',
                    'Sec-Ch-Ua-Platform: "Windows"',
                    'Sec-Fetch-Dest: document',
                    'Sec-Fetch-Mode: navigate',
                    'Sec-Fetch-Site: same-origin',
                ],
            ];
            if (defined('CURLOPT_SSL_ENABLE_ALPN')) {
                $opts[CURLOPT_SSL_ENABLE_ALPN] = true;
            }
            curl_setopt_array($ch, $opts);
            curl_multi_add_handle($mh, $ch);
            $handles[$url] = $ch;
        }

        $active = null;
        do {
            $mrc = curl_multi_exec($mh, $active);
        } while ($mrc === CURLM_CALL_MULTI_PERFORM);

        while ($active && $mrc === CURLM_OK) {
            if (curl_multi_select($mh, 0.3) === -1) {
                usleep(20000);
            }
            do {
                $mrc = curl_multi_exec($mh, $active);
            } while ($mrc === CURLM_CALL_MULTI_PERFORM);
        }

        $results = [];
        foreach ($handles as $url => $ch) {
            $html = (string) curl_multi_getcontent($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL) ?: $url;
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            if ($httpCode >= 200 && $httpCode < 400 && $html !== '' && !$this->isAntiBotOrCaptchaChallenge($html, $httpCode)) {
                $results[$url] = [
                    'status'    => $httpCode,
                    'html'      => $html,
                    'final_url' => $finalUrl,
                ];
            }
        }

        curl_multi_close($mh);
        return $results;
    }

    /**
     * Mengekstrak opsi dropdown / form pencarian yang diisi secara dinamis oleh objek JavaScript inline
     * (contoh: daftar produk/komoditas/sektor berbentuk [{"valore":"Apples","id":"105"}] yang diikat ke <form method="post">).
     */
    public function extractJsDynamicFormOptions(string $html, string $baseUrl): array
    {
        $dom = $this->createDOMDocument($html);
        if (!$dom) {
            return ['option_lookup' => [], 'filters' => [], 'form_meta' => null];
        }
        $xpath = new DOMXPath($dom);

        // 1. Cari form pencarian dengan input hidden (seperti product_id, farming_id, macro_activity_id, category_id, sector_id)
        $formAction = null;
        $formMethod = 'GET';
        $formHiddenDefaults = [];
        $forms = $xpath->query('//form[@action]');
        if ($forms) {
            foreach ($forms as $f) {
                if (!($f instanceof DOMElement)) continue;
                $act = trim($f->getAttribute('action'));
                $meth = strtoupper(trim($f->getAttribute('method') ?: 'GET'));
                $hInputs = $xpath->query('.//input[@type="hidden" and @name]', $f);
                if ($hInputs && $hInputs->length >= 3) {
                    $tempHidden = [];
                    $hasSearchParam = false;
                    foreach ($hInputs as $hi) {
                        if (!($hi instanceof DOMElement)) continue;
                        $hName = trim($hi->getAttribute('name'));
                        $hVal = trim($hi->getAttribute('value'));
                        $tempHidden[$hName] = $hVal;
                        if (preg_match('/(?:product|category|sector|activity|farming|country|searchType)/i', $hName)) {
                            $hasSearchParam = true;
                        }
                    }
                    if ($hasSearchParam) {
                        $formAction = $this->resolveUrl($baseUrl, $act);
                        $formMethod = $meth;
                        $formHiddenDefaults = $tempHidden;
                        break;
                    }
                }
            }
        }

        // 2. Pindai skrip inline & eksternal untuk mendeteksi daftar opsi JSON [{"valore"|"label"|"name": "...", "id"|"value": "..."}]
        $optionLookup = []; // [ strtolower(label) => filterConfig ]
        $discoveredFilters = [];

        $preflightAjaxUrl = null;
        if (preg_match('/urlRicerca\s*=\s*[\'"]([^\'"]+)[\'"]/i', $html, $mAj)) {
            $rawAj = trim($mAj[1]);
            $rawAj = preg_replace('/[\'"]\s*\+\s*[a-zA-Z0-9_]+$/', 'en', $rawAj);
            if (str_starts_with($rawAj, 'index.php')) {
                $rawAj = '/' . $rawAj;
            }
            $preflightAjaxUrl = $this->resolveUrl($baseUrl, $rawAj);
        } else {
            // Cek juga pada tag script src modul pencarian jika ada
            $collected = $this->collectPageScripts($html, $baseUrl);
            foreach ($collected['script_codes'] ?? [] as $jsCode) {
                if (preg_match('/urlRicerca\s*=\s*[\'"]([^\'"]+)[\'"]/i', $jsCode, $mAj2)) {
                    $rawAj = trim($mAj2[1]);
                    if (str_ends_with($rawAj, 'lang=')) {
                        $rawAj .= 'en';
                    }
                    if (str_starts_with($rawAj, 'index.php')) {
                        $rawAj = '/' . $rawAj;
                    }
                    $preflightAjaxUrl = $this->resolveUrl($baseUrl, $rawAj);
                    break;
                }
            }
        }

        // Pemetaan nama array JS ke nama parameter form & parameter preflight AJAX
        $jsKeyToParamMap = [
            'prodotti'       => ['form_param' => 'product_id',        'ajax_param' => 'prodotto',       'group' => 'Product / Commodity'],
            'products'       => ['form_param' => 'product_id',        'ajax_param' => 'product',        'group' => 'Product / Commodity'],
            'colture'        => ['form_param' => 'farming_id',        'ajax_param' => 'coltura',        'group' => 'Farming Method'],
            'macro_attivita' => ['form_param' => 'macro_activity_id', 'ajax_param' => 'macro_attivita', 'group' => 'Business Category'],
            'attivita'       => ['form_param' => 'activity_id',       'ajax_param' => 'attivita',       'group' => 'Business Activity'],
            'nazioni'        => ['form_param' => 'country_id',        'ajax_param' => 'nazione',        'group' => 'Country'],
        ];

        if (preg_match_all('/\b(prodotti|products|colture|macro_attivita|attivita|nazioni)\s*:\s*(\[\s*\{[^\r\n]+\}\s*\])/i', $html, $mArr, PREG_SET_ORDER)) {
            foreach ($mArr as $match) {
                $jsKey = strtolower(trim($match[1]));
                $jsonList = json_decode($match[2], true);
                if (!is_array($jsonList) || empty($jsonList)) {
                    continue;
                }
                $mapInfo = $jsKeyToParamMap[$jsKey] ?? ['form_param' => $jsKey, 'ajax_param' => $jsKey, 'group' => ucfirst($jsKey)];
                $formParam = $mapInfo['form_param'];
                $ajaxParam = $mapInfo['ajax_param'];
                $groupName = $mapInfo['group'];

                foreach ($jsonList as $optObj) {
                    if (!is_array($optObj)) continue;
                    $lbl = trim((string) ($optObj['valore'] ?? ($optObj['label'] ?? ($optObj['name'] ?? ($optObj['text'] ?? '')))));
                    $idVal = trim((string) ($optObj['id'] ?? ($optObj['value'] ?? '')));
                    if ($lbl === '' || $idVal === '' || $idVal === '-1' || $idVal === '0') {
                        continue;
                    }

                    $basePostParams = array_merge([
                        'searchType'        => 'guidata',
                        'searchText'        => '',
                        'product_id'        => '-1',
                        'farming_id'        => '-1',
                        'macro_activity_id' => '-1',
                        'activity_id'       => '-1',
                        'country_id'        => '-1',
                        'quantity'          => '100',
                        'user_id'           => '0',
                    ], array_filter($formHiddenDefaults, fn($v) => $v !== ''), [
                        $formParam          => $idVal,
                    ]);

                    $preflightParams = [
                        'prodotto'       => $basePostParams['product_id'] ?? '-1',
                        'coltura'        => $basePostParams['farming_id'] ?? '-1',
                        'macro_attivita' => $basePostParams['macro_activity_id'] ?? '-1',
                        'attivita'       => $basePostParams['activity_id'] ?? '-1',
                        'nazione'        => $basePostParams['country_id'] ?? '-1',
                        'language'       => 'en',
                    ];

                    $targetAction = $formAction ?: $baseUrl;
                    $filterParamsPayload = array_merge($basePostParams, [
                        '_form_method'           => $formMethod,
                        '_form_action'           => $targetAction,
                        '_referer_url'           => $baseUrl,
                        '_preflight_ajax_url'    => $preflightAjaxUrl,
                        '_preflight_ajax_params' => $preflightParams,
                    ]);

                    $filterEntry = [
                        'label'           => $lbl,
                        'value'           => $idVal,
                        'param'           => $formParam,
                        'param_name'      => $formParam,
                        'param_value'     => $idVal,
                        'group'           => $groupName,
                        'group_name'      => $groupName,
                        'group_param'     => $formParam,
                        'hidden_inputs'   => $filterParamsPayload,
                        'form_action'     => $targetAction,
                        'target_url'      => $targetAction,
                        'query_url'       => $targetAction,
                        'method'          => $formMethod,
                        'params'          => $filterParamsPayload,
                        'active_category' => $lbl,
                    ];

                    $normLbl = strtolower(preg_replace('/[^a-z0-9]/', '', $lbl));
                    if ($normLbl !== '' && !isset($optionLookup[$normLbl])) {
                        $optionLookup[$normLbl] = $filterEntry;
                    }
                    if (in_array($jsKey, ['prodotti', 'products', 'macro_attivita', 'colture'], true)) {
                        $discoveredFilters[] = $filterEntry;
                    }
                }
            }
        }

        return [
            'option_lookup' => $optionLookup,
            'filters'       => $discoveredFilters,
            'form_meta'     => $formAction ? [
                'form_action'        => $formAction,
                'form_method'        => $formMethod,
                'preflight_ajax_url' => $preflightAjaxUrl,
            ] : null,
        ];
    }

    /**
     * MODUL 2: Deep Multi-Level Category Tree Crawler ("Auto-Click & Deep Traversal")
     * 1. Memindai 4 sumber kategori sekaligus pada halaman awal:
     *    - Tautan kategori/sektor/direktori pada area konten utama
     *    - Elemen tab interaktif & atribut filter ([data-category], [data-tab], [data-filter], [role="tab"], ?cat=, ?category=, ?sector=)
     *    - Opsi filter pada <select>, daftar facet sidebar, & opsi form dinamis berbasis JS
     *    - Jalur hierarki URL dari sitemap.xml apabila halaman utama minim tautan
     * 2. Melakukan simulasi "Auto-Click" secara paralel (Kedalaman 1 -> Kedalaman 2 -> Kedalaman 3 via curl_multi)
     *    untuk menyusun label hierarkis "Kategori Utama > Sub-Kategori" beserta sampel entitas nyata.
     */
    public function discoverDeepCategoryHierarchy(string $html, string $baseUrl, int $maxDepth1 = 15): array
    {
        $hierarchicalFilters = [];
        $seenLabels = [];

        // Sumber 1: Tautan Kategori Area Konten Utama
        $hubLinks = $this->extractCategoryHubLinks($html, $baseUrl);

        // Sumber 2: Elemen Tab Interaktif & Atribut Filter ([data-category], [data-tab], [data-filter], [role="tab"], ?cat=, ?sector=)
        $dom = $this->createDOMDocument($html);
        if ($dom) {
            $xpath = new DOMXPath($dom);
            $tabNodes = $xpath->query('//*[@data-category or @data-tab or @data-filter or @role="tab"] | //a[contains(@href, "cat=") or contains(@href, "category=") or contains(@href, "sector=") or contains(@href, "bidang=") or contains(@href, "industri=")]');
            if ($tabNodes) {
                foreach ($tabNodes as $tn) {
                    if (!($tn instanceof DOMElement)) continue;
                    $lbl = trim(preg_replace('/\s+/', ' ', $tn->textContent));
                    $href = trim($tn->getAttribute('href'));
                    $dataCat = trim($tn->getAttribute('data-category') ?: ($tn->getAttribute('data-filter') ?: $tn->getAttribute('data-tab')));
                    if ($lbl === '' || mb_strlen($lbl) < 2 || mb_strlen($lbl) > 60) continue;
                    if ($href !== '' && !str_starts_with($href, '#') && !str_starts_with($href, 'javascript:')) {
                        $abs = $this->resolveUrl($baseUrl, $href);
                        if (!$this->isSystemUrl($abs, $baseUrl)) {
                            $hubLinks[] = [
                                'label'           => $lbl,
                                'value'           => $abs,
                                'param'           => '_category_url',
                                'param_name'      => '_category_url',
                                'param_value'     => $abs,
                                'group'           => 'Kategori / Tab',
                                'group_name'      => 'Kategori / Tab',
                                'group_param'     => '_category_url',
                                'target_url'      => $abs,
                                'query_url'       => $abs,
                                'method'          => 'GET',
                                'params'          => ['_category_url' => $abs],
                                'active_category' => $lbl,
                            ];
                        }
                    } elseif ($dataCat !== '' && $dataCat !== '*' && $dataCat !== 'all') {
                        $tUrl = $this->buildFilterUrl($baseUrl, 'category', $dataCat);
                        $hubLinks[] = [
                            'label'           => $lbl,
                            'value'           => $dataCat,
                            'param'           => 'category',
                            'param_name'      => 'category',
                            'param_value'     => $dataCat,
                            'group'           => 'Kategori / Tab',
                            'group_name'      => 'Kategori / Tab',
                            'group_param'     => 'category',
                            'target_url'      => $tUrl,
                            'query_url'       => $tUrl,
                            'method'          => 'GET',
                            'params'          => ['category' => $dataCat],
                            'active_category' => $lbl,
                        ];
                    }
                }
            }
        }

        // Sumber 3: Opsi Form Dinamis Berbasis JS & <select>
        $jsFormData = $this->extractJsDynamicFormOptions($html, $baseUrl);
        $jsOptionLookup = $jsFormData['option_lookup'] ?? [];

        // Sumber 4: Sitemap.xml Fallback jika tautan kategori < 3
        if (count($hubLinks) < 3) {
            $sitemapUrls = $this->probeSameOriginApiAndSitemap($baseUrl, 20);
            foreach ($sitemapUrls as $smUrl) {
                $smPath = trim((string) parse_url($smUrl, PHP_URL_PATH), '/');
                $smSegs = explode('/', $smPath);
                $lastSeg = end($smSegs);
                $smLabel = ucwords(str_replace(['-', '_', '.html', '.htm'], ' ', (string) $lastSeg));
                if ($smLabel !== '' && mb_strlen($smLabel) >= 3) {
                    $hubLinks[] = [
                        'label'           => trim($smLabel),
                        'value'           => $smUrl,
                        'param'           => '_category_url',
                        'param_name'      => '_category_url',
                        'param_value'     => $smUrl,
                        'group'           => 'Kategori Sitemap',
                        'group_name'      => 'Kategori Sitemap',
                        'group_param'     => '_category_url',
                        'target_url'      => $smUrl,
                        'query_url'       => $smUrl,
                        'method'          => 'GET',
                        'params'          => ['_category_url' => $smUrl],
                        'active_category' => trim($smLabel),
                    ];
                }
            }
        }

        // Simulasi "Auto-Click" Paralel (Kedalaman 1 -> Kedalaman 2) via curl_multi
        $depth1Candidates = array_slice($hubLinks, 0, $maxDepth1);
        $depth1UrlMap = [];
        foreach ($depth1Candidates as $d1) {
            $u = $d1['target_url'] ?? ($d1['value'] ?? '');
            if ($u !== '' && filter_var($u, FILTER_VALIDATE_URL)) {
                $depth1UrlMap[$u] = $d1;
            }
        }

        $fetchedDepth1 = !empty($depth1UrlMap) ? $this->fetchRawPagesParallel(array_keys($depth1UrlMap), 8) : [];
        $depth1UrlSet = array_flip(array_keys($depth1UrlMap));
        foreach ($hubLinks as $hl) {
            $hu = $hl['target_url'] ?? ($hl['value'] ?? '');
            if ($hu !== '') {
                $depth1UrlSet[$hu] = true;
            }
        }

        $foundSampleDetailUrl = null;
        $foundSampleDirectItem = null;
        $foundDetailUrlsList = [];
        $foundDirectItemsList = [];
        $foundSampleCategory = null;

        foreach ($hubLinks as $catItem) {
            $catUrl = (string) ($catItem['target_url'] ?? ($catItem['value'] ?? ''));
            $rawLabel = trim((string) ($catItem['label'] ?? ''));
            if ($rawLabel === '') continue;

            // Bersihkan suffix deskriptif umum seperti " - history, production, trade" untuk mendapatkan nama inti kategori/komoditas
            $coreLabel = trim((string) preg_replace('/\s*[-–—]\s*history,\s*production,\s*trade.*$/iu', '', $rawLabel));
            if ($coreLabel === '') {
                $coreLabel = $rawLabel;
            }

            $parentCategory = null;
            $subCategoriesFound = [];

            if (isset($fetchedDepth1[$catUrl])) {
                $d1Html = $fetchedDepth1[$catUrl]['html'];
                $d1FinalUrl = $fetchedDepth1[$catUrl]['final_url'];
                $d1DomInfo = $this->extractMainContentDom($d1Html, $d1FinalUrl);
                $bc = $d1DomInfo['breadcrumb'] ?? [];

                // Jika breadcrumb halaman Depth 1 menunjukkan kategori induk (misal: Home > Fruits > Apples)
                if (!empty($bc)) {
                    foreach ($bc as $bcSeg) {
                        $bcClean = trim((string) preg_replace('/\s*[-–—]\s*history,\s*production,\s*trade.*$/iu', '', $bcSeg));
                        if ($bcClean !== '' && strcasecmp($bcClean, $coreLabel) !== 0 && strcasecmp($bcClean, $rawLabel) !== 0) {
                            $parentCategory = $bcClean;
                            break;
                        }
                    }
                }

                // Cek apakah halaman Depth 1 ini memiliki sub-kategori baru (Depth 2) yang belum ada di Depth 1
                $d2Links = $this->extractCategoryHubLinks($d1Html, $d1FinalUrl);
                foreach ($d2Links as $d2) {
                    $d2Url = (string) ($d2['target_url'] ?? ($d2['value'] ?? ''));
                    $d2Lbl = trim((string) preg_replace('/\s*[-–—]\s*history,\s*production,\s*trade.*$/iu', '', (string) ($d2['label'] ?? '')));
                    if ($d2Url !== '' && !isset($depth1UrlSet[$d2Url]) && $d2Lbl !== '' && strcasecmp($d2Lbl, $coreLabel) !== 0 && strcasecmp($d2Lbl, (string) $parentCategory) !== 0) {
                        $subCategoriesFound[] = [
                            'label' => $d2Lbl,
                            'url'   => $d2Url,
                        ];
                    }
                }

                // Cek apakah halaman Depth 1 ini langsung memuat daftar entitas/detail URLs (minimal 2 detail URL atau >= 3 kartu tanpa form pencarian terpandu)
                if ($foundSampleDetailUrl === null && empty($foundDirectItemsList) && empty($jsOptionLookup)) {
                    $d1Ext = $this->extractDetailUrlsFromListPage($d1Html, $d1FinalUrl, 30, 1);
                    if (!empty($d1Ext['detail_urls']) && count($d1Ext['detail_urls']) >= 2) {
                        $foundDetailUrlsList = array_keys($d1Ext['detail_urls']);
                        $foundSampleDetailUrl = $foundDetailUrlsList[0] ?? null;
                        $foundSampleCategory = $parentCategory ? "{$parentCategory} > {$coreLabel}" : $coreLabel;
                    } elseif (!empty($d1Ext['direct_items']) && count($d1Ext['direct_items']) >= 3) {
                        $foundDirectItemsList = $d1Ext['direct_items'];
                        $foundSampleDirectItem = $foundDirectItemsList[0] ?? null;
                        $foundSampleCategory = $parentCategory ? "{$parentCategory} > {$coreLabel}" : $coreLabel;
                    }
                }
            }

            $hierarchicalLabel = ($parentCategory !== null && strcasecmp($parentCategory, $coreLabel) !== 0)
                ? "{$parentCategory} > {$coreLabel}"
                : $coreLabel;

            // Cek apakah kategori/komoditas ini terhubung dengan form pencarian dinamis JS (seperti product_id=105 untuk Apples)
            $normCore = strtolower(preg_replace('/[^a-z0-9]/', '', $coreLabel));
            $singularCore = rtrim($normCore, 's');
            $matchedJsOpt = $jsOptionLookup[$normCore] ?? ($jsOptionLookup[$singularCore] ?? null);

            if ($matchedJsOpt !== null) {
                $entry = $matchedJsOpt;
                $entry['label'] = $hierarchicalLabel;
                $entry['active_category'] = $hierarchicalLabel;
                $entry['group'] = $parentCategory ?: ($entry['group'] ?? 'Kategori & Sub-Kategori');
                $entry['group_name'] = $entry['group'];
            } else {
                $entry = $catItem;
                $entry['label'] = $hierarchicalLabel;
                $entry['active_category'] = $hierarchicalLabel;
                $entry['group'] = $parentCategory ?: 'Kategori & Sub-Kategori';
                $entry['group_name'] = $entry['group'];
            }

            $labelKey = strtolower($hierarchicalLabel);
            if (!isset($seenLabels[$labelKey])) {
                $seenLabels[$labelKey] = true;
                $hierarchicalFilters[] = $entry;
            }

            // Tambahkan sub-kategori Depth 2 yang ditemukan di dalam halaman Depth 1
            foreach (array_slice($subCategoriesFound, 0, 12) as $subCat) {
                $subHierLabel = "{$hierarchicalLabel} > {$subCat['label']}";
                $subKey = strtolower($subHierLabel);
                if (isset($seenLabels[$subKey])) continue;
                $seenLabels[$subKey] = true;

                $normSub = strtolower(preg_replace('/[^a-z0-9]/', '', $subCat['label']));
                $matchedSubJs = $jsOptionLookup[$normSub] ?? null;
                if ($matchedSubJs !== null) {
                    $subEntry = $matchedSubJs;
                    $subEntry['label'] = $subHierLabel;
                    $subEntry['active_category'] = $subHierLabel;
                    $subEntry['group'] = $hierarchicalLabel;
                    $subEntry['group_name'] = $hierarchicalLabel;
                } else {
                    $subEntry = [
                        'label'           => $subHierLabel,
                        'value'           => $subCat['url'],
                        'param'           => '_category_url',
                        'param_name'      => '_category_url',
                        'param_value'     => $subCat['url'],
                        'group'           => $hierarchicalLabel,
                        'group_name'      => $hierarchicalLabel,
                        'group_param'     => '_category_url',
                        'hidden_inputs'   => [],
                        'form_action'     => $subCat['url'],
                        'target_url'      => $subCat['url'],
                        'query_url'       => $subCat['url'],
                        'method'          => 'GET',
                        'params'          => ['_category_url' => $subCat['url']],
                        'active_category' => $subHierLabel,
                    ];
                }
                $hierarchicalFilters[] = $subEntry;
            }
        }

        // Sertakan pula kategori Bisnis / Aktivitas / Metode Budidaya dari JS Dynamic Form (dengan format "Business Category > Producer", dll.)
        foreach ($jsFormData['filters'] ?? [] as $jsf) {
            $grp = $jsf['group'] ?? 'Category';
            if ($grp === 'Product / Commodity' && count($hierarchicalFilters) >= 5) {
                // Hindari menduplikasi produk yang sudah masuk lewat hierarki Fruits > Apples, namun tambahkan hingga 15 produk tambahan
                $normL = strtolower($jsf['label']);
                $alreadyIn = false;
                foreach ($hierarchicalFilters as $hf) {
                    if (str_ends_with(strtolower($hf['label']), $normL)) {
                        $alreadyIn = true;
                        break;
                    }
                }
                if ($alreadyIn || count($hierarchicalFilters) >= 45) {
                    continue;
                }
            }
            $hierName = "{$grp} > {$jsf['label']}";
            $hKey = strtolower($hierName);
            if (!isset($seenLabels[$hKey]) && count($hierarchicalFilters) < 60) {
                $seenLabels[$hKey] = true;
                $jsf['label'] = $hierName;
                $jsf['active_category'] = $hierName;
                $hierarchicalFilters[] = $jsf;
            }
        }

        // Jika halaman awal & halaman informasi Depth 1 belum menemukan kartu entitas,
        // otomatis "Auto-Click" (eksekusi fetchListPage) pada 1 kategori pertama yang terikat ke daftar entitas!
        if ($foundSampleDetailUrl === null && empty($foundDirectItemsList) && !empty($hierarchicalFilters)) {
            $sampleFilter = $hierarchicalFilters[0];
            foreach ($hierarchicalFilters as $candF) {
                if (!empty($candF['params']['_form_method']) && $candF['params']['_form_method'] === 'POST') {
                    $sampleFilter = $candF;
                    break;
                }
            }
            $autoClickRes = $this->fetchListPage(
                (string) ($sampleFilter['target_url'] ?? $baseUrl),
                (string) ($sampleFilter['label'] ?? 'Kategori'),
                40,
                1,
                is_array($sampleFilter['params'] ?? null) ? $sampleFilter['params'] : []
            );
            if (!empty($autoClickRes['detail_items'])) {
                $foundSampleCategory = (string) ($sampleFilter['label'] ?? 'Kategori');
                foreach ($autoClickRes['detail_items'] as $dItem) {
                    if (($dItem['type'] ?? '') === 'detail_page' && !empty($dItem['url'])) {
                        $foundDetailUrlsList[] = $dItem['url'];
                    } elseif (($dItem['type'] ?? '') === 'direct_item') {
                        $foundDirectItemsList[] = $dItem;
                    }
                }
                $foundSampleDetailUrl = $foundDetailUrlsList[0] ?? null;
                $foundSampleDirectItem = $foundDirectItemsList[0] ?? null;
            }
        }

        // Susun grup dropdown berdasarkan kategori induk
        $groupedOptions = [];
        foreach ($hierarchicalFilters as $hf) {
            $gName = $hf['group'] ?? 'Hierarki Kategori';
            $groupedOptions[$gName][] = $hf;
        }
        $dropdowns = [];
        foreach ($groupedOptions as $gName => $opts) {
            $firstOpt = $opts[0];
            $dropdowns[] = [
                'name'          => $gName,
                'param'         => $firstOpt['param_name'] ?? '_category_url',
                'param_name'    => $firstOpt['param_name'] ?? '_category_url',
                'form_action'   => $firstOpt['form_action'] ?? $baseUrl,
                'hidden_inputs' => $firstOpt['hidden_inputs'] ?? [],
                'options'       => $opts,
            ];
        }

        return [
            'filters'            => $hierarchicalFilters,
            'dropdowns'          => $dropdowns,
            'sample_detail_url'  => $foundSampleDetailUrl,
            'sample_direct_item' => $foundSampleDirectItem,
            'detail_urls'        => $foundDetailUrlsList,
            'direct_items'       => $foundDirectItemsList,
            'sample_category'    => $foundSampleCategory,
            'total_categories'   => count($hierarchicalFilters),
        ];
    }

    /**
     * PARALLEL DETAIL PAGE FETCHER (`curl_multi`):
     * Mengunduh 8 halaman detail secara simultan per batch.
     */
    public function fetchMultiplePages(array $urls, int $maxChars = 12000): array
    {
        $urls = array_values(array_unique(array_filter($urls, fn($u) => is_string($u) && filter_var($u, FILTER_VALIDATE_URL))));
        if (empty($urls)) {
            return [];
        }

        $mh = curl_multi_init();
        $handles = [];

        foreach ($urls as $url) {
            $cookiePath = $this->getCookieFile($url);
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_USERAGENT      => $this->userAgent,
                CURLOPT_COOKIEJAR      => $cookiePath,
                CURLOPT_COOKIEFILE     => $cookiePath,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_ENCODING       => '',
                CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
                CURLOPT_HTTPHEADER     => [
                    'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
                    'Accept-Language: id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
                    'Sec-Ch-Ua: "Google Chrome";v="131", "Chromium";v="131", "Not_A Brand";v="24"',
                    'Sec-Ch-Ua-Mobile: ?0',
                    'Sec-Ch-Ua-Platform: "Windows"',
                    'Sec-Fetch-Dest: document',
                    'Sec-Fetch-Mode: navigate',
                    'Sec-Fetch-Site: same-origin',
                    'Cache-Control: no-cache',
                    'Pragma: no-cache',
                ],
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$url] = $ch;
        }

        $active = null;
        do {
            $mrc = curl_multi_exec($mh, $active);
        } while ($mrc === CURLM_CALL_MULTI_PERFORM);

        while ($active && $mrc === CURLM_OK) {
            if (curl_multi_select($mh, 0.5) === -1) {
                usleep(25000);
            }
            do {
                $mrc = curl_multi_exec($mh, $active);
            } while ($mrc === CURLM_CALL_MULTI_PERFORM);
        }

        $results = [];
        foreach ($handles as $url => $ch) {
            $html = (string) curl_multi_getcontent($ch);
            $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL) ?: $url;
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr = curl_error($ch);

            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            if ($httpCode >= 200 && $httpCode < 400 && $html !== '') {
                try {
                    $cleaned = $this->cleanPageToStructuredText($html, $finalUrl, $maxChars);
                } catch (\Throwable $e) {
                    $cleaned = [
                        'title' => 'Detail Item',
                        'text'  => mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($html))), 0, $maxChars),
                        'hints' => [],
                    ];
                }
                $results[] = [
                    'requested_url' => $url,
                    'url'           => $finalUrl,
                    'ok'            => true,
                    'title'         => $cleaned['title'],
                    'content'       => $cleaned['text'],
                    'hints'         => $cleaned['hints'],
                ];
            } else {
                $results[] = [
                    'requested_url' => $url,
                    'url'           => $finalUrl,
                    'ok'            => false,
                    'title'         => '',
                    'content'       => '',
                    'hints'         => [],
                    'error'         => $curlErr ?: "HTTP {$httpCode}",
                ];
            }
        }

        curl_multi_close($mh);
        return $results;
    }
}
