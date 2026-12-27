<?php
declare(strict_types=1);

/** Kesalahan yang memang boleh diketahui klien. */
final class ApiError extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $kode,
        string $pesan,
        public readonly array $detail = [],
        public readonly array $header = [],
    ) {
        parent::__construct($pesan);
    }
}

final class Http
{
    private const MAKS_BODY = 1048576; // 1 MB

    /** Memeriksa Content-Type, ukuran, dan sintaks JSON, lalu mengembalikan array field. */
    public static function bacaJson(): array
    {
        $tipe = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
        if ($tipe !== 'application/json') {
            throw new ApiError(415, 'TIPE_MEDIA_TIDAK_DIDUKUNG', 'Content-Type harus application/json.');
        }
        $mentah = file_get_contents('php://input', false, null, 0, self::MAKS_BODY + 1);
        if (strlen($mentah) > self::MAKS_BODY) {
            throw new ApiError(413, 'BODY_TERLALU_BESAR', 'Ukuran body maksimal 1 MB.');
        }
        try {
            $data = json_decode($mentah, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ApiError(400, 'JSON_TIDAK_VALID', 'Body bukan JSON yang valid.', ['json' => $e->getMessage()]);
        }
        if (!$data instanceof stdClass) {
            throw new ApiError(400, 'JSON_TIDAK_VALID', 'Body harus berupa objek JSON.');
        }
        return get_object_vars($data);
    }

    public static function encode(array $isi): string
    {
        return json_encode($isi, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function kirim(int $status, string $json, array $header = []): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        foreach ($header as $nama => $nilai) {
            header("$nama: $nilai");
        }
        echo $json;
    }

    /** Membaca parameter query berupa bilangan bulat dalam rentang tertentu. */
    public static function queryInt(string $nama, int $bawaan, int $min, int $maks): int
    {
        if (!isset($_GET[$nama])) {
            return $bawaan;
        }
        $nilai = filter_var($_GET[$nama], FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $maks]]);
        if ($nilai === false) {
            throw new ApiError(400, 'VALIDASI_GAGAL', 'Parameter query tidak valid.', [$nama => "Harus bilangan bulat $min sampai $maks."]);
        }
        return $nilai;
    }

    public static function queryTeks(string $nama): ?string
    {
        $nilai = $_GET[$nama] ?? null;
        if ($nilai !== null && !is_string($nilai)) {
            throw new ApiError(400, 'VALIDASI_GAGAL', 'Parameter query tidak valid.', [$nama => 'Harus berupa teks.']);
        }
        return $nilai === '' ? null : $nilai;
    }
}
