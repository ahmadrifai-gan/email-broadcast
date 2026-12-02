<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class TambahKolomDiTbPerusahaan extends Migration
{
 public function up()
    {
        $fields = [
            'job_id' => [
                'type'    => 'INT',
                'null'    => false,
            ],
            'alamat_lemgkap' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => false,
            ],
            'media_sosial' => [
                'type'       => 'VARCHAR',
                'constraint' => 255,
                'null'       => false,
            ],
            'kantor_pusat' => [
                'type' => 'TEXT',
                'null' => false,
            ],
        ];

        // Lewati kolom yang sudah ada (tabel lokalmu dibuat manual)
        foreach ($fields as $name => $def) {
            if (! $this->db->fieldExists($name, 'tb_perusahaan')) {
                $this->forge->addColumn('tb_perusahaan', [$name => $def]);
            }
        }

        // Foreign key job_id -> scrapping_jobs.id_job
        $this->db->query('
            ALTER TABLE tb_perusahaan
            ADD CONSTRAINT fk_perusahaan_job
            FOREIGN KEY (job_id) REFERENCES scrapping_jobs(id_job)
            ON DELETE CASCADE ON UPDATE CASCADE
        ');
    }

    public function down()
    {
        $this->db->query('ALTER TABLE tb_perusahaan DROP FOREIGN KEY fk_perusahaan_job');
        $this->forge->dropColumn('tb_perusahaan', ['job_id', 'alamat_lemgkap', 'media_sosial', 'kantor_pusat']);
    }
}
