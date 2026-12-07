<?php

namespace App\Libraries;

use Config\Database;

/**
 * Simpan di: app/Libraries/PerusahaanSync.php
 *
 * SATU-SATUNYA pintu untuk mengisi tabel anak perusahaan:
 *   tb_email_perusahaan, tb_kontak_perusahaan, tb_website_perusahaan, tb_produk_perusahaan
 * lalu mengisi ringkasan di tb_perusahaan (email, no_hp, website, produk_yang_dijual_auto)
 * dari tabel-tabel anak itu.
 *
 * Dipakai oleh keempat jalur insert: Manual, Excel Web, Import Excel, dan Gmaps.
 * Aman dipanggil berulang (idempotent): nilai yang sudah ada dilewati lewat
 * INSERT IGNORE pada unique key (id_perusahaan + email / nomor_normal / host).
 */
class PerusahaanSync
{
    private const SOSMED = [
        'instagram.com', 'facebook.com', 'fb.com', 'tiktok.com', 'twitter.com', 'x.com',
        'linkedin.com', 'youtube.com', 'youtu.be', 'wa.me', 'linktr.ee', 'goo.gl',
        'maps.google.com', 'google.com', 'maps.app.goo.gl',
    ];

    /* ===================== NORMALISASI ===================== */

    /** Hanya angka, awalan 62. "+62 0812-0822-8222" => 6281208228222. Kosong bila tidak valid. */
    public static function normalNomor(?string $raw): string
    {
        $d = preg_replace('/\D+/', '', (string) $raw);
        if ($d === '' || $d === null) {
            return '';
        }
        if (strncmp($d, '62', 2) === 0) {
            $d = '62' . ltrim(substr($d, 2), '0');   // buang 0 sisa: 62 0812 => 62812
        } elseif ($d[0] === '0') {
            $d = '62' . substr($d, 1);
        } elseif ($d[0] === '8') {
            $d = '62' . $d;
        }
        return (strlen($d) >= 9 && strlen($d) <= 15) ? $d : '';
    }

    /** Host huruf kecil tanpa www. Kosong bila tidak valid. */
    public static function hostOf(?string $url): string
    {
        $u = trim((string) $url);
        if ($u === '' || $u === '-') {
            return '';
        }
        if (! preg_match('#^[a-z][a-z0-9+.-]*://#i', $u)) {
            $u = 'https://' . ltrim($u, '/');
        }
        $h = parse_url($u, PHP_URL_HOST);
        if (! is_string($h) || $h === '') {
            return '';
        }
        $h = preg_replace('/^www\./', '', strtolower($h));
        return preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $h) ? $h : '';
    }

    public static function urlOf(?string $url): string
    {
        $u = trim((string) $url);
        if ($u === '' || $u === '-') {
            return '';
        }
        if (! preg_match('#^https?://#i', $u)) {
            $u = 'https://' . ltrim($u, '/');
        }
        return self::hostOf($u) === '' ? '' : $u;
    }

    public static function isSosmed(string $host): bool
    {
        foreach (self::SOSMED as $s) {
            if ($host === $s || str_ends_with($host, '.' . $s)) {
                return true;
            }
        }
        return false;
    }

    /** "a.com dan b.com" / "a.com, b.com" => daftar URL unik. */
    public static function pecahWebsite($teks): array
    {
        $items = is_array($teks) ? $teks : [(string) $teks];
        $hasil = [];
        foreach ($items as $t) {
            $bagian = preg_split('/\s*(?:[,;|\r\n]+|\s+(?:dan|and|atau|or|&)\s+)\s*/iu', trim((string) $t)) ?: [];
            foreach ($bagian as $b) {
                foreach (preg_split('/\s+/', trim($b)) ?: [] as $tok) {
                    $url  = self::urlOf(trim($tok, " \t.,;()[]<>\"'"));
                    $host = self::hostOf($url);
                    if ($url !== '' && ! isset($hasil[$host])) {
                        $hasil[$host] = $url;
                    }
                }
            }
        }
        return array_values($hasil);
    }

    public static function pecahEmail($teks): array
    {
        $items = is_array($teks) ? $teks : [(string) $teks];
        $hasil = [];
        foreach ($items as $t) {
            foreach (preg_split('/[\s,;|]+/', strtolower(trim((string) $t))) ?: [] as $e) {
                $e = trim($e, " \t.,;()[]<>\"'");
                if ($e !== '' && strlen($e) <= 150 && filter_var($e, FILTER_VALIDATE_EMAIL)) {
                    $hasil[$e] = $e;
                }
            }
        }
        return array_values($hasil);
    }

    /** Nomor dipisah titik koma / koma / garis miring / baris baru. @return array<string,string> [normal => tampilan] */
    public static function pecahNomor($teks): array
    {
        $items = is_array($teks) ? $teks : [(string) $teks];
        $hasil = [];
        foreach ($items as $t) {
            foreach (preg_split('/[;,\/|\r\n]+/', trim((string) $t)) ?: [] as $n) {
                $normal = self::normalNomor($n);
                if ($normal !== '' && ! isset($hasil[$normal])) {
                    $hasil[$normal] = mb_substr(trim($n), 0, 30);
                }
            }
        }
        return $hasil;
    }

    public static function pecahProduk($teks): array
    {
        $items = is_array($teks) ? $teks : [(string) $teks];
        $out = [];
        foreach ($items as $t) {
            foreach (preg_split('/[\r\n;]+/', trim((string) $t)) ?: [] as $baris) {
                $baris = trim(preg_replace('/^[\s\-\*\x{2022}\d\.\)]+/u', '', $baris));
                if ($baris !== '' && $baris !== '-') {
                    $out[mb_strtolower($baris)] = mb_substr($baris, 0, 255);
                }
            }
        }
        return array_values($out);
    }

    /* ===================== SINKRON UTAMA ===================== */

    /**
     * Masukkan email, nomor, website (dan produk) ke tabel anak, lalu isi ringkasan tb_perusahaan.
     *
     * @param array  $in     kunci yang dikenali: email, no_hp, nomor, website, produk
     *                       (nilai boleh string atau array)
     * @param string $label  label baris baru, mis. 'Data utama', 'Google Maps', 'Import Excel'
     * @return array jumlah baris baru per tabel
     */
    public static function sinkron(int $id, array $in, string $label = 'Data utama'): array
    {
        $hasil = ['email' => 0, 'telepon' => 0, 'website' => 0, 'produk' => 0];
        if ($id <= 0) {
            return $hasil;
        }

        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');
        $db->transStart();

        // ---- EMAIL
        $adaUtama = $db->table('tb_email_perusahaan')->where('id_perusahaan', $id)->where('dipakai', 1)->countAllResults() > 0;
        foreach (self::pecahEmail([$in['email'] ?? '']) as $e) {
            $db->table('tb_email_perusahaan')->ignore(true)->insert([
                'id_perusahaan' => $id, 'email' => $e, 'label' => mb_substr($label, 0, 255),
                'dipakai' => $adaUtama ? 0 : 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($db->affectedRows() > 0) {
                $hasil['email']++;
                $adaUtama = true;
            }
        }

        // ---- TELEPON (no_hp + nomor)
        $adaUtama = $db->table('tb_kontak_perusahaan')->where('id_perusahaan', $id)->where('dipakai', 1)->countAllResults() > 0;
        foreach (self::pecahNomor([$in['no_hp'] ?? '', $in['nomor'] ?? '']) as $normal => $tampil) {
            $db->table('tb_kontak_perusahaan')->ignore(true)->insert([
                'id_perusahaan' => $id, 'nomor' => $tampil, 'nomor_normal' => $normal,
                'label' => mb_substr($label, 0, 100), 'dipakai' => $adaUtama ? 0 : 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($db->affectedRows() > 0) {
                $hasil['telepon']++;
                $adaUtama = true;
            }
        }

        // ---- WEBSITE (sosmed disimpan tapi tidak pernah jadi "utama")
        $adaUtama = $db->table('tb_website_perusahaan')->where('id_perusahaan', $id)->where('is_primary', 1)->countAllResults() > 0;
        foreach (self::pecahWebsite($in['website'] ?? '') as $u) {
            $h      = self::hostOf($u);
            $sosmed = self::isSosmed($h);
            $utama  = ! $adaUtama && ! $sosmed;
            $db->table('tb_website_perusahaan')->ignore(true)->insert([
                'id_perusahaan' => $id, 'url' => mb_substr($u, 0, 500), 'host' => mb_substr($h, 0, 190),
                'label' => $sosmed ? 'Sosmed' : null, 'is_primary' => $utama ? 1 : 0,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($db->affectedRows() > 0) {
                $hasil['website']++;
                $adaUtama = $adaUtama || $utama;
            }
        }

        // ---- PRODUK (hanya menambah, tidak pernah menghapus)
        if (! empty($in['produk'])) {
            $hasil['produk'] = self::produk($id, self::pecahProduk($in['produk']));
        }

        self::refreshRingkasan($id);

        $db->transComplete();
        if (! $db->transStatus()) {
            log_message('error', "PerusahaanSync::sinkron gagal id={$id}: " . json_encode($db->error()));
            throw new \RuntimeException('Gagal menyimpan email/nomor/website/produk perusahaan.');
        }
        return $hasil;
    }

    /** Tambah produk yang belum ada (cocok nama, tanpa beda huruf besar/kecil). Tidak menghapus apa pun. */
    public static function produk(int $id, array $namaList): int
    {
        $db  = Database::connect();
        $now = date('Y-m-d H:i:s');
        $ada = [];
        foreach ($db->table('tb_produk_perusahaan')->select('nama_produk')->where('id_perusahaan', $id)->get()->getResultArray() as $r) {
            $ada[mb_strtolower(trim((string) $r['nama_produk']))] = true;
        }
        $baru = 0;
        foreach ($namaList as $n) {
            $n = trim((string) $n);
            $k = mb_strtolower($n);
            if ($n === '' || isset($ada[$k])) {
                continue;
            }
            $ada[$k] = true;
            $db->table('tb_produk_perusahaan')->insert([
                'id_perusahaan' => $id, 'nama_produk' => mb_substr($n, 0, 255),
                'status' => 'draft', 'created_at' => $now, 'updated_at' => $now,
            ]);
            $baru++;
        }
        return $baru;
    }

    /**
     * Simpan produk hasil ANALISIS AI ke tb_produk_perusahaan.
     * Hanya MENAMBAH produk yang belum ada (nama dibandingkan tanpa beda huruf besar/kecil);
     * produk lama (termasuk yang diisi manual) tidak pernah dihapus atau ditimpa.
     *
     * @param array $products tiap item: string, atau array dengan kunci
     *                        nama_produk_id / nama_produk_en / nama_produk / brand
     * @return array{added:int, skipped:int, total:int}  total = jumlah produk perusahaan sekarang
     */
    public static function simpanProdukAI(int $id, array $products): array
    {
        $hasil = ['added' => 0, 'skipped' => 0, 'total' => 0];
        if ($id <= 0) {
            return $hasil;
        }

        $db   = Database::connect();
        $now  = date('Y-m-d H:i:s');
        $desc = static fn (string $s): bool => class_exists(AIService::class) && method_exists(AIService::class, 'isDescription')
            ? (bool) AIService::isDescription($s) : false;
        $brandOk = static fn (string $s): bool => class_exists(AIService::class) && method_exists(AIService::class, 'isValidBrand')
            ? (bool) AIService::isValidBrand($s) : $s !== '';

        $ada = [];
        foreach ($db->table('tb_produk_perusahaan')->select('nama_produk')->where('id_perusahaan', $id)->get()->getResultArray() as $r) {
            $ada[mb_strtolower(trim((string) $r['nama_produk']), 'UTF-8')] = true;
        }

        foreach ($products as $p) {
            if (! is_array($p)) {
                $p = ['nama_produk_id' => (string) $p];
            }
            $idn = trim((string) ($p['nama_produk_id'] ?? $p['nama_produk'] ?? ''));
            $en  = trim((string) ($p['nama_produk_en'] ?? ''));

            $nama = $idn !== '' ? $idn : $en;
            if ($nama !== '' && $en !== '' && $desc($nama) && ! $desc($en)) {
                $nama = $en;   // nama Indonesia ternyata kalimat deskripsi -> pakai nama Inggris
            }
            $nama = trim(preg_replace('/\s+/u', ' ', $nama));
            if ($nama === '' || $nama === '-') {
                $hasil['skipped']++;
                continue;
            }

            $key = mb_strtolower($nama, 'UTF-8');
            if (isset($ada[$key])) {
                $hasil['skipped']++;
                continue;
            }
            $ada[$key] = true;

            $brand = trim((string) ($p['brand'] ?? ''));
            $db->table('tb_produk_perusahaan')->insert([
                'id_perusahaan' => $id,
                'nama_produk'   => mb_substr($nama, 0, 255),
                'deskripsi'     => ($en !== '' && mb_strtolower($en, 'UTF-8') !== $key) ? 'English: ' . $en : null,
                'spesifikasi'   => ($brand !== '' && $brandOk($brand)) ? 'Merk: ' . $brand : null,
                'status'        => 'draft',
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);
            $hasil['added']++;
        }

        $hasil['total'] = $db->table('tb_produk_perusahaan')->where('id_perusahaan', $id)->countAllResults();
        return $hasil;
    }

    /**
     * Isi kolom ringkasan tb_perusahaan dari tabel anak.
     * $timpa=false: hanya mengisi kolom yang masih kosong. $timpa=true: selalu ikut tabel anak.
     */
    public static function refreshRingkasan(int $id, bool $timpa = false): void
    {
        $db  = Database::connect();
        $p   = $db->table('tb_perusahaan')->where('id_perusahaan', $id)->get()->getRowArray();
        if (! $p) {
            return;
        }
        $upd = [];
        $kosong = static fn($v): bool => trim((string) $v) === '';

        // email: yang "dipakai", jika tidak ada ambil yang tertua. Kolom ini UNIK di tb_perusahaan.
        if ($timpa || $kosong($p['email'])) {
            $e = $db->table('tb_email_perusahaan')->select('email')->where('id_perusahaan', $id)
                ->orderBy('dipakai', 'DESC')->orderBy('id_email', 'ASC')->get(1)->getRowArray();
            if ($e && strtolower((string) $e['email']) !== strtolower((string) $p['email'])) {
                $dipakaiLain = $db->table('tb_perusahaan')->where('email', $e['email'])->where('id_perusahaan !=', $id)->countAllResults();
                if ($dipakaiLain === 0) {
                    $upd['email']       = $e['email'];
                    $upd['unique_hash'] = hash('sha256', strtolower($e['email']));
                }
            }
        }

        // no_hp: kolom hanya 20 karakter
        if ($timpa || $kosong($p['no_hp'])) {
            $t = $db->table('tb_kontak_perusahaan')->select('nomor, nomor_normal')->where('id_perusahaan', $id)
                ->orderBy('dipakai', 'DESC')->orderBy('id_kontak', 'ASC')->get(1)->getRowArray();
            if ($t) {
                $upd['no_hp'] = mb_strlen($t['nomor']) <= 20 ? $t['nomor'] : substr($t['nomor_normal'], 0, 20);
            }
        }

        // website: yang utama, kolom 255 karakter
        if ($timpa || $kosong($p['website'])) {
            $w = $db->table('tb_website_perusahaan')->select('url')->where('id_perusahaan', $id)
                ->orderBy('is_primary', 'DESC')->orderBy('id_website', 'ASC')->get(1)->getRowArray();
            if ($w) {
                $upd['website'] = mb_substr($w['url'], 0, 255);
            }
        }

        // produk: daftar bernomor
        if ($timpa || $kosong($p['produk_yang_dijual_auto'])) {
            $rows = $db->table('tb_produk_perusahaan')->select('nama_produk')->where('id_perusahaan', $id)
                ->orderBy('id_produk_perusahaan', 'ASC')->get()->getResultArray();
            if ($rows) {
                $baris = [];
                foreach ($rows as $i => $r) {
                    $baris[] = ($i + 1) . '. ' . $r['nama_produk'];
                }
                $upd['produk_yang_dijual_auto'] = implode("\n", $baris);
            }
        }

        if ($upd) {
            $upd['updated_at'] = $upd['diperbarui_pada'] = date('Y-m-d H:i:s');
            $db->table('tb_perusahaan')->where('id_perusahaan', $id)->update($upd);
        }
    }
}