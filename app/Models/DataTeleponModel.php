<?php

namespace App\Models;

use App\Libraries\ContactStore;
use CodeIgniter\Model;

/**
 * Tabel NO HP / TELEPON milik perusahaan (one-to-many): tb_kontak_perusahaan.
 * Satu perusahaan (tb_perusahaan) bisa punya banyak nomor.
 *
 * Kesalahan validasi dilempar sebagai \InvalidArgumentException
 * (pesannya aman ditampilkan ke pengguna).
 */
class DataTeleponModel extends Model
{
    protected $table         = 'tb_kontak_perusahaan';
    protected $primaryKey    = 'id_kontak';
    protected $returnType    = 'array';
    protected $useTimestamps = true;          // created_at & updated_at
    protected $allowedFields = ['id_perusahaan', 'nomor', 'nomor_normal', 'label', 'sumber_url', 'dipakai', 'last_check'];

    private const LIMIT = 5000;

    /* ---------------------------- READ ---------------------------- */

    public function daftar(int $kontakId = 0): array
    {
        $b = $this->db->table('tb_kontak_perusahaan t')
            ->select('t.*, t.id_kontak, k.nama AS nama_kontak, k.nama_perusahaan')
            ->join('tb_perusahaan k', 'k.id_perusahaan = t.id_perusahaan');
        if ($kontakId > 0) {
            $b->where('t.id_perusahaan', $kontakId);
        }
        return $b->orderBy('t.id_kontak', 'DESC')->limit(self::LIMIT)->get()->getResultArray();
    }

    /* --------------------------- CREATE --------------------------- */

    public function tambah(array $in): array
    {
        $kontakId = (int) ($in['id_perusahaan'] ?? $in['kontak_id'] ?? 0);
        $this->pastikanKontak($kontakId);

        $data = $this->bersihkan($in);
        $this->pastikanUnik($kontakId, $data['nomor_normal'], 0);

        $data['id_perusahaan'] = $kontakId;
        $data['dipakai']   = 0;

        $id = $this->insert($data, true);
        if (! $id) {
            throw new \RuntimeException('Gagal menyimpan nomor');
        }
        return $this->find($id) ?? [];
    }

    /* --------------------------- UPDATE --------------------------- */

    public function ubah(int $id, array $in): array
    {
        $row = $this->find($id);
        if (! $row) {
            throw new \InvalidArgumentException('Nomor tidak ditemukan');
        }

        $data = $this->bersihkan($in);
        $this->pastikanUnik((int) $row['id_perusahaan'], $data['nomor_normal'], $id);

        $this->update($id, $data);
        return $this->find($id) ?? [];
    }

    /* --------------------------- DELETE --------------------------- */

    public function hapusData(int $id): bool
    {
        if (! $this->find($id)) {
            return false;
        }
        return (bool) $this->delete($id);
    }

    /* ------------------------- VALIDASI --------------------------- */

    private function bersihkan(array $in): array
    {
        $n = ContactStore::normalizePhone((string) ($in['nomor'] ?? ''));
        if ($n === null) {
            throw new \InvalidArgumentException('Nomor tidak valid. Gunakan nomor Indonesia, mis. 0812-3456-7890 atau (021) 6914511');
        }
        $label = trim((string) ($in['label'] ?? ''));

        return [
            'nomor'        => $n[0],
            'nomor_normal' => $n[1],
            'label'        => $label !== '' ? mb_substr($label, 0, 100) : 'Manual',
        ];
    }

    private function pastikanKontak(int $kontakId): void
    {
        if ($kontakId <= 0 || $this->db->table('tb_perusahaan')->where('id_perusahaan', $kontakId)->countAllResults() < 1) {
            throw new \InvalidArgumentException('Perusahaan belum dipilih atau tidak ditemukan');
        }
    }

    private function pastikanUnik(int $kontakId, string $normal, int $exceptId): void
    {
        $b = $this->db->table('tb_kontak_perusahaan')->where('id_perusahaan', $kontakId)->where('nomor_normal', $normal);
        if ($exceptId > 0) {
            $b->where('id_kontak !=', $exceptId);
        }
        if ($b->countAllResults() > 0) {
            throw new \InvalidArgumentException('Nomor ini sudah ada di perusahaan tersebut');
        }
    }
}