<?php

namespace App\Models;

use CodeIgniter\Model;

class ScrappingJobModel extends Model
{
    protected $table            = 'scrapping_jobs';
    protected $primaryKey       = 'id_job'; // DIUBAH: sebelumnya 'id', di DB nama kolomnya 'id_job'
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = [
        'job_code',
        'source_type',
        'source_input',
        'source_slug',
        'detected_category',
        'analyzed_schema',
        'schema_columns',
        'selected_fields',
        'pending_urls',
        'extracted_data',
        'total_rows',
        'excel_filename',
        'excel_path',
        'status',
        'progress_percent',
        'log_message',
    ];

    protected bool $allowEmptyInserts = false;
    protected bool $updateOnlyChanged = true;

    // Dates
    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * Get job by unique job_code
     */
    public function getByJobCode(string $jobCode): ?array
    {
        return $this->where('job_code', $jobCode)->first();
    }

    /**
     * Get recent scraping jobs ordered by latest (hanya kolom ringan tanpa LONGTEXT)
     */
    public function getRecentJobs(int $limit = 50): array
    {
        return $this->select('id_job, job_code, source_type, source_input, source_slug, detected_category, status, total_rows, progress_percent, excel_filename, excel_path, log_message, created_at, updated_at') // DIUBAH: 'id' menjadi 'id_job'
            ->orderBy('id_job', 'DESC') // DIUBAH: 'id' menjadi 'id_job'
            ->findAll($limit);
    }

    /**
     * Get single job and automatically decode JSON fields
     */
    public function getJobDecoded(int $id): ?array
    {
        $job = $this->find($id); // find() otomatis memakai $primaryKey ('id_job'), tidak perlu diubah
        if (!$job) {
            return null;
        }

        $job['analyzed_schema_arr'] = !empty($job['analyzed_schema']) ? json_decode($job['analyzed_schema'], true) : [];
        $job['schema_columns_arr']  = !empty($job['schema_columns']) ? json_decode($job['schema_columns'], true) : [];
        $job['selected_fields_arr'] = !empty($job['selected_fields']) ? json_decode($job['selected_fields'], true) : $job['schema_columns_arr'];
        $job['pending_urls_arr']    = !empty($job['pending_urls']) ? json_decode($job['pending_urls'], true) : [];
        $job['extracted_data_arr']  = !empty($job['extracted_data']) ? json_decode($job['extracted_data'], true) : [];

        if (!is_array($job['analyzed_schema_arr'])) {
            $job['analyzed_schema_arr'] = [];
        }
        if (!is_array($job['schema_columns_arr'])) {
            $job['schema_columns_arr'] = [];
        }
        if (!is_array($job['selected_fields_arr'])) {
            $job['selected_fields_arr'] = [];
        }
        if (!is_array($job['pending_urls_arr'])) {
            $job['pending_urls_arr'] = [];
        }
        if (!is_array($job['extracted_data_arr'])) {
            $job['extracted_data_arr'] = [];
        }

        return $job;
    }
}