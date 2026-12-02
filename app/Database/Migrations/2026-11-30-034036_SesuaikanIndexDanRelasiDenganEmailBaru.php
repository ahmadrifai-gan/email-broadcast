<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Menyamakan index, unique key, foreign key, dan tabel `sites` di `email_lama`
 * dengan `email_baru`.
 *
 * Perubahan:
 *  1. CREATE tabel `sites`
 *  2. emails               : UNIQUE uq_site_email(site_id,email), KEY idx_emails_site(site_id),
 *                            FK fk_emails_site -> sites
 *  3. extract_jobs         : KEY status
 *  4. extract_job_batches  : UNIQUE uq_job_batch(job_id,batch_no) menggantikan KEY job_id,
 *                            FK fk_batch_job -> extract_jobs
 *  5. extract_job_items    : UNIQUE uq_job_pos(job_id,pos), KEY idx_job_batch, idx_perusahaan,
 *                            idx_processed (menggantikan KEY job_id & id_perusahaan),
 *                            FK fk_item_job -> extract_jobs, fk_item_perusahaan -> tb_perusahaan
 *  6. kontak_ekstraksi     : id_perusahaan jadi UNIQUE, tambah KEY status
 *  7. penerima_kampanye    : KEY idx_penerima_perusahaan -> idx_perusahaan,
 *                            FK fk_penerima_perusahaan -> tb_perusahaan
 *
 * TIDAK diubah: tabel kontak_email, produks, pengaturan_ai, riwayat_analisis,
 * sumber_analisis (hanya ada di email_lama) dibiarkan apa adanya.
 *
 * Syarat   : migration SesuaikanKolomDenganEmailBaru (2026-11-30-050000) sudah dijalankan.
 * Simpan di: app/Database/Migrations/
 * Jalankan : php spark migrate
 * Rollback : php spark migrate:rollback
 *
 * PERHATIAN:
 *  - BACKUP database dulu. DDL MySQL/MariaDB auto-commit (tidak ikut transaksi).
 *  - Menambah UNIQUE / FOREIGN KEY akan GAGAL jika sudah ada data duplikat atau
 *    data yatim (baris yang merujuk id yang tidak ada). Jika email_lama masih kosong,
 *    aman.
 *  - Migration ini idempotent: dicek dulu sebelum menambah/menghapus index & FK.
 */
class SesuaikanIndexDanRelasiDenganEmailBaru extends Migration
{
    public function up()
    {
        // -----------------------------------------------------------------
        // 1) Tabel sites
        // -----------------------------------------------------------------
        if (! $this->db->tableExists('sites')) {
            $this->db->query(
                'CREATE TABLE `sites` (
                    `id_site` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                    `url` varchar(255) NOT NULL,
                    `status` varchar(20) NOT NULL DEFAULT \'pending\',
                    `note` varchar(255) DEFAULT NULL,
                    `processed_at` datetime DEFAULT NULL,
                    `created_at` datetime DEFAULT NULL,
                    `updated_at` datetime DEFAULT NULL,
                    PRIMARY KEY (`id_site`),
                    UNIQUE KEY `uq_sites_url` (`url`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
        }

        // -----------------------------------------------------------------
        // 2) emails
        // -----------------------------------------------------------------
        $this->addUniqueIfMissing('emails', 'uq_site_email', ['site_id', 'email']);
        $this->addIndexIfMissing('emails', 'idx_emails_site', ['site_id']);
        $this->addFkIfMissing(
            'emails', 'fk_emails_site',
            'FOREIGN KEY (`site_id`) REFERENCES `sites` (`id_site`) ON DELETE CASCADE'
        );

        // -----------------------------------------------------------------
        // 3) extract_jobs
        // -----------------------------------------------------------------
        $this->addIndexIfMissing('extract_jobs', 'status', ['status']);

        // -----------------------------------------------------------------
        // 4) extract_job_batches
        // -----------------------------------------------------------------
        $this->addUniqueIfMissing('extract_job_batches', 'uq_job_batch', ['job_id', 'batch_no']);
        $this->dropIndexIfExists('extract_job_batches', 'job_id');
        $this->addFkIfMissing(
            'extract_job_batches', 'fk_batch_job',
            'FOREIGN KEY (`job_id`) REFERENCES `extract_jobs` (`id_extract_job`) ON DELETE CASCADE ON UPDATE CASCADE'
        );

        // -----------------------------------------------------------------
        // 5) extract_job_items
        // -----------------------------------------------------------------
        $this->addUniqueIfMissing('extract_job_items', 'uq_job_pos', ['job_id', 'pos']);
        $this->addIndexIfMissing('extract_job_items', 'idx_job_batch', ['job_id', 'batch_no']);
        $this->addIndexIfMissing('extract_job_items', 'idx_perusahaan', ['id_perusahaan']);
        $this->addIndexIfMissing('extract_job_items', 'idx_processed', ['processed_at']);
        $this->dropIndexIfExists('extract_job_items', 'job_id');
        $this->dropIndexIfExists('extract_job_items', 'id_perusahaan');
        $this->addFkIfMissing(
            'extract_job_items', 'fk_item_job',
            'FOREIGN KEY (`job_id`) REFERENCES `extract_jobs` (`id_extract_job`) ON DELETE CASCADE ON UPDATE CASCADE'
        );
        $this->addFkIfMissing(
            'extract_job_items', 'fk_item_perusahaan',
            'FOREIGN KEY (`id_perusahaan`) REFERENCES `tb_perusahaan` (`id_perusahaan`) ON DELETE CASCADE ON UPDATE CASCADE'
        );

        // -----------------------------------------------------------------
        // 6) kontak_ekstraksi: id_perusahaan jadi UNIQUE (nama index tetap), tambah KEY status
        // -----------------------------------------------------------------
        if ($this->indexExists('kontak_ekstraksi', 'id_perusahaan')
            && $this->indexIsUnique('kontak_ekstraksi', 'id_perusahaan') === false) {
            $this->db->query('ALTER TABLE `kontak_ekstraksi` DROP INDEX `id_perusahaan`');
        }
        $this->addUniqueIfMissing('kontak_ekstraksi', 'id_perusahaan', ['id_perusahaan']);
        $this->addIndexIfMissing('kontak_ekstraksi', 'status', ['status']);

        // -----------------------------------------------------------------
        // 7) penerima_kampanye
        // -----------------------------------------------------------------
        $this->addIndexIfMissing('penerima_kampanye', 'idx_perusahaan', ['id_perusahaan']);
        $this->dropIndexIfExists('penerima_kampanye', 'idx_penerima_perusahaan');
        $this->addFkIfMissing(
            'penerima_kampanye', 'fk_penerima_perusahaan',
            'FOREIGN KEY (`id_perusahaan`) REFERENCES `tb_perusahaan` (`id_perusahaan`) ON DELETE SET NULL ON UPDATE CASCADE'
        );
    }

    public function down()
    {
        // 7) penerima_kampanye
        $this->dropFkIfExists('penerima_kampanye', 'fk_penerima_perusahaan');
        $this->addIndexIfMissing('penerima_kampanye', 'idx_penerima_perusahaan', ['id_perusahaan']);
        $this->dropIndexIfExists('penerima_kampanye', 'idx_perusahaan');

        // 6) kontak_ekstraksi
        $this->dropIndexIfExists('kontak_ekstraksi', 'status');
        $this->dropIndexIfExists('kontak_ekstraksi', 'id_perusahaan');
        $this->addIndexIfMissing('kontak_ekstraksi', 'id_perusahaan', ['id_perusahaan']);

        // 5) extract_job_items
        $this->dropFkIfExists('extract_job_items', 'fk_item_perusahaan');
        $this->dropFkIfExists('extract_job_items', 'fk_item_job');
        $this->addIndexIfMissing('extract_job_items', 'job_id', ['job_id']);
        $this->addIndexIfMissing('extract_job_items', 'id_perusahaan', ['id_perusahaan']);
        $this->dropIndexIfExists('extract_job_items', 'idx_processed');
        $this->dropIndexIfExists('extract_job_items', 'idx_perusahaan');
        $this->dropIndexIfExists('extract_job_items', 'idx_job_batch');
        $this->dropIndexIfExists('extract_job_items', 'uq_job_pos');

        // 4) extract_job_batches
        $this->dropFkIfExists('extract_job_batches', 'fk_batch_job');
        $this->addIndexIfMissing('extract_job_batches', 'job_id', ['job_id']);
        $this->dropIndexIfExists('extract_job_batches', 'uq_job_batch');

        // 3) extract_jobs
        $this->dropIndexIfExists('extract_jobs', 'status');

        // 2) emails
        $this->dropFkIfExists('emails', 'fk_emails_site');
        $this->dropIndexIfExists('emails', 'idx_emails_site');
        $this->dropIndexIfExists('emails', 'uq_site_email');

        // 1) sites (semua data di tabel ini akan hilang)
        $this->db->query('DROP TABLE IF EXISTS `sites`');
    }

    // =====================================================================
    // Helper
    // =====================================================================

    private function cols(array $columns): string
    {
        return implode(', ', array_map(static fn ($c) => "`{$c}`", $columns));
    }

    private function addIndexIfMissing(string $table, string $index, array $columns): void
    {
        if (! $this->indexExists($table, $index)) {
            $this->db->query("ALTER TABLE `{$table}` ADD KEY `{$index}` (" . $this->cols($columns) . ')');
        }
    }

    private function addUniqueIfMissing(string $table, string $index, array $columns): void
    {
        if (! $this->indexExists($table, $index)) {
            $this->db->query("ALTER TABLE `{$table}` ADD UNIQUE KEY `{$index}` (" . $this->cols($columns) . ')');
        }
    }

    private function dropIndexIfExists(string $table, string $index): void
    {
        if ($this->indexExists($table, $index)) {
            $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
        }
    }

    private function addFkIfMissing(string $table, string $constraint, string $definition): void
    {
        if (! $this->fkExists($table, $constraint)) {
            $this->db->query("ALTER TABLE `{$table}` ADD CONSTRAINT `{$constraint}` {$definition}");
        }
    }

    private function dropFkIfExists(string $table, string $constraint): void
    {
        if ($this->fkExists($table, $constraint)) {
            $this->db->query("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraint}`");
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        return (bool) $this->db->query(
            'SELECT 1
               FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
                AND INDEX_NAME = ?
              LIMIT 1',
            [$table, $index]
        )->getRow();
    }

    private function indexIsUnique(string $table, string $index): bool
    {
        $row = $this->db->query(
            'SELECT NON_UNIQUE
               FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
                AND INDEX_NAME = ?
              LIMIT 1',
            [$table, $index]
        )->getRow();

        return $row !== null && (int) $row->NON_UNIQUE === 0;
    }

    private function fkExists(string $table, string $constraint): bool
    {
        return (bool) $this->db->query(
            'SELECT 1
               FROM information_schema.TABLE_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
                AND CONSTRAINT_NAME = ?
                AND CONSTRAINT_TYPE = \'FOREIGN KEY\'
              LIMIT 1',
            [$table, $constraint]
        )->getRow();
    }
}