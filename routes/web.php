<?php

use App\Http\Controllers\ApplicantFileController;
use App\Livewire\ApplicantForm;
use App\Livewire\Dashboard;
use App\Models\Event;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'))->name('home');

// Applying without an account (behind-the-scenes guest account, see App\Services\GuestAccount).
Route::middleware('guest')->group(function () {
    Route::get('/apply', fn () => view('guest.events', [
        'events' => Event::acceptingApplications()->orderBy('start_date')->get(),
    ]))->name('guest.events');
    Route::get('/apply/{event:slug}', ApplicantForm::class)->name('guest.apply');
});

Route::middleware(['auth', 'verified', 'applicant'])->group(function () {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');
    Route::get('/events/{event:slug}/applicants/create', ApplicantForm::class)->name('applicants.create');
    Route::get('/applicants/{applicant}/edit', ApplicantForm::class)->name('applicants.edit');
});

Route::middleware(['auth', 'applicant'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
});

Route::post('/webhooks/tap', \App\Http\Controllers\TapWebhookController::class)->name('tap.webhook');

// Signed URL (guests) or the signed-in owner; checked in the controller.
Route::get('/checkout/{payment}/return', \App\Http\Controllers\CheckoutReturnController::class)->name('checkout.return');
Route::post('/apply/retry/{applicant}', \App\Http\Controllers\GuestRetryController::class)->name('guest.retry');
// Test-only stand-in for Tap's checkout; signed link, and only while simulation is on in test mode.
Route::match(['get', 'post'], '/checkout/{payment}/simulate', \App\Http\Controllers\SimulatedCheckoutController::class)->name('checkout.simulate');

Route::middleware('auth')->group(function () {
    Route::get('/invoices/{invoice}', \App\Http\Controllers\InvoiceDownloadController::class)->name('invoices.download');
    Route::get('/files/applicants/{applicant}/{kind}', ApplicantFileController::class)
        ->whereIn('kind', ['passport', 'photo', 'visa'])
        ->name('applicant.file');
});

require __DIR__.'/auth.php';
