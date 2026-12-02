<?php

namespace App\Controllers;

use App\Models\DataEmailModel;
use App\Models\KontakModel;
use CodeIgniter\Controller;

/**
 * CRUD Email milik kontak/perusahaan.
 *   GET  data-kontak/email                 halaman (?kontak=ID untuk menyaring satu perusahaan)
 *   GET  data-kontak/email/data            daftar data JSON (?id_perusahaan=ID)
 *   POST data-kontak/email/simpan          tambah
 *   POST data-kontak/email/perbarui/(:num) ubah
 *   POST data-kontak/email/hapus/(:num)    hapus
 */
class DataEmail extends Controller
{
    private DataEmailModel $model;

    public function __construct()
    {
        $this->model = new DataEmailModel();
    }

    /** Halaman daftar + form tambah/ubah/hapus. */
    public function index()
    {
        return view('data_kontak/email', [
            'kontakId' => (int) $this->request->getGet('kontak'),
            'opsi'     => (new KontakModel())->opsiKontak(),
        ]);
    }

    /** Data untuk tabel (JSON). */
    public function data()
    {
        try {
            return $this->response->setJSON($this->model->daftar((int) ($this->request->getGet('id_perusahaan') ?? $this->request->getGet('kontak_id'))));
        } catch (\Throwable $e) {
            return $this->gagal($e, 500);
        }
    }

    public function simpan()
    {
        try {
            return $this->response->setJSON(['ok' => true, 'data' => $this->model->tambah($this->input())]);
        } catch (\InvalidArgumentException $e) {
            return $this->gagal($e, 422);
        } catch (\Throwable $e) {
            return $this->gagal($e, 500);
        }
    }

    public function perbarui($id = 0)
    {
        try {
            return $this->response->setJSON(['ok' => true, 'data' => $this->model->ubah((int) $id, $this->input())]);
        } catch (\InvalidArgumentException $e) {
            return $this->gagal($e, 422);
        } catch (\Throwable $e) {
            return $this->gagal($e, 500);
        }
    }

    public function hapus($id = 0)
    {
        try {
            if (! $this->model->hapusData((int) $id)) {
                return $this->response->setStatusCode(404)->setJSON(['error' => 'Data tidak ditemukan']);
            }
            return $this->response->setJSON(['ok' => true]);
        } catch (\Throwable $e) {
            return $this->gagal($e, 500);
        }
    }

    /** Body JSON, atau form biasa sebagai cadangan. */
    private function input(): array
    {
        $json = $this->request->getJSON(true);
        return is_array($json) && $json ? $json : (array) $this->request->getPost();
    }

    private function gagal(\Throwable $e, int $code)
    {
        $msg = $code === 422 ? $e->getMessage() : 'Terjadi kesalahan: ' . $e->getMessage();
        return $this->response->setStatusCode($code)->setJSON(['error' => $msg]);
    }
}