<?php

namespace App\Http\Controllers;

use App\Enums\ApplicantStatus;
use App\Models\Applicant;
use App\Services\PaymentService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/** "Try payment again" for someone who applied without an account, in the same browser session. */
class GuestRetryController
{
    public const GATEWAY_DOWN = 'The payment gateway is unavailable. Please try again in a few minutes.';

    public function __invoke(Applicant $applicant, PaymentService $payments)
    {
        abort_unless(session('guest_applicant_id') === $applicant->id
            && $applicant->user->isGuest()
            && $applicant->status === ApplicantStatus::Draft, 403);

        if (! $applicant->event->isAcceptingApplications()) {
            return back()->withErrors(['payment' => 'This event is no longer accepting applications.']);
        }

        try {
            return redirect()->away($payments->start($applicant->user, $applicant->event, collect([$applicant])));
        } catch (RequestException|ConnectionException $e) {
            report($e);

            return back()->withErrors(['payment' => self::GATEWAY_DOWN]);
        }
    }
}
