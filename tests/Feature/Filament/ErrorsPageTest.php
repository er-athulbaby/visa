<?php

use App\Filament\Pages\Errors;
use App\Models\Applicant;
use App\Models\FailedJob;
use App\Models\User;
use App\Notifications\ApplicantStatusChanged;
use App\Enums\ApplicantStatus;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

const M365_DENIED = 'Unable to send an email: {"error":{"code":"ErrorAccessDenied","message":"Access is denied. Check credentials and try again."}} (code 403)';

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->admin = User::factory()->admin()->create();
    config(['queue.default' => 'database', 'mail.default' => 'broken', 'mail.mailers.broken.transport' => 'broken']);
    Mail::extend('broken', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException(M365_DENIED);
        }

        public function __toString(): string
        {
            return 'broken';
        }
    });
});

/** Queues a real status email and lets a worker fail to send it. */
function failStatusEmail(string $name = 'Sara Ahmed'): FailedJob
{
    $applicant = Applicant::factory()->for(User::factory()->create(['email' => 'payer'.uniqid().'@example.com']))
        ->status(ApplicantStatus::Applied)->create(['full_name' => $name]);
    $applicant->user->notify(new ApplicantStatusChanged($applicant));
    Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1, '--sleep' => 0]);

    return FailedJob::latest('id')->first();
}

it('is only for admins', function (string $role) {
    Livewire::actingAs(User::factory()->{$role}()->create())->test(Errors::class)->assertForbidden();
})->with(['processor', 'finance']);

it('lists a failed email with who it was for and the reason in plain words', function () {
    $job = failStatusEmail();

    Livewire::actingAs($this->admin)->test(Errors::class)
        ->assertCanSeeTableRecords([$job])
        ->assertSee('Status update email: Sara Ahmed')
        ->assertSee(Applicant::sole()->user->email)
        ->assertSee('Microsoft 365 refused: the app has no permission to send email.');
    expect(Errors::getNavigationBadge())->toBe('1');
});

it('tries one again', function () {
    $job = failStatusEmail();

    Livewire::actingAs($this->admin)->test(Errors::class)->callTableAction('retry', $job)->assertNotified();

    expect(FailedJob::count())->toBe(0)->and(DB::table('jobs')->count())->toBe(1)
        ->and(Errors::getNavigationBadge())->toBeNull();
});

it('tries all again', function () {
    failStatusEmail();
    failStatusEmail('Omar Ali');

    Livewire::actingAs($this->admin)->test(Errors::class)->callAction('retryAll')->assertNotified();

    expect(FailedJob::count())->toBe(0)->and(DB::table('jobs')->count())->toBe(2);
});

it('removes one without sending it', function () {
    $job = failStatusEmail();

    Livewire::actingAs($this->admin)->test(Errors::class)->callTableAction('remove', $job);

    expect(FailedJob::count())->toBe(0)->and(DB::table('jobs')->count())->toBe(0);
});

it('rings the bell for active admins, once per burst of failures', function () {
    $processor = User::factory()->processor()->create();
    failStatusEmail();
    failStatusEmail('Omar Ali');

    expect($this->admin->notifications()->count())->toBe(1)
        ->and($processor->notifications()->count())->toBe(0)
        ->and($this->admin->notifications()->sole()->data['actions'][0]['url'])->toContain('/admin/errors');

    Cache::flush(); // the quiet period is over
    failStatusEmail('Ali Omar');
    expect($this->admin->notifications()->count())->toBe(2);
});

it('still lists a job whose applicant was deleted', function () {
    $job = failStatusEmail();
    Applicant::query()->delete();

    Livewire::actingAs($this->admin)->test(Errors::class)->assertOk()->assertSee('Status update email');
});

it('explains the common failures', function (string $exception, string $expected) {
    expect((new FailedJob(['exception' => $exception]))->reason())->toContain($expected);
})->with([
    ['Exception: {"error":"invalid_client","error_description":"AADSTS7000222: The provided client secret keys are expired."}', 'client secret is wrong or has expired'],
    ['Exception: AADSTS700016: Application was not found in the directory', 'Check the tenant ID and client ID'],
    ['Exception: Failed to authenticate on SMTP server with username "x"', 'username or password'],
    ['Exception: Connection could not be established with host "smtp.x:587"', 'could not be reached'],
    ["RuntimeException: Something odd in /var/www/x.php:12\nStack trace:\n#0 secret", 'Something odd'],
]);
