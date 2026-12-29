<?php

namespace App\Services;

class ImageSanitizer
{
    /** Decode + re-encode so metadata and anything smuggled into the file is dropped. */
    public static function toJpeg(string $bytes, int $quality = 90): string
    {
        $image = self::open($bytes);

        if ($image === null) {
            throw new \InvalidArgumentException('Not a valid image.');
        }

        ob_start();
        imagejpeg($image, null, $quality);

        return ob_get_clean();
    }

    /** Decodes an uploaded picture, turned upright; null when it is not an image. */
    public static function open(string $bytes): ?\GdImage
    {
        // A decoded picture takes 4 bytes per pixel: a 12-24 megapixel phone photo doesn't fit PHP's usual 128 MB.
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        if ($limit > 0 && $limit < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }

        // Silence the GD and EXIF warnings on bad input; a no-op handler works where "@" does not under Pest.
        set_error_handler(fn () => true);
        try {
            $image = imagecreatefromstring($bytes);
            if ($image === false) {
                return null;
            }

            // Phones often store a photo sideways plus a "rotate me" tag, which re-encoding would drop.
            $angle = match (self::orientation($bytes)) {
                3 => 180,
                6 => 270,
                8 => 90,
                default => 0,
            };

            return ($angle ? imagerotate($image, $angle, 0) : $image) ?: $image;
        } finally {
            restore_error_handler();
        }
    }

    private static function orientation(string $bytes): int
    {
        if (! str_starts_with($bytes, "\xFF\xD8") || ! function_exists('exif_read_data')) {
            return 1;
        }

        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $bytes);
        rewind($stream);

        return (int) ((exif_read_data($stream) ?: [])['Orientation'] ?? 1);
    }
}
