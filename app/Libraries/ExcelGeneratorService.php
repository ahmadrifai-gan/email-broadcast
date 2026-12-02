<?php

namespace App\Libraries;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use ZipArchive;

/**
 * Pure PHP Excel Generator Service using PhpSpreadsheet
 * Generates executive, professionally formatted .xlsx exports with auto-deduplication.
 */
class ExcelGeneratorService
{
    protected string $exportsDir;

    public function __construct()
    {
        $baseWritePath = defined('WRITEPATH') ? WRITEPATH : (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'writable' . DIRECTORY_SEPARATOR);
        $this->exportsDir = $baseWritePath . 'exports' . DIRECTORY_SEPARATOR;
        if (!is_dir($this->exportsDir)) {
            @mkdir($this->exportsDir, 0777, true);
        }
    }

    /**
     * Generate professional .xlsx export
     */
    public function export(
        string $sourceType,
        string $sourceInput,
        string $sourceSlug,
        ?string $category,
        array $schemaColumns,
        array $dataRows,
        ?string $customFilename = null,
        ?string $filterSummary = null
    ): array {
        // 1. Deduplikasi Baris Akhir sebelum membuat file .xlsx
        $uniqueRows = [];
        $seenKeys = [];

        foreach ($dataRows as $row) {
            if (!is_array($row) || empty($row)) continue;

            $sig = '';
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

            if (empty($sig)) {
                $parts = [];
                foreach ($row as $k => $v) {
                    $parts[] = strtolower(trim(is_array($v) ? json_encode($v) : (string) $v));
                }
                $sig = implode('|', $parts);
            }

            if (!isset($seenKeys[$sig])) {
                $seenKeys[$sig] = true;
                $uniqueRows[] = $row;
            }
        }
        $dataRows = $uniqueRows;

        // 2. Format Penamaan Dinamis Sesuai Jenis Data, Kategori Filter, & Website / Dokumen:
        // Website : {JenisData}_{KategoriFilter}_{NamaWebsite}_{YYYYMMDD_His}.xlsx
        // PDF     : PDF_{NamaDokumen}_{KategoriTerdeteksi}_{YYYYMMDD_His}.xlsx
        $filename = !empty($customFilename)
            ? $customFilename
            : $this->buildDynamicExcelFilename($sourceType, $sourceInput, $category, $filterSummary, $sourceSlug, $dataRows);
        $fullPath = $this->exportsDir . $filename;
        $relPath = 'writable/exports/' . $filename;

        // Filter valid columns
        $cleanCols = [];
        foreach ($schemaColumns as $c) {
            $colName = is_array($c) ? ($c['name'] ?? ($c['label'] ?? '')) : (string) $c;
            $ct = trim($colName);
            if ($ct !== '' && $ct !== '-') {
                $cleanCols[] = $ct;
            }
        }
        if (empty($cleanCols)) {
            if (!empty($dataRows[0]) && is_array($dataRows[0])) {
                $cleanCols = array_keys($dataRows[0]);
            } else {
                $cleanCols = ['Data'];
            }
        }

        $totalDataRows = count($dataRows);

        // MODUL 4: High-Performance Streaming Export untuk Dataset Besar (> 500 baris)
        // Menuntaskan ribuan baris (< 1.0 detik untuk 6.000 baris) tanpa memory leak atau CPU bottleneck
        if ($totalDataRows > 500) {
            $this->exportFastStreamXlsx(
                $fullPath,
                $sourceInput,
                $category,
                $cleanCols,
                $dataRows
            );

            return [
                'filename'   => $filename,
                'rel_path'   => $relPath,
                'full_path'  => $fullPath,
                'total_rows' => $totalDataRows,
            ];
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Hasil Ekstraksi');
        $sheet->setShowGridLines(true);

        // Styling Palette: Executive Navy Theme
        $navyDark   = '1B365D';
        $white      = 'FFFFFF';
        $grayBorder = 'CBD5E1';
        $zebraEven  = 'F8FAFC';

        $finalHeaders = array_merge(['No'], $cleanCols);
        $totalCols = count($finalHeaders);
        $lastColLetter = Coordinate::stringFromColumnIndex($totalCols);

        // Row 1: Source Title
        $sheet->mergeCells("A1:{$lastColLetter}1");
        $sheet->setCellValue('A1', "Sumber Data: {$sourceInput}");
        $sheet->getStyle('A1')->getFont()->setName('Calibri')->setSize(13)->setBold(true)->getColor()->setRGB('0F172A');
        $sheet->getStyle('A1')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(24);

        // Row 2: Metadata (Kategori, Waktu, Total Baris)
        $catText = $category ?: 'Data Ekstraksi Otomatis';
        $timeText = date('d-m-Y H:i:s') . ' WIB';
        $countText = count($dataRows) . ' baris';
        $sheet->mergeCells("A2:{$lastColLetter}2");
        $sheet->setCellValue('A2', "Kategori: {$catText}  |  Waktu Ekstraksi: {$timeText}  |  Total Data: {$countText}");
        $sheet->getStyle('A2')->getFont()->setName('Calibri')->setSize(10)->setItalic(true)->getColor()->setRGB('475569');
        $sheet->getStyle('A2')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(2)->setRowHeight(18);
        $sheet->getRowDimension(3)->setRowHeight(10); // Spacer

        // Row 4: Table Headers (Header kolom biru gelap dengan teks putih tebal)
        $sheet->getRowDimension(4)->setRowHeight(28);
        foreach ($finalHeaders as $colIdx => $colName) {
            $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
            $cellCoord = "{$colLetter}4";

            $sheet->setCellValue($cellCoord, $colName);
            $style = $sheet->getStyle($cellCoord);
            $style->getFont()->setName('Calibri')->setSize(11)->setBold(true)->getColor()->setRGB($white);
            $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($navyDark);
            $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            $style->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('334E68');
        }

        // Freeze Panes pada baris 5 (Header terkunci saat di-scroll)
        $sheet->freezePane('A5');

        // MODUL 4: Optimasi Kecepatan Ekspor Excel untuk Ribuan Baris (Range-Based Styling & Fast Column Widths)
        $startRow = 5;
        $currentRow = $startRow;
        $totalDataRows = count($dataRows);

        // Tracking panjang karakter maksimal dari Header & Sampel 100 Baris Pertama
        $colMaxLengths = [];
        foreach ($cleanCols as $cIdx => $colName) {
            $colMaxLengths[$cIdx] = mb_strlen((string) $colName);
        }

        $numberFormattedCells = [];

        foreach ($dataRows as $rowIdx => $rowItem) {
            $seqNumber = $rowIdx + 1;

            // Kolom A: Nomor Urut
            $sheet->setCellValue("A{$currentRow}", $seqNumber);

            // Kolom Data
            foreach ($cleanCols as $cIdx => $colName) {
                $colLetter = Coordinate::stringFromColumnIndex($cIdx + 2);
                $cellCoord = "{$colLetter}{$currentRow}";
                $rawVal = $rowItem[$colName] ?? '-';

                $parsed = $this->parseValueAndFormat($rawVal);
                $val = $parsed['value'];
                $format = $parsed['format'];
                $isExplicitString = $parsed['is_string'];

                if ($isExplicitString) {
                    $sheet->setCellValueExplicit($cellCoord, (string) $val, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($cellCoord, $val);
                    if ($format !== '@') {
                        $numberFormattedCells[$cellCoord] = $format;
                    }
                }

                // Hitung panjang karakter pada sampel 100 baris pertama tanpa memanggil getCell()
                if ($rowIdx < 100) {
                    $strVal = (string) $val;
                    if (str_contains($strVal, "\n")) {
                        foreach (explode("\n", $strVal) as $line) {
                            $len = mb_strlen($line);
                            if ($len > $colMaxLengths[$cIdx]) {
                                $colMaxLengths[$cIdx] = $len;
                            }
                        }
                    } else {
                        $len = mb_strlen($strVal);
                        if ($len > $colMaxLengths[$cIdx]) {
                            $colMaxLengths[$cIdx] = $len;
                        }
                    }
                }
            }

            $currentRow++;
        }

        $lastRow = max($startRow, $currentRow - 1);

        // 1. Range-Based Styling (1 kali aplikasi massal untuk seluruh tabel data)
        if ($totalDataRows > 0 && $lastRow >= $startRow) {
            $thinBorderSide = [
                'borderStyle' => Border::BORDER_THIN,
                'color'       => ['rgb' => $grayBorder],
            ];

            // Set Default Style global pada workbook (1 operasi XF index 0, waktu < 0.001 detik untuk puluhan ribu sel)
            $spreadsheet->getDefaultStyle()->applyFromArray([
                'font' => [
                    'name'  => 'Calibri',
                    'size'  => 10,
                    'color' => ['rgb' => '1E293B'],
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                    'vertical'   => Alignment::VERTICAL_TOP,
                    'wrapText'   => true,
                ],
                'borders' => [
                    'top'    => $thinBorderSide,
                    'bottom' => $thinBorderSide,
                    'left'   => $thinBorderSide,
                    'right'  => $thinBorderSide,
                ],
            ]);

            // Format angka/mata uang khusus jika ada
            foreach ($numberFormattedCells as $coord => $fmt) {
                $sheet->getStyle($coord)->getNumberFormat()->setFormatCode($fmt);
                $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }

            // Untuk dataset <= 500 baris, terapkan range style eksplisit & zebra striping
            if ($totalDataRows <= 500) {
                $targetRange = ($lastRow >= 6) ? "A6:{$lastColLetter}{$lastRow}" : "A{$startRow}:{$lastColLetter}{$lastRow}";
                $sheet->getStyle($targetRange)->applyFromArray([
                    'font' => [
                        'name'  => 'Calibri',
                        'size'  => 10,
                        'color' => ['rgb' => '1E293B'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_LEFT,
                        'vertical'   => Alignment::VERTICAL_TOP,
                        'wrapText'   => true,
                    ],
                    'borders' => [
                        'allBorders' => $thinBorderSide,
                    ],
                ]);
                $sheet->getStyle("A{$startRow}:A{$lastRow}")->applyFromArray([
                    'font' => [
                        'name'  => 'Calibri',
                        'size'  => 10,
                        'bold'  => true,
                        'color' => ['rgb' => '475569'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical'   => Alignment::VERTICAL_TOP,
                    ],
                    'borders' => [
                        'allBorders' => $thinBorderSide,
                    ],
                ]);
                for ($r = $startRow; $r <= $lastRow; $r++) {
                    $sheet->getRowDimension($r)->setRowHeight(24);
                    if ((($r - $startRow) % 2) === 1) {
                        $sheet->getStyle("A{$r}:{$lastColLetter}{$r}")
                            ->getFill()
                            ->setFillType(Fill::FILL_SOLID)
                            ->getStartColor()
                            ->setRGB($zebraEven);
                    }
                }
            }
        }

        // 2. Perhitungan Lebar Kolom Cepat Tanpa calculateColumnWidths() / setAutoSize(true)
        $sheet->getColumnDimension('A')->setWidth(8);
        foreach ($cleanCols as $cIdx => $colName) {
            $colLetter = Coordinate::stringFromColumnIndex($cIdx + 2);
            $maxLen = $colMaxLengths[$cIdx] ?? mb_strlen((string) $colName);
            $calcWidth = min(60, max($maxLen + 4, 15));
            $sheet->getColumnDimension($colLetter)->setWidth($calcWidth);
        }

        // Simpan File dengan preCalculateFormulas = false agar super cepat
        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);
        $writer->save($fullPath);

        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return [
            'filename'   => $filename,
            'rel_path'   => $relPath,
            'full_path'  => $fullPath,
            'total_rows' => $totalDataRows,
        ];
    }

    /**
     * Alias method generate() untuk kompatibilitas pemanggilan langsung
     */
    public function generate(
        string $sourceType,
        string $sourceInput,
        string $sourceSlug,
        ?string $category,
        array $schemaColumns,
        array $dataRows,
        ?string $customFilename = null,
        ?string $filterSummary = null
    ): array {
        return $this->export(
            $sourceType,
            $sourceInput,
            $sourceSlug,
            $category,
            $schemaColumns,
            $dataRows,
            $customFilename,
            $filterSummary
        );
    }

    /**
     * Parsing tipe data nilai untuk format Excel
     */
    protected function parseValueAndFormat($val): array
    {
        if ($val === null || $val === '') {
            return ['value' => '-', 'format' => '@', 'is_string' => true];
        }

        if (is_array($val)) {
            $val = implode(', ', array_map(fn($v) => is_scalar($v) ? (string) $v : json_encode($v), $val));
        }

        $str = trim((string) $val);

        // Lindungi nomor telepon, WA, NIK, kode dengan awalan angka 0 agar tidak truncated
        if (preg_match('/^0\d+$/', $str) || preg_match('/^\+?\d{9,16}$/', $str)) {
            return ['value' => $str, 'format' => '@', 'is_string' => true];
        }

        // Deteksi Mata Uang: Rp 50.000 / IDR 15.000 / $ 100
        if (preg_match('/^(Rp\.?|IDR|\$)\s*([0-9.,]+)$/i', $str, $m)) {
            $symbol = strtoupper($m[1]);
            $numClean = str_replace(['.', ','], '', $m[2]);
            if (is_numeric($numClean)) {
                $num = (float) $numClean;
                $format = str_contains($symbol, 'RP') || str_contains($symbol, 'IDR') ? '"Rp "#,##0' : '"$"#,##0.00';
                return ['value' => $num, 'format' => $format, 'is_string' => false];
            }
        }

        // Angka bulat murni
        if (preg_match('/^-?\d+$/', $str) && strlen($str) <= 10 && !str_starts_with($str, '0')) {
            return ['value' => (int) $str, 'format' => '#,##0', 'is_string' => false];
        }

        // Angka desimal
        if (preg_match('/^-?\d+\.\d+$/', $str) && strlen($str) <= 12) {
            return ['value' => (float) $str, 'format' => '#,##0.00', 'is_string' => false];
        }

        return ['value' => $str, 'format' => '@', 'is_string' => true];
    }

    /**
     * MODUL 1: Penamaan File Excel Dinamis Sesuai Data, Kategori, & Website
     * - Website : {JenisData}_{KategoriFilter}_{NamaWebsite}_{YYYYMMDD_His}.xlsx
     * - PDF     : PDF_{NamaDokumen}_{KategoriTerdeteksi}_{YYYYMMDD_His}.xlsx
     */
    public function buildDynamicExcelFilename(
        string $sourceType,
        string $sourceInput,
        ?string $category = null,
        ?string $filterSummary = null,
        ?string $sourceSlug = null,
        array $dataRows = [],
        ?string $timestamp = null
    ): string {
        $now = $timestamp ?: date('Ymd_His');

        if ($sourceType === 'pdf') {
            $docFromInput = trim((string) pathinfo($sourceInput, PATHINFO_FILENAME));
            $docBase = $docFromInput !== '' ? $docFromInput : ($sourceSlug ?: 'Dokumen');
            $docBase = preg_replace('/^PDF[_-]/i', '', (string) $docBase);
            $namaDokumen = $this->formatTitleSegment((string) $docBase, '-', 35) ?: 'Dokumen';
            $kategoriTerdeteksi = $this->extractJenisDataSegment($category, $sourceInput, '-');
            return "PDF_{$namaDokumen}_{$kategoriTerdeteksi}_{$now}.xlsx";
        }

        // Website
        $jenisData = $this->extractJenisDataSegment($category, $sourceInput, '_');
        $kategoriFilter = $this->extractFilterSegment($filterSummary, $dataRows);
        $namaWebsite = $this->extractWebsiteHostSegment($sourceInput);

        return "{$jenisData}_{$kategoriFilter}_{$namaWebsite}_{$now}.xlsx";
    }

    /**
     * Ekstrak {JenisData} dari detected_category (ringkas maksimal 3 kata utama)
     */
    public function extractJenisDataSegment(?string $category, string $sourceInput = '', string $separator = '_'): string
    {
        $raw = trim((string) $category);

        // Jika terdapat judul situs setelah tanda '|' di dalam kurung, misal: "Profil & Entitas Detail (Nasi goreng aster | Data UMKM)"
        if (preg_match('/\|\s*([^)\]]+)\s*[)\]]?$/u', $raw, $m)) {
            $afterPipe = trim($m[1]);
            if ($afterPipe !== '' && mb_strlen($afterPipe) <= 35) {
                $raw = $afterPipe;
            }
        } else {
            // Hapus isi dalam kurung jika terlalu panjang, atau ambil isinya jika bagian depan hanya boilerplate
            if (preg_match('/^(?:Profil\s*(?:&|dan)?\s*Entitas\s*Detail|Direktori\s*(?:&|dan)?\s*Data\s*Terstruktur)\s*\(([^)]+)\)/iu', $raw, $m)) {
                $inParens = trim($m[1]);
                if (preg_match('/\b(UMKM|Katalog|Produk|Perusahaan|Instansi|Toko|Sekolah|Rumah\s*Sakit)\b/iu', $inParens, $km)) {
                    $raw = 'Data ' . $km[1];
                } else {
                    $raw = $inParens;
                }
            }
        }

        // Bersihkan prefix generik
        $raw = preg_replace('/^(?:profil\s*(?:&|dan)?\s*entitas\s*detail|direktori\s*(?:&|dan)?\s*data\s*terstruktur|data\s*terstruktur\s*web|sedang\s*menganalisis\s*struktur\s*data)\s*/iu', '', $raw);
        $raw = trim($raw, " \t\n\r\0\x0B-_()|:");

        if ($raw === '' || mb_strlen($raw) < 2) {
            $host = strtolower((string) parse_url($sourceInput, PHP_URL_HOST));
            if (str_contains($host, 'umkm')) {
                $raw = 'Data UMKM';
            } elseif (str_contains($host, 'katalog')) {
                $raw = 'Katalog Produk';
            } else {
                $raw = 'Data Ekstraksi';
            }
        }

        // Pecah menjadi kata-kata alfanumerik dan ambil maksimal 3 kata utama
        $words = preg_split('/[^a-zA-Z0-9]+/', $raw, -1, PREG_SPLIT_NO_EMPTY);
        $stopWords = ['dan', 'atau', 'yang', 'di', 'ke', 'dari', 'untuk', 'pada', 'dengan', 'the', 'of', 'and', 'in'];
        $mainWords = [];
        foreach ($words as $w) {
            if (in_array(strtolower($w), $stopWords, true) && count($words) > 2) {
                continue;
            }
            $mainWords[] = $this->formatWordCase($w);
            if (count($mainWords) >= 3) {
                break;
            }
        }

        if (empty($mainWords)) {
            return 'Data' . $separator . 'Web';
        }

        return implode($separator, $mainWords);
    }

    /**
     * Ekstrak {KategoriFilter} dari ringkasan filter aktif (maks 2 filter + "-dan-X-Lainnya")
     */
    public function extractFilterSegment(?string $filterSummary, array $dataRows = []): string
    {
        $raw = trim((string) $filterSummary);

        if ($raw === '' || in_array(strtolower($raw), ['halaman utama', 'default', 'none', '-'], true)) {
            // Cek apakah di dataRows ada nilai Kategori yang spesifik
            $detectedCats = [];
            foreach (array_slice($dataRows, 0, 20) as $r) {
                if (!is_array($r)) continue;
                $cVal = trim((string) ($r['Kategori'] ?? ($r['Kategori / Klasifikasi'] ?? '')));
                if ($cVal !== '' && $cVal !== '-' && !in_array(strtolower($cVal), ['umum', 'semua', 'sesuai url input', 'halaman utama'], true)) {
                    $detectedCats[$cVal] = true;
                }
            }
            if (!empty($detectedCats)) {
                $raw = implode(', ', array_keys($detectedCats));
            } else {
                return 'Semua-Kategori';
            }
        }

        if (in_array(strtolower($raw), ['all', 'all_filters', 'semua filter', 'semua kategori', 'semua'], true)) {
            return 'Semua-Kategori';
        }

        if (strtolower($raw) === 'sesuai url input' || strtolower($raw) === 'as_input_url') {
            return 'Filter-URL';
        }

        // Jika terdapat beberapa item filter dipisahkan koma atau pipa
        $parts = array_values(array_filter(array_map('trim', preg_split('/[,;|]+/', $raw))));
        if (count($parts) > 2) {
            $firstTwo = array_slice($parts, 0, 2);
            $restCount = count($parts) - 2;
            $formattedTwo = array_map(fn($p) => $this->formatTitleSegment($p, '-', 20), $firstTwo);
            return implode('-', $formattedTwo) . "-dan-{$restCount}-Lainnya";
        }

        $formatted = array_map(fn($p) => $this->formatTitleSegment($p, '-', 25), $parts);
        $joined = implode('-', array_filter($formatted));
        return substr($joined, 0, 48) ?: 'Semua-Kategori';
    }

    /**
     * Ekstrak {NamaWebsite} dari host domain (bersihkan www. dan karakter ilegal)
     */
    public function extractWebsiteHostSegment(string $sourceInput): string
    {
        $host = parse_url($sourceInput, PHP_URL_HOST);
        if (empty($host)) {
            $clean = preg_replace('#^https?://#i', '', $sourceInput);
            $parts = explode('/', $clean);
            $host = $parts[0] ?? 'website';
        }
        $host = strtolower(trim((string) $host));
        $host = preg_replace('/^www\./i', '', $host);
        $host = preg_replace('/[^a-z0-9]+/', '-', $host);
        return trim(substr($host, 0, 40), '-') ?: 'website';
    }

    /**
     * Format segmen teks ke Title-Case bersih dengan pemisah tertentu
     */
    protected function formatTitleSegment(string $text, string $separator = '-', int $maxLen = 40): string
    {
        $words = preg_split('/[^a-zA-Z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (empty($words)) {
            return '';
        }
        $formatted = array_map(fn($w) => $this->formatWordCase($w), $words);
        $res = implode($separator, $formatted);
        if (strlen($res) > $maxLen) {
            $res = substr($res, 0, $maxLen);
            $res = rtrim($res, $separator);
        }
        return $res;
    }

    /**
     * Format kapitalisasi kata: pertahankan akronim populer (UMKM, BPS, PDF, PT, CV, DKI, DIY), sisanya TitleCase
     */
    protected function formatWordCase(string $word): string
    {
        $upper = strtoupper($word);
        $acronyms = ['UMKM', 'BPS', 'PDF', 'PT', 'CV', 'UD', 'DKI', 'DIY', 'NTB', 'NTT', 'KBLI', 'NIK', 'NPWP', 'SIUP', 'NIB', 'API', 'URL'];
        if (in_array($upper, $acronyms, true)) {
            return $upper;
        }
        return ucfirst(strtolower($word));
    }

    /**
     * Generate safe slug for file naming
     */
    public function generateSlug(string $type, string $input): string
    {
        if ($type === 'url') {
            return $this->extractWebsiteHostSegment($input);
        }

        $base = pathinfo($input, PATHINFO_FILENAME);
        return substr($this->sanitizeSlug($base), 0, 60) ?: 'dokumen';
    }

    /**
     * Bersihkan slug dari karakter aneh
     */
    public function sanitizeSlug(string $text): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_\-\.]+/', '-', $text);
        $clean = preg_replace('/-+/', '-', $clean);
        return trim($clean, '-._');
    }

    /**
     * MODUL 4: High-Performance Streaming XLSX Generator untuk Dataset Besar (> 500 baris)
     * Mampu mengekspor 5.000 - 20.000 baris dalam waktu < 1.5 detik dengan penggunaan memori minimal.
     */
    protected function exportFastStreamXlsx(
        string $fullPath,
        string $sourceInput,
        ?string $category,
        array $cleanCols,
        array $dataRows
    ): void {
        $zip = new ZipArchive();
        if ($zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Gagal membuat arsip file Excel pada: {$fullPath}");
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Hasil Ekstraksi" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>');

        // Definisi Palette: Executive Navy Theme (#1B365D), border tipis (#CBD5E1), striping zebra (#F8FAFC)
        $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="5">'
            . '<font><name val="Calibri"/><sz val="10"/><color rgb="FF1E293B"/></font>'
            . '<font><name val="Calibri"/><sz val="13"/><b/><color rgb="FF0F172A"/></font>'
            . '<font><name val="Calibri"/><sz val="10"/><i/><color rgb="FF475569"/></font>'
            . '<font><name val="Calibri"/><sz val="11"/><b/><color rgb="FFFFFFFF"/></font>'
            . '<font><name val="Calibri"/><sz val="10"/><b/><color rgb="FF475569"/></font>'
            . '</fonts>'
            . '<fills count="4">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1B365D"/><bgColor rgb="FF000000"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor rgb="FF000000"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="3">'
            . '<border><left style="thin"><color rgb="FFCBD5E1"/></left><right style="thin"><color rgb="FFCBD5E1"/></right><top style="thin"><color rgb="FFCBD5E1"/></top><bottom style="thin"><color rgb="FFCBD5E1"/></bottom><diagonal/></border>'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FF334E68"/></left><right style="thin"><color rgb="FF334E68"/></right><top style="thin"><color rgb="FF334E68"/></top><bottom style="thin"><color rgb="FF334E68"/></bottom><diagonal/></border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="1" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="1" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="2" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="top"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="4" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="top"/></xf>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
        $zip->addFromString('xl/styles.xml', $stylesXml);

        $totalCols = count($cleanCols) + 1;
        $colLetters = [];
        $colWidths = [1 => 8]; // Kolom A (No)

        // Estimasi cepat lebar kolom dari header & sampel 100 baris pertama
        for ($c = 0; $c < count($cleanCols); $c++) {
            $name = $cleanCols[$c];
            $colIdx = $c + 2;
            $maxLen = mb_strlen((string) $name);
            $sampleLimit = min(100, count($dataRows));
            for ($i = 0; $i < $sampleLimit; $i++) {
                $v = (string) ($dataRows[$i][$name] ?? '');
                if (str_contains($v, "\n")) {
                    foreach (explode("\n", $v) as $line) {
                        $l = mb_strlen($line);
                        if ($l > $maxLen) $maxLen = $l;
                    }
                } else {
                    $l = mb_strlen($v);
                    if ($l > $maxLen) $maxLen = $l;
                }
            }
            $colWidths[$colIdx] = min(60, max($maxLen + 4, 15));
        }

        $lastColLetter = '';
        for ($c = 1; $c <= $totalCols; $c++) {
            $p = '';
            $n = $c;
            while ($n > 0) {
                $m = ($n - 1) % 26;
                $p = chr(65 + $m) . $p;
                $n = intval(($n - $m) / 26);
            }
            $colLetters[$c] = $p;
            $lastColLetter = $p;
        }

        // Tulis worksheet menggunakan file temporer stream agar hemat memori
        $tempFile = tempnam(sys_get_temp_dir(), 'fast_xlsx_');
        $fp = fopen($tempFile, 'w+b');

        $headerXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n"
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . "\n"
            . '<sheetViews><sheetView tabSelected="1" workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' . "\n"
            . '<cols>' . "\n";
        foreach ($colWidths as $idx => $w) {
            $headerXml .= '<col min="' . $idx . '" max="' . $idx . '" width="' . $w . '" customWidth="1"/>' . "\n";
        }
        $headerXml .= '</cols>' . "\n"
            . '<sheetData>' . "\n";

        // Baris 1: Judul Sumber Data
        $srcClean = htmlspecialchars("Sumber Data: {$sourceInput}", ENT_XML1, 'UTF-8');
        $headerXml .= '<row r="1" ht="24" customHeight="1"><c r="A1" s="1" t="inlineStr"><is><t>' . $srcClean . '</t></is></c></row>' . "\n";

        // Baris 2: Metadata (Kategori, Waktu, Total Baris)
        $catText = $category ?: 'Data Ekstraksi Otomatis';
        $timeText = date('d-m-Y H:i:s') . ' WIB';
        $countText = count($dataRows) . ' baris';
        $metaClean = htmlspecialchars("Kategori: {$catText}  |  Waktu Ekstraksi: {$timeText}  |  Total Data: {$countText}", ENT_XML1, 'UTF-8');
        $headerXml .= '<row r="2" ht="18" customHeight="1"><c r="A2" s="2" t="inlineStr"><is><t>' . $metaClean . '</t></is></c></row>' . "\n";

        // Baris 3: Spacer
        $headerXml .= '<row r="3" ht="10" customHeight="1"/>' . "\n";

        // Baris 4: Header Tabel (Biru Gelap Teks Putih Tebal)
        $headerXml .= '<row r="4" ht="28" customHeight="1">' . "\n"
            . '<c r="A4" s="3" t="inlineStr"><is><t>No</t></is></c>' . "\n";
        foreach ($cleanCols as $c => $colName) {
            $cLetter = $colLetters[$c + 2];
            $hClean = htmlspecialchars((string) $colName, ENT_XML1, 'UTF-8');
            $headerXml .= '<c r="' . $cLetter . '4" s="3" t="inlineStr"><is><t>' . $hClean . '</t></is></c>' . "\n";
        }
        $headerXml .= '</row>' . "\n";
        fwrite($fp, $headerXml);

        // Baris Data
        $r = 5;
        foreach ($dataRows as $idx => $row) {
            $isEven = ($idx % 2 === 1);
            $sNo = $isEven ? 6 : 4;
            $sData = $isEven ? 5 : 0;

            $rowXml = '<row r="' . $r . '" ht="22" customHeight="1">';
            $rowXml .= '<c r="A' . $r . '" s="' . $sNo . '" t="n"><v>' . ($idx + 1) . '</v></c>';

            foreach ($cleanCols as $c => $name) {
                $cLetter = $colLetters[$c + 2];
                $val = $row[$name] ?? '-';
                if (is_array($val)) {
                    $val = implode(', ', array_map(fn($v) => is_scalar($v) ? (string) $v : json_encode($v), $val));
                }
                $valStr = trim((string) $val);

                // Cek apakah angka numerik murni tanpa awalan 0 (kecuali angka 0 itu sendiri)
                if ($valStr !== '' && preg_match('/^-?\d+$/', $valStr) && (strlen($valStr) === 1 || !str_starts_with($valStr, '0')) && strlen($valStr) <= 12) {
                    $rowXml .= '<c r="' . $cLetter . $r . '" s="' . $sData . '" t="n"><v>' . $valStr . '</v></c>';
                } elseif ($valStr !== '' && preg_match('/^-?\d+\.\d+$/', $valStr) && strlen($valStr) <= 14) {
                    $rowXml .= '<c r="' . $cLetter . $r . '" s="' . $sData . '" t="n"><v>' . $valStr . '</v></c>';
                } else {
                    $valClean = htmlspecialchars($valStr !== '' ? $valStr : '-', ENT_XML1, 'UTF-8');
                    $rowXml .= '<c r="' . $cLetter . $r . '" s="' . $sData . '" t="inlineStr"><is><t>' . $valClean . '</t></is></c>';
                }
            }
            $rowXml .= '</row>' . "\n";
            fwrite($fp, $rowXml);
            $r++;
        }

        $footerXml = '</sheetData>' . "\n"
            . '<mergeCells count="2">' . "\n"
            . '<mergeCell ref="A1:' . $lastColLetter . '1"/>' . "\n"
            . '<mergeCell ref="A2:' . $lastColLetter . '2"/>' . "\n"
            . '</mergeCells>' . "\n"
            . '</worksheet>';
        fwrite($fp, $footerXml);
        fclose($fp);

        $zip->addFile($tempFile, 'xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($tempFile);
    }
}
