<?php

namespace App\Models;

use CodeIgniter\Model;

class HistoryEksporModel extends Model
{
    protected $table            = 'tb_history_ekspor';
    protected $primaryKey       = 'id_history';        // ← diperbaiki
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;

    protected $allowedFields = [
        'id_perusahaan',
        'id_produk_perusahaan',
        'negara_tujuan',
        'jumlah',
        'satuan',
        'nilai_ekspor',
        'tanggal_ekspor',
        'status',
        'catatan',
        'dibuat_pada',
        'diperbarui_pada',
    ];

    protected $useTimestamps = false;

    protected $validationRules = [
        'id_perusahaan' => 'required|is_natural_no_zero',
        'negara_tujuan' => 'required|max_length[100]',
        'jumlah'        => 'permit_empty|decimal',
        'nilai_ekspor'  => 'permit_empty|decimal',
        'status'        => 'permit_empty|in_list[selesai,diproses,dibatalkan]',
    ];

    protected $validationMessages = [
        'id_perusahaan' => [
            'required'           => 'Perusahaan wajib dipilih.',
            'is_natural_no_zero' => 'Perusahaan tidak valid.',
        ],
        'negara_tujuan' => [
            'required'   => 'Negara tujuan wajib diisi.',
            'max_length' => 'Negara tujuan maksimal 100 karakter.',
        ],
    ];

    public function getAllData()
    {
        return $this->orderBy('id_history', 'DESC')->findAll();   // ← diperbaiki
    }
}