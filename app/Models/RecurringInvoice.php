<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RecurringInvoice extends Model
{
    /** @use HasFactory<\Database\Factories\RecurringInvoiceFactory> */
    use HasFactory;

    public const FREQUENCIES = ['weekly', 'monthly', 'quarterly', 'yearly'];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'next_issue_date' => 'date',
        'has_withholding_tax' => 'boolean',
        'is_active' => 'boolean',
    ];

    /**
     * Accesors.
     *
     * @return \Illuminate\Database\Eloquent\Casts\Attribute
     */

    protected function updatedAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) => Carbon::parse($value)->format('d M Y'),
        );
    }

    protected function createdAt(): Attribute
    {
        return Attribute::make(
            get: fn($value) => Carbon::parse($value)->format('d M Y'),
        );
    }

    /*
    * Relationships
    */

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function recurringInvoiceItems()
    {
        return $this->hasMany(RecurringInvoiceItem::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    /*
    * Custom Functions
    */

    /**
     * The issue date of the given period, counted from the start date so monthly
     * schedules started on the 31st come back to the 31st after a short month.
     */
    public function issueDateFor(int $period): Carbon
    {
        return match ($this->frequency) {
            'weekly' => $this->start_date
                ->copy()
                ->addWeeks($period),
            'quarterly' => $this->start_date
                ->copy()
                ->addMonthsNoOverflow($period * 3),
            'yearly' => $this->start_date
                ->copy()
                ->addYearsNoOverflow($period),
            default => $this->start_date
                ->copy()
                ->addMonthsNoOverflow($period),
        };
    }

    /**
     * Move on to the next period, and stop once it falls after the end date.
     */
    public function advance(): void
    {
        $this->periods_passed++;
        $this->next_issue_date = $this->issueDateFor($this->periods_passed);

        if ($this->end_date && $this->next_issue_date->gt($this->end_date)) {
            $this->is_active = false;
        }
    }
}
