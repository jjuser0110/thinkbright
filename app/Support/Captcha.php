<?php

namespace App\Support;

use Illuminate\Contracts\Session\Session;

/**
 * Self-hosted image captcha (needs only the GD extension, no third-party service).
 *
 * The code is kept in the session as a hash, expires after a few minutes and is
 * single-use: every check() clears it, so each login attempt needs a fresh code.
 */
class Captcha
{
    /** Characters that are hard to confuse (no 0/O, 1/I/L, 5/S, 2/Z, 8/B). */
    private const ALPHABET = 'ACDEFGHJKMNPQRTUVWXY34679';

    private const LENGTH = 5;

    private const TTL_SECONDS = 300;

    private const SESSION_KEY = 'login_captcha';

    public function __construct(private Session $session)
    {
    }

    /** Create a new code, remember it in the session and return the PNG image bytes. */
    public function image(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        $this->session->put(self::SESSION_KEY, [
            'hash' => hash_hmac('sha256', $code, (string) config('app.key')),
            'expires' => time() + self::TTL_SECONDS,
        ]);

        return $this->render($code);
    }

    /** Check the user's answer (case-insensitive). The code is always discarded afterwards. */
    public function check(?string $answer): bool
    {
        $stored = $this->session->pull(self::SESSION_KEY);

        if (! $stored || ($stored['expires'] ?? 0) < time() || ! is_string($answer)) {
            return false;
        }

        $answer = strtoupper(preg_replace('/\s+/', '', $answer));

        return hash_equals($stored['hash'], hash_hmac('sha256', $answer, (string) config('app.key')));
    }

    private function render(string $code): string
    {
        $width = 180;
        $height = 56;
        $img = imagecreatetruecolor($width, $height);
        imagealphablending($img, true);

        // Soft gradient background
        for ($y = 0; $y < $height; $y++) {
            $shade = 245 - (int) ($y * 18 / $height);
            imageline($img, 0, $y, $width, $y, imagecolorallocate($img, $shade, $shade - 4, 250));
        }

        // Background noise: dots and thin curves
        for ($i = 0; $i < 140; $i++) {
            $c = imagecolorallocate($img, random_int(150, 210), random_int(150, 210), random_int(170, 230));
            imagesetpixel($img, random_int(0, $width - 1), random_int(0, $height - 1), $c);
        }
        for ($i = 0; $i < 4; $i++) {
            $c = imagecolorallocate($img, random_int(170, 215), random_int(160, 205), random_int(190, 235));
            imagearc($img, random_int(0, $width), random_int(0, $height), random_int(80, 220), random_int(30, 90), random_int(0, 360), random_int(0, 360), $c);
        }

        // Characters: drawn with GD's built-in font on a small tile, scaled up and rotated
        $slot = (int) (($width - 20) / strlen($code));
        foreach (str_split($code) as $i => $char) {
            $tile = imagecreatetruecolor(14, 18);
            $transparent = imagecolorallocatealpha($tile, 0, 0, 0, 127);
            imagefill($tile, 0, 0, $transparent);
            imagesavealpha($tile, true);
            $ink = imagecolorallocate($tile, random_int(20, 110), random_int(10, 60), random_int(90, 170));
            imagestring($tile, 5, 3, 1, $char, $ink);
            imagestring($tile, 5, 4, 1, $char, $ink); // second pass, 1px over, for a bolder stroke

            $scale = random_int(26, 30) / 10;
            $w = (int) (14 * $scale);
            $h = (int) (18 * $scale);
            $big = imagecreatetruecolor($w, $h);
            imagealphablending($big, false);
            imagesavealpha($big, true);
            imagefill($big, 0, 0, imagecolorallocatealpha($big, 0, 0, 0, 127));
            imagecopyresampled($big, $tile, 0, 0, 0, 0, $w, $h, 14, 18);

            $rotated = imagerotate($big, random_int(-22, 22), imagecolorallocatealpha($big, 0, 0, 0, 127));
            imagesavealpha($rotated, true);

            $x = 10 + $i * $slot + random_int(-2, 4);
            $y = (int) (($height - imagesy($rotated)) / 2) + random_int(-4, 4);
            imagecopy($img, $rotated, $x, $y, 0, 0, imagesx($rotated), imagesy($rotated));

            imagedestroy($tile);
            imagedestroy($big);
            imagedestroy($rotated);
        }

        // Two strike-through lines across the text
        for ($i = 0; $i < 2; $i++) {
            imagesetthickness($img, 2);
            $c = imagecolorallocatealpha($img, random_int(90, 150), random_int(60, 110), random_int(140, 200), 60);
            imageline($img, 0, random_int(12, $height - 12), $width, random_int(12, $height - 12), $c);
        }

        ob_start();
        imagepng($img);
        imagedestroy($img);

        return (string) ob_get_clean();
    }
}
