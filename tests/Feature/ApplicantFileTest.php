<?php

use App\Enums\ApplicantStatus;
use App\Models\Applicant;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(config('visa.disk'));
    Storage::disk(config('visa.disk'))->put('applicants/test-passport.jpg', 'x');
    $this->applicant = Applicant::factory()->create();
});

it('lets the owner open their passport scan', function () {
    $this->actingAs($this->applicant->user)
        ->get(route('applicant.file', [$this->applicant, 'passport']))
        ->assertRedirect();
});

it('lets processors open documents', function () {
    $this->actingAs(User::factory()->processor()->create())
        ->get(route('applicant.file', [$this->applicant, 'passport']))
        ->assertRedirect();
});

it('blocks deactivated processors', function () {
    $this->actingAs(User::factory()->processor()->create(['is_active' => false]))
        ->get(route('applicant.file', [$this->applicant, 'passport']))
        ->assertForbidden();
});

it('blocks other applicants and finance', function (string $role) {
    $user = $role === 'finance' ? User::factory()->finance()->create() : User::factory()->create();

    $this->actingAs($user)
        ->get(route('applicant.file', [$this->applicant, 'passport']))
        ->assertForbidden();
})->with(['applicant', 'finance']);

it('only serves the visa once issued', function () {
    $this->actingAs($this->applicant->user)
        ->get(route('applicant.file', [$this->applicant, 'visa']))
        ->assertForbidden();

    $this->applicant->forceFill(['status' => ApplicantStatus::VisaIssued, 'visa_pdf_path' => 'visas/v.pdf'])->save();
    Storage::disk(config('visa.disk'))->put('visas/v.pdf', 'pdf');

    $this->actingAs($this->applicant->user)
        ->get(route('applicant.file', [$this->applicant, 'visa']))
        ->assertRedirect();
});

it('does not bounce processors to the admin panel from the file route', function () {
    $r = $this->actingAs(User::factory()->processor()->create())
        ->get(route('applicant.file', [$this->applicant, 'passport']));
    $r->assertRedirect();
    expect($r->headers->get('Location'))->not->toContain('/admin');
});

it('downloads documents named after the applicant', function (string $kind, string $filename) {
    $this->applicant->forceFill(['full_name' => 'José A/B "Phipps"', 'passport_scan_path' => 'applicants/test-passport.jpg',
        'photo_path' => 'applicants/p.jpg', 'visa_pdf_path' => 'visas/v.pdf', 'status' => ApplicantStatus::VisaIssued])->save();
    Storage::disk(config('visa.disk'))->put('applicants/p.jpg', 'x');
    Storage::disk(config('visa.disk'))->put('visas/v.pdf', 'x');

    $this->actingAs(User::factory()->processor()->create())
        ->get(route('applicant.file', [$this->applicant, $kind, 'download' => 1]))
        ->assertDownload($filename);
})->with([['passport', 'Jose A B Phipps - Passport.jpg'], ['photo', 'Jose A B Phipps - Photo.jpg'], ['visa', 'Jose A B Phipps - Visa.pdf']]);

it('blocks other applicants from downloads too', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('applicant.file', [$this->applicant, 'passport', 'download' => 1]))
        ->assertForbidden();
});
