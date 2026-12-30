<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RaBillingProfile extends Model
{
    public const FIELDS = [
        'project', 'bill_to', 'client_gstin', 'client_address', 'client_contact', 'vendor_code',
        'supplier_address', 'supplier_gstin', 'supplier_contact', 'bank_name', 'bank_account', 'bank_ifsc',
    ];

    protected $fillable = ['purchase_order_id', ...self::FIELDS];
}
