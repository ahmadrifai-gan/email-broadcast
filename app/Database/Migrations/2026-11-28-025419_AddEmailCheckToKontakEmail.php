<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddEmailCheckToKontakEmail extends Migration
{
    public function up()
    {
        $this->forge->addColumn('', [
            'status_email' => [
                'type'       => 'VARCHAR',
                'constraint' => '20',
                'null'       => true,
                'after'      => 'email',
            ],
            'detail_email' => [
                'type' => 'TEXT',
                'null' => true,
                'after'      => 'status_email',
            ],
            'email_dicek_pada' => [
                'type' => 'DATETIME',
                'null' => true,
                'after'      => 'detail_email',
            ],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('tb_perusahaan, tb_email_perusahaan', ['status_email', 'detail_email', 'email_dicek_pada']);
    }
}