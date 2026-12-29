<?php

use App\Services\ImageSanitizer;

it('re-encodes a valid image to JPEG', function () {
    $img = imagecreatetruecolor(10, 10);
    ob_start();
    imagepng($img);
    $png = ob_get_clean();

    expect(substr(ImageSanitizer::toJpeg($png), 0, 2))->toBe("\xFF\xD8");
});

it('rejects bytes that are not an image', function () {
    expect(fn () => ImageSanitizer::toJpeg('<?php echo 1;'))->toThrow(InvalidArgumentException::class);
});

it('turns photos upright when the phone only tagged them as rotated', function (int $orientation, array $size) {
    ob_start();
    imagejpeg(imagecreatetruecolor(60, 40));
    $jpeg = ob_get_clean();
    // The smallest EXIF block: one IFD entry, 0x0112 (Orientation).
    $exif = "Exif\0\0MM\0*".pack('N', 8).pack('n', 1).pack('nnNnn', 0x0112, 3, 1, $orientation, 0).pack('N', 0);
    $tagged = "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

    [$w, $h] = getimagesizefromstring(ImageSanitizer::toJpeg($tagged));
    expect([$w, $h])->toBe($size);
})->with([
    'upright' => [1, [60, 40]],
    'upside down' => [3, [60, 40]],
    'on its right side' => [6, [40, 60]],
    'on its left side' => [8, [40, 60]],
]);
