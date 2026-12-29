<?php

use App\Enums\ApplicantStatus;
use App\Filament\Resources\Applicants\Pages\ListApplicants;
use App\Filament\Resources\Applicants\Pages\ViewApplicant;
use App\Models\Applicant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    Storage::fake(config('visa.disk'));
    $this->processor = User::factory()->processor()->create();
});

it('shows a Guest badge for applications from passwordless accounts', function () {
    $guest = Applicant::factory()->for(User::factory()->state(['password' => null]))->status(ApplicantStatus::Submitted)->create();
    $member = Applicant::factory()->status(ApplicantStatus::Submitted)->create();

    Livewire::actingAs($this->processor)->test(ListApplicants::class)
        ->assertTableColumnStateSet('account', 'Guest', $guest)
        ->assertTableColumnStateNotSet('account', 'Guest', $member);
});

it('lets a processor correct details and replace the photo and passport, logging it without emailing', function () {
    $disk = Storage::disk(config('visa.disk'));
    $disk->put('applicants/old-photo.jpg', 'x');
    $disk->put('applicants/old-scan.jpg', 'x');
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)
        ->create(['photo_path' => 'applicants/old-photo.jpg', 'passport_scan_path' => 'applicants/old-scan.jpg']);

    Livewire::actingAs($this->processor)->test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->callAction('correct', data: [
            'full_name' => 'Fixed Name',
            'photo' => UploadedFile::fake()->image('p.jpg'),
            'passport_scan' => UploadedFile::fake()->image('s.png'),
            'note' => 'New photo via WhatsApp',
        ])
        ->assertHasNoActionErrors();

    $a->refresh();
    expect($a->full_name)->toBe('Fixed Name')
        ->and($a->status)->toBe(ApplicantStatus::Submitted)
        ->and($a->photo_path)->toStartWith('applicants/')->not->toBe('applicants/old-photo.jpg')
        ->and($a->passport_scan_path)->toEndWith('.jpg')->not->toBe('applicants/old-scan.jpg');
    $disk->assertMissing('applicants/old-photo.jpg');
    $disk->assertMissing('applicants/old-scan.jpg');
    $disk->assertExists($a->photo_path);

    $log = $a->statusLogs()->latest('id')->first();
    expect($log->note)->toBe('Corrected by staff: New photo via WhatsApp')
        ->and($log->user_id)->toBe($this->processor->id)
        ->and($log->from_status)->toBe(ApplicantStatus::Submitted)
        ->and($log->to_status)->toBe(ApplicantStatus::Submitted);
    Notification::assertNothingSent();
});

it('keeps the passport number unique per event when staff correct it', function () {
    $other = Applicant::factory()->status(ApplicantStatus::Submitted)->create(['passport_number' => 'X1234567']);
    $a = Applicant::factory()->for($other->event)->status(ApplicantStatus::Submitted)->create();

    Livewire::actingAs($this->processor)->test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->callAction('correct', data: ['passport_number' => 'X1234567', 'note' => 'typo'])
        ->assertHasActionErrors(['passport_number']);
});

it('hides Correct application from finance and on issued or rejected applications', function () {
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)->create();

    // Finance can't open application pages at all; the rule must refuse them too.
    expect(Gate::forUser(User::factory()->finance()->create())->allows('correct', $a))->toBeFalse()
        ->and(Gate::forUser($this->processor)->allows('correct', $a))->toBeTrue();

    foreach ([ApplicantStatus::VisaIssued, ApplicantStatus::Rejected] as $status) {
        $done = Applicant::factory()->status($status)->create();
        Livewire::actingAs($this->processor)->test(ViewApplicant::class, ['record' => $done->getRouteKey()])
            ->assertActionHidden('correct');
    }
});

it('lets staff find unpaid guest applications but still hides account holders\' drafts', function () {
    $guestDraft = Applicant::factory()->for(User::factory()->state(['password' => null]))->create();
    $memberDraft = Applicant::factory()->create();

    Livewire::actingAs($this->processor)->test(ListApplicants::class)
        ->filterTable('status', ApplicantStatus::Draft->value)
        ->assertCanSeeTableRecords([$guestDraft])
        ->assertCanNotSeeTableRecords([$memberDraft]);
});

it('moves a guest\'s mail to the corrected email address', function () {
    $guest = User::factory()->create(['email' => 'typo@exmaple.com', 'password' => null]);
    $a = Applicant::factory()->for($guest)->status(ApplicantStatus::Submitted)->create(['email' => 'typo@exmaple.com']);

    Livewire::actingAs($this->processor)->test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->callAction('correct', data: ['email' => 'Right@Example.com', 'note' => 'Email typo'])
        ->assertHasNoActionErrors();

    expect($guest->fresh()->email)->toBe('right@example.com')->and($a->fresh()->email)->toBe('Right@Example.com');
});

it('leaves an account holder\'s login email alone when staff correct the applicant email', function () {
    $member = User::factory()->create(['email' => 'manager@example.com']);
    $a = Applicant::factory()->for($member)->status(ApplicantStatus::Submitted)->create();

    Livewire::actingAs($this->processor)->test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->callAction('correct', data: ['email' => 'athlete@example.com', 'note' => 'x'])->assertHasNoActionErrors();

    expect($member->fresh()->email)->toBe('manager@example.com');
});

it('does not move a guest\'s mail onto an address that belongs to another account', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $guest = User::factory()->create(['email' => 'typo@exmaple.com', 'password' => null]);
    $a = Applicant::factory()->for($guest)->status(ApplicantStatus::Submitted)->create();

    Livewire::actingAs($this->processor)->test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->callAction('correct', data: ['email' => 'taken@example.com', 'note' => 'x'])->assertHasNoActionErrors();

    expect($guest->fresh()->email)->toBe('typo@exmaple.com');
});

it('lets staff correct an application that has no date of issue', function () {
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)->create(['passport_issue_date' => null]);

    Livewire::actingAs($this->processor)->test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->assertSee('Not provided')
        ->callAction('correct', data: ['full_name' => 'Fixed Name', 'note' => 'typo'])
        ->assertHasNoActionErrors();

    expect($a->fresh())->full_name->toBe('Fixed Name')->passport_issue_date->toBeNull();
});
