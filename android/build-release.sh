#!/usr/bin/env bash
# Sestaví podepsané release APK pro nahrání v adminu (Aplikace → Nahrát).
# Předpoklady: android/chytrolin.properties (baseUrl, versionCode, versionName, keystore), Android SDK (ANDROID_HOME).
set -euo pipefail
cd "$(dirname "$0")"

[[ -f chytrolin.properties ]] || { echo "Chybí android/chytrolin.properties (viz chytrolin.properties.example)" >&2; exit 1; }
prop() { grep -E "^$1=" chytrolin.properties | cut -d= -f2- | tr -d '\r'; }
CODE=$(prop versionCode); NAME=$(prop versionName)
[[ -n "$(prop storeFile)" ]] || { echo "V chytrolin.properties chybí storeFile – release musí být podepsané stále stejným klíčem." >&2; exit 1; }

./gradlew --no-daemon -q clean assembleRelease
mkdir -p dist
OUT="dist/chytrolin-${CODE}-${NAME}.apk"
cp app/build/outputs/apk/release/app-release.apk "$OUT"
echo "Hotovo: android/$OUT"
echo "versionCode=$CODE versionName=$NAME"
echo "SHA-256: $(sha256sum "$OUT" | cut -d' ' -f1)"
echo "Nahrajte v adminu: Aplikace → Nahrát novou verzi. Při dalším vydání zvyšte versionCode."
