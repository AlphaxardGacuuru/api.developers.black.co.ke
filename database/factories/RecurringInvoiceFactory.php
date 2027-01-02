<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\RecurringInvoice>
 */
class RecurringInvoiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'frequency' => 'monthly',
            'start_date' => today(),
            'next_issue_date' => today(),
            'due_in_days' => 30,
            'total' => 10000,
            'terms' => 'Payment is due within 30 days of invoice date.',
        ];
    }

    /**
     * Give the schedule one line item that adds up to its total.
     */
    public function configure(): static
    {
        return $this->afterCreating(fn ($recurringInvoice) => $recurringInvoice
            ->recurringInvoiceItems()
            ->create([
                'item' => 'Hosting',
                'description' => 'Monthly hosting',
                'quantity' => 1,
                'rate' => $recurringInvoice->total,
                'amount' => $recurringInvoice->total,
            ]));
    }
}
