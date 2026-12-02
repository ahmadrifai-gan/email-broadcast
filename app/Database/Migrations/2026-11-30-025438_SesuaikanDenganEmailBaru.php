<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class SesuaikanDenganEmailBaru extends Migration
{
    public function up(): void
    {
        // 1) Rename primary key lama -> mengikuti skema email_baru
        //    (kolom lama TIDAK dihapus, hanya di-rename)
        $this->renamePk('api_usage',               'id', 'id_api_usage',               'INT(11) UNSIGNED NOT NULL AUTO_INCREMENT');
        $this->renamePk('jadwal_kampanye',         'id', 'id_jadwal_kampanye',         'INT(10) UNSIGNED NOT NULL AUTO_INCREMENT');
        $this->renamePk('kampanye_email',          'id', 'id_kampanye_email',          'INT(10) UNSIGNED NOT NULL AUTO_INCREMENT');
        $this->renamePk('kategori',                'id', 'id_kategori',                'INT(11) UNSIGNED NOT NULL AUTO_INCREMENT');
        $this->renamePk('kategori_template_email', 'id', 'id_kategori_template_email', 'INT(10) UNSIGNED NOT NULL AUTO_INCREMENT');
        $this->renamePk('pemeriksaan_template',    'id', 'id_pemeriksaan_template',    'INT(10) UNSIGNED NOT NULL AUTO_INCREMENT');
        $this->renamePk('penerima_kampanye',       'id', 'id_penerima_kampanye',       'INT(10) UNSIGNED NOT NULL AUTO_INCREMENT');

        // 2) Tambah kolom baru di penerima_kampanye
        $this->tambahKolomPenerimaKampanye();

        // 3) Buat tabel baru yang ada di email_baru
        $this->buatTabelEmails();
        $this->buatTabelExtractJobs();
        $this->buatTabelExtractJobBatches();
        $this->buatTabelExtractJobItems();
        $this->buatTabelKontakEkstraksi();
    }

    public function down(): void
    {
        // No-op. Tidak menghapus tabel/kolom lama agar data aman.
    }

    // =============================================================
    // HELPER (versi kompatibel semua CI4 — pakai information_schema)
    // =============================================================

    private function fieldExists(string $table, string $field): bool
    {
        if (! $this->db->tableExists($table)) {
            return false;
        }

        $row = $this->db->query(
            "SELECT 1
             FROM information_schema.columns
             WHERE table_schema = DATABASE()
               AND table_name   = ?
               AND column_name  = ?
             LIMIT 1",
            [$table, $field]
        )->getRow();

        return $row !== null;
    }

    private function renamePk(string $table, string $old, string $new, string $definition): void
    {
        if (! $this->db->tableExists($table)) {
            return;
        }
        if (! $this->fieldExists($table, $old)) {
            return; // kolom lama sudah tidak ada
        }
        if ($this->fieldExists($table, $new)) {
            return; // sudah pernah di-rename
        }

        $this->db->query("ALTER TABLE `{$table}` CHANGE `{$old}` `{$new}` {$definition}");
    }

    private function addIndexIfMissing(string $table, string $indexName, string $columns): void
    {
        if (! $this->db->tableExists($table)) {
            return;
        }

        $row = $this->db->query(
            "SELECT 1 FROM information_schema.statistics
             WHERE table_schema = DATABASE()
               AND table_name   = ?
               AND index_name   = ?
             LIMIT 1",
            [$table, $indexName]
        )->getRow();

        if ($row === null) {
            $this->db->query("ALTER TABLE `{$table}` ADD KEY `{$indexName}` ({$columns})");
        }
    }

    private function tambahKolomPenerimaKampanye(): void
    {
        if (! $this->db->tableExists('penerima_kampanye')) {
            return;
        }

        if (! $this->fieldExists('penerima_kampanye', 'id_perusahaan')) {
            $this->db->query(
                "ALTER TABLE `penerima_kampanye`
                 ADD COLUMN `id_perusahaan` INT(10) UNSIGNED NULL DEFAULT NULL
                 AFTER `kontak_email_id`"
            );
        }

        $this->addIndexIfMissing('penerima_kampanye', 'idx_penerima_perusahaan', '`id_perusahaan`');
    }

    // =============================================================
    // TABEL BARU
    // =============================================================

    private function buatTabelEmails(): void
    {
        if ($this->db->tableExists('emails')) {
            return;
        }

        $this->db->query("
            CREATE TABLE `emails` (
                `id_emails`  INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `site_id`    INT(10) UNSIGNED NOT NULL,
                `email`      VARCHAR(190) NOT NULL,
                `label`      VARCHAR(255) DEFAULT NULL,
                `created_at` DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_emails`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private function buatTabelExtractJobs(): void
    {
        if ($this->db->tableExists('extract_jobs')) {
            return;
        }

        $this->db->query("
            CREATE TABLE `extract_jobs` (
                `id_extract_job`    INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `status`            VARCHAR(20)  NOT NULL DEFAULT 'queued',
                `api_key`           VARCHAR(255) DEFAULT NULL,
                `model`             VARCHAR(100) DEFAULT NULL,
                `rate`              DECIMAL(8,2) NOT NULL DEFAULT 5.00,
                `rate_min`          DECIMAL(8,2) NOT NULL DEFAULT 1.00,
                `rate_max`          DECIMAL(8,2) NOT NULL DEFAULT 5.00,
                `mode`              VARCHAR(20)  DEFAULT 'manual',
                `hours`             DECIMAL(5,2) NOT NULL DEFAULT 24.00,
                `batch_size`        INT(11)      NOT NULL DEFAULT 10,
                `total_limit`       INT(11)      NOT NULL DEFAULT 0,
                `per_hour_limit`    INT(11)      NOT NULL DEFAULT 0,
                `delay_account`     INT(11)      NOT NULL DEFAULT 5,
                `token_limit`       INT(11)      NOT NULL DEFAULT 1000000,
                `token_sisa`        INT(11)      NOT NULL DEFAULT 1000000,
                `auto_fill`         TINYINT(1)   NOT NULL DEFAULT 1,
                `site_ids`          MEDIUMTEXT   DEFAULT NULL,
                `stop_requested`    TINYINT(1)   NOT NULL DEFAULT 0,
                `processed_count`   INT(11)      NOT NULL DEFAULT 0,
                `found_count`       INT(11)      NOT NULL DEFAULT 0,
                `tokens_used`       INT(11)      NOT NULL DEFAULT 0,
                `message`           VARCHAR(255) DEFAULT NULL,
                `current_url`       VARCHAR(255) DEFAULT NULL,
                `started_at`        DATETIME     DEFAULT NULL,
                `deadline_at`       DATETIME     DEFAULT NULL,
                `next_run_at`       DATETIME     DEFAULT NULL,
                `wait_reason`       VARCHAR(20)  DEFAULT NULL,
                `hour_window_start` DATETIME     DEFAULT NULL,
                `hour_count`        INT(11)      NOT NULL DEFAULT 0,
                `config`            MEDIUMTEXT   DEFAULT NULL,
                `hour_limit_now`    INT(11)      NOT NULL DEFAULT 0,
                `created_at`        DATETIME     DEFAULT NULL,
                `updated_at`        DATETIME     DEFAULT NULL,
                PRIMARY KEY (`id_extract_job`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    private function buatTabelExtractJobBatches(): void
    {
        if ($this->db->tableExists('extract_job_batches')) {
            return;
        }

        $this->db->query("
            CREATE TABLE `extract_job_batches` (
                `id_extract_job_batch` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `job_id`       INT(10) UNSIGNED NOT NULL,
                `batch_no`     INT(10) UNSIGNED NOT NULL,
                `size`         INT(10) UNSIGNED NOT NULL DEFAULT 0,
                `processed`    INT(10) UNSIGNED NOT NULL DEFAULT 0,
                `found_count`  INT(10) UNSIGNED NOT NULL DEFAULT 0,
                `tokens_used`  BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
                `token_awal`   BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
                `token_sisa`   BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
                `status`       VARCHAR(20) NOT NULL DEFAULT 'pending',
                `started_at`   DATETIME DEFAULT NULL,
                `finished_at`  DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_extract_job_batch`),
                KEY `job_id` (`job_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    private function buatTabelExtractJobItems(): void
    {
        if ($this->db->tableExists('extract_job_items')) {
            return;
        }

        $this->db->query("
            CREATE TABLE `extract_job_items` (
                `id_extract_job_item` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `job_id`        INT(10) UNSIGNED NOT NULL,
                `id_perusahaan` INT(10) UNSIGNED NOT NULL,
                `batch_no`      INT(10) UNSIGNED NOT NULL,
                `pos`           INT(10) UNSIGNED NOT NULL,
                `status`        VARCHAR(20) NOT NULL DEFAULT 'pending',
                `found_count`   INT(10) UNSIGNED NOT NULL DEFAULT 0,
                `tokens_used`   INT(10) UNSIGNED NOT NULL DEFAULT 0,
                `model`         VARCHAR(100) DEFAULT NULL,
                `note`          VARCHAR(255) DEFAULT NULL,
                `emails`        TEXT DEFAULT NULL,
                `processed_at`  DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_extract_job_item`),
                KEY `job_id` (`job_id`),
                KEY `id_perusahaan` (`id_perusahaan`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    private function buatTabelKontakEkstraksi(): void
    {
        if ($this->db->tableExists('kontak_ekstraksi')) {
            return;
        }

        $this->db->query("
            CREATE TABLE `kontak_ekstraksi` (
                `id_kontak_ekstraksi` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_perusahaan` INT(10) UNSIGNED NOT NULL,
                `status`        VARCHAR(20) NOT NULL DEFAULT 'pending',
                `note`          VARCHAR(255) DEFAULT NULL,
                `found_count`   INT(11) NOT NULL DEFAULT 0,
                `processed_at`  DATETIME DEFAULT NULL,
                `created_at`    DATETIME DEFAULT NULL,
                `updated_at`    DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_kontak_ekstraksi`),
                KEY `id_perusahaan` (`id_perusahaan`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }
}