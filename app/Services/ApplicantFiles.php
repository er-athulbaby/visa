<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Stores an applicant's passport scan or photo: PDFs as-is, images re-encoded as clean JPEGs. */
class ApplicantFiles
{
    public static function store(UploadedFile $file): string
    {
        $isPdf = $file->getMimeType() === 'application/pdf';
        $path = 'applicants/'.Str::uuid().($isPdf ? '.pdf' : '.jpg');

        Storage::disk(config('visa.disk'))->put($path, $isPdf ? $file->get() : ImageSanitizer::toJpeg($file->get()));

        return $path;
    }
}
