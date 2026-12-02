<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Menyamakan struktur kolom database `email_lama` dengan `email_baru`.
 *
 * Perubahan:
 *  1. extract_jobs               : rate_min & rate_max -> NULL-able (DEFAULT tetap)
 *  2. penerima_kampanye          : hapus kolom kontak_email_id (+ index & FK)
 *  3. template_email             : PK id -> id_template_email
 *  4. smtp_settings              : PK id -> id_smtp_setting
 *  5. rekomendasi_template       : PK id -> id_rekomendasi_template
 *  6. riwayat_pengiriman_email   : PK id -> id_riwayat_pengiriman_email
 *  + FK yang mengarah ke PK yang diganti namanya dibuat ulang.
 *
 * Simpan di: app/Database/Migrations/
 * Jalankan : php spark migrate
 * Rollback : php spark migrate:rollback
 *
 * CATATAN: BACKUP database dulu. DDL di MySQL/MariaDB auto-commit,
 * jadi jika gagal di tengah jalan, perubahan sebelumnya tidak otomatis dibatalkan.
 * Migration ini dibuat idempotent (aman dijalankan ulang) dengan pengecekan
 * keberadaan kolom / index / foreign key.
 */
class SesuaikanKolomDenganEmailBaru extends Migration
{
    public function up()
    {
        // -----------------------------------------------------------------
        // 1) Lepas foreign key yang terkait kolom yang akan diubah/dihapus
        // -----------------------------------------------------------------
        $this->dropFkIfExists('kampanye_email', 'kampanye_email_smtp_fk');
        $this->dropFkIfExists('kampanye_email', 'kampanye_email_template_email_id_foreign');
        $this->dropFkIfExists('pemeriksaan_template', 'pemeriksaan_template_template_email_id_foreign');
        $this->dropFkIfExists('penerima_kampanye', 'penerima_kampanye_kontak_email_id_foreign');

        // -----------------------------------------------------------------
        // 2) penerima_kampanye: hapus kolom kontak_email_id (+ index-nya)
        // -----------------------------------------------------------------
        $this->dropIndexIfExists('penerima_kampanye', 'kontak_email_id');
        if ($this->db->fieldExists('kontak_email_id', 'penerima_kampanye')) {
            $this->db->query('ALTER TABLE `penerima_kampanye` DROP COLUMN `kontak_email_id`');
        }

        // -----------------------------------------------------------------
        // 3) extract_jobs: rate_min & rate_max jadi boleh NULL
        // -----------------------------------------------------------------
        $this->db->query(
            'ALTER TABLE `extract_jobs`
                MODIFY `rate_min` decimal(8,2) DEFAULT 1.00,
                MODIFY `rate_max` decimal(8,2) DEFAULT 5.00'
        );

        // -----------------------------------------------------------------
        // 4) Ganti nama primary key
        // -----------------------------------------------------------------
        $this->renameColumnIfExists(
            'template_email', 'id', 'id_template_email',
            'int(10) UNSIGNED NOT NULL AUTO_INCREMENT'
        );
        $this->renameColumnIfExists(
            'smtp_settings', 'id', 'id_smtp_setting',
            'int(10) UNSIGNED NOT NULL AUTO_INCREMENT'
        );
        $this->renameColumnIfExists(
            'rekomendasi_template', 'id', 'id_rekomendasi_template',
            'int(10) UNSIGNED NOT NULL AUTO_INCREMENT'
        );
        $this->renameColumnIfExists(
            'riwayat_pengiriman_email', 'id', 'id_riwayat_pengiriman_email',
            'bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT'
        );

        // -----------------------------------------------------------------
        // 5) Pasang kembali foreign key -> mengarah ke nama PK yang baru
        // -----------------------------------------------------------------
        $this->db->query(
            'ALTER TABLE `kampanye_email`
                ADD CONSTRAINT `kampanye_email_smtp_fk`
                    FOREIGN KEY (`smtp_setting_id`) REFERENCES `smtp_settings` (`id_smtp_setting`)
                    ON DELETE SET NULL ON UPDATE CASCADE,
                ADD CONSTRAINT `kampanye_email_template_email_id_foreign`
                    FOREIGN KEY (`template_email_id`) REFERENCES `template_email` (`id_template_email`)
                    ON UPDATE CASCADE'
        );

        $this->db->query(
            'ALTER TABLE `pemeriksaan_template`
                ADD CONSTRAINT `pemeriksaan_template_template_email_id_foreign`
                    FOREIGN KEY (`template_email_id`) REFERENCES `template_email` (`id_template_email`)
                    ON DELETE CASCADE ON UPDATE CASCADE'
        );
    }

    public function down()
    {
        // -----------------------------------------------------------------
        // 1) Lepas foreign key yang mengarah ke PK baru
        // -----------------------------------------------------------------
        $this->dropFkIfExists('kampanye_email', 'kampanye_email_smtp_fk');
        $this->dropFkIfExists('kampanye_email', 'kampanye_email_template_email_id_foreign');
        $this->dropFkIfExists('pemeriksaan_template', 'pemeriksaan_template_template_email_id_foreign');

        // -----------------------------------------------------------------
        // 2) Kembalikan nama primary key
        // -----------------------------------------------------------------
        $this->renameColumnIfExists(
            'riwayat_pengiriman_email', 'id_riwayat_pengiriman_email', 'id',
            'bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT'
        );
        $this->renameColumnIfExists(
            'rekomendasi_template', 'id_rekomendasi_template', 'id',
            'int(10) UNSIGNED NOT NULL AUTO_INCREMENT'
        );
        $this->renameColumnIfExists(
            'smtp_settings', 'id_smtp_setting', 'id',
            'int(10) UNSIGNED NOT NULL AUTO_INCREMENT'
        );
        $this->renameColumnIfExists(
            'template_email', 'id_template_email', 'id',
            'int(10) UNSIGNED NOT NULL AUTO_INCREMENT'
        );

        // -----------------------------------------------------------------
        // 3) extract_jobs: kembalikan ke NOT NULL
        // -----------------------------------------------------------------
        $this->db->query('UPDATE `extract_jobs` SET `rate_min` = 1.00 WHERE `rate_min` IS NULL');
        $this->db->query('UPDATE `extract_jobs` SET `rate_max` = 5.00 WHERE `rate_max` IS NULL');
        $this->db->query(
            'ALTER TABLE `extract_jobs`
                MODIFY `rate_min` decimal(8,2) NOT NULL DEFAULT 1.00,
                MODIFY `rate_max` decimal(8,2) NOT NULL DEFAULT 5.00'
        );

        // -----------------------------------------------------------------
        // 4) penerima_kampanye: kembalikan kolom kontak_email_id + index + FK
        //    (FK hanya dibuat jika tabel kontak_email masih ada)
        // -----------------------------------------------------------------
        if (! $this->db->fieldExists('kontak_email_id', 'penerima_kampanye')) {
            $this->db->query(
                'ALTER TABLE `penerima_kampanye`
                    ADD COLUMN `kontak_email_id` int(10) UNSIGNED DEFAULT NULL AFTER `kampanye_email_id`'
            );
        }
        if (! $this->indexExists('penerima_kampanye', 'kontak_email_id')) {
            $this->db->query('ALTER TABLE `penerima_kampanye` ADD KEY `kontak_email_id` (`kontak_email_id`)');
        }
        if ($this->db->tableExists('kontak_email')) {
            $this->db->query(
                'ALTER TABLE `penerima_kampanye`
                    ADD CONSTRAINT `penerima_kampanye_kontak_email_id_foreign`
                        FOREIGN KEY (`kontak_email_id`) REFERENCES `kontak_email` (`id`)
                        ON DELETE SET NULL ON UPDATE CASCADE'
            );
        }

        // -----------------------------------------------------------------
        // 5) Pasang kembali foreign key lama (mengarah ke `id`)
        // -----------------------------------------------------------------
        $this->db->query(
            'ALTER TABLE `kampanye_email`
                ADD CONSTRAINT `kampanye_email_smtp_fk`
                    FOREIGN KEY (`smtp_setting_id`) REFERENCES `smtp_settings` (`id`)
                    ON DELETE SET NULL ON UPDATE CASCADE,
                ADD CONSTRAINT `kampanye_email_template_email_id_foreign`
                    FOREIGN KEY (`template_email_id`) REFERENCES `template_email` (`id`)
                    ON UPDATE CASCADE'
        );

        $this->db->query(
            'ALTER TABLE `pemeriksaan_template`
                ADD CONSTRAINT `pemeriksaan_template_template_email_id_foreign`
                    FOREIGN KEY (`template_email_id`) REFERENCES `template_email` (`id`)
                    ON DELETE CASCADE ON UPDATE CASCADE'
        );
    }

    // =====================================================================
    // Helper
    // =====================================================================

    /** Ganti nama kolom (CHANGE) hanya jika kolom lama ada dan kolom baru belum ada. */
    private function renameColumnIfExists(string $table, string $old, string $new, string $definition): void
    {
        if ($this->db->fieldExists($old, $table) && ! $this->db->fieldExists($new, $table)) {
            $this->db->query("ALTER TABLE `{$table}` CHANGE `{$old}` `{$new}` {$definition}");
        }
    }

    /** Hapus foreign key hanya jika ada. */
    private function dropFkIfExists(string $table, string $constraint): void
    {
        $row = $this->db->query(
            'SELECT CONSTRAINT_NAME
               FROM information_schema.TABLE_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
                AND CONSTRAINT_NAME = ?
                AND CONSTRAINT_TYPE = \'FOREIGN KEY\'',
            [$table, $constraint]
        )->getRow();

        if ($row) {
            $this->db->query("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraint}`");
        }
    }

    /** Hapus index hanya jika ada. */
    private function dropIndexIfExists(string $table, string $index): void
    {
        if ($this->indexExists($table, $index)) {
            $this->db->query("ALTER TABLE `{$table}` DROP INDEX `{$index}`");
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
}