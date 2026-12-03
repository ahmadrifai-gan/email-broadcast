<?php

namespace App\Controllers;

use App\Models\HistoryEksporModel;

class HistoryEkspor extends BaseController
{
    protected $model;

    public function __construct()
    {
        $this->model = new HistoryEksporModel();
    }

    public function index()
    {
        $data = [
            'title'  => 'History Ekspor',
            'ekspor' => $this->model->getAllData(),
        ];

        return view('data_kontak/history_ekspor/index', $data);
    }

    public function create()
    {
        return view('data_kontak/history_ekspor/form', [
            'title'  => 'Tambah History Ekspor',
            'action' => base_url('data-kontak/history-ekspor/store'),
            'ekspor' => null,
        ]);
    }

    public function store()
    {
        $input = $this->request->getPost();

        $data = [];
        foreach ($this->model->allowedFields as $field) {
            if (array_key_exists($field, $input)) {
                $data[$field] = $input[$field] === '' ? null : $input[$field];
            }
        }

        if (empty($data['id_perusahaan']) || empty($data['negara_tujuan'])) {
            return redirect()->back()->withInput()
                ->with('errors', [
                    'id_perusahaan' => 'Perusahaan wajib diisi.',
                    'negara_tujuan' => 'Negara tujuan wajib diisi.',
                ]);
        }

        $now = date('Y-m-d H:i:s');
        $data['dibuat_pada']     = $now;
        $data['diperbarui_pada'] = $now;

        $this->model->insert($data);

        return redirect()->to('data-kontak/history-ekspor')
            ->with('success', 'History ekspor berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $ekspor = $this->model->find($id);
        if (! $ekspor) {
            return redirect()->to('data-kontak/history-ekspor')
                ->with('error', 'Data tidak ditemukan.');
        }

        return view('data_kontak/history_ekspor/form', [
            'title'  => 'Edit History Ekspor',
            'action' => base_url('data-kontak/history-ekspor/update/' . $id),
            'ekspor' => $ekspor,
        ]);
    }

    public function update($id)
    {
        if (! $this->model->find($id)) {
            return redirect()->to('data-kontak/history-ekspor')
                ->with('error', 'Data tidak ditemukan.');
        }

        $input = $this->request->getPost();

        $data = [];
        foreach ($this->model->allowedFields as $field) {
            if (array_key_exists($field, $input)) {
                $data[$field] = $input[$field] === '' ? null : $input[$field];
            }
        }

        if (empty($data['id_perusahaan']) || empty($data['negara_tujuan'])) {
            return redirect()->back()->withInput()
                ->with('errors', [
                    'id_perusahaan' => 'Perusahaan wajib diisi.',
                    'negara_tujuan' => 'Negara tujuan wajib diisi.',
                ]);
        }

        $data['diperbarui_pada'] = date('Y-m-d H:i:s');

        $this->model->update($id, $data);

        return redirect()->to('data-kontak/history-ekspor')
            ->with('success', 'History ekspor berhasil diperbarui.');
    }

    public function delete($id)
    {
        if (! $this->model->find($id)) {
            return redirect()->to('data-kontak/history-ekspor')
                ->with('error', 'Data tidak ditemukan.');
        }

        $this->model->delete($id);
        return redirect()->to('data-kontak/history-ekspor')
            ->with('success', 'History ekspor berhasil dihapus.');
    }
}