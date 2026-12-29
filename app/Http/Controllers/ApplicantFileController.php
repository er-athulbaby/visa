<?php

namespace App\Http\Controllers;

use App\Models\Applicant;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ApplicantFileController
{
    public function __invoke(Applicant $applicant, string $kind)
    {
        Gate::authorize($kind === 'visa' ? 'downloadVisa' : 'viewDocuments', $applicant);

        $path = $applicant->documentPath($kind);
        abort_unless($path, 404);
        $disk = Storage::disk(config('visa.disk'));

        if (request()->boolean('download')) {
            abort_unless($disk->exists($path), 404);

            return $disk->download($path, $applicant->documentName($kind));
        }

        return redirect($disk->temporaryUrl($path, now()->addMinutes(5)));
    }
}
