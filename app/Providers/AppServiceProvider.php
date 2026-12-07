<?php

namespace App\Providers;

use App\Models\Member;
use App\Policies\CustomerPolicy;
use App\Policies\ReportPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        Gate::define('view-customers', [CustomerPolicy::class, 'viewAny']);
        Gate::define('view-customer', function ($user, Member $customer) {
            return app(CustomerPolicy::class)->view($user, $customer);
        });
        Gate::define('report-monthly', [ReportPolicy::class, 'viewAny']);
        Gate::define('report-customer', [ReportPolicy::class, 'viewAny']);
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction()
                && ! (bool) env('ALLOW_DESTRUCTIVE_COMMANDS', false),
        );

        Password::defaults(
            fn(): ?Password => app()->isProduction()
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
