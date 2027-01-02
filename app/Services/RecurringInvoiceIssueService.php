<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\RecurringInvoice;
use App\Notifications\InvoiceNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Throwable;

class RecurringInvoiceIssueService
{
	/*
	 * Issue every invoice that's due, returning how many were issued
	 */
	public function issueDue(): int
	{
		return RecurringInvoice::query()
			->where('is_active', true)
			->whereDate('next_issue_date', '<=', today())
			->with('recurringInvoiceItems', 'user')
			->get()
			->sum(fn ($recurringInvoice) => $this->issueMissed($recurringInvoice));
	}

	/*
	 * Issue one invoice per period that has come due, so a day the scheduler
	 * missed still bills each period with its own issue date
	 */
	public function issueMissed(RecurringInvoice $recurringInvoice): int
	{
		$issued = 0;

		while ($recurringInvoice->is_active && $recurringInvoice->next_issue_date->lte(today())) {
			$invoice = $this->issue($recurringInvoice);

			$this->email($invoice);

			$issued++;
		}

		return $issued;
	}

	/*
	 * Create the invoice for the current period and move the schedule on, in
	 * one transaction so a period can never be billed twice
	 */
	public function issue(RecurringInvoice $recurringInvoice): Invoice
	{
		return DB::transaction(function () use ($recurringInvoice) {
			$subtotal = $recurringInvoice->recurringInvoiceItems
				->sum('amount');

			$invoice = $recurringInvoice->invoices()
				->forceCreate([
					'user_id' => $recurringInvoice->user_id,
					'issue_date' => $recurringInvoice->next_issue_date,
					'due_date' => $recurringInvoice->next_issue_date
						->copy()
						->addDays($recurringInvoice->due_in_days),
					'total' => $recurringInvoice->total,
					'balance' => $recurringInvoice->total,
					'withholding_tax' => $recurringInvoice->has_withholding_tax ? $subtotal * 0.05 : 0,
					'notes' => $recurringInvoice->notes,
					'terms' => $recurringInvoice->terms,
					'status' => 'not_paid',
				]);

			$recurringInvoice->recurringInvoiceItems
				->each(fn ($item) => $invoice->invoiceItems()
					->forceCreate($item->only('item', 'description', 'quantity', 'rate', 'amount')));

			$recurringInvoice->advance();
			$recurringInvoice->save();

			return $invoice;
		});
	}

	/*
	 * Email the invoice to the client. A failed email is reported but doesn't
	 * stop the rest from being issued, since the invoice itself is saved
	 */
	public function email(Invoice $invoice): void
	{
		try {
			$pdf = Pdf::loadView('invoices.pdf', compact('invoice'))
				->output();

			$invoice->user
				->notify(new InvoiceNotification($invoice, $pdf));
		} catch (Throwable $exception) {
			report($exception);
		}
	}
}
