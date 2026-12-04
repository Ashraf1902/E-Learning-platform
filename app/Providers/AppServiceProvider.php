<?php

namespace App\Providers;

use App\Models\StudentActivity;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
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
        Paginator::defaultView('vendor.pagination.custom');
        Paginator::defaultSimpleView('vendor.pagination.custom-simple');

        Event::listen(Login::class, function (Login $event) {
            $user = $event->user;

            if ($user && method_exists($user, 'isStudent') && $user->isStudent()) {
                $user->forceFill(['last_seen_at' => now()])->saveQuietly();

                StudentActivity::record(
                    $user->student,
                    'login',
                    'تسجيل الدخول إلى المنصة',
                    ['ip' => request()->ip()],
                    $user
                );
            }
        });

        Event::listen(Logout::class, function (Logout $event) {
            $user = $event->user;

            if ($user && method_exists($user, 'isStudent') && $user->isStudent()) {
                StudentActivity::record($user->student, 'logout', 'تسجيل الخروج من المنصة', [], $user);
            }
        });
    }
}
