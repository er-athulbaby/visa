<?php

namespace App\Notifications;

use App\Enums\Role;
use App\Filament\Resources\Applicants\ApplicantResource;
use App\Models\Applicant;
use App\Models\Payment;
use App\Models\User;
use App\Services\AppSettings;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Notifications\Notification as PanelNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Notification as Notifications;
use Illuminate\Support\Str;

/** Tells admins about applications that were just paid: one message per payment, however many people it covers. */
class NewSubmission extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param Collection<int, Applicant> $applicants */
    public function __construct(public Payment $payment, public Collection $applicants)
    {
        $this->afterCommit();
    }

    /** Bell for every active admin; email to the addresses in Settings, or to those admins when none are saved. */
    public static function dispatch(Payment $payment, Collection $applicants): void
    {
        $admins = User::where('role', Role::Admin)->where('is_active', true)->get();
        $saved = app(AppSettings::class)->get('submission_emails');
        $emails = $saved ? explode(',', $saved) : $admins->pluck('email')->all();

        Notifications::send($admins, new self($payment, $applicants));
        foreach ($emails as $email) {
            Notifications::route('mail', $email)->notify(new self($payment, $applicants));
        }
    }

    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? ['database'] : ['mail'];
    }

    public function toDatabase(User $notifiable): array
    {
        return PanelNotification::make()
            ->title(e($this->title())) // Filament renders titles as HTML, and applicants type their own names
            ->body(e($this->payment->event->name))
            ->icon('heroicon-o-identification')
            ->actions([Action::make('open')->label('Open')->url($this->url())->markAsRead()])
            ->getDatabaseMessage();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title())
            ->line("Event: {$this->payment->event->name}")
            ->line('Paid: '.Money::format($this->payment->currency, $this->payment->amount));

        foreach ($this->applicants as $a) {
            $mail->line($this->plain("{$a->full_name}, {$a->nationality}, {$a->email}, {$a->mobile}"));
        }

        return $mail->line('The passport and photo are in the staff panel.')->action('Open in the staff panel', $this->url());
    }

    private function title(): string
    {
        $who = $this->applicants->count() === 1
            ? 'New application: '.$this->applicants->first()->full_name
            : "New applications: {$this->applicants->count()} people";

        return ($this->payment->isSimulated() ? '[TEST] ' : '').$who;
    }

    private function url(): string
    {
        return $this->applicants->count() === 1
            ? ApplicantResource::getUrl('view', ['record' => $this->applicants->first()], panel: 'admin')
            : ApplicantResource::getUrl('index', panel: 'admin');
    }

    /** Mail lines are Markdown: drop what would let an applicant put a link or formatting in a staff email. */
    private function plain(string $text): string
    {
        return Str::squish(str_replace(['[', ']', '<', '>', '`', '*', '\\'], ' ', $text));
    }
}
