<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

// Shared by the applicant form, guest and checkout tests.
function validContact(): array
{
    return [
        'mobileRegion' => 'BH', 'mobileNumber' => '36001234',
        'whatsappRegion' => 'BH', 'whatsappNumber' => '36001234',
        'confirmed' => true,
        'termsAccepted' => true,
    ];
}

function validForm(): array
{
    return [
        'full_name' => 'Anna Maria Eriksson',
        'email' => 'anna@example.com',
        'nationality' => 'SWE',
        'date_of_birth' => '1974-08-12',
        'passport_number' => 'L898902C3',
        'issuing_country' => 'SWE',
        'passport_issue_date' => today()->subYear()->toDateString(),
        'passport_expiry_date' => today()->addYears(5)->toDateString(),
    ];
}

function fakeTap(string $status = 'CAPTURED'): void
{
    \Illuminate\Support\Facades\Http::fake([
        'api.tap.company/v2/charges' => \Illuminate\Support\Facades\Http::response(['id' => 'chg_TEST1', 'transaction' => ['url' => 'https://checkout.tap.company/pay/x']]),
        'api.tap.company/v2/charges/*' => \Illuminate\Support\Facades\Http::response(['id' => 'chg_TEST1', 'status' => $status, 'amount' => 60, 'currency' => 'BHD', 'source' => ['payment_method' => 'VISA']]),
    ]);
}

/** The applicant form as a signed-out guest, filled in validly. */
function guestForm(\App\Models\Event $event, string $email = 'anna@example.com', string $passport = 'L898902C3')
{
    return \Livewire\Livewire::test(\App\Livewire\ApplicantForm::class, ['event' => $event])
        ->set('passportScan', \Illuminate\Http\UploadedFile::fake()->image('passport.jpg'))
        ->set('photo', \Illuminate\Http\UploadedFile::fake()->image('photo.jpg'))
        ->set('form', ['email' => $email, 'passport_number' => $passport] + validForm())
        ->set(validContact())
        ->set('emailConfirmation', $email);
}
