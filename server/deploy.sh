#!/usr/bin/env bash
# Nasazení na VPS: stáhne nový kód, aplikuje migrace a zapíše verzi.
# Použití (na serveru, ve složce repa):  ./server/deploy.sh
set -euo pipefail

REPO_DIR="$(cd "$(dirname "$0")/.." && pwd)"
SERVER_DIR="$REPO_DIR/server"
PHP_BIN="${PHP_BIN:-php}"

cd "$REPO_DIR"

if [[ ! -f "$SERVER_DIR/config.php" ]]; then
  echo "Chybí server/config.php – zkopírujte config.example.php a vyplňte ho." >&2
  exit 1
fi

echo "→ git pull"
if ! git diff --quiet || ! git diff --cached --quiet; then
  echo "CHYBA: na serveru jsou ručně upravené soubory, git pull by je přepsal:" >&2
  git status --short --untracked-files=no >&2
  echo "Pokud jsou ty úpravy už v repu, zahoďte je:  git checkout -- <soubor>   a spusťte deploy znovu." >&2
  exit 1
fi
git pull --ff-only

echo "→ kontrola syntaxe PHP"
find "$SERVER_DIR" -name '*.php' -not -path '*/storage/*' -print0 \
  | xargs -0 -n1 "$PHP_BIN" -l >/dev/null

echo "→ migrace databáze"
"$PHP_BIN" "$SERVER_DIR/bin/migrate.php"

echo "→ složky ve storage"
mkdir -p "$SERVER_DIR"/storage/{cache,logs,recipes,photos,backgrounds,library,video-inbox} "$SERVER_DIR"/public/apk

echo "→ Vosk (detekce oslovení)"
"$SERVER_DIR/bin/fetch-vosk.sh" >/dev/null || echo "   POZOR: Vosk se nepodařilo stáhnout – oslovení nebude fungovat, tlačítko Mluvit ano."

echo "→ verze nasazení"
git rev-parse --short=12 HEAD > "$SERVER_DIR/storage/version.txt"
echo "   $(cat "$SERVER_DIR/storage/version.txt")"

echo "Hotovo. Tablety se obnoví samy do 5 minut, až budou v klidu."
