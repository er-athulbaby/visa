<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\TapClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CheckoutReturnController
{
    public function __invoke(Request $request, Payment $payment, TapClient $tap, PaymentService $payments)
    {
        // Tap appends ?tap_id=… to the return URL, which isn't part of what we signed.
        abort_unless($request->hasValidSignatureWhileIgnoring(['tap_id']) || Gate::allows('view', $payment), 403);

        if ($payment->status === PaymentStatus::Initiated && $payment->tap_charge_id && ! $payment->isSimulated()) {
            rescue(fn () => $payments->syncFromCharge($payment, $tap->retrieveCharge($payment->tap_charge_id)));
            $payment->refresh();
        }

        return view('checkout.return', ['payment' => $payment]);
    }
}
