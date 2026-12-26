<?php

namespace JeanD56\ControlDiscord\Console\Commands;

use App\Traits\EnvironmentWriterTrait;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GenererJeton extends Command
{
    use EnvironmentWriterTrait;

    protected $signature = 'p:control-discord:jeton {--force : Remplacer le jeton existant sans demander}';

    protected $description = 'Crée le jeton du bot Discord et l\'affiche une seule fois';

    public function handle(): int
    {
        if (config('control-discord.jeton_sha256') && !$this->option('force')
            && !$this->confirm("Un jeton existe déjà. Le remplacer ? Le bot n'aura plus accès avec l'ancien.")) {
            return self::FAILURE;
        }

        $jeton = Str::random(64);
        $this->writeToEnvironment(['CONTROL_DISCORD_JETON_SHA256' => hash('sha256', $jeton)]);

        $this->info('Jeton du bot, affiché cette fois seulement :');
        $this->line($jeton);

        return self::SUCCESS;
    }
}
