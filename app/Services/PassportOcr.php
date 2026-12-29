<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;

class PassportOcr
{
    public function __construct(private MrzParser $parser) {}

    /** Reads a passport photo/scan (JPG, PNG, or the first page of a PDF). */
    public function read(string $absolutePath): ?array
    {
        if (@mime_content_type($absolutePath) !== 'application/pdf') {
            return $this->readImage($absolutePath);
        }

        $page = $this->renderFirstPdfPage($absolutePath);
        if ($page === null) {
            return null;
        }

        try {
            return $this->readImage($page);
        } finally {
            @unlink($page);
        }
    }

    /** [width, contrast boost, Tesseract threshold]: 2 judges light and dark locally (shadows, glare), 0 over the whole image. */
    private const ATTEMPTS = [[1200, false, 2], [1600, true, 0], [1600, false, 2], [1200, true, 0], [2000, true, 0]];

    private const MAX_WIDTH = 2400;

    private function readImage(string $path): ?array
    {
        // The parser only accepts a read whose check digits pass, so the first accepted read is safe to use.
        // ponytail: fixed attempts, ~1s each; the MRZ model reads best when characters are ~25-45px tall.
        // Add attempts here only if real scans need them.
        if ($img = $this->grayscale($path)) {
            foreach (self::ATTEMPTS as [$width, $contrast, $threshold]) {
                $copy = $this->copy($img, $width, $contrast);
                try {
                    $text = $this->tesseract($copy, $threshold);
                } finally {
                    @unlink($copy);
                }
                if ($text === null) {
                    return null; // tesseract itself is broken; trying again won't help
                }
                if ($fields = $this->parser->parse($text)) {
                    return $fields;
                }
            }
        }

        return $this->parser->parse((string) $this->tesseract($path, 0));
    }

    /** Renders page 1 at 300 dpi with Poppler's pdftoppm; returns a temp PNG path or null. */
    private function renderFirstPdfPage(string $pdf): ?string
    {
        $prefix = tempnam(sys_get_temp_dir(), 'pdf');
        @unlink($prefix); // pdftoppm writes <prefix>.png

        try {
            $result = Process::timeout(30)->run([
                config('visa.pdftoppm_path'), '-png', '-r', '300', '-f', '1', '-l', '1', '-singlefile', $pdf, $prefix,
            ]);
        } catch (\Throwable $e) {
            report($e); // Poppler missing: fall back to manual entry

            return null;
        }

        $png = $prefix.'.png';
        if ($result->failed() || ! is_file($png)) {
            report(new \RuntimeException('pdftoppm failed: '.$result->errorOutput()));
            @unlink($png);

            return null;
        }

        return $png;
    }

    private function tesseract(string $image, int $threshold): ?string
    {
        try {
            $result = Process::timeout(30)->run([
                config('visa.tesseract_path'), $image, 'stdout',
                '--tessdata-dir', config('visa.tessdata_dir'),
                '-l', config('visa.tesseract_lang'),
                '--psm', '6',
                '-c', "thresholding_method={$threshold}",
            ]);
        } catch (\Throwable $e) {
            // Missing binary or bad path: OCR must never block the applicant form.
            report($e);

            return null;
        }

        if ($result->failed()) {
            report(new \RuntimeException('Tesseract failed: '.$result->errorOutput()));

            return null;
        }

        return $result->output();
    }

    /**
     * The picture in grayscale with white page margins cropped (a scanned page's white sheet otherwise swamps
     * the overall black/white threshold), or null when it can't be opened.
     */
    private function grayscale(string $path): ?\GdImage
    {
        if (! is_file($path) || ! ($bytes = @file_get_contents($path))) {
            return null;
        }

        if (! $img = ImageSanitizer::open($bytes)) {
            return null;
        }
        if (imagesx($img) > self::MAX_WIDTH) {
            $img = imagescale($img, self::MAX_WIDTH) ?: $img; // before the crop copies it: large photos cost memory and time
        }

        $img = imagecropauto($img, IMG_CROP_THRESHOLD, 0.1, 0xFFFFFF) ?: $img;
        imagefilter($img, IMG_FILTER_GRAYSCALE);

        return $img;
    }

    /** Writes a resized copy to a temp PNG and returns its path. */
    private function copy(\GdImage $img, int $width, bool $contrast): string
    {
        $scaled = imagescale($img, $width) ?: $img;
        if ($contrast) {
            imagefilter($scaled, IMG_FILTER_CONTRAST, -40);
        }
        $out = tempnam(sys_get_temp_dir(), 'mrz');
        imagepng($scaled, $out);

        return $out;
    }
}
