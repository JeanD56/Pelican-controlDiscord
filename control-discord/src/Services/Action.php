<?php

namespace JeanD56\ControlDiscord\Services;

use App\Enums\ContainerStatus;
use App\Enums\SubuserPermission;

enum Action: string
{
    case Demarrer = 'demarrer';
    case Redemarrer = 'redemarrer';
    case Arreter = 'arreter';

    /** Signal envoyé à Wings. « kill » n'est volontairement pas proposé. */
    public function signal(): string
    {
        return match ($this) {
            self::Demarrer => 'start',
            self::Redemarrer => 'restart',
            self::Arreter => 'stop',
        };
    }

    public function permission(): SubuserPermission
    {
        return match ($this) {
            self::Demarrer => SubuserPermission::ControlStart,
            self::Redemarrer => SubuserPermission::ControlRestart,
            self::Arreter => SubuserPermission::ControlStop,
        };
    }

    /** Pelican accepte aussi de redémarrer un serveur arrêté ; ici, « Démarrer » suffit. */
    public function possible(ContainerStatus $etat): bool
    {
        return $this === self::Demarrer ? $etat->isStartable() : $etat->isStoppable();
    }

    /** @return list<string> */
    public static function possibles(ContainerStatus $etat): array
    {
        return array_values(array_map(
            fn (self $action) => $action->value,
            array_filter(self::cases(), fn (self $action) => $action->possible($etat)),
        ));
    }
}
