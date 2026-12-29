<?php

namespace App\Models;

use App\Jobs\GenerateInvoice;
use App\Notifications\ApplicantStatusChanged;
use App\Notifications\NewSubmission;
use App\Notifications\PaymentConfirmed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Str;

/** Laravel's failed_jobs table, described for the staff Errors page. */
class FailedJob extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['failed_at' => 'datetime', 'payload' => 'array'];

    /** What failed, e.g. "Invoice email: BOC-2026-00012". */
    public function what(): string
    {
        $name = $this->payload['displayName'] ?? '';
        $command = $this->command();
        $job = $command instanceof SendQueuedNotifications ? $command->notification : $command;

        [$label, $detail] = match ($name) {
            PaymentConfirmed::class => ['Invoice email', $job?->invoice->number],
            ApplicantStatusChanged::class => ['Status update email', $job?->applicant->full_name],
            NewSubmission::class => ['New application alert', null],
            GenerateInvoice::class => ['Creating an invoice', null],
            default => [Str::headline(class_basename($name)), null],
        };

        return $detail ? "{$label}: {$detail}" : $label;
    }

    /** Email address(es) it was for. */
    public function recipient(): ?string
    {
        $command = $this->command();
        if ($command instanceof GenerateInvoice) {
            return $command->payment->user?->email;
        }

        return $command instanceof SendQueuedNotifications
            ? collect($command->notifiables)->map(fn ($n) => $n instanceof User ? $n->email : ($n->routes['mail'] ?? null))->filter()->implode(', ') ?: null
            : null;
    }

    public function reason(): string
    {
        $error = Str::before((string) $this->exception, "\nStack trace:");

        return match (true) {
            str_contains($error, 'ErrorAccessDenied') => 'Microsoft 365 refused: the app has no permission to send email. BOC IT must grant admin consent for Mail.Send, or allow the From address.',
            Str::contains($error, ['AADSTS7000215', 'AADSTS7000222']) => 'Microsoft 365 sign-in failed: the client secret is wrong or has expired. Enter a new one in Settings.',
            str_contains($error, 'AADSTS') => 'Microsoft 365 sign-in failed. Check the tenant ID and client ID in Settings.',
            str_contains($error, 'Failed to authenticate on SMTP') => 'The mail server refused the username or password. Check them in Settings.',
            str_contains($error, 'Connection could not be established') => 'The mail server could not be reached. Check the server name and port in Settings.',
            str_contains($error, 'ModelNotFoundException') => 'The application or payment no longer exists. Trying again will not help; remove it.',
            default => Str::limit(Str::squish(preg_replace('/ in \/?\S+\.php:\d+$/', '', trim($error))), 300),
        };
    }

    /** The queued job itself; null when a record it needs was deleted. Written by this app's own queue. */
    private function command(): ?object
    {
        return once(function () {
            try {
                return unserialize($this->payload['data']['command']);
            } catch (\Throwable) {
                return null;
            }
        });
    }
}
