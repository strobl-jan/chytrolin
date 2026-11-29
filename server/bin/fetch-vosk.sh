#!/usr/bin/env bash
# Stáhne knihovnu vosk-browser a český model pro detekci oslovení (offline na tabletu).
# Soubory jdou do public/assets/vosk/ (mimo git). Kontrolní součty jsou pevné – při změně verze je aktualizujte.
#   vosk-browser 0.0.8 (Apache-2.0)            https://github.com/ccoreilly/vosk-browser
#   vosk-model-small-cs-0.4-rhasspy (MIT)      https://alphacephei.com/vosk/models
set -euo pipefail
DIR="$(cd "$(dirname "$0")/.." && pwd)/public/assets/vosk"
mkdir -p "$DIR"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

LIB_URL="https://registry.npmjs.org/vosk-browser/-/vosk-browser-0.0.8.tgz"
LIB_SHA="fd16fc7e64c935d7a79cf07c8f67d84232b6485376a59144af8a234979a9a4b4"
MODEL_URL="https://alphacephei.com/vosk/models/vosk-model-small-cs-0.4-rhasspy.zip"
MODEL_SHA="287c3bbefc8ad67b4ab9636eecef3d62acc3719990777d03e226db5a7f19fbda"

check() { echo "$2  $1" | sha256sum -c --quiet - || { echo "Nesouhlasí SHA-256 u $1" >&2; exit 1; }; }

if [[ ! -f "$DIR/vosk.js" ]]; then
  echo "→ vosk-browser"
  curl -fsSL -o "$TMP/lib.tgz" "$LIB_URL"
  check "$TMP/lib.tgz" "$LIB_SHA"
  tar xzf "$TMP/lib.tgz" -C "$TMP"
  cp "$TMP/package/dist/vosk.js" "$DIR/vosk.js"
fi

if [[ ! -f "$DIR/model-cs.tar.gz" ]]; then
  echo "→ český model (~45 MB)"
  curl -fsSL -o "$TMP/model.zip" "$MODEL_URL"
  check "$TMP/model.zip" "$MODEL_SHA"
  (cd "$TMP" && unzip -q model.zip && mv vosk-model-small-cs-0.4-rhasspy model && tar czf "$DIR/model-cs.tar.gz" model)
fi
echo "Vosk připraven v $DIR"
ls -la "$DIR"
