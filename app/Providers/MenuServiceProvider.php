<?php

namespace App\Providers;

use App\Services\NavigationService;
use Illuminate\Support\ServiceProvider;

class MenuServiceProvider extends ServiceProvider
{
  /**
   * Register services.
   */
  public function register(): void
  {
    //
  }

  /**
   * Bootstrap services.
   */
  public function boot(): void
  {
    // Serve menu metadata from cache only for legacy Blade layouts (Octane-safe)
    $this->app->make('view')->composer('layouts.*', function ($view) {
      $view->with('menuData', [app(NavigationService::class)->rawMenuObject()]);
    });
  }
}
