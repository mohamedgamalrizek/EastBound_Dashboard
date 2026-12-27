<?php

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\B2bController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HotelController;
use App\Http\Controllers\InsightsController;
use App\Http\Controllers\LeadTrashController;
use App\Http\Controllers\MailSettingController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\RoleAccessController;
use App\Http\Controllers\SystemSettingController;
use App\Http\Controllers\TripController;
use App\Http\Controllers\UserAccessController;
use App\Http\Controllers\WebsiteStudioController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;

Route::get('/', function (): RedirectResponse {
    return to_route('login');
})->name('home');

Route::middleware('guest:web')->group(function (): void {
    Route::inertia('b2b/login', 'auth/B2bLogin', ['staff' => true])->name('b2b.login');
    Route::post('b2b/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')->name('b2b.login.store');
    Route::inertia('partner/login', 'auth/B2bLogin', ['staff' => false])->name('partner.login');
    Route::post('partner/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')->name('partner.login.store');
});

Route::post('b2b/logout', function (Request $request, AuthenticatedSessionController $session): RedirectResponse {
    $partner = $request->user()->workflowRole() === 'b2b';
    abort_unless($partner || $request->user()->usesB2bStaffPortal(), 403);
    $session->destroy($request);

    return to_route($partner ? 'partner.login' : 'b2b.login');
})->middleware('auth:web')->name('b2b.logout');

Route::get('website-assets/logo/{filename}', [WebsiteStudioController::class, 'logo'])
    ->where('filename', '[A-Za-z0-9]+\.(png|jpg|jpeg|webp)')
    ->name('website-studio.logo');
Route::get('system-assets/{asset}', [SystemSettingController::class, 'asset'])->name('system-settings.asset');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])->middleware('can:notifications.view')->name('notifications.index');
    Route::get('notifications/feed', [NotificationController::class, 'feed'])->middleware('can:notifications.view')->name('notifications.feed');
    Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->middleware('can:notifications.mark_read')->name('notifications.read-all');
    Route::post('notifications/{notification}/read', [NotificationController::class, 'update'])->whereUuid('notification')->middleware('can:notifications.mark_read')->name('notifications.update');
    Route::get('notifications/{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->middleware('can:notifications.view')->name('notifications.open');
    Route::post('insights/websites', [InsightsController::class, 'website'])->name('insights.website');
    Route::get('insights', [InsightsController::class, 'index'])->name('insights.index');
    Route::get('hotels', [HotelController::class, 'index'])->name('hotels.index');
    Route::delete('hotels/{hotel}', [HotelController::class, 'destroy'])->name('hotels.destroy');
    Route::post('hotels', [HotelController::class, 'store'])->name('hotels.store');
    Route::post('hotels/activities', [HotelController::class, 'activity'])->name('hotels.activity');
    Route::get('hotels/{hotel}', [HotelController::class, 'show'])->name('hotels.show');
    Route::post('hotels/{hotel}/categories', [HotelController::class, 'category'])->name('hotels.category');
    Route::get('accounting', [AccountingController::class, 'index'])->name('accounting.index');
    Route::delete('accounting/vendors/{vendor}', [AccountingController::class, 'destroyVendor'])->name('accounting.destroyVendor');
    Route::post('accounting/vendors', [AccountingController::class, 'vendor'])->name('accounting.vendor');
    Route::post('accounting/vendors/{vendor}/transactions', [AccountingController::class, 'transaction'])->name('accounting.transaction');
    Route::post('accounting/expenses', [AccountingController::class, 'expense'])->name('accounting.expense');
    Route::delete('accounting/expenses/{expense}', [AccountingController::class, 'destroyExpense'])->name('accounting.destroyExpense');
    Route::get('accounting/expenses/{expense}/receipt', [AccountingController::class, 'receipt'])->name('accounting.receipt');
    Route::get('b2b', [B2bController::class, 'index'])->name('b2b.index');
    Route::post('b2b/bookings/{booking}/payments', [B2bController::class, 'payment'])->name('b2b.payment');
    Route::get('b2b/bookings/{booking}/payments/{payment}/receipt', [B2bController::class, 'receipt'])->name('b2b.receipt');
    Route::get('b2b/bookings/{booking}/travelers/{index}/copy', [B2bController::class, 'travelerCopy'])->whereNumber('index')->name('b2b.travelerCopy');
    Route::post('b2b/tailor-made', [B2bController::class, 'tailorMade'])->name('b2b.tailorMade');
    Route::post('b2b/packages', [B2bController::class, 'package'])->name('b2b.package');
    Route::patch('b2b/packages/{package}/visibility', [B2bController::class, 'packageVisibility'])->name('b2b.package-visibility');
    Route::post('b2b/packages/{package}/book', [B2bController::class, 'book'])->name('b2b.book');
    Route::post('b2b/bookings/{booking}', [B2bController::class, 'decision'])->name('b2b.decision');
    Route::delete('b2b/partners/{user}', [B2bController::class, 'destroyPartner'])->name('b2b.destroyPartner');
    Route::post('b2b/partners', [B2bController::class, 'partner'])->name('b2b.partner');
    Route::get('trips', [TripController::class, 'index'])->name('trips.index');
    Route::get('trips/follow-ups', [TripController::class, 'followups'])->name('trips.followups');
    Route::post('trips', [TripController::class, 'store'])->name('trips.store');
    Route::get('trips/deleted', [LeadTrashController::class, 'index'])->name('trips.trash.index');
    Route::post('trips/deleted/{lead}/restore', [LeadTrashController::class, 'restore'])->whereNumber('lead')->name('trips.trash.restore');
    Route::delete('trips/deleted/{lead}', [LeadTrashController::class, 'purge'])->whereNumber('lead')->name('trips.trash.purge');
    Route::delete('trips/{trip}', [LeadTrashController::class, 'destroy'])->name('trips.destroy');
    Route::get('trips/{trip}', [TripController::class, 'show'])->name('trips.show');
    Route::get('trips/{trip}/customer-profile', [TripController::class, 'customerProfile'])->name('trips.customer-profile');
    Route::post('trips/{trip}', [TripController::class, 'update'])->name('trips.update');
    Route::get('trips/{trip}/passport/{traveler}', [TripController::class, 'passport'])->name('trips.passport');
    Route::get('trips/{trip}/proof/{payment}', [TripController::class, 'proof'])->name('trips.proof');
    Route::get('website-studio', [WebsiteStudioController::class, 'index'])->name('website-studio.index');
    Route::post('website-studio', [WebsiteStudioController::class, 'save'])->name('website-studio.save');
    Route::patch('website-studio/{entry}/publication', [WebsiteStudioController::class, 'publication'])->name('website-studio.publication');
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::post('system-settings/mail', [MailSettingController::class, 'update'])->middleware('throttle:mail-settings')->name('system-settings.mail.update');
    Route::post('system-settings/mail/test', [MailSettingController::class, 'test'])->middleware('throttle:mail-test')->name('system-settings.mail.test');
    Route::post('system-settings/lead-api-key', [SystemSettingController::class, 'leadApiKey'])->middleware('throttle:10,1')->name('system-settings.lead-api-key');
    Route::get('system-settings', [SystemSettingController::class, 'index'])->name('system-settings.index');
    Route::post('system-settings', [SystemSettingController::class, 'update'])->name('system-settings.update');
    Route::get('roles', [RoleAccessController::class, 'index'])->name('roles.index');
    Route::post('roles', [RoleAccessController::class, 'store'])->name('roles.store');
    Route::put('roles/{role}', [RoleAccessController::class, 'update'])->name('roles.update');
    Route::delete('roles/{role}', [RoleAccessController::class, 'destroy'])->name('roles.destroy');
    Route::get('users', [UserAccessController::class, 'index'])->name('users.index');
    Route::post('users', [UserAccessController::class, 'store'])->name('users.store');
    Route::patch('users/{user}', [UserAccessController::class, 'update'])->name('users.update');
    Route::delete('users/{user}', [UserAccessController::class, 'destroy'])->name('users.destroy');
});

require __DIR__.'/settings.php';
