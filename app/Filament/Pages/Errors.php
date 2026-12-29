<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Models\FailedJob;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Artisan;

/** Admin-only: emails and invoices that failed in the background, with a way to try them again. */
class Errors extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static ?int $navigationSort = 95;

    protected ?string $subheading = 'Emails and invoices that could not be sent or created. Fix the cause first, then try again.';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole(Role::Admin);
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) (FailedJob::count() ?: '') ?: null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(FailedJob::query())
            ->defaultSort('id', 'desc')
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('failed_at')->label('When')->dateTime(),
                TextColumn::make('what')->label('What failed')->state(fn (FailedJob $record) => $record->what())->wrap(),
                TextColumn::make('recipient')->label('For')->state(fn (FailedJob $record) => $record->recipient())->placeholder('—')->wrap(),
                TextColumn::make('reason')->state(fn (FailedJob $record) => $record->reason())->wrap(),
            ])
            ->recordActions([
                Action::make('retry')->label('Try again')->icon(Heroicon::OutlinedArrowPath)
                    ->action(fn (FailedJob $record) => $this->retry($record->uuid)),
                Action::make('remove')->color('gray')->icon(Heroicon::OutlinedTrash)->requiresConfirmation()
                    ->modalDescription('It will not be sent. This cannot be undone.')
                    ->action(fn (FailedJob $record) => $record->delete()),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading('No errors')
            ->emptyStateDescription('Every email and invoice went through.');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('retryAll')->label('Try all again')->icon(Heroicon::OutlinedArrowPath)->requiresConfirmation()
                ->visible(fn () => FailedJob::exists())
                ->action(fn () => $this->retry('all')),
        ];
    }

    private function retry(string $id): void
    {
        Artisan::call('queue:retry', ['id' => [$id]]);
        Notification::make()->title('Trying again')->body('If it fails again, it will come back to this list within a minute or so.')->success()->send();
    }
}
