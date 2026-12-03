<?php

namespace App\Models;

use CodeIgniter\Model;

class SumberAnalisisModel extends Model
{
    protected $table            = 'sumber_analisis';
    protected $primaryKey       = 'id_sumber_analisis';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'id_perusahaan',
        'jenis_sumber',
        'url_sumber',
        'status_pengambilan',
        'isi_sumber',
        'pesan_error',
        'created_at',
    ];

    protected $useTimestamps = false;

    /**
     * Dapatkan sumber yang dicatat untuk perusahaan
     */
    public function getByPerusahaan(int $perusahaanId): array
    {
        return $this->where('id_perusahaan', $perusahaanId)
            ->orderBy('id_sumber_analisis', 'DESC')
            ->findAll();
    }

    /**
     * Log sumber analisis
     */
    public function logSource(
        int $perusahaanId,
        string $jenis,
        ?string $url,
        string $status,
        ?string $isi = null,
        ?string $error = null
    ): int {
        return $this->insert([
            'id_perusahaan'        => $perusahaanId,
            'jenis_sumber'       => $jenis,
            'url_sumber'         => $url,
            'status_pengambilan' => $status,
            'isi_sumber'         => $isi ? mb_substr($isi, 0, 50000) : null,
            'pesan_error'        => $error,
            'created_at'         => date('Y-m-d H:i:s'),
        ]);
    }
}

