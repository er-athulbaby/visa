<?php

namespace App\Filament\Resources\Applicants\Pages;

use App\Enums\ApplicantStatus;
use App\Enums\Role;
use App\Exceptions\InvalidStatusTransition;
use App\Filament\Resources\Applicants\ApplicantResource;
use App\Models\Applicant;
use App\Models\User;
use App\Services\ApplicantFiles;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use League\ISO3166\ISO3166;

class ViewApplicant extends ViewRecord
{
    protected static string $resource = ApplicantResource::class;

    private function is(ApplicantStatus ...$statuses): bool
    {
        return in_array($this->record->status, $statuses, true);
    }

    /** Runs a transition; a lost race (stale record) becomes a notification instead of a 500. */
    private function applyTransition(ApplicantStatus $to, ?string $note = null, array $attributes = [], bool $override = false): void
    {
        try {
            $this->record->transitionTo($to, auth()->user(), $note, $attributes, $override);
        } catch (InvalidStatusTransition) {
            $this->record->refresh();
            Notification::make()->title('This application was already changed by someone else.')->danger()->send();

            throw new Halt;
        }
    }

    /** Staff fix details or replace documents; recorded in the status history, no email. */
    private function correctAction(): Action
    {
        $countries = collect((new ISO3166)->all())->mapWithKeys(fn ($c) => [$c['alpha3'] => $c['name']])->all();
        $e164 = ['regex:/^\+[1-9]\d{6,14}$/'];

        return Action::make('correct')
            ->label('Correct application')->color('gray')->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn () => Gate::allows('correct', $this->record))
            ->modalDescription('Fix details or replace documents, e.g. after the applicant sent them by email or WhatsApp. The applicant is not emailed.')
            ->fillForm(fn () => [
                ...$this->record->only(['full_name', 'email', 'mobile', 'whatsapp', 'nationality', 'passport_number', 'issuing_country']),
                'date_of_birth' => $this->record->date_of_birth?->toDateString(),
                'passport_issue_date' => $this->record->passport_issue_date?->toDateString(),
                'passport_expiry_date' => $this->record->passport_expiry_date?->toDateString(),
            ])
            ->schema([
                TextInput::make('full_name')->required()->maxLength(255),
                TextInput::make('email')->email()->required()->maxLength(255),
                TextInput::make('mobile')->required()->rules($e164)->helperText('International format, e.g. +97336001234'),
                TextInput::make('whatsapp')->label('WhatsApp')->required()->rules($e164),
                Select::make('nationality')->options($countries)->searchable()->required(),
                DatePicker::make('date_of_birth')->required()->beforeOrEqual('today'),
                TextInput::make('passport_number')->required()->maxLength(20)->regex('/^[A-Za-z0-9]+$/')
                    ->dehydrateStateUsing(fn (?string $state) => strtoupper(trim((string) $state)))
                    ->rule(fn () => Rule::unique('applicants', 'passport_number')
                        ->where('event_id', $this->record->event_id)->ignore($this->record->id))
                    ->validationMessages(['unique' => 'This passport is already registered for this event.']),
                Select::make('issuing_country')->options($countries)->searchable()->required(),
                DatePicker::make('passport_issue_date')->beforeOrEqual('today'),
                DatePicker::make('passport_expiry_date')->required()->after(fn (Get $get) => $get('passport_issue_date') ? 'passport_issue_date' : null)
                    ->afterOrEqual(fn () => $this->record->event->minimumPassportExpiry()->toDateString())
                    ->validationMessages(['after_or_equal' => 'The passport must be valid for at least 6 months after the event ends.']),
                FileUpload::make('passport_scan')->label('Replace passport scan')->storeFiles(false)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'application/pdf'])->maxSize(5120),
                FileUpload::make('photo')->label('Replace photo')->storeFiles(false)->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png'])->maxSize(5120),
                Textarea::make('note')->label('What did you change, and why?')->required()->maxLength(1000),
            ])
            ->action(function (array $data) {
                $record = $this->record;
                $updates = collect($data)->except(['passport_scan', 'photo', 'note'])->all();
                $old = [];

                foreach (['passport_scan' => 'passport_scan_path', 'photo' => 'photo_path'] as $field => $column) {
                    if ($data[$field] ?? null) {
                        $old[] = $record->{$column};
                        $updates[$column] = ApplicantFiles::store($data[$field]);
                    }
                }

                $mailMoved = DB::transaction(function () use ($record, $updates, $data) {
                    $record->update($updates);
                    $moved = $this->moveGuestMail($record);
                    $record->statusLogs()->create([
                        'from_status' => $record->status,
                        'to_status' => $record->status,
                        'user_id' => auth()->id(),
                        'note' => 'Corrected by staff: '.$data['note'],
                    ]);

                    return $moved;
                });

                Storage::disk(config('visa.disk'))->delete(array_filter($old));
                Notification::make()->title('Application corrected')->success()->send();
                if ($mailMoved === false) {
                    Notification::make()->title("Invoice and payment emails still go to {$record->user->email}")
                        ->body('That address is the applicant\'s guest account; the new one is already used by another account or other applications.')
                        ->warning()->persistent()->send();
                }
            });
    }

    /**
     * A guest's invoice and payment mail goes to their (passwordless) account email. When staff fix a mistyped
     * applicant email, move the account too, if it only holds this applicant and the address is free.
     * Returns null when nothing needed moving, true when moved, false when it could not be.
     */
    private function moveGuestMail(Applicant $record): ?bool
    {
        $owner = $record->user;
        $email = strtolower(trim($record->email));

        if (! $owner->isGuest() || $owner->email === $email) {
            return null;
        }

        $free = ! User::whereRaw('lower(email) = ?', [$email])->whereKeyNot($owner->id)->exists();
        if (! $free || $owner->applicants()->count() !== 1) {
            return false;
        }

        $owner->update(['email' => $email]);

        return true;
    }

    protected function getHeaderActions(): array
    {
        $reference = fn () => TextInput::make('gov_reference_no')->label('Government application number (optional)')->maxLength(100);

        return [
            $this->correctAction(),

            Action::make('requestCorrection')
                ->label('Request correction')->color('warning')
                ->visible(fn () => $this->is(ApplicantStatus::Submitted, ApplicantStatus::InReview))
                ->schema([Textarea::make('note')->label('What must the applicant fix?')->required()->maxLength(1000)])
                ->action(fn (array $data) => $this->applyTransition(ApplicantStatus::NeedsCorrection,
                    $data['note'], ['correction_note' => $data['note']])),

            Action::make('issueVisa')
                ->label('Issue visa')
                // InReview: applications claimed before claiming was removed, or set by an admin override.
                ->visible(fn () => $this->is(ApplicantStatus::Submitted, ApplicantStatus::InReview))
                ->modalDescription('The applicant is emailed that the application was submitted to the Bahrain eVisa system.')
                ->fillForm(fn () => ['gov_reference_no' => $this->record->gov_reference_no])
                ->schema([$reference()])
                ->action(fn (array $data) => $this->applyTransition(ApplicantStatus::Applied,
                    attributes: ['gov_reference_no' => $data['gov_reference_no']])),

            Action::make('uploadVisa')
                ->label('Upload visa')->color('success')
                ->visible(fn () => $this->is(ApplicantStatus::Applied))
                ->fillForm(fn () => ['gov_reference_no' => $this->record->gov_reference_no])
                ->schema([$reference(), FileUpload::make('visa_pdf')->label('Visa PDF')->required()
                    ->disk(config('visa.disk'))->directory('visas')->visibility('private')
                    ->acceptedFileTypes(['application/pdf'])->maxSize(5120)])
                ->action(function (array $data) {
                    try {
                        $this->applyTransition(ApplicantStatus::VisaIssued, attributes: [
                            'visa_pdf_path' => $data['visa_pdf'], 'gov_reference_no' => $data['gov_reference_no']]);
                    } catch (Halt $e) {
                        Storage::disk(config('visa.disk'))->delete($data['visa_pdf']);

                        throw $e;
                    }
                }),

            Action::make('reject')
                ->color('danger')->requiresConfirmation()
                ->visible(fn () => $this->is(ApplicantStatus::Submitted, ApplicantStatus::InReview, ApplicantStatus::Applied))
                ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                ->action(fn (array $data) => $this->applyTransition(ApplicantStatus::Rejected,
                    $data['reason'], ['rejection_reason' => $data['reason']])),

            Action::make('override')
                ->label('Override status')->color('gray')
                ->visible(fn () => auth()->user()->hasRole(Role::Admin))
                ->schema([
                    Select::make('status')->options(ApplicantStatus::class)->required(),
                    Textarea::make('note')->label('Reason for override')->required(),
                ])
                ->action(function (array $data) {
                    $status = $data['status'] instanceof ApplicantStatus ? $data['status'] : ApplicantStatus::from($data['status']);
                    $this->applyTransition($status, $data['note'], override: true);
                }),
        ];
    }
}
