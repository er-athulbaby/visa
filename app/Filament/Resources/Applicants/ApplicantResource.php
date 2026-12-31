<?php

namespace App\Filament\Resources\Applicants;

use App\Enums\ApplicantStatus;
use App\Enums\Role;
use App\Filament\Exports\ApplicantExporter;
use App\Filament\Resources\Applicants\Pages\ListApplicants;
use App\Filament\Resources\Applicants\Pages\ViewApplicant;
use App\Models\Applicant;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class ApplicantResource extends Resource
{
    protected static ?string $model = Applicant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $navigationLabel = 'Visa applications';

    protected static ?int $navigationSort = 1;

    public static function getNavigationBadge(): ?string
    {
        if (! static::canViewAny()) {
            return null;
        }
        $n = Applicant::whereIn('status', [ApplicantStatus::Submitted->value, ApplicantStatus::InReview->value])->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Applications not yet processed';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            // Unpaid applications stay hidden, except guests': staff follow those up by email or WhatsApp.
            ->where(fn (Builder $q) => $q
                ->whereNotIn('status', [ApplicantStatus::Draft->value, ApplicantStatus::PendingPayment->value])
                ->orWhereHas('user', fn (Builder $u) => $u->whereNull('password')->where('role', Role::Applicant->value)))
            ->with(['event', 'user']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('full_name')->searchable()->sortable(),
                TextColumn::make('account')->label('')
                    ->state(fn (Applicant $record): ?string => $record->user->isGuest() ? 'Guest' : null)
                    ->badge()->color('warning')
                    ->tooltip('Applied without an account: contact them by email or WhatsApp'),
                TextColumn::make('nationality')->sortable(),
                TextColumn::make('passport_number')->searchable()->copyable(),
                TextColumn::make('event.name')->label('Event'),
                TextColumn::make('status')->badge(),
                TextColumn::make('submitted_at')->label('Submitted')->since()->sortable(),
            ])
            ->defaultSort('submitted_at', 'desc')
            ->filters([
                SelectFilter::make('status')->options(ApplicantStatus::class),
                SelectFilter::make('event')->relationship('event', 'name'),
                SelectFilter::make('nationality')->options(fn () => Applicant::query()->distinct()->orderBy('nationality')->pluck('nationality', 'nationality')->all()),
            ])
            ->headerActions([
                ExportAction::make()->exporter(ApplicantExporter::class)
                    ->visible(fn () => auth()->user()->hasRole(Role::Admin)),
            ])
            ->recordActions([ViewAction::make()])
            ->toolbarActions([
                BulkAction::make('downloadDocuments')
                    ->label('Download passports & photos')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn (Collection $records) => static::zipDocuments($records))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function zipDocuments(Collection $records)
    {
        if ($records->count() > 100) {
            Notification::make()->title('Select at most 100 applications per download.')->warning()->send();

            return null;
        }

        $disk = Storage::disk(config('visa.disk'));
        $zipPath = tempnam(sys_get_temp_dir(), 'docs');
        $keep = false;

        try {
            $zip = new ZipArchive;
            $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

            foreach ($records as $a) {
                $folder = Str::slug($a->full_name).'-'.Str::slug($a->passport_number);
                foreach (['passport', 'photo'] as $kind) {
                    $path = $a->documentPath($kind);
                    if ($path && $disk->exists($path)) {
                        $zip->addFromString("{$folder}/".$a->documentName($kind), $disk->get($path));
                    }
                }
            }

            $empty = $zip->numFiles === 0;
            $zip->close();

            if ($empty) {
                Notification::make()->title('No documents to download')->warning()->send();

                return null;
            }

            $keep = true;

            return response()->download($zipPath, 'applicant-documents-'.now(config('visa.timezone'))->format('Ymd-His').'.zip')->deleteFileAfterSend();
        } finally {
            if (! $keep) {
                @unlink($zipPath);
            }
        }
    }

    private static function downloadAction(string $kind): Action
    {
        return Action::make('download'.ucfirst($kind))
            ->label("Download {$kind}")->button()->color('gray')->icon(Heroicon::OutlinedArrowDownTray)
            ->url(fn (Applicant $record) => route('applicant.file', [$record, $kind, 'download' => 1]))
            ->visible(fn (Applicant $record) => filled($record->documentPath($kind)));
    }

    /** A detail staff can click to copy, e.g. into the government visa form. */
    private static function copyEntry(string $name): TextEntry
    {
        return TextEntry::make($name)->copyable()->copyMessage('Copied')->tooltip('Click to copy')
            ->icon(Heroicon::OutlinedClipboardDocument)->iconPosition(IconPosition::After);
    }

    public static function infolist(Schema $schema): Schema
    {
        $isPdf = fn (Applicant $r) => str_ends_with((string) $r->passport_scan_path, '.pdf');

        $fit = ['style' => 'max-width: 100%; object-fit: contain; object-position: left'];

        return $schema->components([
            Section::make('Applicant')->columns(3)->schema([
                static::copyEntry('full_name'),
                static::copyEntry('email'),
                static::copyEntry('nationality'),
                static::copyEntry('date_of_birth')->date(),
                static::copyEntry('mobile'),
                TextEntry::make('whatsapp')->url(fn (Applicant $r) => 'https://wa.me/'.preg_replace('/\D/', '', $r->whatsapp))->openUrlInNewTab(),
                TextEntry::make('event.name')->label('Event'),
                TextEntry::make('user.name')->label('Submitted by'),
                TextEntry::make('status')->badge(),
            ]),
            Section::make('Passport')->columns(3)->schema([
                static::copyEntry('passport_number'),
                static::copyEntry('issuing_country')->label('Country of issue'),
                static::copyEntry('passport_issue_date')->date()->placeholder('Not provided'),
                static::copyEntry('passport_expiry_date')->date(),
                TextEntry::make('gov_reference_no')->label('Government application number')->placeholder('—'),
                TextEntry::make('correction_note')->placeholder('—'),
            ]),
            // Stacked, and never wider than the card.
            Section::make('Documents')->schema([
                ImageEntry::make('passport_preview')->label('Passport scan')
                    ->state(fn (Applicant $r) => $r->passport_scan_path ? route('applicant.file', [$r, 'passport']) : null)
                    ->imageHeight(320)->extraImgAttributes($fit)->visible(fn (Applicant $r) => ! $isPdf($r))
                    ->belowContent(static::downloadAction('passport')),
                TextEntry::make('passport_pdf')->label('Passport scan')->state('Open PDF')
                    ->url(fn (Applicant $r) => route('applicant.file', [$r, 'passport']))->openUrlInNewTab()
                    ->visible($isPdf)
                    ->belowContent(static::downloadAction('passport')),
                ImageEntry::make('photo_preview')->label('Photo')
                    ->state(fn (Applicant $r) => $r->photo_path ? route('applicant.file', [$r, 'photo']) : null)
                    ->imageHeight(320)->extraImgAttributes($fit)
                    ->belowContent(static::downloadAction('photo')),
                Actions::make([static::downloadAction('visa')->color('primary')])->label('Issued visa'),
            ]),
            Section::make('History')->schema([
                RepeatableEntry::make('statusLogs')->hiddenLabel()->columns(4)->schema([
                    TextEntry::make('created_at')->dateTime()->hiddenLabel(),
                    TextEntry::make('to_status')->badge()->hiddenLabel(),
                    TextEntry::make('user.name')->placeholder('System')->hiddenLabel(),
                    TextEntry::make('note')->placeholder('')->hiddenLabel(),
                ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApplicants::route('/'),
            'view' => ViewApplicant::route('/{record}'),
        ];
    }
}
