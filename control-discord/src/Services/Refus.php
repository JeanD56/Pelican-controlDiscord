<?php

namespace JeanD56\ControlDiscord\Services;

use Exception;
use Illuminate\Http\JsonResponse;

/** Demande refusée. Le message est montré tel quel à la personne, dans Discord. */
class Refus extends Exception
{
    public function __construct(public readonly string $motif, string $message, private readonly int $statut = 403)
    {
        parent::__construct($message);
    }

    public function report(): bool
    {
        return true;   // refus normal : rien dans le journal d'erreurs
    }

    public function render(): JsonResponse
    {
        return response()->json(['code' => $this->motif, 'erreur' => $this->getMessage()], $this->statut);
    }
}
