<?php

namespace App\Models;

use CodeIgniter\Model;

class PerusahaanModel extends Model
{
    protected $table = 'tb_perusahaan';
    protected $primaryKey = 'id_perusahaan';
    protected $useAutoIncrement = true;
    protected $returnType = 'array';
    protected $useSoftDeletes = false;
    protected $protectFields = true;
    protected $allowedFields = [
        'nomor_excel',
        'kategori_id',
        'nama',
        'nama_perusahaan',
        'email',
        'status_email',
        'detail_email',
        'email_dicek_pada',
        'kota_kabupaten',
        'no_hp',
        'website',
        'provinsi',
        'sumber_data',
        'catatan',
        'jumlah_tidak_terkirim',
        'main_categories',
        'sub_categories',
        'company_profile',
        'link_catalog',
        'produk_yang_dijual_auto',
        'status_analisis',
        'terakhir_dianalisis',
        'keyword',
        'alamat',
        'nomor',
        'maps_url',
        'wa_status',
        'wa_checked_at',
        'website_status',
        'website_checked_at',
        'unique_hash',
        'job_id',
        'alamat_lemgkap',
        'media_sosial',
        'kantor_pusat',
    ];

    // Dates
    // Kolom dibuat_pada & diperbarui_pada di tabel adalah kolom lama,
    // timestamp otomatis memakai created_at & updated_at.
    protected $useTimestamps = true;
    protected $dateFormat = 'datetime';
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';

    /**
     * Hitung statistik untuk Dashboard
     */
    public function getStatistics(): array
    {
        $db = \Config\Database::connect();

        $totalPerusahaan = $this->countAllResults();

        $counts = $this->select('status_analisis, COUNT(*) as total')
            ->groupBy('status_analisis')
            ->findAll();

        $stats = [
            'total' => $totalPerusahaan,
            'belum' => 0,
            'sukses' => 0,
            'gagal' => 0,
            'manual_edit' => 0,
            'tanpa_produk' => 0,        // BARU
            'sumber_tidak_ada' => 0,
            'total_dianalisis' => 0,
            'total_produk' => 0,
        ];

        foreach ($counts as $row) {
            $status = $row['status_analisis'];
            if ($status === 'belum_dianalisis') {
                $stats['belum'] = (int) $row['total'];
            } elseif ($status === 'manual') {
                // enum di database bernama 'manual', key view tetap 'manual_edit'
                $stats['manual_edit'] = (int) $row['total'];
            } elseif (isset($stats[$status])) {
                $stats[$status] = (int) $row['total'];
            }
        }

        $stats['total_dianalisis'] = $stats['sukses'] + $stats['manual_edit'];

        // Hitung total produk di tabel tb_produk_perusahaan (jika tabelnya sudah ada)
        if ($db->tableExists('tb_produk_perusahaan')) {
            $stats['total_produk'] = (int) $db->table('tb_produk_perusahaan')->countAll();
        }

        return $stats;
    }

    /**
     * Terapkan filter status & search ke builder
     */
    private function applyFilter($builder, array $filter)
    {
        if (!empty($filter['status'])) {
            $builder->where('status_analisis', $filter['status']);
        }

        if (!empty($filter['search'])) {
            $search = $filter['search'];
            $builder->groupStart()
                ->like('nama_perusahaan', $search)
                ->orLike('nama', $search)
                ->orLike('email', $search)
                ->orLike('main_categories', $search)
                ->orLike('sub_categories', $search)
                ->orLike('nomor_excel', $search)
                ->orLike('website', $search)
                ->groupEnd();
        }

        return $builder;
    }

    /**
     * Filter list perusahaan dengan pagination dan search
     */
    public function getFiltered(array $filter = [], int $limit = 20, int $offset = 0): array
    {
        $builder = $this->applyFilter($this->builder(), $filter);

        return $builder->orderBy('id_perusahaan', 'ASC')
            ->limit($limit, $offset)
            ->get()
            ->getResultArray();
    }

    /**
     * Count untuk pagination filter
     */
    public function countFiltered(array $filter = []): int
    {
        $builder = $this->applyFilter($this->builder(), $filter);

        return $builder->countAllResults();
    }

   // [BARU] Pola pemisah untuk sel berisi BANYAK nilai, misal "0341-123 / 0812-xxx"
private const PHONE_SPLIT = '/\s*(?:\/|,|;|\||\R|\bdan\b)\s*/iu';
private const EMAIL_SPLIT = '/[\s,;\/|]+/u';
private const WEB_SPLIT   = '/[\s,;|]+/u';

// [DIPERBAIKI] tanda "–" juga dianggap kosong
private static function pick(array $row, array $aliases): string
{
    $norm = [];
    foreach ($row as $k => $v) {
        $norm[strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $k))] = $v;
    }
    foreach ($aliases as $alias) {
        $key = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $alias));
        if (isset($norm[$key])) {
            $val = trim((string) (is_array($norm[$key]) ? json_encode($norm[$key]) : $norm[$key]));
            if ($val !== '' && $val !== '-' && $val !== '–') {
                return $val;
            }
        }
    }
    return '';
}

// [BARU] Potong teks sesuai panjang kolom agar tidak "Data too long"
private static function cut(string $s, int $max): string
{
    return mb_substr(trim($s), 0, $max);
}

// [BARU] Pecah satu sel berisi banyak nilai menjadi array
private static function splitValues(string $raw, string $pattern): array
{
    $out = [];
    foreach (preg_split($pattern, $raw) ?: [] as $p) {
        $p = trim($p);
        if ($p !== '' && $p !== '-' && $p !== '–') {
            $out[] = $p;
        }
    }
    return array_values(array_unique($out));
}

// [BARU] 0812-3456-7890 / +62 812... / 812... => 628123456789
private static function normalizePhone(string $raw): ?string
{
    $d = preg_replace('/\D/', '', $raw);
    if ($d === '') {
        return null;
    }
    if (str_starts_with($d, '62')) {
        // sudah format internasional
    } elseif (str_starts_with($d, '0')) {
        $d = '62' . substr($d, 1);
    } elseif (str_starts_with($d, '8')) {
        $d = '62' . $d;
    }
    $len = strlen($d);
    return ($len >= 9 && $len <= 15) ? $d : null;
}

// [BARU] Validasi website, tolak link sosmed
private static function parseWebsite(string $raw): ?array
{
    $url = trim($raw);
    if ($url === '') {
        return null;
    }
    if (!preg_match('~^https?://~i', $url)) {
        $url = 'https://' . $url;
    }
    $host = parse_url($url, PHP_URL_HOST);
    if (!$host) {
        return null;
    }
    $host = strtolower(preg_replace('/^www\./i', '', $host));
    if (!str_contains($host, '.')) {
        return null;
    }
    if (preg_match('/(^|\.)(facebook|instagram|tiktok|twitter|x|linkedin|youtube)\.com$|(^|\.)wa\.me$/', $host)) {
        return null;
    }
    return ['url' => self::cut($url, 500), 'host' => self::cut($host, 190)];
}

    public static function mapCanonicalRowToCompanyRecord(array $row, int $jobId = 0, array $jobMeta = []): ?array
{
    $nama = self::pick($row, ['Nama Usaha / Entitas', 'Nama Usaha / Toko', 'Nama Perusahaan', 'Nama', 'Judul']);

    // [BARU] Pencarian cadangan: kolom apa pun yang diawali "nama" (kecuali nama pemilik)
    if ($nama === '') {
        foreach ($row as $k => $v) {
            $kn  = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', (string) $k));
            $val = is_array($v) ? '' : trim((string) $v);
            if (
                $val !== '' && $val !== '-' && !str_contains($kn, 'pemilik')
                && (str_starts_with($kn, 'nama') || in_array($kn, ['usaha', 'perusahaan', 'entitas', 'judul', 'toko'], true))
            ) {
                $nama = $val;
                break;
            }
        }
    }

    if ($nama === '') {
        // [BARU] Catat ke log supaya penyebab baris hilang bisa dilihat
        log_message('error', '[PerusahaanModel] Baris dibuang, kolom nama tidak ditemukan. Kolom: ' . implode(' | ', array_keys($row)));
        return null;
    }

    $alamat = self::pick($row, ['Alamat Lengkap', 'Alamat / Lokasi', 'Alamat']);

    // [DIPERBAIKI] Email: hanya yang valid
    $emails = array_values(array_filter(
        self::splitValues(self::pick($row, ['Email']), self::EMAIL_SPLIT),
        fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL)
    ));

    // [DIPERBAIKI] No HP: ambil nomor valid PERTAMA saja (dulu semua digabung -> lebih dari 20 karakter)
    $phones = self::splitValues(
        self::pick($row, ['No. Telepon / WhatsApp', 'No. Telepon', 'WhatsApp', 'Telepon', 'No HP']),
        self::PHONE_SPLIT
    );
    $phoneRaw  = '';
    $phoneNorm = '';
    foreach ($phones as $p) {
        if (($n = self::normalizePhone($p)) !== null) {
            $phoneRaw  = $p;
            $phoneNorm = $n;
            break;
        }
    }

    // [DIPERBAIKI] Website: alias 'URL' dibuang (itu biasanya halaman sumber)
    $web = null;
    foreach (self::splitValues(self::pick($row, ['Website', 'Situs Web', 'Situs']), self::WEB_SPLIT) as $w) {
        if (($web = self::parseWebsite($w)) !== null) {
            break;
        }
    }

    return [
        'job_id'          => $jobId > 0 ? $jobId : null,   // [DIPERBAIKI] sebelumnya id_job
        'nama_perusahaan' => self::cut($nama, 150),
        'nama'            => self::cut($nama, 150),
        'email'           => self::cut($emails[0] ?? '', 254),
        'no_hp'           => self::cut($phoneRaw, 20),
        'website'         => self::cut($web['url'] ?? '', 255),
        'alamat'          => self::cut($alamat, 500),
        'alamat_lemgkap'  => $alamat,
        'media_sosial'    => self::pick($row, ['Media Sosial', 'Sosial Media', 'Social Media']),
        'kantor_pusat'    => self::pick($row, ['Kantor Pusat', 'Alamat Kantor Pusat']),
        'kota_kabupaten'  => self::cut(self::pick($row, ['Kota', 'Kabupaten', 'Wilayah', 'Daerah']), 100),
        'provinsi'        => self::cut(self::pick($row, ['Provinsi']), 100),
        'main_categories' => self::cut(self::pick($row, ['Kategori', 'Kategori Utama']), 255),
        // [DIPERBAIKI] pakai ?: bukan ??
        'sumber_data'     => self::cut((string) (($jobMeta['sumber_referensi'] ?? '') ?: ($jobMeta['source_input'] ?? '')), 150),
        'status_analisis' => 'belum_dianalisis',
        'unique_hash'     => md5(mb_strtolower($nama . '|' . $alamat . '|' . $phoneNorm . '|' . ($web['host'] ?? ''))),
    ];
}

// [BARU] Kumpulkan SEMUA email / website / nomor untuk tabel anak
public static function extractRelations(array $row, array $jobMeta = []): array
{
    $sumber = self::pick($row, ['URL Detail', 'Sumber URL', 'URL Sumber']);
    if ($sumber === '') {
        $sumber = (string) ($jobMeta['source_input'] ?? '');
    }

    $websites = [];
    foreach (self::splitValues(self::pick($row, ['Website', 'Situs Web', 'Situs']), self::WEB_SPLIT) as $w) {
        if (($p = self::parseWebsite($w)) !== null) {
            $websites[$p['host']] = $p;
        }
    }

    $phones = [];
    foreach (self::splitValues(
        self::pick($row, ['No. Telepon / WhatsApp', 'No. Telepon', 'WhatsApp', 'Telepon', 'No HP']),
        self::PHONE_SPLIT
    ) as $p) {
        if (($n = self::normalizePhone($p)) !== null) {
            $phones[$n] = ['nomor' => self::cut($p, 30), 'nomor_normal' => self::cut($n, 20)];
        }
    }

    $emails = [];
    foreach (self::splitValues(self::pick($row, ['Email']), self::EMAIL_SPLIT) as $e) {
        $e = strtolower($e);
        if (filter_var($e, FILTER_VALIDATE_EMAIL) && mb_strlen($e) <= 150) {
            $emails[$e] = $e;
        }
    }

    return [
        'websites' => $websites,
        'phones'   => $phones,
        'emails'   => $emails,
        'sumber'   => self::cut($sumber, 500),
    ];
}

 public function bulkInsertFromExtractedRows(int $jobId, array $rows, array $jobMeta = []): int
{
    $records   = [];
    $relations = [];

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $rec = self::mapCanonicalRowToCompanyRecord($row, $jobId, $jobMeta);
        if ($rec === null) {
            continue;
        }
        $h   = $rec['unique_hash'];
        $rel = self::extractRelations($row, $jobMeta);

        if (isset($relations[$h])) { // perusahaan sama muncul 2x di batch: gabungkan
            $rel['websites'] += $relations[$h]['websites'];
            $rel['phones']   += $relations[$h]['phones'];
            $rel['emails']   += $relations[$h]['emails'];
        }
        $records[$h]   = $rec;
        $relations[$h] = $rel;
    }

    if (empty($records)) {
        // [BARU] jangan diam-diam return 0
        log_message('error', "[PerusahaanModel] Job #{$jobId}: tidak ada baris valid untuk disimpan (" . count($rows) . ' baris masuk).');
        return 0;
    }

    $now = date('Y-m-d H:i:s');

    // [BARU] Filter kolom: hanya kolom yang BENAR-BENAR ada di tabel yang dikirim ke MySQL
    $cols = array_flip($this->db->getFieldNames($this->table));

    $sampleKeys = array_keys(reset($records));
    $skipped    = array_diff($sampleKeys, array_keys($cols));
    if (!empty($skipped)) {
        log_message('error', '[PerusahaanModel] Kolom tidak ada di ' . $this->table . ', dilewati: ' . implode(', ', $skipped));
    }

    $batch = [];
    foreach ($records as $r) {
        $r['created_at'] = $now;
        $r['updated_at'] = $now;
        $batch[] = array_intersect_key($r, $cols);
    }

    // 1) tb_perusahaan (butuh UNIQUE index pada unique_hash agar duplikat diabaikan)
    foreach (array_chunk($batch, 200) as $chunk) {
        $this->db->table($this->table)->ignore(true)->insertBatch($chunk);
    }

    // 2) [BARU] ambil id_perusahaan, termasuk perusahaan lama yang di-skip INSERT IGNORE
    $idMap = [];
    foreach (array_chunk(array_keys($records), 500) as $chunk) {
        $res = $this->db->table($this->table)
            ->select('id_perusahaan, unique_hash')
            ->whereIn('unique_hash', $chunk)
            ->get()
            ->getResultArray();
        foreach ($res as $x) {
            $idMap[trim((string) $x['unique_hash'])] = (int) $x['id_perusahaan'];
        }
    }

    // 3) [BARU] isi tabel anak
    $this->syncRelasi($idMap, $relations, $now, $jobId);

    return count($records);
}
// [BARU] Isi tb_website_perusahaan, tb_kontak_perusahaan, tb_email_perusahaan.
// Duplikat dicek dulu di PHP, tiap tabel punya try/catch sendiri.
private function syncRelasi(array $idMap, array $relations, string $now, int $jobId = 0): void
{
    $db  = $this->db;
    $ids = array_values($idMap);
    if (empty($ids)) {
        log_message('error', "[PerusahaanModel] Job #{$jobId}: id_perusahaan tidak ditemukan, tabel anak dilewati.");
        return;
    }

    // ---------- WEBSITE ----------
    try {
        if ($db->tableExists('tb_website_perusahaan')) {
            $exist      = [];
            $hasPrimary = [];
            foreach (array_chunk($ids, 500) as $chunk) {
                $res = $db->table('tb_website_perusahaan')
                    ->select('id_perusahaan, host, is_primary')
                    ->whereIn('id_perusahaan', $chunk)
                    ->get()->getResultArray();
                foreach ($res as $x) {
                    $exist[$x['id_perusahaan'] . '|' . $x['host']] = true;
                    if ((int) $x['is_primary'] === 1) {
                        $hasPrimary[$x['id_perusahaan']] = true;
                    }
                }
            }

            $ins = [];
            foreach ($relations as $hash => $rel) {
                $idp = $idMap[$hash] ?? null;
                if (!$idp) {
                    continue;
                }
                foreach ($rel['websites'] as $host => $w) {
                    $key = $idp . '|' . $host;
                    if (isset($exist[$key])) {
                        continue;
                    }
                    $exist[$key] = true;
                    $ins[] = [
                        'id_perusahaan' => $idp,
                        'url'           => $w['url'],
                        'host'          => $host,
                        'label'         => 'Website',
                        'is_primary'    => empty($hasPrimary[$idp]) ? 1 : 0,
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ];
                    $hasPrimary[$idp] = true;
                }
            }
            foreach (array_chunk($ins, 200) as $c) {
                $db->table('tb_website_perusahaan')->insertBatch($c);
            }
        }
    } catch (\Throwable $e) {
        log_message('error', "[PerusahaanModel] Job #{$jobId} gagal isi tb_website_perusahaan: " . $e->getMessage());
    }

    // ---------- KONTAK / NO HP ----------
    try {
        if ($db->tableExists('tb_kontak_perusahaan')) {
            $exist = [];
            foreach (array_chunk($ids, 500) as $chunk) {
                $res = $db->table('tb_kontak_perusahaan')
                    ->select('id_perusahaan, nomor_normal')
                    ->whereIn('id_perusahaan', $chunk)
                    ->get()->getResultArray();
                foreach ($res as $x) {
                    $exist[$x['id_perusahaan'] . '|' . $x['nomor_normal']] = true;
                }
            }

            $ins = [];
            foreach ($relations as $hash => $rel) {
                $idp = $idMap[$hash] ?? null;
                if (!$idp) {
                    continue;
                }
                foreach ($rel['phones'] as $norm => $p) {
                    $key = $idp . '|' . $norm;
                    if (isset($exist[$key])) {
                        continue;
                    }
                    $exist[$key] = true;
                    $ins[] = [
                        'id_perusahaan' => $idp,
                        'nomor'         => $p['nomor'],
                        'nomor_normal'  => $p['nomor_normal'],
                        'label'         => 'Telepon / WhatsApp',
                        'sumber_url'    => $rel['sumber'],
                        'dipakai'       => 1,
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ];
                }
            }
            foreach (array_chunk($ins, 200) as $c) {
                $db->table('tb_kontak_perusahaan')->insertBatch($c);
            }
        }
    } catch (\Throwable $e) {
        log_message('error', "[PerusahaanModel] Job #{$jobId} gagal isi tb_kontak_perusahaan: " . $e->getMessage());
    }

    // ---------- EMAIL ----------
    try {
        if ($db->tableExists('tb_email_perusahaan')) {
            $exist = [];
            foreach (array_chunk($ids, 500) as $chunk) {
                $res = $db->table('tb_email_perusahaan')
                    ->select('id_perusahaan, email')
                    ->whereIn('id_perusahaan', $chunk)
                    ->get()->getResultArray();
                foreach ($res as $x) {
                    $exist[$x['id_perusahaan'] . '|' . strtolower($x['email'])] = true;
                }
            }

            $ins = [];
            foreach ($relations as $hash => $rel) {
                $idp = $idMap[$hash] ?? null;
                if (!$idp) {
                    continue;
                }
                foreach ($rel['emails'] as $email) {
                    $key = $idp . '|' . $email;
                    if (isset($exist[$key])) {
                        continue;
                    }
                    $exist[$key] = true;
                    $ins[] = [
                        'id_perusahaan' => $idp,
                        'email'         => $email,
                        'label'         => 'Email',
                        'sumber_url'    => $rel['sumber'],
                        'dipakai'       => 1,
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ];
                }
            }
            foreach (array_chunk($ins, 200) as $c) {
                $db->table('tb_email_perusahaan')->insertBatch($c);
            }
        }
    } catch (\Throwable $e) {
        log_message('error', "[PerusahaanModel] Job #{$jobId} gagal isi tb_email_perusahaan: " . $e->getMessage());
    }
}

}
