<?php

namespace JeanD56\ControlDiscord\Services;

use App\Models\Server;
use App\Models\User;

/** Du compte Discord au droit dans Pelican. Au moindre doute : refus. */
class Droits
{
    /**
     * Le compte Pelican relié à ce compte Discord, s'il a le droit de faire cette action sur ce serveur.
     *
     * @throws Refus
     */
    public function verifier(string $compteDiscord, Server $serveur, Action $action): User
    {
        $utilisateur = $this->utilisateur($compteDiscord);

        // Même contrôle que le panel et son API : propriétaire, sous-utilisateur avec ce droit, ou administrateur.
        if (!$utilisateur->can($action->permission(), $serveur)) {
            throw new Refus('droit_refuse', "Ton compte Pelican n'a pas ce droit sur ce serveur.");
        }

        return $utilisateur;
    }

    /** @throws Refus */
    private function utilisateur(string $compteDiscord): User
    {
        // Lien écrit par Pelican à la connexion avec Discord (OAuthService::linkUser). Relu en PHP : égalité stricte.
        $trouves = User::whereJsonContains('oauth->discord', $compteDiscord)->limit(10)->get()
            ->filter(fn (User $utilisateur) => ($utilisateur->oauth['discord'] ?? null) === $compteDiscord);

        return match ($trouves->count()) {
            1 => $trouves->first(),
            0 => throw new Refus('compte_inconnu', "Ton compte Discord n'est relié à aucun compte Pelican. Relie-le dans ton profil Pelican."),
            default => throw new Refus('compte_ambigu', 'Ton compte Discord est relié à plusieurs comptes Pelican. Préviens un administrateur.'),
        };
    }
}
