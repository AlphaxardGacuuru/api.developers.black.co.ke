<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringInvoiceItem extends Model
{
    protected $fillable = ['item', 'description', 'quantity', 'rate', 'amount'];
}
