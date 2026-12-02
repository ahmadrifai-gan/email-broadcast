<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class BuatTabelPerusahaan extends Migration
{
    public function up(): void
    {
        // 1. Tabel Master (Harus dibuat pertama)
        $this->buatTabelPerusahaan();
        
        // 2. Tabel Relasi (Bergantung pada tb_perusahaan)
        $this->buatTabelWebsitePerusahaan();
        $this->buatTabelEmailPerusahaan();
        $this->buatTabelKontakPerusahaan();
        $this->buatTabelHistoryEkspor();
    }

    public function down(): void
    {
        // No-op: Tidak menghapus data agar aman
    }

    private function buatTabelPerusahaan(): void
    {
        if ($this->db->tableExists('tb_perusahaan')) {
            return;
        }

        $this->db->query("
            CREATE TABLE `tb_perusahaan` (
                `id_perusahaan` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `nomor_excel` VARCHAR(50) DEFAULT NULL,
                `kategori_id` INT(11) UNSIGNED DEFAULT NULL,
                `nama` VARCHAR(150) DEFAULT NULL,
                `nama_perusahaan` VARCHAR(150) DEFAULT NULL,
                `email` VARCHAR(254) DEFAULT NULL,
                `kota_kabupaten` VARCHAR(100) DEFAULT NULL,
                `no_hp` VARCHAR(20) DEFAULT NULL,
                `website` VARCHAR(255) DEFAULT NULL,
                `last_check` DATETIME DEFAULT NULL,
                `provinsi` VARCHAR(100) DEFAULT NULL,
                `produk_perusahaan` TEXT DEFAULT NULL,
                `sumber_data` VARCHAR(150) DEFAULT NULL,
                `catatan` TEXT DEFAULT NULL,
                `jumlah_tidak_terkirim` INT(11) UNSIGNED DEFAULT 0,
                `main_categories` VARCHAR(255) DEFAULT NULL,
                `sub_categories` VARCHAR(255) DEFAULT NULL,
                `company_profile` TEXT DEFAULT NULL,
                `link_catalog` TEXT DEFAULT NULL,
                `produk_yang_dijual_auto` TEXT DEFAULT NULL,
                `status_analisis` ENUM('belum_dianalisis','sukses','gagal','manual') NOT NULL DEFAULT 'belum_dianalisis',
                `terakhir_dianalisis` DATETIME DEFAULT NULL,
                `dibuat_pada` DATETIME DEFAULT NULL,
                `diperbarui_pada` DATETIME DEFAULT NULL,
                `keyword` VARCHAR(255) DEFAULT NULL,
                `alamat` VARCHAR(500) DEFAULT NULL,
                `nomor` VARCHAR(50) DEFAULT NULL,
                `maps_url` VARCHAR(1000) DEFAULT NULL,
                `wa_status` VARCHAR(20) DEFAULT NULL,
                `wa_checked_at` DATETIME DEFAULT NULL,
                `website_status` VARCHAR(20) DEFAULT NULL,
                `website_checked_at` DATETIME DEFAULT NULL,
                `unique_hash` CHAR(64) DEFAULT NULL,
                `created_at` DATETIME DEFAULT NULL,
                `updated_at` DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_perusahaan`),
                UNIQUE KEY `alamat_email` (`email`),
                KEY `fk_perusahaan_kategori` (`kategori_id`),
                KEY `idx_perusahaan_last_check` (`last_check`),
                CONSTRAINT `fk_perusahaan_kategori` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id_kategori`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    private function buatTabelWebsitePerusahaan(): void
    {
        if ($this->db->tableExists('tb_website_perusahaan')) {
            return;
        }

        $this->db->query("
            CREATE TABLE `tb_website_perusahaan` (
                `id_website` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_perusahaan` INT(10) UNSIGNED NOT NULL,
                `url` VARCHAR(500) NOT NULL,
                `host` VARCHAR(190) NOT NULL COMMENT 'tanpa www., huruf kecil',
                `label` VARCHAR(100) DEFAULT NULL,
                `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
                `last_check` DATETIME DEFAULT NULL,
                `created_at` DATETIME DEFAULT NULL,
                `updated_at` DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_website`),
                UNIQUE KEY `uq_perusahaan_host` (`id_perusahaan`,`host`),
                KEY `idx_website_last_check` (`last_check`),
                CONSTRAINT `fk_website_perusahaan` FOREIGN KEY (`id_perusahaan`) REFERENCES `tb_perusahaan` (`id_perusahaan`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    private function buatTabelEmailPerusahaan(): void
    {
        if ($this->db->tableExists('tb_email_perusahaan')) {
            return;
        }

        $this->db->query("
            CREATE TABLE `tb_email_perusahaan` (
                `id_email` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_perusahaan` INT(10) UNSIGNED NOT NULL,
                `email` VARCHAR(150) NOT NULL,
                `label` VARCHAR(255) DEFAULT NULL,
                `sumber_url` VARCHAR(500) DEFAULT NULL,
                `dipakai` TINYINT(1) NOT NULL DEFAULT 0,
                `last_check` DATETIME DEFAULT NULL,
                `created_at` DATETIME DEFAULT NULL,
                `updated_at` DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_email`),
                UNIQUE KEY `uq_perusahaan_email` (`id_perusahaan`,`email`),
                KEY `dipakai` (`dipakai`),
                KEY `idx_hasil_last_check` (`last_check`),
                CONSTRAINT `fk_email_perusahaan` FOREIGN KEY (`id_perusahaan`) REFERENCES `tb_perusahaan` (`id_perusahaan`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    private function buatTabelKontakPerusahaan(): void
    {
        if ($this->db->tableExists('tb_kontak_perusahaan')) {
            return;
        }

        $this->db->query("
            CREATE TABLE `tb_kontak_perusahaan` (
                `id_kontak` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_perusahaan` INT(10) UNSIGNED NOT NULL,
                `nomor` VARCHAR(30) NOT NULL COMMENT 'format tampilan, mis. +62 812-3456-7890',
                `nomor_normal` VARCHAR(20) NOT NULL COMMENT 'hanya angka, awalan 62, mis. 6281234567890',
                `label` VARCHAR(100) DEFAULT NULL,
                `sumber_url` VARCHAR(500) DEFAULT NULL,
                `dipakai` TINYINT(1) NOT NULL DEFAULT 0,
                `last_check` DATETIME DEFAULT NULL,
                `created_at` DATETIME DEFAULT NULL,
                `updated_at` DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_kontak`),
                UNIQUE KEY `uq_perusahaan_nomor` (`id_perusahaan`,`nomor_normal`),
                KEY `idx_telepon_last_check` (`last_check`),
                CONSTRAINT `fk_kontak_perusahaan` FOREIGN KEY (`id_perusahaan`) REFERENCES `tb_perusahaan` (`id_perusahaan`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    private function buatTabelHistoryEkspor(): void
    {
        if ($this->db->tableExists('tb_history_ekspor')) {
            return;
        }

        $this->db->query("
            CREATE TABLE `tb_history_ekspor` (
                `id_history` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_perusahaan` INT(10) UNSIGNED NOT NULL,
                `tahun` SMALLINT(5) UNSIGNED NOT NULL,
                `produk` VARCHAR(255) DEFAULT NULL,
                `negara_tujuan` VARCHAR(150) DEFAULT NULL,
                `jenis_ekspor` VARCHAR(255) DEFAULT NULL,
                `kuantitas` VARCHAR(255) DEFAULT NULL,
                `nilai_ekspor_usd` DECIMAL(15,2) DEFAULT NULL,
                `nilai_ekspor_asli` VARCHAR(100) DEFAULT NULL,
                `catatan` VARCHAR(255) DEFAULT NULL,
                `created_at` DATETIME DEFAULT NULL,
                PRIMARY KEY (`id_history`),
                KEY `id_perusahaan_tahun` (`id_perusahaan`,`tahun`),
                CONSTRAINT `fk_history_perusahaan` FOREIGN KEY (`id_perusahaan`) REFERENCES `tb_perusahaan` (`id_perusahaan`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }
}