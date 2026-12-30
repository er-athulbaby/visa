<?php

use App\Enums\ApplicantStatus;
use App\Filament\Resources\Applicants\Pages\ListApplicants;
use App\Filament\Resources\Applicants\Pages\ViewApplicant;
use App\Models\Applicant;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(User::factory()->processor()->create());
});

it('switches between all, applied and issued applications', function () {
    [$new, $applied, $issued] = array_map(fn ($s) => Applicant::factory()->status($s)->create(),
        [ApplicantStatus::Submitted, ApplicantStatus::Applied, ApplicantStatus::VisaIssued]);

    $page = Livewire::test(ListApplicants::class)->assertCanSeeTableRecords([$new, $applied, $issued]);
    expect(array_map(fn ($tab) => $tab->getLabel(), $page->instance()->getTabs()))->toBe(['all' => 'All', 'draft' => 'Draft', 'applied' => 'Applied', 'issued' => 'Issued']);

    $page->set('activeTab', 'applied')->assertCanSeeTableRecords([$applied])->assertCanNotSeeTableRecords([$new, $issued]);
    $page->set('activeTab', 'issued')->assertCanSeeTableRecords([$issued])->assertCanNotSeeTableRecords([$new, $applied]);
});

it('lists guest drafts under Draft, and keeps drafts from registered applicants private', function () {
    $guest = User::factory()->create(['password' => null]);
    $guestDraft = Applicant::factory()->for($guest)->status(ApplicantStatus::Draft)->create();
    $privateDraft = Applicant::factory()->status(ApplicantStatus::Draft)->create();
    $submitted = Applicant::factory()->status(ApplicantStatus::Submitted)->create();

    Livewire::test(ListApplicants::class)->set('activeTab', 'draft')
        ->assertCanSeeTableRecords([$guestDraft])->assertCanNotSeeTableRecords([$privateDraft, $submitted]);
});

it('lets staff copy each applicant detail as shown', function () {
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)->create([
        'full_name' => 'ANNA MARIA ERIKSSON', 'email' => 'anna@example.test', 'nationality' => 'SWE', 'issuing_country' => 'NOR',
        'passport_number' => 'L898902C3', 'mobile' => '+97336001234', 'date_of_birth' => '1995-08-27',
        'passport_issue_date' => '2021-03-04', 'passport_expiry_date' => '2031-03-03',
    ]);

    $html = html_entity_decode(Livewire::test(ViewApplicant::class, ['record' => $a->getRouteKey()])->html(), ENT_QUOTES);
    preg_match_all("/copy\('([^']*)'/", $html, $m);

    expect($m[1])->toEqualCanonicalizing(['ANNA MARIA ERIKSSON', 'anna@example.test', 'SWE', 'NOR', 'L898902C3', '+97336001234',
        'Aug 27, 1995', 'Mar 4, 2021', 'Mar 3, 2031']);
});
