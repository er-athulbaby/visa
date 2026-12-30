<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Event extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'application_deadline' => 'date',
            'visa_fee' => 'decimal:3',
            'vat_rate' => 'decimal:2',
            'is_open' => 'boolean',
        ];
    }

    public function applicants(): HasMany
    {
        return $this->hasMany(Applicant::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null;
    }

    /** "28 – 31 Jan 2027", "28 Jan – 2 Feb 2027" or "28 Dec 2026 – 2 Jan 2027". */
    public function dateRange(): string
    {
        [$start, $end] = [$this->start_date, $this->end_date];

        return match (true) {
            $start->isSameMonth($end) => $start->format('j').' – '.$end->format('j M Y'),
            $start->isSameYear($end) => $start->format('j M').' – '.$end->format('j M Y'),
            default => $start->format('j M Y').' – '.$end->format('j M Y'),
        };
    }

    /** Bahrain's calendar date, at midnight UTC like the date columns it is compared with. */
    private static function todayInBahrain(): Carbon
    {
        return Carbon::parse(now(config('visa.timezone'))->toDateString());
    }

    /** How long until applications close: "Today", "1 day", "31 days". */
    public function closesIn(): string
    {
        $days = max(0, (int) self::todayInBahrain()->diffInDays($this->application_deadline, false));

        return $days === 0 ? 'Today' : $days.' '.($days === 1 ? 'day' : 'days');
    }

    public function isAcceptingApplications(): bool
    {
        return $this->is_open && self::todayInBahrain()->lte($this->application_deadline);
    }

    public function scopeAcceptingApplications(Builder $query): void
    {
        $query->where('is_open', true)->whereDate('application_deadline', '>=', self::todayInBahrain());
    }

    public function minimumPassportExpiry(): Carbon
    {
        return $this->end_date->copy()->addMonthsNoOverflow(6);
    }
}
