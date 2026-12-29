<?php

use App\Enums\ApplicantStatus;
use App\Enums\PaymentStatus;
use App\Filament\Exports\ApplicantExporter;
use App\Filament\Exports\PaymentExporter;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Applicants\Pages\ViewApplicant;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Applicant;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use App\Services\AppSettings;
use Filament\Actions\Exports\Models\Export;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

// 22:30 UTC on 28 Dec is 01:30 on 29 Dec in Bahrain.
beforeEach(function () {
    Carbon::setTestNow('2026-12-28 22:30:00');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = User::factory()->admin()->create();
});

function latePayment(): Payment
{
    return Payment::create(['user_id' => User::factory()->create()->id, 'event_id' => Event::factory()->create()->id,
        'amount' => 65, 'currency' => 'USD', 'status' => PaymentStatus::Paid, 'paid_at' => now()]);
}

it('shows payments and settings changes in Bahrain time', function () {
    latePayment();
    app(AppSettings::class)->save(['whatsapp_general' => '+97336001234'], $this->admin);

    Livewire::actingAs($this->admin)->test(ListPayments::class)->assertSee('Dec 29, 2026 01:30:00');
    Livewire::actingAs($this->admin)->test(Settings::class)->assertSee('29 Dec 2026, 01:30');
});

it('leaves plain dates such as a birthday alone', function () {
    $a = Applicant::factory()->status(ApplicantStatus::Submitted)->create(['date_of_birth' => '1995-08-27']);

    Livewire::actingAs($this->admin)->test(ViewApplicant::class, ['record' => $a->getRouteKey()])->assertSee('Aug 27, 1995');
});

it('filters payments by the Bahrain day', function () {
    $payment = latePayment();
    $list = Livewire::actingAs($this->admin)->test(ListPayments::class);

    $list->filterTable('created_at', ['from' => '2026-12-29', 'until' => '2026-12-29'])->assertCanSeeTableRecords([$payment]);
    $list->filterTable('created_at', ['from' => '2026-12-28', 'until' => '2026-12-28'])->assertCanNotSeeTableRecords([$payment]);
});

it('exports times in Bahrain time and dates without a time', function () {
    $row = fn (string $exporter, $record, array $columns) => (new $exporter(new Export, array_combine($columns, $columns), []))($record);
    $applicant = Applicant::factory()->create(['submitted_at' => now(), 'date_of_birth' => '1995-08-27', 'passport_issue_date' => null]);

    expect($row(PaymentExporter::class, latePayment(), ['created_at', 'paid_at', 'refunded_at']))->toBe(['2026-12-29 01:30', '2026-12-29 01:30', null])
        ->and($row(ApplicantExporter::class, $applicant, ['submitted_at', 'date_of_birth', 'passport_issue_date']))->toBe(['2026-12-29 01:30', '1995-08-27', null]);
});
