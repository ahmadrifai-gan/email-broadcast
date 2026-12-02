<?php

namespace App\Libraries;

class EmailChecker
{
    public function check(string $email): array
    {
        // 1. Cek Format
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'status' => 'tidak_terdaftar',
                'detail' => 'Format email tidak valid (tidak ada @ atau domain).'
            ];
        }

        // 2. Ambil domain
        $domain = substr(strrchr($email, "@"), 1);

        // 3. Cek DNS MX Record
        $mxHosts = [];
        if (function_exists('getmxrr') && getmxrr($domain, $mxHosts)) {
            return [
                'status' => 'terdaftar',
                'detail' => 'Domain email aktif dan siap menerima pesan.'
            ];
        } 
        
        // 4. Jika tidak ada MX Record, cek A Record (sebagai fallback)
        if (gethostbyname($domain) !== $domain) {
            return [
                'status' => 'terdaftar',
                'detail' => 'Domain aktif (menggunakan A Record fallback).'
            ];
        }

        return [
            'status' => 'tidak_terdaftar',
            'detail' => 'Domain tidak ditemukan atau tidak dapat menerima email.'
        ];
    }
}