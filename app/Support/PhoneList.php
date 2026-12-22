<?php

namespace App\Support;

/**
 * Daftar nomor WhatsApp dalam satu kolom teks (dipisah koma / titik koma / baris baru).
 * Nomor disimpan hanya berisi angka, persis seperti diketik (08xxx atau 628xxx), sama dengan nomor pelanggan
 * yang sudah dikirimi pesan oleh gateway WhatsApp yang dipakai webstore.
 */
class PhoneList
{
    private const VALID = '/^(?:0|62)8\d{7,12}$/';

    /** @return list<string> nomor yang sudah dibersihkan (dedup, urutan asli), termasuk yang tidak valid */
    public static function split(?string $raw): array
    {
        $parts = preg_split('/[,;\n]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        foreach ($parts as $part) {
            $digits = preg_replace('/\D+/', '', $part);
            if ($digits !== '' && ! in_array($digits, $out, true)) {
                $out[] = $digits;
            }
        }

        return $out;
    }

    public static function isValid(string $number): bool
    {
        return (bool) preg_match(self::VALID, $number);
    }

    /** @return list<string> hanya nomor yang valid */
    public static function valid(?string $raw): array
    {
        return array_values(array_filter(self::split($raw), [self::class, 'isValid']));
    }

    /** Bentuk tersimpan: "0812...,0857..." atau null bila kosong. */
    public static function normalize(?string $raw): ?string
    {
        $list = self::split($raw);

        return $list ? implode(',', $list) : null;
    }
}
