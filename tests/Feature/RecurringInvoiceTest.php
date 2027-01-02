<?php

namespace Tests\Feature;

use App\Models\RecurringInvoice;
use App\Models\User;
use App\Notifications\InvoiceNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RecurringInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-03-10 09:00:00');

        Notification::fake();
    }

    protected function schedule(array $overrides = []): array
    {
        return [
            'clientId' => User::factory()
                ->create()->id,
            'frequency' => 'monthly',
            'startDate' => '2027-03-15',
            'endDate' => null,
            'dueInDays' => 14,
            'invoiceItems' => [
                ['item' => 'Hosting', 'description' => 'Server', 'quantity' => 1, 'rate' => 5000, 'amount' => 5000],
                ['item' => 'Support', 'description' => 'Retainer', 'quantity' => 2, 'rate' => 2500, 'amount' => 5000],
            ],
            'hasWithholdingTax' => true,
            'total' => 9500,
            'notes' => 'Thanks',
            'terms' => 'Due in 14 days',
            'isActive' => true,
            ...$overrides,
        ];
    }

    public function test_a_recurring_invoice_can_be_created(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/recurring-invoices', $this->schedule())
            ->assertCreated()
            ->assertJsonPath('message', 'Recurring Invoice Created Successfully')
            ->assertJsonPath('data.nextIssueDate', '2027-03-15')
            ->assertJsonPath('data.amount', '9,500')
            ->assertJsonCount(2, 'data.invoiceItems');
    }

    public function test_a_recurring_invoice_cannot_start_in_the_past(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/recurring-invoices', $this->schedule(['startDate' => '2027-03-09']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('startDate');
    }

    public function test_a_due_schedule_issues_and_emails_an_invoice(): void
    {
        $recurringInvoice = RecurringInvoice::factory()
            ->create(['start_date' => '2027-03-10', 'next_issue_date' => '2027-03-10', 'due_in_days' => 14]);

        $this->artisan('invoices:issue-recurring')
            ->expectsOutput('Issued 1 recurring invoice(s).')
            ->assertSuccessful();

        $invoice = $recurringInvoice->invoices()
            ->with('invoiceItems')
            ->sole();

        $this->assertSame('2027-03-10', $invoice->issue_date->toDateString());
        $this->assertSame('2027-03-24', $invoice->due_date->toDateString());
        $this->assertSame(10000, (int) $invoice->balance);
        $this->assertSame('not_paid', $invoice->status);
        $this->assertCount(1, $invoice->invoiceItems);
        $this->assertSame('2027-04-10', $recurringInvoice->fresh()->next_issue_date->toDateString());

        Notification::assertSentTo($recurringInvoice->user, InvoiceNotification::class);
    }

    public function test_schedules_that_are_not_due_or_paused_are_left_alone(): void
    {
        RecurringInvoice::factory()
            ->create(['start_date' => '2027-03-11', 'next_issue_date' => '2027-03-11']);
        RecurringInvoice::factory()
            ->create(['is_active' => false]);

        $this->artisan('invoices:issue-recurring')
            ->expectsOutput('Issued 0 recurring invoice(s).');

        Notification::assertNothingSent();
    }

    public function test_missed_periods_are_each_issued_with_their_own_date(): void
    {
        $recurringInvoice = RecurringInvoice::factory()
            ->create(['start_date' => '2027-01-10', 'next_issue_date' => '2027-01-10']);

        $this->artisan('invoices:issue-recurring')
            ->expectsOutput('Issued 3 recurring invoice(s).');

        $this->assertSame(
            ['2027-01-10', '2027-02-10', '2027-03-10'],
            $recurringInvoice->invoices()
                ->orderBy('id')
                ->get()
                ->map(fn ($invoice) => $invoice->issue_date->toDateString())
                ->all()
        );
    }

    public function test_a_schedule_stops_after_its_end_date(): void
    {
        $recurringInvoice = RecurringInvoice::factory()
            ->create(['start_date' => '2027-03-10', 'next_issue_date' => '2027-03-10', 'end_date' => '2027-04-01']);

        $this->artisan('invoices:issue-recurring');

        $this->assertFalse($recurringInvoice->fresh()->is_active);
    }

    public function test_monthly_schedules_keep_their_day_after_a_short_month(): void
    {
        $recurringInvoice = RecurringInvoice::factory()
            ->make(['start_date' => '2027-01-31']);

        $this->assertSame('2027-02-28', $recurringInvoice->issueDateFor(1)->toDateString());
        $this->assertSame('2027-03-31', $recurringInvoice->issueDateFor(2)->toDateString());
    }

    public function test_resuming_a_paused_schedule_skips_the_missed_periods(): void
    {
        $recurringInvoice = RecurringInvoice::factory()
            ->create(['start_date' => '2027-01-05', 'next_issue_date' => '2027-01-05', 'is_active' => false]);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->putJson("/api/recurring-invoices/{$recurringInvoice->id}", $this->schedule([
                'clientId' => $recurringInvoice->user_id,
                'startDate' => '2027-01-05',
            ]))
            ->assertOk()
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.nextIssueDate', '2027-04-05');
    }
}
