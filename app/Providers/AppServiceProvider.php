<?php

namespace App\Providers;

use App\Mail\GmailApiTransport;
use App\Models\Order;
use App\Models\User;
use App\Observers\OrderObserver;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
        View::composer(['public.landing', 'public.privacy', 'public.terms', 'orders.access', 'public.order-progress', 'public.partials.site-footer'], function (\Illuminate\View\View $view): void {
            $brand = request()->route('brand') ?? $view->getData()['orderBrand'] ?? (request()->routeIs('home') ? request()->query('brand') : null) ?? 'kingkadkahwin';
            $channels = config('kingkadkahwin.booking.whatsapp_channels', []);
            $brand = is_string($brand) && isset($channels[$brand]) ? $brand : 'kingkadkahwin';
            $isBrandedPage = $brand !== 'kingkadkahwin' && (request()->routeIs('brand-pages.*') || isset($view->getData()['orderBrand']));

            $view->with([
                'pageBrand' => $brand,
                'pageBrandName' => $channels[$brand]['name'],
                'pageBrandLogo' => config("kingkadkahwin.booking.brand_assets.{$brand}.logo"),
                'pageWhatsApp' => $brand === 'kingkadkahwin'
                    ? config('kingkadkahwin.social.whatsapp')
                    : 'https://wa.me/'.$channels[$brand]['number'],
                'pagePrivacy' => route($isBrandedPage ? "brand-pages.{$brand}.privacy" : 'public.privacy'),
                'pageTerms' => route($isBrandedPage ? "brand-pages.{$brand}.terms" : 'public.terms'),
                'pageHome' => route($isBrandedPage ? "brand-pages.{$brand}.home" : 'home'),
                'pageAccess' => route($isBrandedPage ? "brand-pages.{$brand}.access" : 'orders.access.create'),
                'pageAccessPost' => route($isBrandedPage ? "brand-pages.{$brand}.access.store" : 'orders.access.store'),
                'pageProgress' => route($isBrandedPage ? "brand-pages.{$brand}.progress" : 'public.orders.progress'),
                'pageProgressPost' => route($isBrandedPage ? "brand-pages.{$brand}.progress.lookup" : 'public.orders.progress.lookup'),
            ]);
        });
        Mail::extend('gmail-api', static fn (array $config): GmailApiTransport => new GmailApiTransport(
            clientId: (string) ($config['client_id'] ?? ''),
            clientSecret: (string) ($config['client_secret'] ?? ''),
            refreshToken: (string) ($config['refresh_token'] ?? ''),
        ));

        Order::observe(OrderObserver::class);

        RateLimiter::for('balance-payment', function (Request $request): Limit {
            $orderId = (string) $request->route('orderId');

            return Limit::perMinute(10)->by($request->ip().'|'.$orderId);
        });

        ResetPassword::createUrlUsing(function (User $user, string $token): string {
            return route('admin.password.reset', [
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]);
        });
    }
}
