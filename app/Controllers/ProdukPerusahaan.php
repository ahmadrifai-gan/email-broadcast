<?php

namespace App\Controllers;

use App\Models\ProdukPerusahaanModel;

class ProdukPerusahaan extends BaseController
{
    protected $model;

    public function __construct()
    {
        $this->model = new ProdukPerusahaanModel();
    }

    public function index()
    {
        $data = [
            'title'  => 'Produk Perusahaan',
            'produk' => $this->model->orderBy('id_produk_perusahaan', 'DESC')->findAll(),
        ];

        return view('data_kontak/produk_perusahaan/index', $data);
    }

    public function create()
    {
        return view('data_kontak/produk_perusahaan/form', [
            'title'  => 'Tambah Produk Perusahaan',
            'action' => base_url('produk-perusahaan/store'),
            'produk' => null,
        ]);
    }

    public function store()
    {
        if (! $this->validate($this->model->validationRules, $this->model->validationMessages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $now = date('Y-m-d H:i:s');
        $this->model->insert([
            'id_perusahaan'   => $this->request->getPost('id_perusahaan'),
            'nama_produk'     => $this->request->getPost('nama_produk'),
            'deskripsi'       => $this->request->getPost('deskripsi'),
            'kategori'        => $this->request->getPost('kategori'),
            'satuan'          => $this->request->getPost('satuan'),
            'harga'           => $this->request->getPost('harga') ?: 0,
            'stok'            => $this->request->getPost('stok') ?: 0,
            'status'          => $this->request->getPost('status') ?: 'aktif',
            'dibuat_pada'     => $now,
            'diperbarui_pada' => $now,
        ]);

        return redirect()->to('produk-perusahaan')->with('success', 'Produk berhasil ditambahkan.');
    }

    public function edit($id)
    {
        $produk = $this->model->find($id);
        if (! $produk) {
            return redirect()->to('produk-perusahaan')->with('error', 'Data tidak ditemukan.');
        }

        return view('data_kontak/produk_perusahaan/form', [
            'title'  => 'Edit Produk Perusahaan',
            'action' => base_url('produk-perusahaan/update/' . $id),
            'produk' => $produk,
        ]);
    }

    public function update($id)
    {
        if (! $this->model->find($id)) {
            return redirect()->to('produk-perusahaan')->with('error', 'Data tidak ditemukan.');
        }

        if (! $this->validate($this->model->validationRules, $this->model->validationMessages)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $this->model->update($id, [
            'id_perusahaan'   => $this->request->getPost('id_perusahaan'),
            'nama_produk'     => $this->request->getPost('nama_produk'),
            'deskripsi'       => $this->request->getPost('deskripsi'),
            'kategori'        => $this->request->getPost('kategori'),
            'satuan'          => $this->request->getPost('satuan'),
            'harga'           => $this->request->getPost('harga') ?: 0,
            'stok'            => $this->request->getPost('stok') ?: 0,
            'status'          => $this->request->getPost('status') ?: 'aktif',
            'diperbarui_pada' => date('Y-m-d H:i:s'),
        ]);

        return redirect()->to('produk-perusahaan')->with('success', 'Produk berhasil diperbarui.');
    }

    public function delete($id)
    {
        if (! $this->model->find($id)) {
            return redirect()->to('produk-perusahaan')->with('error', 'Data tidak ditemukan.');
        }

        $this->model->delete($id);
        return redirect()->to('produk-perusahaan')->with('success', 'Produk berhasil dihapus.');
    }
}