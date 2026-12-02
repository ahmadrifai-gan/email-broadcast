<?php

namespace App\Models;

use CodeIgniter\Model;

class RiwayatAnalisisModel extends Model
{
    protected $table            = 'riwayat_analisis';
    protected $primaryKey       = 'id_riwayat_analisis';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'id_perusahaan',
        'status',
        'sumber_digunakan',
        'hasil_mentah',
        'confidence',
        'pesan_error',
        'waktu_analisis',
    ];

    protected $useTimestamps = false;

    /**
     * Mengambil riwayat terbaru beserta nama perusahaan
     */
    public function getRecentWithPerusahaan(int $limit = 10): array
    {
        return $this->select('riwayat_analisis.*, tb_perusahaan.nama_perusahaan, tb_perusahaan.nomor_excel')
            ->join('tb_perusahaan', 'tb_perusahaan.id_perusahaan = riwayat_analisis.id_perusahaan', 'left')
            ->orderBy('riwayat_analisis.id_riwayat_analisis', 'DESC')
            ->limit($limit)
            ->findAll();
    }

    /**
     * Filter riwayat dengan pagination
     */
    public function getFiltered(array $filter = [], int $limit = 20, int $offset = 0): array
    {
        $builder = $this->select('riwayat_analisis.*, tb_perusahaan.nama_perusahaan, tb_perusahaan.nomor_excel')
            ->join('tb_perusahaan', 'tb_perusahaan.id_perusahaan = riwayat_analisis.id_perusahaan', 'left');

        if (!empty($filter['status'])) {
            $builder->where('riwayat_analisis.status', $filter['status']);
        }

        if (!empty($filter['id_perusahaan'])) {
            $builder->where('riwayat_analisis.id_perusahaan', $filter['id_perusahaan']);
        }

        if (!empty($filter['search'])) {
            $search = $filter['search'];
            $builder->groupStart()
                ->like('tb_perusahaan.nama_perusahaan', $search)
                ->orLike('riwayat_analisis.pesan_error', $search)
                ->orLike('riwayat_analisis.sumber_digunakan', $search)
                ->groupEnd();
        }

        return $builder->orderBy('riwayat_analisis.id_riwayat_analisis', 'DESC')
            ->limit($limit, $offset)
            ->get()
            ->getResultArray();
    }

    /**
     * Hitung total untuk filter riwayat
     */
    public function countFiltered(array $filter = []): int
    {
        $builder = $this->join('tb_perusahaan', 'tb_perusahaan.id_perusahaan = riwayat_analisis.id_perusahaan', 'left');

        if (!empty($filter['status'])) {
            $builder->where('riwayat_analisis.status', $filter['status']);
        }

        if (!empty($filter['id_perusahaan'])) {
            $builder->where('riwayat_analisis.id_perusahaan', $filter['id_perusahaan']);
        }

        if (!empty($filter['search'])) {
            $search = $filter['search'];
            $builder->groupStart()
                ->like('tb_perusahaan.nama_perusahaan', $search)
                ->orLike('riwayat_analisis.pesan_error', $search)
                ->orLike('riwayat_analisis.sumber_digunakan', $search)
                ->groupEnd();
        }

        return $builder->countAllResults();
    }
}

