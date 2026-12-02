<?php

namespace App\Models;

use App\Libraries\ContactStore;
use App\Libraries\EmailExtractor;
use CodeIgniter\Model;

/**
 * Tabel WEBSITE milik perusahaan (one-to-many): tb_website_perusahaan.
 * Satu perusahaan (tb_perusahaan) bisa punya banyak website; satu di antaranya "utama".
 *
 * Kesalahan validasi dilempar sebagai \InvalidArgumentException
 * (pesannya aman ditampilkan ke pengguna).
 */
class DataWebsiteModel extends Model
{
    protected $table         = 'tb_website_perusahaan';
    protected $primaryKey    = 'id_website';
    protected $returnType    = 'array';
    protected $useTimestamps = true;          // created_at & updated_at
    protected $allowedFields = ['id_perusahaan', 'url', 'host', 'label', 'is_primary', 'last_check'];

    private const LIMIT = 5000;

    /* ---------------------------- READ ---------------------------- */

    public function daftar(int $kontakId = 0): array
    {
        $b = $this->db->table('tb_website_perusahaan t')
            ->select('t.*, t.id_website, k.nama AS nama_kontak, k.nama_perusahaan')
            ->join('tb_perusahaan k', 'k.id_perusahaan = t.id_perusahaan');
        if ($kontakId > 0) {
            $b->where('t.id_perusahaan', $kontakId);
        }
        return $b->orderBy('t.id_website', 'DESC')->limit(self::LIMIT)->get()->getResultArray();
    }

    /* --------------------------- CREATE --------------------------- */

    public function tambah(array $in): array
    {
        $kontakId = (int) ($in['id_perusahaan'] ?? $in['kontak_id'] ?? 0);
        $this->pastikanKontak($kontakId);

        $data = $this->bersihkan($in);
        $this->pastikanUnik($kontakId, $data['host'], 0);

        // website pertama otomatis jadi utama
        $ada = $this->db->table('tb_website_perusahaan')->where('id_perusahaan', $kontakId)->countAllResults();
        if ($ada === 0) {
            $data['is_primary'] = 1;
        }
        if (! empty($data['is_primary'])) {
            $this->db->table('tb_website_perusahaan')->where('id_perusahaan', $kontakId)->update(['is_primary' => 0]);
        }

        $data['id_perusahaan'] = $kontakId;

        $id = $this->insert($data, true);
        if (! $id) {
            throw new \RuntimeException('Gagal menyimpan website');
        }
        return $this->find($id) ?? [];
    }

    /* --------------------------- UPDATE --------------------------- */

    public function ubah(int $id, array $in): array
    {
        $row = $this->find($id);
        if (! $row) {
            throw new \InvalidArgumentException('Website tidak ditemukan');
        }
        $kontakId = (int) $row['id_perusahaan'];

        $data = $this->bersihkan($in);
        $this->pastikanUnik($kontakId, $data['host'], $id);

        if (! empty($data['is_primary'])) {
            $this->db->table('tb_website_perusahaan')->where('id_perusahaan', $kontakId)->where('id_website !=', $id)->update(['is_primary' => 0]);
        } elseif ((int) $row['is_primary'] === 1) {
            // status utama tidak bisa dilepas begitu saja: jadikan website LAIN sebagai utama untuk memindahkannya
            $data['is_primary'] = 1;
        }

        $this->update($id, $data);
        return $this->find($id) ?? [];
    }

    /* --------------------------- DELETE --------------------------- */

    public function hapusData(int $id): bool
    {
        $row = $this->find($id);
        if (! $row) {
            return false;
        }
        $this->delete($id);

        // website utama dihapus -> website tertua yang tersisa jadi utama
        if ((int) $row['is_primary'] === 1) {
            $next = $this->db->table('tb_website_perusahaan')->select('id_website')
                ->where('id_perusahaan', (int) $row['id_perusahaan'])->orderBy('id_website', 'ASC')->get(1)->getRowArray();
            if ($next) {
                $this->db->table('tb_website_perusahaan')->where('id_website', (int) $next['id_website'])->update(['is_primary' => 1]);
            }
        }
        return true;
    }

    /* ------------------------- VALIDASI --------------------------- */

    private function bersihkan(array $in): array
    {
        $url = EmailExtractor::normalizeWebsite((string) ($in['url'] ?? ''));
        if ($url === null) {
            throw new \InvalidArgumentException('Alamat website tidak valid, mis. https://contoh.co.id');
        }
        $host = ContactStore::hostOf($url);
        if ($host === '' || strlen($host) > 190) {
            throw new \InvalidArgumentException('Alamat website tidak valid');
        }
        $label = trim((string) ($in['label'] ?? ''));

        return [
            'url'        => mb_substr($url, 0, 500),
            'host'       => $host,
            'label'      => $label !== '' ? mb_substr($label, 0, 100) : null,
            'is_primary' => ! empty($in['is_primary']) ? 1 : 0,
        ];
    }

    private function pastikanKontak(int $kontakId): void
    {
        if ($kontakId <= 0 || $this->db->table('tb_perusahaan')->where('id_perusahaan', $kontakId)->countAllResults() < 1) {
            throw new \InvalidArgumentException('Perusahaan belum dipilih atau tidak ditemukan');
        }
    }

    private function pastikanUnik(int $kontakId, string $host, int $exceptId): void
    {
        $b = $this->db->table('tb_website_perusahaan')->where('id_perusahaan', $kontakId)->where('host', $host);
        if ($exceptId > 0) {
            $b->where('id_website !=', $exceptId);
        }
        if ($b->countAllResults() > 0) {
            throw new \InvalidArgumentException('Website ini sudah ada di perusahaan tersebut');
        }
    }
}