<?php

namespace App\Filament\Resources\Applicants\Pages;

use App\Enums\ApplicantStatus;
use App\Filament\Resources\Applicants\ApplicantResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListApplicants extends ListRecords
{
    protected static string $resource = ApplicantResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All')->badge(fn () => ApplicantResource::getEloquentQuery()->count()),
            'draft' => $this->statusTab('Draft', ApplicantStatus::Draft),
            'applied' => $this->statusTab('Applied', ApplicantStatus::Applied),
            'issued' => $this->statusTab('Issued', ApplicantStatus::VisaIssued),
        ];
    }

    private function statusTab(string $label, ApplicantStatus $status): Tab
    {
        return Tab::make($label)
            ->badge(fn () => ApplicantResource::getEloquentQuery()->where('status', $status)->count())
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));
    }
}
