<?php

namespace JeanD56\ControlDiscord\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Seul le bot, qui connaît le jeton, entre. Le panel n'en garde que l'empreinte. */
class VerifierJeton
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');   // une erreur du panel reste du JSON

        $attendu = (string) config('control-discord.jeton_sha256');
        if (!preg_match('/^[0-9a-f]{64}$/', $attendu)) {
            return response()->json(['code' => 'jeton_absent', 'erreur' => "L'extension n'a pas encore de jeton."], 503);
        }

        if (!hash_equals($attendu, hash('sha256', (string) $request->bearerToken()))) {
            return response()->json(['code' => 'jeton_invalide', 'erreur' => 'Jeton invalide.'], 401);
        }

        return $next($request);
    }
}
