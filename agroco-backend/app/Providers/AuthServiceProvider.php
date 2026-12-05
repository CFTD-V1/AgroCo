<?php

namespace App\Providers;

// use Illuminate\Support\Facades\Gate;
use App\Models\Lot;
use App\Models\SoilAnalysis;
use App\Policies\LotPolicy;
use App\Policies\SoilAnalysisPolicy;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        Lot::class => LotPolicy::class,
        SoilAnalysis::class => SoilAnalysisPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        //
    }
}
