<?php

namespace App\Models;

use CodeIgniter\Model;

class ScrappingResultModel extends Model
{
    protected $table            = 'scrapping_results';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'job_id',
        'row_data',
        'created_at',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    protected $useTimestamps = false;

    /**
     * Ambil seluruh baris hasil ekstraksi (terdekode dari JSON) berdasarkan job_id.
     */
    public function getDecodedRowsByJobId(int $jobId): array
    {
        $rawRows = $this->select('row_data')
            ->where('job_id', $jobId)
            ->orderBy('id', 'ASC')
            ->findAll();

        $results = [];
        foreach ($rawRows as $r) {
            $decoded = json_decode((string) ($r['row_data'] ?? ''), true);
            if (is_array($decoded) && !empty($decoded)) {
                $results[] = $decoded;
            }
        }

        return $results;
    }
}
