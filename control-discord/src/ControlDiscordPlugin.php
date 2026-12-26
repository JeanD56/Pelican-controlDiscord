<?php

namespace JeanD56\ControlDiscord;

use Filament\Contracts\Plugin;
use Filament\Panel;

/** Classe exigée par Pelican. L'extension n'ajoute aucune page : tout passe par son API (ControlDiscordServiceProvider). */
class ControlDiscordPlugin implements Plugin
{
    public function getId(): string
    {
        return 'control-discord';
    }

    public function register(Panel $panel): void {}

    public function boot(Panel $panel): void {}
}
