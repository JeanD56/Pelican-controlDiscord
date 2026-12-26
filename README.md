# Control Discord, extension pour Pelican

Pilote les serveurs de jeux d'un panel [Pelican](https://pelican.dev) depuis des messages Discord : état, CPU, RAM, stockage, réseau, et
boutons **Démarrer**, **Redémarrer**, **Arrêter**. Plusieurs personnes peuvent s'en servir : **les droits sont ceux de Pelican**, vérifiés à
chaque appui.

L'extension ne parle pas à Discord. Elle ajoute au panel une petite API, utilisée par le bot
[homelab-botDiscord](https://github.com/JeanD56/homelab-botDiscord), qui publie les messages.

## Qui peut appuyer

1. Discord donne au bot l'identifiant du compte qui a appuyé.
2. L'extension cherche le compte Pelican relié à ce compte Discord (connexion Discord de Pelican).
3. Elle applique le même contrôle que le panel, pour ce bouton et ce serveur :

| Bouton | Droit Pelican |
|---|---|
| Démarrer | `control.start` |
| Redémarrer | `control.restart` |
| Arrêter | `control.stop` |

Le propriétaire du serveur a tous les droits, un sous-utilisateur ceux qu'on lui a donnés. Un administrateur Pelican qui peut modifier le
serveur peut aussi appuyer, comme dans le panel. Compte non relié, relié à deux comptes Pelican, serveur suspendu, machine qui ne répond
pas : refus. L'action apparaît dans l'activité du serveur, au nom de la personne. L'arrêt forcé (`kill`) n'est pas proposé.

## Installer

Il faut Pelican 1.x. **Essayer d'abord sur une copie du panel.**

1. Dans le panel : **Admin → Plugins → Importer**, avec le `control-discord.zip` de la
   [dernière version](https://github.com/JeanD56/Pelican-controlDiscord/releases), puis **Installer**. À la main : copier le dossier
   `control-discord` dans `plugins/`, puis `php artisan p:plugin:install control-discord`.
2. Créer le jeton du bot. Il ne s'affiche qu'une fois ; le panel n'en garde que l'empreinte (`.env`).

   ```sh
   php artisan p:control-discord:jeton        # Docker : docker exec -it -u www-data <conteneur> php artisan …
   ```

3. Donner au bot `PELICAN_ADRESSE` (adresse du panel) et `PELICAN_JETON`, puis créer les messages dans sa page, onglet **Serveurs**.
4. Activer la connexion Discord dans Pelican (**Admin → Réglages → OAuth**). Chacun relie son compte dans son profil, ou se connecte avec
   Discord.

Désinstaller : **Admin → Plugins**, ou `php artisan p:plugin:uninstall control-discord`. L'extension ne crée aucune table.

## Sécurité

- Qui possède le jeton peut lire l'état de tous les serveurs et agir **au nom de n'importe quel compte relié**, dans la limite de ses
  droits. Le garder comme un mot de passe, et utiliser l'adresse `https` du panel.
- Le remplacer : relancer la commande. L'ancien cesse aussitôt de fonctionner.
- Sans jeton créé, l'API est fermée (`503`).

## Développement

Contrat avec le bot : [docs/api.md](docs/api.md). Les tests tournent dans le code du panel, avec Wings simulé :

```sh
git clone --depth 1 -b v1.0.0 https://github.com/pelican-dev/panel /tmp/panel
(cd /tmp/panel && composer install)
tests/lancer.sh /tmp/panel
```

Publier : changer `version` dans `control-discord/plugin.json`, fusionner, puis pousser le tag `vX.Y.Z` correspondant.

## Licence

MIT, voir [LICENSE](LICENSE).
