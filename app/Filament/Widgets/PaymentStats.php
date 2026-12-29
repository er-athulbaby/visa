<?php

namespace App\Filament\Widgets;

use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\Payment;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PaymentStats extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->hasRole(Role::Admin, Role::Finance) ?? false;
    }

    protected function getStats(): array
    {
        $count = fn (PaymentStatus $s) => Payment::where('status', $s->value)->count();
        // Currencies are never added together.
        $revenue = Payment::where('status', PaymentStatus::Paid->value)->groupBy('currency')->orderBy('currency')
            ->selectRaw('currency, sum(amount) as total')->toBase()->get()
            ->map(fn ($r) => Money::format($r->currency, $r->total))->implode(' + ');

        return [
            Stat::make('Revenue (paid)', $revenue ?: Money::format('USD', 0)),
            Stat::make('Paid', $count(PaymentStatus::Paid)),
            Stat::make('Failed', $count(PaymentStatus::Failed)),
            Stat::make('Refunded', $count(PaymentStatus::Refunded)),
        ];
    }
}
