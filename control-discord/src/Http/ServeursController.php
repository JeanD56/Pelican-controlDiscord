<?php

namespace JeanD56\ControlDiscord\Http;

use App\Enums\ContainerStatus;
use App\Enums\ServerResourceType;
use App\Exceptions\Http\Server\ServerStateConflictException;
use App\Models\Server;
use App\Repositories\Daemon\DaemonServerRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use JeanD56\ControlDiscord\Services\Action;
use JeanD56\ControlDiscord\Services\Droits;
use JeanD56\ControlDiscord\Services\Refus;

/** API lue par le bot Discord. Contrat : docs/api.md du dépôt. */
class ServeursController
{
    private const VERSION_API = 1;

    /** Tous les serveurs, leur état et leurs mesures du moment. Le panel ne garde pas d'historique. */
    public function lister(): JsonResponse
    {
        $serveurs = Server::with(['node', 'transfer'])->orderBy('name')->get();
        Server::preloadDaemonDetails($serveurs);   // une seule demande par nœud, gardée 15 s

        return response()->json([
            'api' => self::VERSION_API,
            'instant' => now()->getTimestamp(),
            'serveurs' => $serveurs->map(fn (Server $serveur) => $this->decrire($serveur))->values(),
        ]);
    }

    /**
     * Vérifie les droits de la personne, puis agit. Avec « verifier », ne fait que vérifier (avant de demander confirmation).
     *
     * @throws Refus
     */
    public function agir(Request $request, string $uuid, Droits $droits, DaemonServerRepository $wings): JsonResponse
    {
        $demande = $request->validate([
            'action' => ['required', Rule::enum(Action::class)],
            'compte' => ['required', 'string', 'regex:/^[0-9]{1,20}$/D'],
            'verifier' => ['sometimes', 'boolean'],
        ]);
        $action = Action::from($demande['action']);
        $serveur = Server::where('uuid', $uuid)->first()
            ?? throw new Refus('serveur_inconnu', "Ce serveur n'existe plus dans Pelican.", 404);

        $utilisateur = $droits->verifier($demande['compte'], $serveur, $action);

        try {
            $serveur->validateCurrentState();
        } catch (ServerStateConflictException) {
            throw new Refus('serveur_bloque', 'Serveur suspendu, en installation ou en maintenance : action impossible.', 409);
        }

        $wings->setServer($serveur);
        $etat = $wings->getState(3) ?? throw new Refus('noeud_injoignable', 'La machine de ce serveur ne répond pas.', 502);
        if (!$action->possible($etat)) {
            throw new Refus('etat_incompatible', "Action impossible dans l'état actuel du serveur.", 409);
        }

        if ($request->boolean('verifier')) {
            return response()->json(['fait' => false]);
        }

        // L'historique d'activité du serveur nomme la personne, pas le bot.
        auth()->setUser($utilisateur);
        try {
            $wings->power($action->signal())->throw();
        } catch (ConnectionException|RequestException $exception) {
            report($exception);
            throw new Refus('noeud_injoignable', "La machine de ce serveur n'a pas confirmé la commande.", 502);
        } finally {
            cache()->forget("resources:$serveur->uuid");
            $serveur->forgetStatus();
        }

        return response()->json(['fait' => true]);
    }

    /** @return array<string, mixed> */
    private function decrire(Server $serveur): array
    {
        $bloque = $serveur->isInConflictState();
        $etat = $bloque ? ContainerStatus::Missing : $serveur->retrieveStatus();
        $mesures = $bloque ? [] : $serveur->retrieveResources();

        return [
            'id' => $serveur->uuid,
            'nom' => $serveur->name,
            'noeud' => $serveur->node->name,
            'etat' => $bloque ? 'bloque' : $etat->value,
            'actions' => $bloque ? [] : Action::possibles($etat),
            // Unités : % d'un cœur, puis octets. 0 = sans limite.
            'limites' => [
                'processeur' => ServerResourceType::CPULimit->getResourceAmount($serveur),
                'memoire' => ServerResourceType::MemoryLimit->getResourceAmount($serveur),
                'stockage' => ServerResourceType::DiskLimit->getResourceAmount($serveur),
            ],
            'mesures' => $mesures === [] ? null : [
                'processeur' => (float) ($mesures['cpu_absolute'] ?? 0),
                'memoire' => (int) ($mesures['memory_bytes'] ?? 0),
                'stockage' => (int) ($mesures['disk_bytes'] ?? 0),
                // Compteurs depuis le démarrage du serveur : le bot en déduit un débit.
                'reseau_recu' => (int) ($mesures['network']['rx_bytes'] ?? 0),
                'reseau_envoye' => (int) ($mesures['network']['tx_bytes'] ?? 0),
                'duree' => intdiv((int) ($mesures['uptime'] ?? 0), 1000),
            ],
        ];
    }
}
