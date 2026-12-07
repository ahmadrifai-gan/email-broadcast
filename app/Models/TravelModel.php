<?php

namespace App\Models;

use CodeIgniter\Model;

/**
 * Model untuk jalur Gmaps. Menulis ke tb_perusahaan.
 * Primary key tabel = id_perusahaan, tetapi Travel.php dan view-nya memakai kunci 'id',
 * maka setiap hasil baca otomatis diberi alias 'id' (afterFind).
 */
class TravelModel extends Model
{
    protected $table            = 'tb_perusahaan';
    protected $primaryKey       = 'id_perusahaan';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;

    protected $allowedFields = [
        'nama', 'nama_perusahaan', 'email', 'no_hp', 'website', 'catatan',
        'sub_categories', 'sumber_data',
        'gmaps_id', 'keyword', 'alamat', 'nomor', 'maps_url',
        'wa_status', 'wa_checked_at', 'website_status', 'website_checked_at', 'unique_hash',
    ];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'dibuat_pada';
    protected $updatedField  = 'diperbarui_pada';

    protected $allowCallbacks = true;
    protected $afterFind      = ['aliasId'];

    protected function aliasId(array $data): array
    {
        if (empty($data['data'])) {
            return $data;
        }
        if (! empty($data['singleton'])) {
            if (is_array($data['data']) && isset($data['data']['id_perusahaan'])) {
                $data['data']['id'] = $data['data']['id_perusahaan'];
            }
            return $data;
        }
        foreach ($data['data'] as &$row) {
            if (is_array($row) && isset($row['id_perusahaan'])) {
                $row['id'] = $row['id_perusahaan'];
            }
        }
        unset($row);
        return $data;
    }
}