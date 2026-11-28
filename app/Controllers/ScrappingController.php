<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use App\Models\ScrappingJobModel;
use App\Libraries\ScraperService;
use CodeIgniter\HTTP\ResponseInterface;

class ScrappingController extends BaseController
{
    protected ScrappingJobModel $jobModel;
    protected ScraperService $scraperService;
    protected bool $jsonShutdownGuardActive = false;

    public function __construct()
    {
        helper(['text', 'url', 'filesystem']);
        $this->jobModel = new ScrappingJobModel();
        $this->scraperService = new ScraperService();
    }

    /**
     * MODUL 1: JSON Fatal-Error Shutdown Guard
     * Menjamin PHP tidak pernah mengembalikan HTML "<br /><b>Fatal error..." ke frontend AJAX
     * saat terjadi E_ERROR / E_PARSE / E_CORE_ERROR / Out of Memory / Maximum execution time.
     */
    protected function registerJsonFatalShutdownGuard( ? int $jobId = null): void
    {
        $this->jsonShutdownGuardActive = true;

        register_shutdown_function(function () use ($jobId) {
            if (!$this->jsonShutdownGuardActive) {
                return;
            }
            $err = error_get_last();
            $fatalTypes = [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE, E_USER_ERROR];
            if ($err !== null && in_array($err['type'] ?? 0, $fatalTypes, true)) {
                while (ob_get_level() > 0) {
                    @ob_end_clean();
                }

                $errMsg = (string) ($err['message'] ?? 'Fatal Error');
                if ($jobId !== null && $jobId > 0) {
                    try {
                        $this->jobModel->update($jobId, [
                            'log_message' => 'Batas waktu/memori PHP tercapai pada batch ini: ' . $errMsg,
                        ]);
                    } catch (\Throwable $ignore) {
                    }
                }

                if (!headers_sent()) {
                    http_response_code(500);
                    header('Content-Type: application/json; charset=UTF-8');
                    header('Access-Control-Allow-Origin: *');
                    header('Access-Control-Allow-Methods: GET, POST, OPTIONS, DELETE');
                    header('Access-Control-Allow-Headers: X-Requested-With, Content-Type, Accept, Authorization');
                }

                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Batas waktu/memori PHP tercapai pada batch ini: ' . $errMsg,
                ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);
            }
        });
    }

    /**
     * Helper response dengan header CORS lengkap untuk mencegah error "Failed to fetch"
     */
    protected function corsResponse(ResponseInterface $response): ResponseInterface
    {
        $this->jsonShutdownGuardActive = false;
        return $response
            ->setHeader('Access-Control-Allow-Origin', '*')
            ->setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS, DELETE')
            ->setHeader('Access-Control-Allow-Headers', 'X-Requested-With, Content-Type, Accept, Authorization');
    }

    /**
     * Sanitasi rekursif seluruh string di dalam array/payload agar 100% valid UTF-8
     * Mencegah kegagalan json_encode() baik pada response maupun Debug Toolbar collector.
     */
    protected function sanitizeUtf8Recursive($data)
    {
        if (is_string($data)) {
            if ($data === '') {
                return '';
            }
            if (function_exists('mb_scrub')) {
                $data = mb_scrub($data, 'UTF-8');
            } elseif (function_exists('iconv')) {
                $converted = @iconv('UTF-8', 'UTF-8//IGNORE', $data);
                if ($converted !== false) {
                    $data = $converted;
                }
            } else {
                $data = mb_convert_encoding($data, 'UTF-8', 'UTF-8');
            }
            return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $data);
        }
        if (is_array($data)) {
            $clean = [];
            foreach ($data as $k => $v) {
                $cleanKey = is_string($k) ? $this->sanitizeUtf8Recursive($k) : $k;
                $clean[$cleanKey] = $this->sanitizeUtf8Recursive($v);
            }
            return $clean;
        }
        return $data;
    }

    /**
     * Helper JSON response terstandarisasi dengan CORS & proteksi penuh terhadap byte non-UTF8
     */
    protected function jsonResponse(array $data, int $statusCode = 200): ResponseInterface
    {
        $cleanData = $this->sanitizeUtf8Recursive($data);
        $jsonBody = json_encode(
            $cleanData,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_IGNORE
        );
        if ($jsonBody === false) {
            $jsonBody = '{"status":"error","message":"Gagal menyusun payload JSON response."}';
        }

        return $this->corsResponse(
            $this->response
                ->setStatusCode($statusCode)
                ->setContentType('application/json', 'UTF-8')
                ->setBody($jsonBody)
        );
    }

    /**
     * CORS Preflight Options handler
     */
    public function options(): ResponseInterface
    {
        return $this->corsResponse($this->response->setStatusCode(200));
    }

    /**
     * Dashboard Utama: Form Input & Riwayat Scraping
     */
    public function index(): string
    {
        // Hanya kolom ringan: kolom LONGTEXT (analyzed_schema, pending_urls, extracted_data,
        // schema_columns, selected_fields) sengaja tidak diambil agar memori tetap kecil.
        $jobs = $this->jobModel
            ->select('id, job_code, source_type, source_input, source_slug, detected_category, status, total_rows, progress_percent, excel_filename, created_at, updated_at')
            ->orderBy('id', 'DESC')
            ->limit(50)
            ->findAll();
        $configuredApiKey = env('GEMINI_API_KEY', '');
        $isKeyConfigured = !empty($configuredApiKey) && !str_contains($configuredApiKey, 'ISI_API_KEY');

        return view('scrapping/index', [
            'jobs'            => $jobs,
            'isKeyConfigured' => $isKeyConfigured,
            'currentModel'    => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        ]);
    }

    /**
     * TAHAP 1: Endpoint AJAX untuk Analisis Cepat Website / PDF (Anti-RTO < 10 Detik)
     */
    public function analyze(): ResponseInterface
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');
        $this->registerJsonFatalShutdownGuard();

        if (strtolower($this->request->getMethod()) === 'options') {
            return $this->corsResponse($this->response->setStatusCode(200));
        }

        try {
            if (!$this->request->isAJAX() && !$this->request->is('post')) {
                return $this->jsonResponse([
                    'status'  => 'error',
                    'message' => 'Hanya menerima request AJAX POST.',
                ], 405);
            }

            $sourceType = $this->request->getPost('source_type');
            $customApiKey = $this->request->getPost('gemini_api_key');

            if (!in_array($sourceType, ['url', 'pdf'], true)) {
                return $this->jsonResponse([
                    'status'  => 'error',
                    'message' => 'Tipe sumber data tidak valid. Pilih "url" atau "pdf".',
                ], 400);
            }

            $sourceInput = '';
            $originalFilename = null;

            if ($sourceType === 'url') {
                $url = trim((string) $this->request->getPost('target_url'));
                if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
                    return $this->jsonResponse([
                        'status'  => 'error',
                        'message' => 'Format URL website tidak valid. Harap sertakan http:// atau https://.',
                    ], 400);
                }
                $sourceInput = $url;
            } else {
                // MODUL 1: Upload Aman & Persistensi Path File PDF
                $file = $this->request->getFile('pdf_file');
                if (!$file) {
                    return $this->jsonResponse([
                        'status'  => 'error',
                        'message' => 'File PDF tidak ditemukan dalam request. Pastikan file dipilih dengan benar.',
                    ], 400);
                }

                if (!$file->isValid()) {
                    $errCode = $file->getError();
                    $errStr = $file->getErrorString();
                    if (in_array($errCode, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                        $maxUpload = ini_get('upload_max_filesize') ?: 'batas server';
                        $errStr = "Ukuran file PDF melebihi batas unggahan server ({$maxUpload}).";
                    }
                    return $this->jsonResponse([
                        'status'  => 'error',
                        'message' => "Gagal mengunggah file PDF: {$errStr}",
                    ], 400);
                }

                $ext = strtolower((string) ($file->getClientExtension() ?: $file->getExtension()));
                $mime = strtolower((string) $file->getClientMimeType());
                $allowedMimes = ['application/pdf', 'application/x-pdf', 'application/acrobat', 'applications/vnd.pdf', 'text/pdf', 'text/x-pdf', 'binary/octet-stream', 'application/octet-stream'];

                if ($ext !== 'pdf' || (!empty($mime) && !in_array($mime, $allowedMimes, true) && !str_contains($mime, 'pdf'))) {
                    return $this->jsonResponse([
                        'status'  => 'error',
                        'message' => 'Format file tidak didukung. Hanya file dokumen .pdf (application/pdf) yang diperbolehkan.',
                    ], 400);
                }

                $originalFilename = $file->getClientName();
                $pdfUploadsDir = rtrim(WRITEPATH, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'pdf';
                if (!is_dir($pdfUploadsDir)) {
                    @mkdir($pdfUploadsDir, 0775, true);
                }

                $newName = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.pdf';
                if (!$file->move($pdfUploadsDir, $newName)) {
                    return $this->jsonResponse([
                        'status'  => 'error',
                        'message' => 'Gagal menyimpan file PDF ke direktori penyimpanan server.',
                    ], 500);
                }

                $fullPath = $pdfUploadsDir . DIRECTORY_SEPARATOR . $newName;
                $sourceInput = $fullPath;
            }

            // 1. Buat Job Record di Database
            $jobId = $this->scraperService->createJob($sourceType, $sourceInput, $originalFilename);

            // 2. Jalankan Analisis Cepat (Maksimal 2 HTTP request cepat + Gemini 2.5 Flash Deep-Peek)
            $result = $this->scraperService->analyzeJob($jobId, $customApiKey);

            if ($result['status'] === 'success') {
                return $this->jsonResponse([
                    'status'               => 'success',
                    'job_id'               => $jobId,
                    'job_code'             => $result['job_code'] ?? '',
                    'source_type'          => $sourceType,
                    'original_filename'    => $result['original_filename'] ?? $originalFilename,
                    'total_pages'          => $result['total_pages'] ?? 1,
                    'extraction_engine'    => $result['extraction_engine'] ?? ($sourceType === 'pdf' ? 'text_parser' : 'web_crawler'),
                    'detected_category'    => $result['detected_category'] ?? 'Data Terstruktur',
                    'available_filters'    => $result['available_filters'] ?? [],
                    'available_dropdowns'  => $result['available_dropdowns'] ?? [],
                    'detected_filters'     => $result['detected_filters'] ?? ($result['available_filters'] ?? []),
                    'detected_dropdowns'   => $result['available_dropdowns'] ?? [],
                    'category_page_index'  => $result['category_page_index'] ?? [],
                    'detected_fields'      => $result['detected_fields'] ?? [],
                    'total_items_found'    => $result['total_items_found'] ?? 0,
                    'has_initial_query'    => $result['has_initial_query'] ?? false,
                    'has_input_query'      => $result['has_initial_query'] ?? false,
                    'initial_query_string' => $result['initial_query_string'] ?? '',
                    'message'              => 'Struktur data berhasil dianalisis.',
                ]);
            }

            return $this->jsonResponse([
                'status'  => 'error',
                'job_id'  => $jobId,
                'message' => $result['message'] ?? 'Analisis struktur data gagal diproses.',
            ], 500);
        } catch (\Throwable $e) {
            log_message('error', '[analyze] ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            return $this->jsonResponse([
                'status'  => 'error',
                'message' => 'Terjadi kesalahan server saat analisis: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * TAHAP 2 -> 3: Inisialisasi Ekstraksi Terpilih
     */
    public function initExtract(int $id): ResponseInterface
    {
        @set_time_limit(120);
        @ini_set('memory_limit', '512M');

        if (strtolower($this->request->getMethod()) === 'options') {
            return $this->corsResponse($this->response->setStatusCode(200));
        }

        try {
            if (!$this->request->isAJAX() && !$this->request->is('post')) {
                return $this->jsonResponse([
                    'status'  => 'error',
                    'message' => 'Hanya menerima request AJAX POST.',
                ], 405);
            }

            $job = $this->jobModel->find($id);
            if (!$job) {
                return $this->jsonResponse([
                    'status'  => 'error',
                    'message' => "Job #{$id} tidak ditemukan.",
                ], 404);
            }

            $rawFields = $this->request->getPost('selected_fields');
            $selectedFields = $this->parseSelectedFields($rawFields);

            if (empty($selectedFields)) {
                return $this->jsonResponse([
                    'status'  => 'error',
                    'message' => 'Pilih minimal satu kolom data yang ingin diambil.',
                ], 400);
            }

            $scope = trim((string) ($this->request->getPost('scope') ?? '5'));
            $filter = $this->request->getPost('filter');
            $filter = !empty($filter) ? $filter : null;
            $filterMode = trim((string) ($this->request->getPost('filter_mode') ?? ''));
            $selectedFilters = $this->request->getPost('selected_filters');
            $maxPages = (int) ($this->request->getPost('max_pages') ?? 5);
            $pdfMode = trim((string) ($this->request->getPost('pdf_mode') ?? 'auto'));
            $pdfKeywordFilter = trim((string) ($this->request->getPost('pdf_keyword_filter') ?? ''));

            $initResult = $this->scraperService->initExtraction(
                $id,
                $selectedFields,
                $scope,
                $filter,
                $maxPages,
                $filterMode !== '' ? $filterMode : null,
                !empty($selectedFilters) ? $selectedFilters : null,
                $pdfMode,
                $pdfKeywordFilter !== '' ? $pdfKeywordFilter : null
            );

            return $this->jsonResponse($initResult);
        } catch (\Throwable $e) {
            log_message('error', '[initExtract] ' . $e->getMessage());
            return $this->jsonResponse([
                'status'  => 'error',
                'message' => 'Terjadi kesalahan saat inisialisasi ekstraksi: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * TAHAP 3: AJAX Batch Processor (Kecepatan 8x Paralel Fetch — 100% Anti-RTO)
     */
    public function processBatch(int $id): ResponseInterface
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');
        $this->registerJsonFatalShutdownGuard($id);

        if (strtolower($this->request->getMethod()) === 'options') {
            return $this->corsResponse($this->response->setStatusCode(200));
        }

        try {
            if (!$this->request->isAJAX() && !$this->request->is('post')) {
                return $this->jsonResponse([
                    'status'  => 'error',
                    'message' => 'Hanya menerima request AJAX POST.',
                ], 405);
            }

            $job = $this->jobModel->find($id);
            if (!$job) {
                return $this->jsonResponse([
                    'status'  => 'error',
                    'message' => "Job #{$id} tidak ditemukan.",
                ], 404);
            }

            $batchIndex = (int) ($this->request->getPost('batch_index') ?? 0);
            $customApiKey = $this->request->getPost('gemini_api_key');

            // Inisialisasi awal jika batch 0 membawa selected_fields
            if ($batchIndex === 0 && $this->request->getPost('selected_fields')) {
                $selectedFields = $this->parseSelectedFields($this->request->getPost('selected_fields'));
                $scope = trim((string) ($this->request->getPost('scope') ?? '5'));
                $filter = $this->request->getPost('filter');
                $filterMode = trim((string) ($this->request->getPost('filter_mode') ?? ''));
                $selectedFilters = $this->request->getPost('selected_filters');
                $maxPages = (int) ($this->request->getPost('max_pages') ?? 5);
                $pdfMode = trim((string) ($this->request->getPost('pdf_mode') ?? 'auto'));
                $pdfKeywordFilter = trim((string) ($this->request->getPost('pdf_keyword_filter') ?? ''));
                $this->scraperService->initExtraction(
                    $id,
                    $selectedFields,
                    $scope,
                    $filter,
                    $maxPages,
                    $filterMode !== '' ? $filterMode : null,
                    !empty($selectedFilters) ? $selectedFilters : null,
                    $pdfMode,
                    $pdfKeywordFilter !== '' ? $pdfKeywordFilter : null
                );
            }

            // Eksekusi batch dengan paralel fetch 8x
            $result = $this->scraperService->processBatch($id, $batchIndex, 8, $customApiKey);

            return $this->jsonResponse($result);
        } catch (\Throwable $e) {
            $errDetail = $e->getMessage() . ' in ' . basename($e->getFile()) . ':' . $e->getLine();
            log_message('error', '[processBatch] ' . $errDetail . "\n" . $e->getTraceAsString());

            $this->jobModel->update($id, [
                'status'      => 'failed',
                'log_message' => "Ekstraksi Gagal: {$errDetail}",
            ]);

            return $this->jsonResponse([
                'status'  => 'error',
                'message' => "Terjadi kesalahan pada worker ekstraksi: {$errDetail}",
                'trace'   => $errDetail,
            ], 500);
        }
    }

    /**
     * MODUL 5: Endpoint Pemulihan ("Lanjutkan / Selesaikan") untuk Job yang Terhenti
     * Route: POST /scrapping/resume/(:num)
     */
    public function resume(int $id): ResponseInterface
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');
        $this->registerJsonFatalShutdownGuard($id);

        if (strtolower($this->request->getMethod()) === 'options') {
            return $this->corsResponse($this->response->setStatusCode(200));
        }

        try {
            $result = $this->scraperService->resumeJob($id);
            if (($result['status'] ?? '') === 'failed') {
                return $this->jsonResponse($result, 404);
            }
            return $this->jsonResponse($result);
        } catch (\Throwable $e) {
            log_message('error', '[resume] ' . $e->getMessage());
            return $this->jsonResponse([
                'status'  => 'error',
                'message' => 'Gagal memulihkan sesi ekstraksi: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Backward compatibility wrapper untuk endpoint extract/(:num)
     */
    public function extract(int $id): ResponseInterface
    {
        return $this->processBatch($id);
    }

    /**
     * Polling Status & Progres Job
     */
    public function status(int $id): ResponseInterface
    {
        if (strtolower($this->request->getMethod()) === 'options') {
            return $this->corsResponse($this->response->setStatusCode(200));
        }

        try {
            $job = $this->jobModel->getJobDecoded($id);
            if (!$job) {
                return $this->jsonResponse([
                    'status'  => 'not_found',
                    'message' => 'Job tidak ditemukan.',
                ], 404);
            }

            $analyzedSchema = $job['analyzed_schema_arr'];

            return $this->jsonResponse([
                'status'               => $job['status'],
                'job_id'               => $job['id'],
                'job_code'             => $job['job_code'],
                'source_type'          => $job['source_type'],
                'original_filename'    => $analyzedSchema['original_filename'] ?? basename((string) $job['source_input']),
                'total_pages'          => (int) ($analyzedSchema['total_pages'] ?? 1),
                'extraction_engine'    => $analyzedSchema['extraction_engine'] ?? ($job['source_type'] === 'pdf' ? 'text_parser' : 'web_crawler'),
                'detected_category'    => $job['detected_category'],
                'analyzed_schema'      => $analyzedSchema,
                'available_filters'    => $analyzedSchema['available_filters'] ?? [],
                'available_dropdowns'  => $analyzedSchema['available_dropdowns'] ?? [],
                'detected_filters'     => $analyzedSchema['available_filters'] ?? [],
                'detected_dropdowns'   => $analyzedSchema['available_dropdowns'] ?? [],
                'detected_fields'      => $analyzedSchema['detected_fields'] ?? [],
                'has_initial_query'    => $analyzedSchema['has_initial_query'] ?? false,
                'has_input_query'      => $analyzedSchema['has_initial_query'] ?? false,
                'initial_query_string' => $analyzedSchema['initial_query_string'] ?? '',
                'total_rows'           => (int) $job['total_rows'],
                'excel_filename'       => $job['excel_filename'],
                'download_url'         => !empty($job['excel_filename']) ? site_url("scrapping/download/{$id}") : null,
                'detail_url'           => site_url("scrapping/detail/{$id}"),
                'log_message'          => $job['log_message'],
                'updated_at'           => $job['updated_at'],
            ]);
        } catch (\Throwable $e) {
            log_message('error', '[status] ' . $e->getMessage());
            return $this->jsonResponse([
                'status'  => 'error',
                'message' => 'Gagal memuat status job: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Pratinjau Tabel Hasil Ekstraksi
     */
    public function detail(int $id): string
    {
        $job = $this->jobModel->getJobDecoded($id);
        if (!$job) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound("Job #{$id} tidak ditemukan.");
        }

        $columns = !empty($job['selected_fields_arr']) ? $job['selected_fields_arr'] : ($job['schema_columns_arr'] ?? []);

        // Ambil data hasil ekstraksi dari tabel scrapping_results via raw query builder untuk performa instan
        $results = [];
        try {
            $db = \Config\Database::connect();
            if ($db->tableExists('scrapping_results')) {
                $rawRows = $db->table('scrapping_results')
                    ->select('row_data')
                    ->where('job_id', $id)
                    ->orderBy('id', 'ASC')
                    ->get()
                    ->getResultArray();

                foreach ($rawRows as $r) {
                    $decoded = json_decode((string) ($r['row_data'] ?? ''), true);
                    if (is_array($decoded) && !empty($decoded)) {
                        $results[] = $decoded;
                    }
                }
            }
        } catch (\Throwable $e) {
            log_message('warning', '[detail] Gagal membaca scrapping_results: ' . $e->getMessage());
        }

        if (empty($results) && !empty($job['extracted_data_arr'])) {
            $results = $job['extracted_data_arr'];
        }

        // Buang payload berat dari $job sebelum dikirim ke view (tidak dipakai detail.php),
        // agar view & Debug Toolbar tidak memproses data puluhan MB.
        foreach ([
            'analyzed_schema', 'schema_columns', 'selected_fields', 'pending_urls', 'extracted_data',
            'analyzed_schema_arr', 'schema_columns_arr', 'selected_fields_arr', 'pending_urls_arr', 'extracted_data_arr',
        ] as $heavyKey) {
            unset($job[$heavyKey]);
        }

        return view('scrapping/detail', [
            'job'            => $job,
            'schema_columns' => $columns,
            'extracted_data' => $results,
        ]);
    }

    /**
     * Unduh File Excel (.xlsx)
     */
    public function download(int $id): ResponseInterface
    {
        $job = $this->jobModel->find($id);
        if (!$job) {
            return $this->corsResponse($this->response->setStatusCode(404)->setBody('Job tidak ditemukan.'));
        }

        $filename = $job['excel_filename'];
        if (empty($filename)) {
            return $this->corsResponse($this->response->setStatusCode(404)->setBody('File Excel belum tersedia untuk tugas ini.'));
        }

        $fullPath = WRITEPATH . 'exports' . DIRECTORY_SEPARATOR . $filename;
        if (!file_exists($fullPath)) {
            return $this->corsResponse($this->response->setStatusCode(404)->setBody("File {$filename} tidak ditemukan di server."));
        }

        return $this->response->download($fullPath, null)->setFileName($filename);
    }

    /**
     * Hapus Riwayat Job dan File Terkait
     */
    public function delete(int $id): ResponseInterface
    {
        if (strtolower($this->request->getMethod()) === 'options') {
            return $this->corsResponse($this->response->setStatusCode(200));
        }

        try {
            $job = $this->jobModel->find($id);
            if (!$job) {
                return $this->jsonResponse([
                    'status'  => 'error',
                    'message' => 'Job tidak ditemukan.',
                ], 404);
            }

            if ($job['source_type'] === 'pdf' && !empty($job['source_input'])) {
                $candidatePaths = [
                    $job['source_input'],
                    WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . 'pdf' . DIRECTORY_SEPARATOR . basename($job['source_input']),
                    WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR . basename($job['source_input']),
                ];
                foreach ($candidatePaths as $cp) {
                    if (is_string($cp) && $cp !== '' && is_file($cp)) {
                        @unlink($cp);
                    }
                }
            }

            if (!empty($job['excel_filename'])) {
                $excelPath = WRITEPATH . 'exports' . DIRECTORY_SEPARATOR . $job['excel_filename'];
                if (file_exists($excelPath)) {
                    @unlink($excelPath);
                }
            }

            // Hapus data hasil ekstraksi di tabel scrapping_companies dan scrapping_results
            try {
                $db = \Config\Database::connect();
                if ($db->tableExists('scrapping_companies')) {
                    $db->table('scrapping_companies')->where('job_id', $id)->delete();
                }
                if ($db->tableExists('scrapping_results')) {
                    $db->table('scrapping_results')->where('job_id', $id)->delete();
                }
            } catch (\Throwable $e) {
                log_message('warning', '[delete] Gagal menghapus scrapping_companies/scrapping_results: ' . $e->getMessage());
            }

            $this->jobModel->delete($id);

            if ($this->request->isAJAX()) {
                return $this->jsonResponse([
                    'status'  => 'success',
                    'message' => "Riwayat tugas #{$id} dan file Excel terkait berhasil dihapus.",
                ]);
            }

            return redirect()->to(site_url('scrapping'))->with('message', "Riwayat tugas #{$id} berhasil dihapus.");
        } catch (\Throwable $e) {
            log_message('error', '[delete] ' . $e->getMessage());
            return $this->jsonResponse([
                'status'  => 'error',
                'message' => 'Gagal menghapus riwayat tugas: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Helper parsing selected fields
     */
    protected function parseSelectedFields($rawFields): array
    {
        if (is_array($rawFields)) {
            $result = [];
            foreach ($rawFields as $item) {
                if (is_array($item)) {
                    $val = $item['name'] ?? ($item['label'] ?? '');
                } else {
                    $val = (string) $item;
                }
                $val = trim($val);
                if ($val !== '' && $val !== '-') {
                    $result[] = $val;
                }
            }
            return array_values(array_unique($result));
        }

        if (is_string($rawFields)) {
            $rawStr = trim($rawFields);
            $decoded = json_decode($rawStr, true);
            if (is_array($decoded)) {
                return array_values(array_filter(array_map('trim', $decoded)));
            }

            $clean = trim($rawStr, '[]"\'');
            $parts = explode(',', $clean);
            return array_values(array_filter(array_map(function($v) {
                return trim($v, " \t\n\r\0\x0B\"'");
            }, $parts)));
        }

        return [];
    }
}
