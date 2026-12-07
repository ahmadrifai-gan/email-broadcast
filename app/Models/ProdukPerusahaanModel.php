<?php

namespace App\Models;

use App\Libraries\PerusahaanSync;
use CodeIgniter\Model;

/**
 * Cocok dengan tabel tb_produk_perusahaan (tanpa kolom nama_produk_id / nama_produk_en / urutan).
 */
class ProdukPerusahaanModel extends Model
{
    protected $table            = 'tb_produk_perusahaan';
    protected $primaryKey       = 'id_produk_perusahaan';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'id_perusahaan', 'nama_produk', 'kategori', 'deskripsi', 'gambar_utama',
        'domisili_usaha', 'jenis_perusahaan', 'jumlah_pegawai', 'spesifikasi',
        'kapasitas_produksi', 'produk_dipasarkan', 'produk_siap_ekspor', 'frekuensi_ekspor',
        'status', 'legalitas', 'sertifikasi', 'lokasi_barang',
        'foto_1', 'foto_2', 'foto_3', 'foto_4', 'foto_5',
        'moq', 'harga_exw', 'komisi', 'sudah_ekspor', 'views',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    public function getByPerusahaan(int $perusahaanId): array
    {
        return $this->where('id_perusahaan', $perusahaanId)
            ->orderBy('id_produk_perusahaan', 'ASC')
            ->findAll();
    }

    /**
     * Dipanggil AnalisisAI. Sekarang HANYA MENAMBAH produk yang belum ada.
     * Produk lama (foto, MOQ, legalitas, dst yang sudah diisi manual) tidak dihapus lagi.
     */
    public function replaceProducts(int $perusahaanId, array $products): void
    {
        $nama = [];
        foreach ($products as $p) {
            $n = trim((string) ($p['nama_produk'] ?? ''));
            if ($n === '') {
                $n = trim((string) ($p['id'] ?? $p['nama_produk_id'] ?? ''));
            }
            if ($n === '') {
                $n = trim((string) ($p['en'] ?? $p['nama_produk_en'] ?? ''));
            }
            if ($n !== '') {
                $nama[] = $n;
            }
        }
        if ($nama) {
            PerusahaanSync::produk($perusahaanId, $nama);
            PerusahaanSync::refreshRingkasan($perusahaanId);
        }
    }
}