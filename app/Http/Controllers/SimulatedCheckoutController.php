<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\AppSettings;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Test-only stand-in for Tap's checkout page (Settings → Tap → Simulate payments, test mode only).
 * Pay / Fail feed the same code a real Tap result goes through; no money moves.
 */
class SimulatedCheckoutController
{
    public function __invoke(Request $request, Payment $payment, PaymentService $payments)
    {
        abort_unless($request->hasValidSignature() && $payment->isSimulated()
            && app(AppSettings::class)->simulatesPayments(), 403);

        $result = URL::signedRoute('checkout.return', $payment);
        if ($payment->status !== PaymentStatus::Initiated) {
            return redirect()->to($result);
        }

        if ($request->isMethod('get')) {
            return view('checkout.simulate', ['payment' => $payment, 'action' => $request->fullUrl()]);
        }

        $paid = $request->validate(['outcome' => ['required', 'in:paid,failed']])['outcome'] === 'paid';
        $payments->syncFromCharge($payment, [
            'id' => $payment->tap_charge_id,
            'status' => $paid ? 'CAPTURED' : 'DECLINED',
            'amount' => (float) $payment->amount,
            'currency' => $payment->currency,
            'source' => ['payment_method' => 'SIMULATED'],
        ]);

        return redirect()->to($result);
    }
}
