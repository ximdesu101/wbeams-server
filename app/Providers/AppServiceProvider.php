<?php

namespace App\Providers;

use App\Services\SystemSettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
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
        // Force HTTPS in production (important on Railway)
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        $this->configureDefaults();
        $this->configureMailBranding();
    }

    /**
     * Apply the saved site identity to outgoing mail and email views.
     */
    protected function configureMailBranding(): void
    {
        View::composer('emails.*', function ($view): void {
            $view->with([
                'siteName' => SystemSettingsService::siteName(),
                'siteEmail' => SystemSettingsService::siteEmail(),
                'siteContactNumber' => SystemSettingsService::siteContactNumber(),
            ]);
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction() && ! env('ALLOW_DESTRUCTIVE_COMMANDS', false),
        );

        Password::defaults(function (): Password {
            $rule = Password::min(9)
                ->letters()
                ->mixedCase()
                ->numbers()
                ->symbols();

            return app()->isProduction() ? $rule->uncompromised() : $rule;
        });
    }
}
