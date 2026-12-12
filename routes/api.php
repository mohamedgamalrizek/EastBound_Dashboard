<?php

use App\Http\Controllers\LeadApiController;
use App\Http\Middleware\AuthenticateLeadAppKey;
use Illuminate\Support\Facades\Route;

Route::post('v1/leads', [LeadApiController::class, 'store'])
    ->middleware(['throttle:lead-api', AuthenticateLeadAppKey::class])
    ->name('api.v1.leads.store');
