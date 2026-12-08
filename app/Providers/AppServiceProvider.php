<?php

namespace App\Providers;

use App\Support\BranchContext;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // @allbranches ... @endallbranches: only when the superadmin views all branches (e.g. a Branch column).
        Blade::if('allbranches', fn () => BranchContext::viewingAll());
        Blade::if('superadmin', fn () => (bool) auth()->user()?->isSuperadmin());

        // Activity log: every create / update / delete made by a logged-in user.
        \App\Support\ActivityRecorder::register();
    }
}
