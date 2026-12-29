<?php

use App\Enums\ApplicantStatus;
use App\Filament\Resources\Applicants\ApplicantResource;
use App\Filament\Resources\Applicants\Pages\ListApplicants;
use App\Filament\Resources\Applicants\Pages\ViewApplicant;
use App\Models\Applicant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->processor = User::factory()->processor()->create();
    $this->actingAs($this->processor);
});

it('shows paid applications and hides drafts', function () {
    $submitted = Applicant::factory()->status(ApplicantStatus::Submitted)->create();
    $draft = Applicant::factory()->create();

    Livewire::test(ListApplicants::class)
        ->assertCanSeeTableRecords([$submitted])
        ->assertCanNotSeeTableRecords([$draft]);
});

it('lists applications of every status by default, newest first', function () {
    $done = Applicant::factory()->status(ApplicantStatus::VisaIssued)->create(['submitted_at' => now()->subWeek()]);
    $new = Applicant::factory()->status(ApplicantStatus::Submitted)->create(['submitted_at' => now()]);

    Livewire::test(ListApplicants::class)->assertCanSeeTableRecords([$new, $done], inOrder: true);
});

it('walks an application through correction, issue visa and rejection without claiming it', function () {
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)->create();
    $page = fn () => Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()]);

    $page()->assertActionDoesNotExist('claim')
        ->callAction('requestCorrection', data: ['note' => 'Photo background must be white'])->assertHasNoActionErrors();
    expect($a->fresh())->status->toBe(ApplicantStatus::NeedsCorrection)->correction_note->toBe('Photo background must be white');

    $a->fresh()->transitionTo(ApplicantStatus::Submitted);
    $page()->assertActionHidden('uploadVisa')
        ->callAction('issueVisa', data: ['gov_reference_no' => 'EV-123'])->assertHasNoActionErrors();
    expect($a->fresh())->status->toBe(ApplicantStatus::Applied)->gov_reference_no->toBe('EV-123');

    $page()->assertActionHidden('issueVisa')
        ->callAction('reject', data: ['reason' => 'Refused by immigration'])->assertHasNoActionErrors();
    expect($a->fresh())->status->toBe(ApplicantStatus::Rejected);
});

it('issues a visa without a reference number, also for applications claimed before', function (ApplicantStatus $from) {
    $a = Applicant::factory()->status($from)->create();

    Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->callAction('issueVisa', data: ['gov_reference_no' => ''])->assertHasNoActionErrors();

    expect($a->fresh())->status->toBe(ApplicantStatus::Applied)->gov_reference_no->toBeNull();
})->with([ApplicantStatus::Submitted, ApplicantStatus::InReview]);

it('keeps a saved reference number when issue visa is submitted unchanged', function () {
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)->create(['gov_reference_no' => 'EV-123']);

    Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])->callAction('issueVisa')->assertHasNoActionErrors();

    expect($a->fresh())->status->toBe(ApplicantStatus::Applied)->gov_reference_no->toBe('EV-123');
});

it('rejects a submitted application directly', function () {
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)->create();

    Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->callAction('reject', data: ['reason' => 'Duplicate'])->assertHasNoActionErrors();

    expect($a->fresh()->status)->toBe(ApplicantStatus::Rejected);
});

it('offers a download button for each document', function () {
    $a = Applicant::factory()->status(ApplicantStatus::VisaIssued)->create(['visa_pdf_path' => 'visas/v.pdf']);

    Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->assertSeeInOrder(['Download passport', 'Download photo', 'Download visa'])
        ->assertSeeHtml(e(route('applicant.file', [$a, 'passport', 'download' => 1])))
        ->assertSeeHtml(e(route('applicant.file', [$a, 'photo', 'download' => 1])))
        ->assertSeeHtml(e(route('applicant.file', [$a, 'visa', 'download' => 1])));

    $a->forceFill(['passport_scan_path' => null, 'photo_path' => null, 'visa_pdf_path' => null])->save();
    Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->assertDontSee('Download passport')->assertDontSee('Download photo')->assertDontSee('Download visa');
});

it('lets only admins override a status', function () {
    $a = Applicant::factory()->status(ApplicantStatus::Rejected)->create();

    Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])->assertActionHidden('override');

    $this->actingAs(User::factory()->admin()->create());
    Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->callAction('override', data: ['status' => ApplicantStatus::InReview->value, 'note' => 'Rejected by mistake'])
        ->assertHasNoActionErrors();

    expect($a->fresh()->status)->toBe(ApplicantStatus::InReview);
});

it('keeps finance out of applicant records', function () {
    expect(User::factory()->finance()->create()->can('viewAny', Applicant::class))->toBeFalse();
});

it('forbids finance from the applicant pages', function () {
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)->create();
    $this->actingAs(User::factory()->finance()->create());

    Livewire::test(ListApplicants::class)->assertForbidden();
    Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])->assertForbidden();
});

it('notifies instead of failing when two staff act at once', function () {
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)->create();
    $other = User::factory()->processor()->create();

    // Another processor handles it first; this page still holds the stale "Submitted" copy.
    $a->transitionTo(ApplicantStatus::Applied, $other, attributes: ['gov_reference_no' => 'EV-1']);
    // Only full-row loads (not the lock query's single-column read) are made stale.
    Applicant::retrieved(fn (Applicant $loaded) => $loaded->exists && $loaded->getAttribute("email") !== null ? $loaded->setRawAttributes(
        ['status' => ApplicantStatus::Submitted->value] + $loaded->getAttributes(), true
    ) : null);

    Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->callAction('issueVisa', data: ['gov_reference_no' => 'EV-2'])
        ->assertNotified('This application was already changed by someone else.');

    Applicant::flushEventListeners();
    expect($a->fresh())->status->toBe(ApplicantStatus::Applied)->gov_reference_no->toBe('EV-1');
});

it('uploads the visa pdf and keeps or fills in the reference number', function () {
    Storage::fake(config('visa.disk'));
    $a = Applicant::factory()->status(ApplicantStatus::Applied)->create();

    Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])
        ->callAction('uploadVisa', data: ['gov_reference_no' => 'EV-9', 'visa_pdf' => UploadedFile::fake()->create('visa.pdf', 20, 'application/pdf')])
        ->assertHasNoActionErrors();

    $a->refresh();
    expect($a->status)->toBe(ApplicantStatus::VisaIssued)->and($a->gov_reference_no)->toBe('EV-9')->and($a->visa_pdf_path)->not->toBeNull();
    Storage::disk(config('visa.disk'))->assertExists($a->visa_pdf_path);
});

it('zips documents for selected applicants and warns when there are none', function () {
    Storage::fake(config('visa.disk'));
    $disk = Storage::disk(config('visa.disk'));
    $with = Applicant::factory()->count(2)->status(ApplicantStatus::Submitted)->create();
    $with->each(fn ($x) => $disk->put($x->passport_scan_path, 'p') && $disk->put($x->photo_path, 'i'));

    Livewire::test(ListApplicants::class)
        ->callTableBulkAction('downloadDocuments', $with)
        ->assertFileDownloaded();

    // Files inside carry the applicant's name.
    $zip = new ZipArchive;
    $zip->open(ApplicantResource::zipDocuments($with)->getFile()->getPathname());
    expect($zip->locateName($with[0]->documentName('passport'), ZipArchive::FL_NODIR))->not->toBeFalse()
        ->and($zip->locateName($with[1]->documentName('photo'), ZipArchive::FL_NODIR))->not->toBeFalse();

    $disk->deleteDirectory('applicants');
    Livewire::test(ListApplicants::class)
        ->callTableBulkAction('downloadDocuments', $with)
        ->assertNotified('No documents to download');
});
