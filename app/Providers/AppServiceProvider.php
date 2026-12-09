<?php

namespace App\Providers;

use Illuminate\Support\Facades\Auth;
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
        View::composer('layouts.app', function ($view) {
            $user = Auth::user();

            if ($user && $user->role === 'member') {
                $userUnreadCount = $user->unreadNotifications()->count();
                $recentNotifications = $user->notifications()->latest()->limit(5)->get();
            } else {
                $userUnreadCount = 0;
                $recentNotifications = collect();
            }

            $view->with([
                'userUnreadCount' => $userUnreadCount,
                'recentNotifications' => $recentNotifications,
            ]);
        });
    }
}
