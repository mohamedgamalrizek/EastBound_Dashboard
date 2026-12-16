<?php

namespace App\Providers;

use App\Actions\AccessMatrix;
use App\Actions\SystemMailManager;
use App\Models\AccessRole;
use App\Models\CompanyExpense;
use App\Models\Hotel;
use App\Models\PartnerBooking;
use App\Models\SystemSetting;
use App\Models\TravelPackage;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorTransaction;
use App\Models\Website;
use App\Observers\WorkflowObserver;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->extend('mail.manager', fn (MailManager $manager, Application $app): SystemMailManager => new SystemMailManager($app));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach ([Trip::class, PartnerBooking::class, TravelPackage::class, Vendor::class, VendorTransaction::class, CompanyExpense::class, Hotel::class, Website::class, User::class, AccessRole::class, SystemSetting::class] as $model) {
            $model::observe(WorkflowObserver::class);
        }
        foreach (array_unique([...AccessMatrix::permissions(), ...array_merge(...array_values(config('flow.permissions')))]) as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->active && in_array($permission, $user->accessPermissions(), true));
        }
        RateLimiter::for('website-api', fn (Request $request) => Limit::perMinute(180)->by('website-api:'.$request->ip()));
        RateLimiter::for('lead-api', fn (Request $request) => Limit::perMinute(60)->by('lead-api:'.$request->ip()));
        RateLimiter::for('mail-settings', fn (Request $request) => Limit::perMinute(10)->by('mail-settings:'.$request->user()->id));
        RateLimiter::for('mail-test', fn (Request $request) => Limit::perMinute(3)->by('mail-test:'.$request->user()->id));
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
