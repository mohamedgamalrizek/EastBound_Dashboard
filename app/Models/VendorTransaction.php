<?php

namespace App\Models;

use Database\Factories\VendorTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VendorTransaction extends Model
{
    /** @use HasFactory<VendorTransactionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['amount_cents' => 'integer'];
    }
}
