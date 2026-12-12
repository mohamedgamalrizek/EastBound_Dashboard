<?php

namespace App\Models;

use Database\Factories\CompanyExpenseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CompanyExpense extends Model
{
    /** @use HasFactory<CompanyExpenseFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['amount_cents' => 'integer'];
    }
}
