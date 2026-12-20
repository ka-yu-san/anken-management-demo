<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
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
        // Validate the range before passing the route value to an int parameter.
        Route::bind('project', static function (string $value): int {
            $id = filter_var(ltrim($value, '0'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            abort_if($id === false, 404);

            return $id;
        });
    }
}
