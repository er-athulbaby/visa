<?php

namespace App\Filament\Resources\Payments;

use App\Enums\PaymentStatus;
use App\Filament\Exports\PaymentExporter;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Payments\Pages\ViewPayment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ExportAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static ?int $navigationSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('Date')->dateTime()->sortable(),
                TextColumn::make('user.name')->label('Payer')->searchable(),
                TextColumn::make('event.name')->label('Event'),
                TextColumn::make('applicants_count')->counts('applicants')->label('Applicants'),
                TextColumn::make('amount')->formatStateUsing(fn (Payment $record) => Money::format($record->currency, $record->amount))
                    // One total per currency: they can't be added together.
                    ->summarize(array_map(fn (string $c) => Sum::make("paid_{$c}")->label("Paid total ({$c})")->numeric(Money::decimals($c))
                        ->query(fn ($query) => $query->where('status', PaymentStatus::Paid->value)->where('currency', $c)), ['USD', 'BHD'])),
                TextColumn::make('tap_charge_id')->label('Tap charge')->searchable()->copyable(),
                TextColumn::make('simulated')->label('')
                    ->state(fn (Payment $record): ?string => $record->isSimulated() ? 'Simulated' : null)
                    ->badge()->color('warning')->tooltip('Test-only simulated payment: no money was taken'),
                TextColumn::make('status')->badge(),
            ])
            ->defaultSort('created_at', 'desc')
            ->groups([Group::make('event.name')->label('Event')])
            ->filters([
                SelectFilter::make('status')->options(PaymentStatus::class),
                SelectFilter::make('event')->relationship('event', 'name'),
                Filter::make('created_at')
                    ->schema([DatePicker::make('from'), DatePicker::make('until')])
                    ->query(fn (Builder $query, array $data) => $query // must be named $query: Filament injects it by name
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d, config('visa.timezone'))->startOfDay()->utc()))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d, config('visa.timezone'))->endOfDay()->utc()))),
            ])
            ->headerActions([ExportAction::make()->exporter(PaymentExporter::class)])
            ->recordActions([ViewAction::make()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Payment')->columns(3)->schema([
                TextEntry::make('user.name')->label('Payer'),
                TextEntry::make('user.email')->label('Payer email'),
                TextEntry::make('event.name')->label('Event'),
                TextEntry::make('amount')->formatStateUsing(fn (Payment $record) => Money::format($record->currency, $record->amount)),
                TextEntry::make('status')->badge(),
                TextEntry::make('payment_method')->placeholder('—'),
                TextEntry::make('tap_charge_id')->copyable(),
                TextEntry::make('paid_at')->dateTime()->placeholder('—'),
                TextEntry::make('refunded_at')->dateTime()->placeholder('—'),
            ]),
            Section::make('Applicants covered')->schema([
                RepeatableEntry::make('applicants')->hiddenLabel()->columns(2)->schema([
                    TextEntry::make('full_name')->hiddenLabel(),
                    TextEntry::make('status')->badge()->hiddenLabel(),
                ]),
            ]),
            Section::make('Invoices')->schema([
                RepeatableEntry::make('invoices')->hiddenLabel()->columns(3)->schema([
                    TextEntry::make('number')->hiddenLabel()
                        ->url(fn (Invoice $record) => route('invoices.download', $record))->openUrlInNewTab(),
                    TextEntry::make('type')->hiddenLabel(),
                    TextEntry::make('total')->formatStateUsing(fn (Invoice $record) => Money::format($record->payment->currency, $record->total))->hiddenLabel(),
                ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayments::route('/'),
            'view' => ViewPayment::route('/{record}'),
        ];
    }
}
