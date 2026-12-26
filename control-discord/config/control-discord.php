<?php

return [
    // SHA-256 du jeton du bot, écrit par « php artisan p:control-discord:jeton ». Vide : l'API répond 503.
    'jeton_sha256' => env('CONTROL_DISCORD_JETON_SHA256', ''),
];
