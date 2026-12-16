<?php

use App\Http\Controllers\LeadApiController;
use App\Http\Controllers\WebsiteApiController;
use App\Http\Middleware\AuthenticateLeadAppKey;
use App\Http\Middleware\AuthenticateWebsiteAppKey;
use Illuminate\Support\Facades\Route;

Route::post('v1/leads', [LeadApiController::class, 'store'])
    ->middleware(['throttle:lead-api', AuthenticateLeadAppKey::class])
    ->name('api.v1.leads.store');

Route::prefix('v1/website')->name('api.v1.website.')
    ->middleware(['throttle:website-api', AuthenticateWebsiteAppKey::class])
    ->controller(WebsiteApiController::class)->group(function (): void {
        Route::get('globals', 'globals')->name('globals');
        Route::get('pages/{slug}', 'page')->name('page');
        Route::get('legal/{slug}', 'legal')->name('legal');
        Route::get('destinations', 'destinations')->name('destinations');
        Route::get('destinations/{country}/cities/{city}', 'city')->name('city');
        Route::get('destinations/{country}', 'destination')->name('destination');
        Route::get('tours', 'tours')->name('tours');
        Route::get('tours/{slug}', 'tour')->name('tour');
        Route::get('magazine', 'magazine')->name('magazine');
        Route::get('magazine/{slug}', 'article')->name('article');
        Route::get('faqs', 'faqs')->name('faqs');
        Route::get('testimonials', 'testimonials')->name('testimonials');
    });
