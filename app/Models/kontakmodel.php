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
}
