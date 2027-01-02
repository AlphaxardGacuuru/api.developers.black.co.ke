<?php

namespace App\Http\Controllers;

use App\Http\Resources\RecurringInvoiceResource;
use App\Http\Services\RecurringInvoiceService;
use App\Models\RecurringInvoice;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RecurringInvoiceController extends Controller
{
    public function __construct(protected RecurringInvoiceService $service) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $recurringInvoices = $this->service->index($request);

        return RecurringInvoiceResource::collection($recurringInvoices);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate($this->rules(startsInFuture: true));

        [$saved, $message, $recurringInvoice] = $this->service->store($request);

        return (new RecurringInvoiceResource($recurringInvoice))->additional([
            'saved' => $saved,
            'message' => $message,
        ]);
    }

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        $recurringInvoice = $this->service->show($id);

        return new RecurringInvoiceResource($recurringInvoice);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $recurringInvoice = RecurringInvoice::findOrFail($id);

        // A new start date or frequency restarts the schedule, so it can't start in the past
        $restarts = $request->input('startDate') !== $recurringInvoice->start_date->toDateString()
            || $request->input('frequency') !== $recurringInvoice->frequency;

        $request->validate($this->rules(startsInFuture: $restarts));

        [$updated, $message, $recurringInvoice] = $this->service->update($request, $recurringInvoice, $restarts);

        return (new RecurringInvoiceResource($recurringInvoice))->additional([
            'updated' => $updated,
            'message' => $message,
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        [$deleted, $message, $recurringInvoice] = $this->service->destroy($id);

        return response([
            "status" => $deleted,
            "message" => $message,
            "data" => $recurringInvoice,
        ], 200);
    }

    /**
     * The rules shared by store and update.
     */
    protected function rules(bool $startsInFuture): array
    {
        return [
            'clientId' => 'required|integer|exists:users,id',
            'frequency' => ['required', Rule::in(RecurringInvoice::FREQUENCIES)],
            'startDate' => ['required', 'date', Rule::when($startsInFuture, 'after_or_equal:today')],
            'endDate' => 'nullable|date|after_or_equal:startDate',
            'dueInDays' => 'required|integer|min:0|max:365',
            'invoiceItems' => 'required|array|min:1',
            'invoiceItems.*.description' => 'required|string|max:500',
            'invoiceItems.*.quantity' => 'required|numeric|min:0.01',
            'invoiceItems.*.rate' => 'required|numeric|min:0',
            'invoiceItems.*.amount' => 'required|numeric|min:0',
            'total' => 'required|numeric|min:0',
            'hasWithholdingTax' => 'boolean',
            'notes' => 'nullable|string|max:1000',
            'terms' => 'nullable|string|max:1000',
            'isActive' => 'boolean',
        ];
    }
}
