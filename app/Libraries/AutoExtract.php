<?php

namespace App\Libraries;

use App\Models\JobModel;
use App\Models\KontakModel;
use CodeIgniter\Database\BaseConnection;

/**
 * AUTO EXTRACTOR
 *
 * Memindai tb_perusahaan secara berkala dan membuat job pencarian sendiri untuk kontak yang:
 *   1. email-nya KOSONG (tb_perusahaan.email) dan belum punya email manual,
 *   2. punya WEBSITE valid (tb_perusahaan.website ATAU tb_website_perusahaan),
 *   3. last_check-nya NULL (belum pernah dicek) atau LEBIH DARI 30 hari.
 *
 * Kontak yang sudah punya email dilewati. Kontak tanpa website dilewati.
 * Dipanggil dari worker (php spark emails:work) saat tidak ada job aktif.
 */
class AutoExtract
{
    /** Pindai maksimal 20 halaman x 500 baris per pemindaian. */
    private const PAGE      = 500;
    private const MAX_PAGES = 20;

    /* ==================================================================
       PENGATURAN (tabel extract_auto, satu baris id = 1)
       ================================================================== */

    public static function defaults(): array
    {
        return [
            'enabled'            => 0,
            'api_key'            => '',
            'model'              => '',
            'max_per_job'        => 50,    // kontak per job otomatis
            'batch_size'         => 10,
            'delay_seconds'      => 5,     // jeda antar kontak
            'batch_interval_min' => 2,     // jeda antar batch (menit)
            'token_limit'        => 1000000,
            'daily_limit'        => 0,     // 0 = tanpa batas harian
            'retry_hours'        => 6,     // jeda sebelum kontak yang gagal dicoba lagi
            'scan_seconds'       => 60,    // seberapa sering worker memindai data baru
            'last_run_at'        => null,
            'last_job_id'        => null,
            'last_message'       => null,
        ];
    }

    public static function settings(?BaseConnection $db = null): array
    {
        $db  = $db ?? db_connect();
        $out = self::defaults();
        try {
            $row = $db->table('extract_auto')->where('id', 1)->get()->getRowArray();
            if ($row) {
                foreach ($out as $k => $v) {
                    if (array_key_exists($k, $row) && $row[$k] !== null) {
                        $out[$k] = $row[$k];
                    }
                }
            }
        } catch (\Throwable $e) {
            // tabel belum dibuat -> pakai default (nonaktif)
        }
        return $out;
    }

    /** Simpan pengaturan. $in['api_key'] kosong = pertahankan key lama; $in['hapus_key'] = hapus key. */
    public static function save(array $in, ?BaseConnection $db = null): array
    {
        $db  = $db ?? db_connect();
        $cur = self::settings($db);
        $int = static fn ($v, $lo, $hi, $d) => is_numeric($v) ? (int) max($lo, min($hi, (float) $v)) : $d;
        $flt = static fn ($v, $lo, $hi, $d) => is_numeric($v) ? round(max($lo, min($hi, (float) $v)), 2) : $d;

        $key = $cur['api_key'];
        if (! empty($in['hapus_key'])) {
            $key = '';
        } elseif (trim((string) ($in['api_key'] ?? '')) !== '') {
            $key = JobModel::packKey((string) $in['api_key']);
        }

        $now  = date('Y-m-d H:i:s');
        $data = [
            'enabled'            => ! empty($in['enabled']) ? 1 : 0,
            'api_key'            => $key,
            'model'              => mb_substr(trim((string) ($in['model'] ?? $cur['model'])), 0, 100),
            'max_per_job'        => $int($in['max_per_job'] ?? null, 1, 1000, (int) $cur['max_per_job']),
            'batch_size'         => $int($in['batch_size'] ?? null, 1, 1000, (int) $cur['batch_size']),
            'delay_seconds'      => $int($in['delay_seconds'] ?? null, 2, 3600, (int) $cur['delay_seconds']),
            'batch_interval_min' => $flt($in['batch_interval_min'] ?? null, 0.05, 1440, (float) $cur['batch_interval_min']),
            'token_limit'        => $int($in['token_limit'] ?? null, 1000, 2000000000, (int) $cur['token_limit']),
            'daily_limit'        => $int($in['daily_limit'] ?? null, 0, 2000000000, (int) $cur['daily_limit']),
            'retry_hours'        => $int($in['retry_hours'] ?? null, 1, 720, (int) $cur['retry_hours']),
            'scan_seconds'       => $int($in['scan_seconds'] ?? null, 10, 3600, (int) $cur['scan_seconds']),
            'updated_at'         => $now,
        ];

        $exists = $db->table('extract_auto')->where('id', 1)->countAllResults() > 0;
        if ($exists) {
            $db->table('extract_auto')->where('id', 1)->update($data);
        } else {
            $data['id']         = 1;
            $data['created_at'] = $now;
            $db->table('extract_auto')->insert($data);
        }
        return self::settings($db);
    }

    private static function note(BaseConnection $db, string $msg, ?int $jobId = null): void
    {
        try {
            $data = ['last_run_at' => date('Y-m-d H:i:s'), 'last_message' => mb_substr($msg, 0, 255)];
            if ($jobId !== null) {
                $data['last_job_id'] = $jobId;
            }
            if ($db->table('extract_auto')->where('id', 1)->countAllResults() > 0) {
                $db->table('extract_auto')->where('id', 1)->update($data);
            }
        } catch (\Throwable $e) {
        }
    }

    /* ==================================================================
       WEBSITE KONTAK (kolom tb_perusahaan.website, cadangan: tb_website_perusahaan)
       ================================================================== */

    public static function websiteOf(?string $kolom, ?string $dariTabel): ?string
    {
        return EmailExtractor::normalizeWebsite($kolom) ?? EmailExtractor::normalizeWebsite($dariTabel);
    }

    /** Website valid milik satu kontak: kolom website dulu, lalu tabel website (utama dulu). */
    public static function websiteFor(BaseConnection $db, int $kontakId, ?string $kolom = null): ?string
    {
        $url = EmailExtractor::normalizeWebsite($kolom);
        if ($url !== null) {
            return $url;
        }
        try {
            $rows = $db->table('tb_website_perusahaan')->select('url')
                ->where('id_perusahaan', $kontakId)->orderBy('is_primary', 'DESC')->orderBy('id_website', 'ASC')
                ->get()->getResultArray();
            foreach ($rows as $r) {
                $u = EmailExtractor::normalizeWebsite($r['url'] ?? null);
                if ($u !== null) {
                    return $u;
                }
            }
        } catch (\Throwable $e) {
        }
        return null;
    }

    /* ==================================================================
       MENCARI KONTAK YANG PERLU DICARI
       ================================================================== */

    /**
     * @return int[] id_perusahaan yang layak dicari (belum pernah dicek dulu, lalu yang paling lama).
     */
    public static function findEligible(BaseConnection $db, int $limit, int $retryHours = 6, int $staleDays = ContactStore::STALE_DAYS): array
    {
        $sql = "SELECT k.id_perusahaan, k.website,
                    (SELECT w.url FROM tb_website_perusahaan w WHERE w.id_perusahaan = k.id_perusahaan
                      ORDER BY w.is_primary DESC, w.id_website ASC LIMIT 1) AS web_tabel
                FROM tb_perusahaan k
                LEFT JOIN kontak_ekstraksi e ON e.id_perusahaan = k.id_perusahaan
                WHERE (k.email IS NULL OR TRIM(k.email) = '')
                  AND NOT EXISTS (SELECT 1 FROM tb_email_perusahaan m
                                   WHERE m.id_perusahaan = k.id_perusahaan AND m.label = 'Manual')
                  AND ((k.website IS NOT NULL AND TRIM(k.website) <> '')
                       OR EXISTS (SELECT 1 FROM tb_website_perusahaan w2 WHERE w2.id_perusahaan = k.id_perusahaan))
                  AND (k.last_check IS NULL OR k.last_check < DATE_SUB(NOW(), INTERVAL {$staleDays} DAY))
                  AND (e.processed_at IS NULL OR e.processed_at < DATE_SUB(NOW(), INTERVAL {$retryHours} HOUR))
                  AND NOT EXISTS (SELECT 1 FROM extract_job_items i
                                    JOIN extract_jobs j ON j.id_extract_job = i.job_id
                                   WHERE i.id_perusahaan = k.id_perusahaan
                                     AND j.status IN ('queued','running')
                                     AND i.status IN ('pending','processing'))
                ORDER BY (k.last_check IS NULL) DESC, k.last_check ASC, k.id_perusahaan ASC
                LIMIT ? OFFSET ?";

        $out    = [];
        $offset = 0;
        for ($n = 0; $n < self::MAX_PAGES && count($out) < $limit; $n++) {
            $rows = $db->query($sql, [self::PAGE, $offset])->getResultArray();
            if (! $rows) {
                break;
            }
            foreach ($rows as $r) {
                if (self::websiteOf($r['website'] ?? null, $r['web_tabel'] ?? null) !== null) {
                    $out[] = (int) $r['id_perusahaan'];
                    if (count($out) >= $limit) {
                        break;
                    }
                }
            }
            if (count($rows) < self::PAGE) {
                break;
            }
            $offset += self::PAGE;
        }
        return $out;
    }

    /** Jumlah kontak yang menunggu dicari (untuk tampilan status). */
    public static function countEligible(BaseConnection $db, int $retryHours = 6): int
    {
        return count(self::findEligible($db, PHP_INT_MAX, $retryHours));
    }

    /* ==================================================================
       TICK: dipanggil worker saat tidak ada job aktif
       ================================================================== */

    /**
     * @return array{created:bool, reason:string, job_id?:int, queued?:int}
     */
    public static function tick(?BaseConnection $db = null, bool $force = false): array
    {
        $db = $db ?? db_connect();
        $s  = self::settings($db);

        if (! $force && (int) $s['enabled'] !== 1) {
            return ['created' => false, 'reason' => 'Auto extractor nonaktif'];
        }

        // jangan menumpuk: tunggu job yang sedang berjalan
        if ($db->table('extract_jobs')->whereIn('status', ['queued', 'running'])->countAllResults() > 0) {
            return ['created' => false, 'reason' => 'Ada job yang sedang berjalan'];
        }

        // job otomatis terakhir berhenti karena kuota / API key -> beri jeda supaya tidak berulang tiap menit
        $last = $db->table('extract_jobs')->select('status, message, config, updated_at')
            ->orderBy('id_extract_job', 'DESC')->get(1)->getRowArray();
        if ($last && $last['status'] === 'quota') {
            $cfg = json_decode((string) ($last['config'] ?? ''), true);
            if (is_array($cfg) && ! empty($cfg['auto'])) {
                $upd   = strtotime((string) $last['updated_at']) ?: time();
                $until = stripos((string) $last['message'], 'harian') !== false
                    ? strtotime('tomorrow', $upd)
                    : $upd + 3600;
                if (time() < $until) {
                    $msg = 'Jeda sampai ' . date('d/m H:i', $until) . ' (job terakhir berhenti: ' . $last['message'] . ')';
                    self::note($db, $msg);
                    return ['created' => false, 'reason' => $msg];
                }
            }
        }

        // batas token harian (semua proses)
        $daily = (int) $s['daily_limit'];
        if ($daily > 0 && JobTracker::tokensToday($db) >= $daily) {
            $msg = 'Batas token harian tercapai, menunggu 00.00';
            self::note($db, $msg);
            return ['created' => false, 'reason' => $msg];
        }

        $ids = self::findEligible($db, max(1, (int) $s['max_per_job']), (int) $s['retry_hours']);
        if (! $ids) {
            self::note($db, 'Tidak ada kontak baru yang perlu dicari');
            return ['created' => false, 'reason' => 'Tidak ada kontak yang perlu dicari'];
        }

        $jobId = self::createJob($db, $s, $ids);
        self::note($db, 'Job otomatis #' . $jobId . ' dibuat: ' . count($ids) . ' kontak', $jobId);
        return ['created' => true, 'reason' => 'Job otomatis dibuat', 'job_id' => $jobId, 'queued' => count($ids)];
    }

    /** Buat job (bentuknya sama dengan Extractor::start) untuk daftar kontak. */
    private static function createJob(BaseConnection $db, array $s, array $ids): int
    {
        $fixed = static fn ($v) => ['mode' => 'tetap', 'val' => $v, 'min' => $v, 'max' => $v];

        $batchSize = max(1, (int) $s['batch_size']);
        $plan      = [];
        $left      = count($ids);
        while ($left > 0) {
            $sz     = min($left, $batchSize);
            $plan[] = $sz;
            $left  -= $sz;
        }

        $fallback = trim((string) env('GEMINI_FALLBACK_MODELS', ''));
        $fbFirst  = $fallback !== '' ? trim(explode(',', $fallback)[0]) : 'gemini-3.5-flash-lite';
        $model    = trim((string) $s['model']) ?: $fbFirst;
        $interval = (float) $s['batch_interval_min'];
        $delay    = max(2, (int) $s['delay_seconds']);
        $tokenLim = max(1000, (int) $s['token_limit']);
        $hours    = 24;

        (new KontakModel())->resetEkstraksi($ids);

        $jobs = new JobModel();
        $db->transBegin();
        try {
            $jobId = (int) $jobs->insert([
                'status'         => 'queued',
                'api_key'        => (string) $s['api_key'],   // sudah terenkripsi (packKey)
                'model'          => $model,
                'rate'           => $interval,
                'rate_min'       => $interval,
                'rate_max'       => $interval,
                'mode'           => 'manual',
                'hours'          => $hours,
                'batch_size'     => $batchSize,
                'total_limit'    => count($ids),
                'per_hour_limit' => 0,
                'delay_account'  => $delay,
                'config'         => json_encode([
                    'batch'       => $fixed($batchSize),
                    'perhour'     => $fixed(0),
                    'delay'       => $fixed($delay),
                    'interval'    => $fixed($interval),
                    'plan'        => $plan,
                    'token_mode'  => 'total',
                    'daily_limit' => (int) $s['daily_limit'],
                    'auto'        => true,
                ]),
                'hour_limit_now'  => 0,
                'token_limit'     => $tokenLim,
                'token_sisa'      => $tokenLim,
                'auto_fill'       => 1,
                'site_ids'        => json_encode($ids),
                'stop_requested'  => 0,
                'processed_count' => 0,
                'found_count'     => 0,
                'tokens_used'     => 0,
                'hour_count'      => 0,
                'message'         => 'Otomatis: menunggu worker',
            ]);
            JobTracker::seed($db, $jobId, $ids, $plan);
            $db->transCommit();
            return $jobId;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }
}