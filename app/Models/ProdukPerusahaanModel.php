<?php

namespace App\Models;

use CodeIgniter\Model;

class ProdukPerusahaanModel extends Model
{
    protected $table            = 'tb_produk_perusahaan';
    protected $primaryKey       = 'id_produk_perusahaan';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'id_perusahaan',
        'nama_produk',
        'nama_produk_id',
        'nama_produk_en',
        'urutan',
        'deskripsi',
        'spesifikasi',
        'kapasitas_produksi',
        'legalitas',
        'sertifikasi',
        'lokasi_barang',
        'foto_1',
        'foto_2',
        'foto_3',
        'foto_4',
        'foto_5',
        'moq',
        'harga_exw',
        'komisi',
        'sudah_ekspor',
        'views',
        'created_at',
        'updated_at',
    ];

    // Dates
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * Dapatkan produk berdasarkan ID perusahaan urut berdasarkan urutan
     */
    public function getByPerusahaan(int $perusahaanId): array
    {
        return $this->where('id_perusahaan', $perusahaanId)
            ->orderBy('urutan', 'ASC')
            ->findAll();
    }

    /**
     * Hapus produk lama dan simpan daftar produk baru untuk perusahaan
     */
    public function replaceProducts(int $perusahaanId, array $products): void
    {
        $this->where('id_perusahaan', $perusahaanId)->delete();

        $urutan = 1;
        $batch = [];
        $now = date('Y-m-d H:i:s');

        foreach ($products as $p) {
            $namaId = trim($p['id'] ?? $p['nama_produk_id'] ?? '');
            $namaEn = trim($p['en'] ?? $p['nama_produk_en'] ?? '');

            $batch[] = [
                'id_perusahaan'  => $perusahaanId,
                'nama_produk'    => trim($p['nama_produk'] ?? '') !== '' ? trim($p['nama_produk']) : ($namaId !== '' ? $namaId : $namaEn),
                'nama_produk_id' => $namaId,
                'nama_produk_en' => $namaEn,
                'urutan'         => $urutan++,
                'created_at'     => $now,
                'updated_at'     => $now,
            ];
        }

        if (!empty($batch)) {
            $this->insertBatch($batch);
        }
    }
}

