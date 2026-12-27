<?php
declare(strict_types=1);

/** Aturan domain artikel, diambil dari ArtikelController dan CurationController aplikasi asal. */
final class ValidatorArtikel
{
    public const KATEGORI = ['Review Anime', 'Lore & Teori', 'Rekomendasi', 'Info Karakter'];
    public const STATUS = ['draft', 'publish'];
    private const FIELD = ['judul', 'konten', 'kategori', 'status'];

    /** @param list<string> $wajib field yang harus ada */
    public static function periksa(array $data, array $wajib): array
    {
        $salah = [];
        foreach (array_diff(array_keys($data), self::FIELD) as $asing) {
            $salah[$asing] = 'Field tidak dikenal.';
        }
        foreach ($wajib as $field) {
            if (!array_key_exists($field, $data)) {
                $salah[$field] = 'Wajib diisi.';
            }
        }
        $bersih = [];
        foreach (self::FIELD as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $nilai = $data[$field];
            if (!is_string($nilai)) {
                $salah[$field] = 'Harus berupa teks (string).';
                continue;
            }
            $nilai = trim($nilai);
            $pesan = match (true) {
                $nilai === '' => 'Tidak boleh kosong.',
                $field === 'judul' && mb_strlen($nilai) > 255 => 'Maksimal 255 karakter.',
                $field === 'kategori' && !in_array($nilai, self::KATEGORI, true) => 'Harus salah satu dari: ' . implode(', ', self::KATEGORI) . '.',
                $field === 'status' && !in_array($nilai, self::STATUS, true) => 'Harus draft atau publish.',
                default => null,
            };
            if ($pesan !== null) {
                $salah[$field] = $pesan;
            }
            $bersih[$field] = $nilai;
        }
        if ($salah === [] && $bersih === []) {
            $salah['body'] = 'Minimal satu field harus dikirim.';
        }
        if ($salah !== []) {
            throw new ApiError(400, 'VALIDASI_GAGAL', 'Data yang dikirim tidak memenuhi aturan.', $salah);
        }
        return $bersih;
    }
}
