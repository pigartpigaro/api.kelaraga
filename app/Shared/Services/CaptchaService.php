<?php

namespace App\Shared\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CaptchaService
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const CODE_LENGTH = 5;
    private const TTL_SECONDS = 300;
    private const CACHE_PREFIX = 'kr_captcha:';

    /**
     * Buat tantangan CAPTCHA baru (one-time token + gambar SVG base64).
     *
     * @return array{captcha_key: string, captcha_image: string, expires_in: int}
     */
    public function generate(): array
    {
        $code = $this->randomCode(self::CODE_LENGTH);
        $key = Str::uuid()->toString();

        Cache::put(
            self::CACHE_PREFIX . $key,
            hash('sha256', strtoupper($code)),
            now()->addSeconds(self::TTL_SECONDS),
        );

        $svg = $this->renderSvg($code);

        return [
            'captcha_key' => $key,
            'captcha_image' => 'data:image/svg+xml;base64,' . base64_encode($svg),
            'expires_in' => self::TTL_SECONDS,
        ];
    }

    /**
     * Verifikasi jawaban CAPTCHA secara one-time (langsung hangus setelah dicek).
     */
    public function verify(string $key, string $answer): bool
    {
        $normalizedKey = trim($key);
        $normalizedAnswer = strtoupper(trim($answer));

        if ($normalizedKey === '' || $normalizedAnswer === '') {
            return false;
        }

        $expectedHash = Cache::pull(self::CACHE_PREFIX . $normalizedKey);
        if (! is_string($expectedHash) || $expectedHash === '') {
            return false;
        }

        return hash_equals($expectedHash, hash('sha256', $normalizedAnswer));
    }

    private function randomCode(int $length): string
    {
        $maxIndex = strlen(self::ALPHABET) - 1;
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, $maxIndex)];
        }

        return $code;
    }

    private function renderSvg(string $code): string
    {
        $width = 164;
        $height = 46;
        $chars = str_split($code);
        $elements = [];

        // Garis noise halus untuk menyulitkan OCR otomatis
        for ($i = 0; $i < 5; $i++) {
            $x1 = random_int(0, $width);
            $y1 = random_int(0, $height);
            $x2 = random_int(0, $width);
            $y2 = random_int(0, $height);
            $stroke = $i % 2 === 0 ? '#c9d4be' : '#b8f200';
            $opacity = $i % 2 === 0 ? '0.65' : '0.45';
            $elements[] = sprintf(
                '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="%s" stroke-width="1.5" stroke-opacity="%s" />',
                $x1,
                $y1,
                $x2,
                $y2,
                $stroke,
                $opacity,
            );
        }

        // Titik noise ringan
        for ($i = 0; $i < 16; $i++) {
            $cx = random_int(4, $width - 4);
            $cy = random_int(4, $height - 4);
            $r = random_int(1, 2);
            $elements[] = sprintf(
                '<circle cx="%d" cy="%d" r="%d" fill="#8b9682" fill-opacity="0.35" />',
                $cx,
                $cy,
                $r,
            );
        }

        // Render tiap karakter dengan rotasi & posisi vertikal sedikit acak
        $startX = 18;
        $stepX = 28;
        foreach ($chars as $idx => $char) {
            $x = $startX + ($idx * $stepX) + random_int(-2, 2);
            $y = 31 + random_int(-4, 4);
            $rotate = random_int(-14, 14);
            $fontSize = random_int(22, 25);
            $escaped = htmlspecialchars($char, ENT_XML1, 'UTF-8');

            $elements[] = sprintf(
                '<text x="%d" y="%d" font-family="Consolas, Menlo, Monaco, monospace" font-size="%d" font-weight="700" fill="#181a17" transform="rotate(%d %d %d)">%s</text>',
                $x,
                $y,
                $fontSize,
                $rotate,
                $x,
                $y,
                $escaped,
            );
        }

        $body = implode('', $elements);

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" width="%d" height="%d" viewBox="0 0 %d %d"><rect width="100%%" height="100%%" rx="10" fill="#f0f2ef" />%s</svg>',
            $width,
            $height,
            $width,
            $height,
            $body,
        );
    }
}
