<?php

namespace App\Http\Services;

use App\Models\RecurringInvoice;
use Illuminate\Support\Facades\DB;

class RecurringInvoiceService extends Service
{
	/*
	 * Fetch All Recurring Invoices
	 */
	public function index($request)
	{
		return RecurringInvoice::query()
			->with('user', 'recurringInvoiceItems')
			->withCount('invoices')
			->when($request->filled('clientId'), fn ($query) => $query
				->where('user_id', $request->input('clientId')))
			->orderBy('id', 'DESC')
			->paginate($request->per_page ?? 20)
			->appends($request->all());
	}

	/*
	 * Fetch Recurring Invoice
	 */
	public function show($id)
	{
		return RecurringInvoice::query()
			->withCount('invoices')
			->findOrFail($id);
	}

	/*
	 * Save Recurring Invoice
	 */
	public function store($request)
	{
		$recurringInvoice = new RecurringInvoice;
		$recurringInvoice->start_date = $request->startDate;
		$recurringInvoice->next_issue_date = $request->startDate;

		$saved = $this->save($recurringInvoice, $request);

		return [$saved, "Recurring Invoice Created Successfully", $recurringInvoice->loadCount('invoices')];
	}

	/*
	 * Update Recurring Invoice
	 */
	public function update($request, RecurringInvoice $recurringInvoice, bool $restarts)
	{
		if ($restarts) {
			$recurringInvoice->start_date = $request->startDate;
			$recurringInvoice->next_issue_date = $request->startDate;
			$recurringInvoice->periods_passed = 0;
		}

		$resumes = ! $recurringInvoice->is_active && $request->boolean('isActive', true);

		$saved = $this->save($recurringInvoice, $request, $resumes);

		return [$saved, "Recurring Invoice Updated Successfully", $recurringInvoice->loadCount('invoices')];
	}

	/*
	 * Destroy Recurring Invoice. Invoices it already issued are kept.
	 */
	public function destroy($id)
	{
		$ids = explode(",", $id);

		$deleted = RecurringInvoice::whereIn("id", $ids)
			->delete();

		$message = count($ids) > 1 ?
			"Recurring Invoices Deleted Successfully" :
			"Recurring Invoice Deleted Successfully";

		return [$deleted, $message, ""];
	}

	/*
	 * Fill the schedule from the request and replace its items
	 */
	protected function save(RecurringInvoice $recurringInvoice, $request, bool $resumes = false)
	{
		$recurringInvoice->user_id = $request->clientId;
		$recurringInvoice->frequency = $request->frequency;
		$recurringInvoice->end_date = $request->endDate;
		$recurringInvoice->due_in_days = $request->dueInDays;
		$recurringInvoice->has_withholding_tax = $request->boolean('hasWithholdingTax');
		$recurringInvoice->total = $request->total;
		$recurringInvoice->notes = $request->notes;
		$recurringInvoice->terms = $request->terms;
		$recurringInvoice->is_active = $request->boolean('isActive', true);

		// Periods missed while paused are skipped, not billed all at once
		if ($resumes) {
			while ($recurringInvoice->is_active && $recurringInvoice->next_issue_date->lt(today())) {
				$recurringInvoice->advance();
			}
		}

		// A schedule whose next date is after its end date has finished
		if ($recurringInvoice->end_date && $recurringInvoice->next_issue_date->gt($recurringInvoice->end_date)) {
			$recurringInvoice->is_active = false;
		}

		return DB::transaction(function () use ($recurringInvoice, $request) {
			$saved = $recurringInvoice->save();

			$recurringInvoice->recurringInvoiceItems()
				->delete();

			$recurringInvoice->recurringInvoiceItems()
				->createMany(collect($request->invoiceItems)
					->map(fn ($item) => [
						'item' => $item['item'] ?? '',
						'description' => $item['description'],
						'quantity' => $item['quantity'],
						'rate' => $item['rate'],
						'amount' => $item['amount'],
					])
					->all());

			return $saved;
		});
	}
}
