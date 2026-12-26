# API de l'extension

Appelée par le bot, sous `/api/control-discord/v1`, avec `Authorization: Bearer <jeton>`. Réponses en JSON. Un client ignore les champs
qu'il ne connaît pas ; `api` n'augmente, avec un nouveau chemin, que si un client existant cesserait de fonctionner.

## `GET /serveurs`

```json
{
  "api": 1,
  "instant": 1790000000,
  "serveurs": [{
    "id": "11111111-1111-4111-8111-111111111111",
    "nom": "Survie",
    "noeud": "machine-1",
    "etat": "running",
    "actions": ["redemarrer", "arreter"],
    "limites": {"processeur": 200, "memoire": 8589934592, "stockage": 0},
    "mesures": {"processeur": 42.5, "memoire": 3221225472, "stockage": 12884901888, "reseau_recu": 1000, "reseau_envoye": 2000, "duree": 3600}
  }]
}
```

- `etat` : état du conteneur dans Pelican (`running`, `offline`, `starting`, `stopping`…), `missing` (la machine ne répond pas ou n'a pas ce
  serveur) ou `bloque` (suspendu, en installation, en maintenance…).
- `actions` : possibles dans cet état, **sans tenir compte des droits** de la personne.
- `processeur` : % d'un cœur ; mémoire, stockage et réseau : octets. `reseau_*` sont des compteurs depuis le démarrage du serveur, `duree` est
  en secondes. Limite `0` : aucune.
- `mesures` : `null` si inconnues. Valeurs du moment, gardées 15 s par le panel ; il n'y a pas d'historique.

## `POST /serveurs/{id}/actions`

```json
{"action": "arreter", "compte": "123456789012345678", "verifier": false}
```

- `action` : `demarrer`, `redemarrer` ou `arreter`. `compte` : identifiant Discord de la personne, **en texte**.
- `verifier: true` : tout est contrôlé, rien n'est envoyé (`{"fait": false}`). Sert avant de demander une confirmation.
- Réussite : `{"fait": true}`, commande acceptée par Wings. L'état change ensuite.

## Erreurs

`{"code": "…", "erreur": "texte pour la personne"}`

| Statut | `code` | Cas |
|---|---|---|
| 401 | `jeton_invalide` | jeton absent ou faux |
| 403 | `compte_inconnu`, `compte_ambigu` | compte Discord relié à aucun compte Pelican, ou à plusieurs |
| 403 | `droit_refuse` | la personne n'a pas ce droit sur ce serveur |
| 404 | `serveur_inconnu` | serveur supprimé |
| 409 | `serveur_bloque`, `etat_incompatible` | suspendu, en installation… ; ou, par exemple, arrêter un serveur déjà arrêté |
| 422 | (aucun) | demande mal formée |
| 502 | `noeud_injoignable` | la machine du serveur ne répond pas ou a refusé |
| 503 | `jeton_absent` | jeton pas encore créé |
