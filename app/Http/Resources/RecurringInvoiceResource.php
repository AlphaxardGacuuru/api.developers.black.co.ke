<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecurringInvoiceResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            "id" => $this->id,
            "clientId" => $this->user->id,
            "clientName" => $this->user->name,
            "clientEmail" => $this->user->email,
            "frequency" => $this->frequency,
            "startDate" => $this->start_date->toDateString(),
            "endDate" => $this->end_date?->toDateString(),
            "nextIssueDate" => $this->next_issue_date->toDateString(),
            "dueInDays" => $this->due_in_days,
            "hasWithholdingTax" => $this->has_withholding_tax,
            "amount" => number_format($this->total),
            "isActive" => $this->is_active,
            "invoicesIssued" => $this->invoices_count,
            "notes" => $this->notes,
            "terms" => $this->terms,
            "invoiceItems" => $this->recurringInvoiceItems,
            "updatedAt" => $this->updated_at,
            "createdAt" => $this->created_at,
        ];
    }
}
