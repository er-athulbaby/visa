<?php

namespace App\Notifications;

use App\Models\Invoice;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PaymentConfirmed extends Notification implements ShouldQueue
{
    use LinksToDashboard, Queueable;

    public function __construct(public Invoice $invoice) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $payment = $this->invoice->payment;
        $count = $payment->applicants()->count();

        $mail = (new MailMessage)
            ->subject("Payment received: Admin Fee – {$payment->event->name}")
            ->line('We received your Administrative Processing Fee payment of '.Money::format($payment->currency, $payment->amount)
                ." for {$count} ".Str::plural('visa application', $count).'.')
            ->line('Our team will now process your application. We will email you when the review starts, if anything needs correcting, and when there is a decision.')
            ->line("Invoice {$this->invoice->number} is attached.")
            ->attachData(
                Storage::disk(config('visa.disk'))->get($this->invoice->pdf_path),
                "{$this->invoice->number}.pdf",
                ['mime' => 'application/pdf'],
            );

        return $this->linkToDashboard($mail, $payment->user);
    }
}
