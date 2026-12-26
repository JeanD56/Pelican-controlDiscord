<?php

namespace JeanD56\ControlDiscord\Providers;

use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use JeanD56\ControlDiscord\Http\ServeursController;
use JeanD56\ControlDiscord\Http\VerifierJeton;

class ControlDiscordServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Hors du groupe « api » du panel : ces routes ont leur propre jeton, pas une clé d'API liée à un utilisateur.
        Route::middleware([VerifierJeton::class, SubstituteBindings::class])
            ->prefix('/api/control-discord/v1')
            ->name('control-discord.')
            ->group(function () {
                Route::get('/serveurs', [ServeursController::class, 'lister'])->name('serveurs');
                Route::post('/serveurs/{uuid}/actions', [ServeursController::class, 'agir'])->whereUuid('uuid')->name('actions');
            });
    }
}
