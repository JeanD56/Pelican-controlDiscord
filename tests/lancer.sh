#!/bin/sh
# Lance les tests de l'extension dans un panel Pelican de DÉVELOPPEMENT, jamais dans un panel en service.
# Usage : tests/lancer.sh <dossier du code de pelican-dev/panel, avec « composer install » déjà fait>
set -eu
ici=$(cd "$(dirname "$0")/.." && pwd)
panel=${1:?dossier du panel attendu}
[ -d "$panel/vendor/pestphp" ] || { echo "Pest absent : pas un panel de développement." >&2; exit 1; }
rm -rf "$panel/plugins/control-discord"
cp -R "$ici/control-discord" "$panel/plugins/control-discord"
cp "$ici/tests/ControlDiscordTest.php" "$panel/tests/Feature/ControlDiscordTest.php"
cd "$panel"
touch database/testing.sqlite
[ -f .env ] || cp .env.example .env
grep -q '^APP_KEY=.' .env || php artisan key:generate --force
exec php vendor/bin/pest tests/Feature/ControlDiscordTest.php
