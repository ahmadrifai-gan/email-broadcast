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

        // Hitung total produk di tabel produk_perusahaan (jika tabelnya sudah ada)
        if ($db->tableExists('produk_perusahaan')) {
            $stats['total_produk'] = (int) $db->table('produk_perusahaan')->countAll();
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

    // Tambahkan 'job_id' ke $allowedFields JIKA kolomnya ada di tabel (lihat catatan di bawah)

    /**
     * Cari nilai pertama dari beberapa kemungkinan nama kolom (case & simbol diabaikan)
     */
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
                if ($val !== '' && $val !== '-') {
                    return $val;
                }
            }
        }
        return '';
    }

    public static function mapCanonicalRowToCompanyRecord(array $row, int $jobId = 0, array $jobMeta = []): ?array
    {
        $nama = self::pick($row, ['Nama Usaha / Entitas', 'Nama Usaha / Toko', 'Nama Perusahaan', 'Nama', 'Judul']);
        if ($nama === '') {
            return null; // tanpa nama = bukan entitas valid
        }

        $email = self::pick($row, ['Email']);
        $hp = preg_replace('/[^0-9+]/', '', self::pick($row, ['No. Telepon / WhatsApp', 'No. Telepon', 'WhatsApp', 'Telepon', 'No HP']));
        $website = self::pick($row, ['Website', 'Situs', 'URL']);
        $alamat = self::pick($row, ['Alamat Lengkap', 'Alamat / Lokasi', 'Alamat']);

        return [
            'job_id' => $jobId > 0 ? $jobId : null,
            'nama_perusahaan' => $nama,
            'nama' => $nama,
            'email' => $email,
            'no_hp' => $hp,
            'website' => $website,
            'alamat' => $alamat,
            'kota_kabupaten' => self::pick($row, ['Kota', 'Kabupaten', 'Wilayah', 'Daerah']),
            'provinsi' => self::pick($row, ['Provinsi']),
            'main_categories' => self::pick($row, ['Kategori', 'Kategori Utama']),
            'sumber_data' => mb_substr((string) (($jobMeta['sumber_referensi'] ?? '') ?: ($jobMeta['source_input'] ?? '')), 0, 150),
            'status_analisis' => 'belum_dianalisis',
            // hash untuk cegah duplikat antar-job
            'unique_hash' => md5(mb_strtolower($nama . '|' . $alamat . '|' . $hp . '|' . $website)),
            'alamat_lemgkap' => $alamat,
            'media_sosial' => self::pick($row, ['Media Sosial', 'Sosial Media', 'Social Media', 'Instagram', 'Facebook']),
            'kantor_pusat' => self::pick($row, ['Kantor Pusat', 'Alamat Kantor Pusat']),
        ];
    }

    public function bulkInsertFromExtractedRows(int $jobId, array $rows, array $jobMeta = []): int
    {
        $records = [];
        foreach ($rows as $row) {
            $rec = self::mapCanonicalRowToCompanyRecord($row, $jobId, $jobMeta);
            if ($rec === null) {
                continue;
            }
            // dedup di dalam batch
            $records[$rec['unique_hash']] = $rec;
        }
        if (empty($records)) {
            return 0;
        }

        $now = date('Y-m-d H:i:s');
        foreach ($records as &$r) {
            $r['created_at'] = $now;
            $r['updated_at'] = $now;
        }
        unset($r);

        // insertBatch lewat builder, bypass allowedFields; abaikan duplikat unique_hash
        $this->builder()->ignore(true)->insertBatch(array_values($records));

        return count($records);
    }

}