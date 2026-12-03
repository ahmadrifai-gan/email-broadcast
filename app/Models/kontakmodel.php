<?php

namespace App\Models;

use CodeIgniter\Model;

class KontakModel extends Model
{
    protected $table         = 'tb_perusahaan';
    protected $primaryKey    = 'id_perusahaan';
    protected $returnType    = 'array';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'nama', 'nama_perusahaan', 'email',
        'kota_kabupaten', 'no_hp', 'website', 'provinsi',
        'sumber_data', 'catatan', 'kategori_id',
    ];

    /**
     * Kontak yang BELUM punya email (NULL, kosong, atau hanya spasi).
     *
     * @param string $check all   = semua
     *                      fresh = last_check KURANG dari 30 hari (sudah pernah dicari baru-baru ini)
     *                      stale = belum pernah dicek / sudah lebih dari 30 hari
     */
    public function tanpaEmail(string $check = 'all'): array
    {
        $days    = \App\Libraries\ContactStore::STALE_DAYS;
        $builder = $this->db->table('tb_perusahaan k');
        $builder->select('k.id_perusahaan, k.nama, k.nama_perusahaan, k.email, k.website, k.kota_kabupaten, k.last_check');
        $builder->select("COALESCE(e.status, 'pending') AS status, e.note, e.found_count");
        $builder->select('DATEDIFF(NOW(), k.last_check) AS hari_lalu', false);
        $builder->select('(SELECT COUNT(*) FROM tb_email_perusahaan h WHERE h.id_perusahaan = k.id_perusahaan) AS n', false);
        $builder->select('(SELECT COUNT(*) FROM tb_kontak_perusahaan t WHERE t.id_perusahaan = k.id_perusahaan) AS n_telepon', false);
        $builder->select('(SELECT COUNT(*) FROM tb_website_perusahaan w WHERE w.id_perusahaan = k.id_perusahaan) AS n_website', false);
        $builder->join('kontak_ekstraksi e', 'e.id_perusahaan = k.id_perusahaan', 'left');
        $builder->groupStart()
            ->where('k.email IS NULL', null, false)
            ->orWhere("TRIM(k.email) = ''", null, false)
            ->groupEnd();

        if ($check === 'fresh') {
            $builder->where('k.last_check IS NOT NULL', null, false)
                ->where("k.last_check >= DATE_SUB(NOW(), INTERVAL {$days} DAY)", null, false);
        } elseif ($check === 'stale') {
            $builder->groupStart()
                ->where('k.last_check IS NULL', null, false)
                ->orWhere("k.last_check < DATE_SUB(NOW(), INTERVAL {$days} DAY)", null, false)
                ->groupEnd();
        }
        $builder->orderBy('k.id_perusahaan', 'ASC');

        $rows = $builder->get()->getResultArray();
        foreach ($rows as &$r) {
            $url = \App\Libraries\EmailExtractor::normalizeWebsite($r['website'] ?? null);
            $r['has_web']   = $url !== null ? 1 : 0;
            $r['url']       = $url ?? '';
            $r['n']         = (int) ($r['n'] ?? 0);
            $r['n_telepon'] = (int) ($r['n_telepon'] ?? 0);
            $r['n_website'] = (int) ($r['n_website'] ?? 0);
            $r['note']      = $r['note'] ?? '';
            $r['fresh']     = \App\Libraries\ContactStore::isFresh($r['last_check'] ?? null, $days) ? 1 : 0;
            $r['hari_lalu'] = $r['hari_lalu'] === null ? null : (int) $r['hari_lalu'];
        }
        unset($r);
        return $rows;
    }

    /** Semua email, no HP, dan website milik satu kontak (one-to-many). */
    public function detailKontak(int $id): ?array
    {
        $k = $this->db->table('tb_perusahaan')
            ->select('id_perusahaan, nama, nama_perusahaan, email, website, no_hp, kota_kabupaten, last_check')
            ->where('id_perusahaan', $id)->get()->getRowArray();
        if (! $k) {
            return null;
        }
        $k['emails'] = $this->db->table('tb_email_perusahaan')
            ->select('id_email, email, label, sumber_url, dipakai, last_check')
            ->where('id_perusahaan', $id)->orderBy('id_email', 'ASC')->get()->getResultArray();
        $k['telepon'] = $this->db->table('tb_kontak_perusahaan')
            ->select('id_kontak, nomor, nomor_normal, label, sumber_url, dipakai, last_check')
            ->where('id_perusahaan', $id)->orderBy('id_kontak', 'ASC')->get()->getResultArray();
        $k['websites'] = $this->db->table('tb_website_perusahaan')
            ->select('id_website, url, host, label, is_primary, last_check')
            ->where('id_perusahaan', $id)->orderBy('is_primary', 'DESC')->orderBy('id_website', 'ASC')->get()->getResultArray();
        return $k;
    }

    /** Kontak milik sebuah job (urut sesuai antrean) beserta status ekstraksinya. */
    public function itemsByIds(array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $rows = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $part = $this->db->table('tb_perusahaan k')
                ->select('k.id_perusahaan, k.nama, k.nama_perusahaan, k.kota_kabupaten, k.website, k.email, e.status, e.note, e.found_count')
                ->join('kontak_ekstraksi e', 'e.id_perusahaan = k.id_perusahaan', 'left')
                ->whereIn('k.id_perusahaan', $chunk)
                ->get()->getResultArray();
            foreach ($part as $r) {
                $rows[(int) $r['id_perusahaan']] = $r;
            }
        }
        $out = [];
        foreach ($ids as $i => $id) {
            if (! isset($rows[$id])) continue;
            $r           = $rows[$id];
            $r['id_perusahaan'] = (int) $id;
            $r['pos']    = $i;
            $r['status'] = $r['status'] ?: 'pending';
            $out[]       = $r;
        }
        return $out;
    }

    /** Semua email hasil ekstraksi. email_kontak dipakai halaman untuk menyembunyikan tombol "Pakai". */
    public function hasilEmail(): array
    {
        return $this->db->table('tb_email_perusahaan h')
            ->select('h.id_email, h.id_perusahaan, h.email, h.label, h.dipakai, h.last_check, k.nama, k.nama_perusahaan, k.website, k.email AS email_kontak')
            ->select('(SELECT MAX(i.job_id) FROM extract_job_items i WHERE i.id_perusahaan = h.id_perusahaan) AS job_id', false)
            ->join('tb_perusahaan k', 'k.id_perusahaan = h.id_perusahaan')
            ->orderBy('h.id_email', 'DESC')
            ->limit(2000)
            ->get()->getResultArray();
    }

    /**
     * Isi email kontak. False bila email tidak valid, sudah dipakai kontak lain,
     * atau kontak sudah punya email.
     */
    public function isiEmail(int $id, string $email): bool
    {
        $email = trim(strtolower($email));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) return false;

        try {
            $dup = $this->db->table('tb_perusahaan')->where('email', $email)->where('id_perusahaan !=', $id)->countAllResults();
            if ($dup > 0) return false;

            // Satu UPDATE bersyarat: tidak menimpa email yang baru saja diisi pihak lain
            $now = date('Y-m-d H:i:s');
            $b   = $this->db->table('tb_perusahaan')->where('id_perusahaan', $id);
            $b->groupStart()->where('email IS NULL', null, false)->orWhere("TRIM(email) = ''", null, false)->groupEnd();
            $b->update(['email' => $email, 'updated_at' => $now, 'diperbarui_pada' => $now]);

            if ($this->db->affectedRows() < 1) return false;

            $this->db->table('tb_email_perusahaan')
                ->where('id_perusahaan', $id)
                ->where('email', $email)
                ->update(['dipakai' => 1]);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Reset status ekstraksi kontak yang baru masuk antrean. */
    public function resetEkstraksi(array $ids): void
    {
        if (! $ids) {
            return;
        }
        $now = date('Y-m-d H:i:s');
        foreach (array_chunk($ids, 500) as $chunk) {
            $exist = array_map('intval', array_column(
                $this->db->table('kontak_ekstraksi')->select('id_perusahaan')->whereIn('id_perusahaan', $chunk)->get()->getResultArray(),
                'id_perusahaan'
            ));
            if ($exist) {
                $this->db->table('kontak_ekstraksi')->whereIn('id_perusahaan', $exist)->update([
                    'status' => 'pending', 'note' => 'Dalam antrean', 'found_count' => 0, 'updated_at' => $now,
                ]);
            }
            $baru = [];
            foreach (array_diff($chunk, $exist) as $id) {
                $baru[] = [
                    'id_perusahaan' => $id, 'status' => 'pending', 'note' => 'Dalam antrean',
                    'found_count' => 0, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            if ($baru) {
                $this->db->table('kontak_ekstraksi')->insertBatch($baru);
            }
        }
    }

    /** Angka ringkasan untuk halaman index. */
    public function ringkasanEmail(): array
    {
        $kosong = function ($b, string $col) {
            return $b->groupStart()->where("{$col} IS NULL", null, false)->orWhere("TRIM({$col}) = ''", null, false)->groupEnd();
        };

        $total = $this->db->table('tb_perusahaan')->countAllResults();

        $b     = $this->db->table('tb_perusahaan');
        $tanpa = $kosong($b, 'email')->countAllResults();

        $hasil = $this->db->table('tb_email_perusahaan')->countAllResults();

        $b     = $this->db->table('tb_email_perusahaan h')->join('tb_perusahaan k', 'k.id_perusahaan = h.id_perusahaan')->where('h.dipakai', 0);
        $belum = $kosong($b, 'k.email')->countAllResults();

        $status = [];
        foreach ($this->db->table('kontak_ekstraksi')->select('status, COUNT(*) AS n')->groupBy('status')->get()->getResultArray() as $r) {
            $status[$r['status']] = (int) $r['n'];
        }

        return [
            'kontak_total'        => $total,
            'tanpa_email'         => $tanpa,
            'punya_email'         => max(0, $total - $tanpa),
            'hasil_total'         => $hasil,
            'hasil_belum_dipakai' => $belum,
            'status'              => $status,
        ];
    }

    /** Riwayat pencarian per kontak (status, catatan, jumlah email). */
    public function riwayatEkstraksi(): array
    {
        return $this->db->table('kontak_ekstraksi e')
            ->select('e.id_kontak_ekstraksi, e.id_perusahaan, e.status, e.note, e.found_count, e.processed_at, k.nama, k.nama_perusahaan, k.kota_kabupaten, k.website, k.email')
            ->select('(SELECT MAX(i.job_id) FROM extract_job_items i WHERE i.id_perusahaan = e.id_perusahaan) AS job_id', false)
            ->join('tb_perusahaan k', 'k.id_perusahaan = e.id_perusahaan')
            ->orderBy('e.processed_at', 'DESC')
            ->orderBy('e.id_kontak_ekstraksi', 'DESC')
            ->limit(2000)
            ->get()->getResultArray();
    }

    /** Daftar perusahaan/kontak untuk dropdown pada form email, no HP, dan website. */
    public function opsiKontak(): array
    {
        return $this->db->table('tb_perusahaan')
            ->select('id_perusahaan, nama, nama_perusahaan')
            ->orderBy('nama_perusahaan', 'ASC')->orderBy('nama', 'ASC')
            ->get()->getResultArray();
    }

    /**
     * Catat bahwa email ke alamat ini tidak terkirim (format/domain tidak valid atau ditolak server tujuan).
     * Menambah jumlah_tidak_terkirim; kontak dengan nilai >= 3 tidak ikut kampanye baru.
     */
    public function catatTidakTerkirim(string $email): void
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return;
        }

        try {
            $this->db->table('tb_perusahaan')
                ->where('email', $email)
                ->set('jumlah_tidak_terkirim', 'jumlah_tidak_terkirim + 1', false)
                ->update();
        } catch (\Throwable $e) {
            log_message('error', 'catatTidakTerkirim gagal: ' . $e->getMessage());
        }
    }

    // ==================================================================
    // RELASI KONTAK: email, no HP, website, produk dari tabel masing-masing
    //   tb_email_perusahaan, tb_kontak_perusahaan,
    //   tb_website_perusahaan, tb_produk_perusahaan
    // Nilai lama di kolom tb_perusahaan (email, no_hp, nomor, website,
    // produk_yang_dijual_auto) tetap ikut ditampilkan sebagai cadangan
    // bila belum ada di tabel relasi (tanpa duplikat).
    // ==================================================================

    /** Normalisasi nomor: hanya angka, awalan 62. Contoh: +62 811-3639-886 => 628113639886 */
    public static function normalNomor(?string $nomor): string
    {
        $d = preg_replace('/\D+/', '', (string) $nomor);
        if ($d === '' || $d === null) {
            return '';
        }
        if ($d[0] === '0') {
            return '62' . substr($d, 1);
        }
        if (strncmp($d, '62', 2) === 0) {
            return $d;
        }
        if ($d[0] === '8') {
            return '62' . $d;
        }
        return $d;
    }

    /** URL lengkap (selalu berskema). Kosong bila tidak valid. */
    public static function urlDari(?string $url): string
    {
        $u = trim((string) $url);
        if ($u === '' || $u === '-') {
            return '';
        }
        if (! preg_match('#^https?://#i', $u)) {
            $u = 'https://' . ltrim($u, '/');
        }
        return self::hostDari($u) === '' ? '' : $u;
    }

    /** Host huruf kecil tanpa www. */
    public static function hostDari(?string $url): string
    {
        $u = trim((string) $url);
        if ($u === '' || $u === '-') {
            return '';
        }
        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $u)) {
            $u = 'https://' . ltrim($u, '/');
        }
        $h = parse_url($u, PHP_URL_HOST);
        if (! is_string($h) || $h === '') {
            return '';
        }
        $h = preg_replace('/^www\./', '', strtolower($h));
        return preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $h) ? $h : '';
    }

    /**
     * Pecah isi kolom website yang berisi lebih dari satu alamat menjadi daftar URL.
     * Contoh: "www.a.com dan www.b.com" => ["https://www.a.com", "https://www.b.com"]
     * Pemisah yang dikenali: dan / and / atau / or / & / koma / titik koma / garis tegak / baris baru / spasi.
     */
    public static function pecahWebsite(?string $teks): array
    {
        $t = trim((string) $teks);
        if ($t === '' || $t === '-') {
            return [];
        }

        $hasil = [];
        $bagian = preg_split('/\s*(?:[,;|\r\n]+|\s+(?:dan|and|atau|or|&)\s+)\s*/iu', $t) ?: [$t];
        foreach ($bagian as $b) {
            foreach (preg_split('/\s+/', trim($b)) ?: [] as $tok) {
                $tok  = trim($tok, " \t.,;()[]<>\"'");
                $url  = self::urlDari($tok);
                $host = self::hostDari($url);
                if ($url !== '' && $host !== '' && ! isset($hasil[$host])) {
                    $hasil[$host] = $url;
                }
            }
        }
        return array_values($hasil);
    }

    /** Pecah teks produk (satu per baris / titik koma) menjadi daftar. */
    private static function pecahProduk(?string $teks): array
    {
        $teks = trim((string) $teks);
        if ($teks === '' || $teks === '-') {
            return [];
        }
        $out = [];
        foreach (preg_split('/[\r\n;]+/', $teks) as $baris) {
            $baris = trim(preg_replace('/^[\s\-\*\x{2022}\d\.\)]+/u', '', $baris));
            if ($baris !== '' && ! in_array($baris, $out, true)) {
                $out[] = $baris;
            }
        }
        return $out;
    }

    /**
     * Gabungkan item dari tabel relasi dengan nilai lama di kolom tb_perusahaan.
     *
     * @param array    $items  item dari tabel relasi (kunci: nilai, ...)
     * @param array    $legacy daftar [nilai, label]
     * @param callable $norm   normalizer untuk membandingkan
     */
    private function gabung(array $items, array $legacy, callable $norm, ?callable $extra = null, bool $tandaiUtama = true): array
    {
        $key  = static function (string $v) use ($norm): string {
            $k = (string) $norm($v);
            return $k !== '' ? $k : mb_strtolower(trim($v));
        };
        $seen = [];
        foreach ($items as $it) {
            $seen[$key((string) $it['nilai'])] = true;
        }

        $utamaKey = null;
        foreach ($legacy as [$val, $label]) {
            $val = trim((string) $val);
            if ($val === '' || $val === '-') {
                continue;
            }
            $k = $key($val);
            if ($utamaKey === null) {
                $utamaKey = $k;
            }
            if (isset($seen[$k])) {
                continue;
            }
            $seen[$k] = true;
            $baru = ['id' => null, 'nilai' => $val, 'label' => $label, 'dipakai' => 0, 'asal' => 'kontak', 'utama' => false];
            if ($extra) {
                $baru += $extra($val);
            }
            $items[] = $baru;
        }

        // Item yang sama dengan nilai utama ditandai & ditaruh paling atas
        $atas = $bawah = [];
        foreach ($items as $it) {
            $it['utama'] = $tandaiUtama && $utamaKey !== null && $key((string) $it['nilai']) === $utamaKey;
            if ($it['utama']) {
                $atas[] = $it;
            } else {
                $bawah[] = $it;
            }
        }
        return array_merge($atas, $bawah);
    }

    /**
     * Ambil semua email, no HP, website, dan produk untuk banyak perusahaan sekaligus
     * (4 query, bukan 4 query per baris).
     *
     * @param array $companies baris tb_perusahaan (butuh id_perusahaan, email, no_hp, nomor, website, produk_yang_dijual_auto)
     * @return array [id_perusahaan => ['emails'=>[], 'telepon'=>[], 'websites'=>[], 'produk'=>[]]]
     */
    public function relasiUntuk(array $companies): array
    {
        $ids = [];
        foreach ($companies as $c) {
            if (! empty($c['id_perusahaan'])) {
                $ids[(int) $c['id_perusahaan']] = true;
            }
        }
        $ids = array_keys($ids);
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['emails' => [], 'telepon' => [], 'websites' => [], 'produk' => []];
        }
        if (! $ids) {
            return $out;
        }

        $ambil = function (callable $fn): void {
            try {
                $fn();
            } catch (\Throwable $e) {
                log_message('error', 'relasiUntuk gagal: ' . $e->getMessage());
            }
        };

        foreach (array_chunk($ids, 500) as $chunk) {
            $ambil(function () use ($chunk, &$out) {
                $rows = $this->db->table('tb_email_perusahaan')
                    ->select('id_email, id_perusahaan, email, label, sumber_url, dipakai, status_email, detail_email')
                    ->whereIn('id_perusahaan', $chunk)->orderBy('id_email', 'ASC')->get()->getResultArray();
                foreach ($rows as $r) {
                    $out[(int) $r['id_perusahaan']]['emails'][] = [
                        'id' => (int) $r['id_email'], 'nilai' => $r['email'], 'label' => (string) $r['label'],
                        'dipakai' => (int) $r['dipakai'], 'status' => $r['status_email'], 'detail' => $r['detail_email'],
                        'sumber_url' => $r['sumber_url'], 'asal' => 'tabel', 'utama' => false,
                    ];
                }
            });

            $ambil(function () use ($chunk, &$out) {
                $rows = $this->db->table('tb_kontak_perusahaan')
                    ->select('id_kontak, id_perusahaan, nomor, nomor_normal, label, sumber_url, dipakai')
                    ->whereIn('id_perusahaan', $chunk)->orderBy('id_kontak', 'ASC')->get()->getResultArray();
                foreach ($rows as $r) {
                    $out[(int) $r['id_perusahaan']]['telepon'][] = [
                        'id' => (int) $r['id_kontak'], 'nilai' => $r['nomor'], 'normal' => $r['nomor_normal'],
                        'label' => (string) $r['label'], 'dipakai' => (int) $r['dipakai'],
                        'sumber_url' => $r['sumber_url'], 'asal' => 'tabel', 'utama' => false,
                    ];
                }
            });

            $ambil(function () use ($chunk, &$out) {
                $rows = $this->db->table('tb_website_perusahaan')
                    ->select('id_website, id_perusahaan, url, host, label, is_primary')
                    ->whereIn('id_perusahaan', $chunk)->orderBy('is_primary', 'DESC')->orderBy('id_website', 'ASC')->get()->getResultArray();
                foreach ($rows as $r) {
                    $out[(int) $r['id_perusahaan']]['websites'][] = [
                        'id' => (int) $r['id_website'], 'nilai' => $r['url'], 'host' => $r['host'],
                        'label' => (string) $r['label'], 'dipakai' => (int) $r['is_primary'],
                        'asal' => 'tabel', 'utama' => false,
                    ];
                }
            });

            $ambil(function () use ($chunk, &$out) {
                $rows = $this->db->table('tb_produk_perusahaan')
                    ->select('id_produk_perusahaan, id_perusahaan, nama_produk, nama_produk_id, nama_produk_en, deskripsi, spesifikasi, moq, harga_exw')
                    ->whereIn('id_perusahaan', $chunk)->orderBy('urutan', 'ASC')->orderBy('id_produk_perusahaan', 'ASC')->get()->getResultArray();
                foreach ($rows as $r) {
                    $nama = trim((string) ($r['nama_produk_id'] ?: ($r['nama_produk_en'] ?: $r['nama_produk'])));
                    if ($nama === '') {
                        continue;
                    }
                    $out[(int) $r['id_perusahaan']]['produk'][] = [
                        'id' => (int) $r['id_produk_perusahaan'], 'nama' => $nama, 'nama_en' => (string) $r['nama_produk_en'],
                        'deskripsi' => $r['deskripsi'], 'spesifikasi' => $r['spesifikasi'],
                        'moq' => $r['moq'], 'harga_exw' => $r['harga_exw'], 'asal' => 'tabel',
                    ];
                }
            });
        }

        foreach ($companies as $c) {
            $id = (int) ($c['id_perusahaan'] ?? 0);
            if (! isset($out[$id])) {
                continue;
            }
            $out[$id]['emails'] = $this->gabung(
                $out[$id]['emails'],
                [[$c['email'] ?? '', 'Data utama']],
                static fn(string $v): string => strtolower(trim($v))
            );
            $out[$id]['telepon'] = $this->gabung(
                $out[$id]['telepon'],
                [[$c['no_hp'] ?? '', 'Data utama'], [$c['nomor'] ?? '', 'Kolom nomor']],
                static fn(string $v): string => self::normalNomor($v),
                static fn(string $v): array => ['normal' => self::normalNomor($v)]
            );
            // Kolom website bisa berisi beberapa alamat sekaligus ("a.com dan b.com"): dipecah satu per satu.
            // Bila lebih dari satu, belum ada yang ditandai "utama" sampai pengguna memilih.
            $webLama = self::pecahWebsite($c['website'] ?? '');
            $out[$id]['websites'] = $this->gabung(
                $out[$id]['websites'],
                array_map(static fn(string $u): array => [$u, 'Data utama'], $webLama),
                static fn(string $v): string => self::hostDari($v),
                static fn(string $v): array => ['host' => self::hostDari($v)],
                count($webLama) <= 1
            );

            // Produk: tabel produk didahulukan; ringkasan teks dipakai hanya bila tabel kosong
            if (! $out[$id]['produk']) {
                foreach (self::pecahProduk($c['produk_yang_dijual_auto'] ?? '') as $nama) {
                    $out[$id]['produk'][] = [
                        'id' => null, 'nama' => $nama, 'nama_en' => '', 'deskripsi' => null,
                        'spesifikasi' => null, 'moq' => null, 'harga_exw' => null, 'asal' => 'ringkasan',
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * Samakan nilai email/no HP/website utama dari form dengan tabel relasinya.
     * - nilai baru dimasukkan bila belum ada
     * - bila nilai lama diganti, baris lama di tabel relasi ikut diubah (atau dihapus bila kosong/duplikat)
     * Tidak pernah melempar error: kegagalan hanya dicatat di log.
     *
     * @param array|null $lama baris tb_perusahaan sebelum diubah (null untuk data baru)
     */
    public function sinkronDariForm(int $id, array $baru, ?array $lama = null): void
    {
        $now = date('Y-m-d H:i:s');

        // Kolom website bisa berisi beberapa alamat: yang pertama ikut aturan ganti/tambah, sisanya ditambahkan
        $webBaru  = self::pecahWebsite($baru['website'] ?? '');
        $webLama  = self::pecahWebsite($lama['website'] ?? '');
        $normHost = static fn(string $v): string => self::hostDari($v);

        $jenis = [
            [
                'tabel' => 'tb_email_perusahaan', 'pk' => 'id_email', 'kolom' => 'email',
                'baru'  => (string) ($baru['email'] ?? ''), 'lama' => (string) ($lama['email'] ?? ''),
                'norm'  => static fn(string $v): string => strtolower(trim($v)),
                'nilai' => static fn(string $v): ?array => filter_var(trim($v), FILTER_VALIDATE_EMAIL) ? ['email' => strtolower(trim($v))] : null,
                'tambah' => static fn(): array => ['label' => 'Data utama', 'dipakai' => 1],
            ],
            [
                'tabel' => 'tb_kontak_perusahaan', 'pk' => 'id_kontak', 'kolom' => 'nomor_normal',
                'baru'  => (string) ($baru['no_hp'] ?? ''), 'lama' => (string) ($lama['no_hp'] ?? ''),
                'norm'  => static fn(string $v): string => self::normalNomor($v),
                'nilai' => static function (string $v): ?array {
                    $n = self::normalNomor($v);
                    return (strlen($n) >= 7 && strlen($n) <= 20) ? ['nomor' => substr(trim($v), 0, 30), 'nomor_normal' => $n] : null;
                },
                'tambah' => static fn(): array => ['label' => 'Data utama', 'dipakai' => 1],
            ],
            [
                'tabel' => 'tb_website_perusahaan', 'pk' => 'id_website', 'kolom' => 'host',
                'baru'  => $webBaru[0] ?? '', 'lama' => $webLama[0] ?? '',
                'norm'  => static fn(string $v): string => self::hostDari($v),
                'nilai' => static function (string $v): ?array {
                    $h = self::hostDari($v);
                    return $h === '' ? null : ['url' => substr(self::urlDari($v), 0, 500), 'host' => substr($h, 0, 190)];
                },
                'tambah' => function () use ($id): array {
                    $n = $this->db->table('tb_website_perusahaan')->where('id_perusahaan', $id)->countAllResults();
                    return ['is_primary' => $n === 0 ? 1 : 0];
                },
            ],
        ];

        foreach ($jenis as $j) {
            try {
                $baruV = trim($j['baru']);
                $lamaV = trim($j['lama']);
                $nb    = $j['norm']($baruV);
                $nl    = $j['norm']($lamaV);

                if ($lamaV !== '' && $nl !== $nb) {
                    $idLama = $this->cariBaris($j['tabel'], $j['pk'], $j['kolom'], $id, $nl, $j['norm']);
                    if ($idLama !== null) {
                        $idBaru = $nb !== '' ? $this->cariBaris($j['tabel'], $j['pk'], $j['kolom'], $id, $nb, $j['norm']) : null;
                        if ($nb === '' || $idBaru !== null) {
                            $this->db->table($j['tabel'])->where($j['pk'], $idLama)->delete();
                        } else {
                            $v = $j['nilai']($baruV);
                            if ($v !== null) {
                                $this->db->table($j['tabel'])->where($j['pk'], $idLama)->update($v + ['updated_at' => $now]);
                                continue;
                            }
                        }
                    }
                }

                if ($nb === '' || $this->cariBaris($j['tabel'], $j['pk'], $j['kolom'], $id, $nb, $j['norm']) !== null) {
                    continue;
                }
                $v = $j['nilai']($baruV);
                if ($v === null) {
                    continue;
                }
                $this->db->table($j['tabel'])->insert($v + $j['tambah']() + [
                    'id_perusahaan' => $id, 'created_at' => $now, 'updated_at' => $now,
                ]);
            } catch (\Throwable $e) {
                log_message('error', "sinkronDariForm {$j['tabel']} gagal: " . $e->getMessage());
            }
        }

        // Website kedua dan seterusnya
        foreach (array_slice($webBaru, 1) as $u) {
            try {
                if ($this->cariBaris('tb_website_perusahaan', 'id_website', 'host', $id, $u, $normHost) === null) {
                    $this->db->table('tb_website_perusahaan')->insert([
                        'id_perusahaan' => $id, 'url' => substr($u, 0, 500), 'host' => substr(self::hostDari($u), 0, 190),
                        'is_primary' => 0, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            } catch (\Throwable $e) {
                log_message('error', 'sinkronDariForm website tambahan gagal: ' . $e->getMessage());
            }
        }
    }

    /**
     * Ganti email yang dipakai di kontak (tb_perusahaan.email) dengan salah satu email
     * milik kontak itu di tb_email_perusahaan.
     * - email lama dijaga: bila belum ada di tb_email_perusahaan, ia dimasukkan dulu
     * - penanda `dipakai` di tb_email_perusahaan ikut diperbarui
     * - status cek email dibawa dari baris email yang dipilih
     *
     * @return array ['ok' => bool, 'pesan' => string, 'email' => string]
     */
    public function gantiEmailUtama(int $id, string $emailBaru): array
    {
        $emailBaru = strtolower(trim($emailBaru));
        if ($id < 1 || $emailBaru === '' || ! filter_var($emailBaru, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'pesan' => 'Email tidak valid.', 'email' => ''];
        }

        try {
            $p = $this->db->table('tb_perusahaan')->where('id_perusahaan', $id)->get()->getRowArray();
            if (! $p) {
                return ['ok' => false, 'pesan' => 'Kontak tidak ditemukan.', 'email' => ''];
            }

            $lama = strtolower(trim((string) ($p['email'] ?? '')));
            if ($lama === $emailBaru) {
                return ['ok' => true, 'pesan' => 'Email tersebut sudah dipakai di kontak.', 'email' => $emailBaru];
            }

            // Hanya boleh memilih dari email milik kontak ini
            $baris = $this->db->table('tb_email_perusahaan')
                ->where('id_perusahaan', $id)->where('email', $emailBaru)->get()->getRowArray();
            if (! $baris) {
                return ['ok' => false, 'pesan' => 'Email itu bukan milik kontak ini.', 'email' => ''];
            }

            // Kolom email di tb_perusahaan bersifat unik
            $dup = $this->db->table('tb_perusahaan')
                ->where('email', $emailBaru)->where('id_perusahaan !=', $id)->countAllResults();
            if ($dup > 0) {
                return ['ok' => false, 'pesan' => 'Email itu sudah dipakai kontak lain.', 'email' => ''];
            }

            // Kolom status cek email (ada di sebagian instalasi saja)
            $kolomStatus = [];
            foreach (['status_email', 'detail_email', 'email_dicek_pada'] as $kol) {
                if ($this->db->fieldExists($kol, 'tb_perusahaan')) {
                    $kolomStatus[] = $kol;
                }
            }

            $now = date('Y-m-d H:i:s');
            $this->db->transStart();

            // 1) Simpan email lama ke daftar bila belum ada
            if ($lama !== '' && filter_var($lama, FILTER_VALIDATE_EMAIL)) {
                $adaLama = $this->db->table('tb_email_perusahaan')
                    ->where('id_perusahaan', $id)->where('email', $lama)->countAllResults();
                if ($adaLama === 0) {
                    $row = [
                        'id_perusahaan' => $id, 'email' => $lama, 'label' => 'Data utama', 'dipakai' => 0,
                        'created_at' => $now, 'updated_at' => $now,
                    ];
                    foreach ($kolomStatus as $kol) {
                        $row[$kol] = $p[$kol] ?? null;
                    }
                    $this->db->table('tb_email_perusahaan')->insert($row);
                }
            }

            // 2) Ganti email kontak (hash unik ikut diperbarui)
            $upd = [
                'email' => $emailBaru, 'unique_hash' => hash('sha256', $emailBaru),
                'updated_at' => $now, 'diperbarui_pada' => $now,
            ];
            foreach ($kolomStatus as $kol) {
                $upd[$kol] = $baris[$kol] ?? null;
            }
            $this->db->table('tb_perusahaan')->where('id_perusahaan', $id)->update($upd);

            // 3) Penanda "dipakai"
            $this->db->table('tb_email_perusahaan')->where('id_perusahaan', $id)->update(['dipakai' => 0]);
            $this->db->table('tb_email_perusahaan')->where('id_perusahaan', $id)->where('email', $emailBaru)->update(['dipakai' => 1]);

            $this->db->transComplete();
            if (! $this->db->transStatus()) {
                return ['ok' => false, 'pesan' => 'Gagal menyimpan perubahan email.', 'email' => ''];
            }

            return ['ok' => true, 'pesan' => 'Email kontak berhasil diubah.', 'email' => $emailBaru];
        } catch (\Throwable $e) {
            log_message('error', 'gantiEmailUtama gagal: ' . $e->getMessage());
            return ['ok' => false, 'pesan' => 'Gagal menyimpan perubahan email.', 'email' => ''];
        }
    }

    /**
     * Ganti website yang dipakai di kontak (tb_perusahaan.website) dengan salah satu website
     * milik kontak itu. Semua alamat yang tadinya tergabung dalam satu kolom
     * ("a.com dan b.com") disimpan dulu ke tb_website_perusahaan sehingga tidak ada yang hilang.
     *
     * @return array ['ok' => bool, 'pesan' => string, 'website' => string]
     */
    public function gantiWebsiteUtama(int $id, string $urlBaru): array
    {
        $urlBaru  = self::urlDari($urlBaru);
        $hostBaru = self::hostDari($urlBaru);
        if ($id < 1 || $urlBaru === '' || $hostBaru === '') {
            return ['ok' => false, 'pesan' => 'Website tidak valid.', 'website' => ''];
        }

        try {
            $p = $this->db->table('tb_perusahaan')->where('id_perusahaan', $id)->get()->getRowArray();
            if (! $p) {
                return ['ok' => false, 'pesan' => 'Kontak tidak ditemukan.', 'website' => ''];
            }

            // Semua website milik kontak: tabel relasi + isi kolom lama (dipecah)
            $milik = [];
            $rows  = $this->db->table('tb_website_perusahaan')->where('id_perusahaan', $id)->get()->getResultArray();
            foreach ($rows as $r) {
                $milik[(string) $r['host']] = (string) $r['url'];
            }
            $legacy = self::pecahWebsite($p['website'] ?? '');
            foreach ($legacy as $u) {
                $milik[self::hostDari($u)] = $milik[self::hostDari($u)] ?? $u;
            }

            if (! isset($milik[$hostBaru])) {
                return ['ok' => false, 'pesan' => 'Website itu bukan milik kontak ini.', 'website' => ''];
            }
            $urlPakai = $milik[$hostBaru];

            $now = date('Y-m-d H:i:s');
            $this->db->transStart();

            // 1) Simpan semua alamat dari kolom lama yang belum ada di tabel relasi
            $ada = array_column($rows, 'host');
            foreach ($legacy as $u) {
                $h = self::hostDari($u);
                if (! in_array($h, $ada, true)) {
                    $this->db->table('tb_website_perusahaan')->insert([
                        'id_perusahaan' => $id, 'url' => substr($u, 0, 500), 'host' => substr($h, 0, 190),
                        'is_primary' => 0, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $ada[] = $h;
                }
            }

            // 2) Ganti website kontak (status cek website lama tidak berlaku lagi)
            $upd = ['website' => substr($urlPakai, 0, 255), 'updated_at' => $now, 'diperbarui_pada' => $now];
            foreach (['website_status', 'website_checked_at'] as $kol) {
                if ($this->db->fieldExists($kol, 'tb_perusahaan')) {
                    $upd[$kol] = null;
                }
            }
            $this->db->table('tb_perusahaan')->where('id_perusahaan', $id)->update($upd);

            // 3) Penanda utama
            $this->db->table('tb_website_perusahaan')->where('id_perusahaan', $id)->update(['is_primary' => 0]);
            $this->db->table('tb_website_perusahaan')->where('id_perusahaan', $id)->where('host', $hostBaru)->update(['is_primary' => 1]);

            $this->db->transComplete();
            if (! $this->db->transStatus()) {
                return ['ok' => false, 'pesan' => 'Gagal menyimpan perubahan website.', 'website' => ''];
            }

            return ['ok' => true, 'pesan' => 'Website kontak berhasil diubah.', 'website' => $urlPakai];
        } catch (\Throwable $e) {
            log_message('error', 'gantiWebsiteUtama gagal: ' . $e->getMessage());
            return ['ok' => false, 'pesan' => 'Gagal menyimpan perubahan website.', 'website' => ''];
        }
    }

    /** Cari id baris di tabel relasi yang nilai ternormalisasinya sama. */
    private function cariBaris(string $tabel, string $pk, string $kolom, int $id, string $nilai, callable $norm): ?int
    {
        $k = (string) $norm($nilai);
        if ($k === '') {
            return null;
        }
        $rows = $this->db->table($tabel)->select("{$pk}, {$kolom}")->where('id_perusahaan', $id)->get()->getResultArray();
        foreach ($rows as $r) {
            if ((string) $norm((string) $r[$kolom]) === $k) {
                return (int) $r[$pk];
            }
        }
        return null;
    }
}