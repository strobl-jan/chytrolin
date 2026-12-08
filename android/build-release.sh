#!/usr/bin/env bash
# Sestaví podepsané release APK.
#   ./build-release.sh          aplikace pro tablet (nahrává se v adminu: Aplikace → Nahrát)
#   ./build-release.sh rodina   appka Rodina pro telefony sourozenců (instaluje se ručně, viz docs/RODINA_ANDROID.md)
# Předpoklady: android/chytrolin.properties (baseUrl, verze, keystore), Android SDK (ANDROID_HOME).
set -euo pipefail
cd "$(dirname "$0")"

[[ -f chytrolin.properties ]] || { echo "Chybí android/chytrolin.properties (viz chytrolin.properties.example)" >&2; exit 1; }
prop() { grep -E "^$1=" chytrolin.properties | cut -d= -f2- | tr -d '\r'; }
[[ -n "$(prop storeFile)" ]] || { echo "V chytrolin.properties chybí storeFile – release musí být podepsané stále stejným klíčem." >&2; exit 1; }
mkdir -p dist

if [[ "${1:-}" == "rodina" ]]; then
    CODE=$(prop familyVersionCode); CODE=${CODE:-1}
    NAME=$(prop familyVersionName); NAME=${NAME:-1.0.0}
    ./gradlew --no-daemon -q :family:clean :family:assembleRelease
    OUT="dist/rodina-${CODE}-${NAME}.apk"
    cp family/build/outputs/apk/release/family-release.apk "$OUT"
    echo "Hotovo: android/$OUT"
    echo "familyVersionCode=$CODE familyVersionName=$NAME"
    echo "SHA-256: $(sha256sum "$OUT" | cut -d' ' -f1)"
    echo "Pošli APK do telefonu a nainstaluj (viz docs/RODINA_ANDROID.md). Při další verzi zvyšte familyVersionCode."
    exit 0
fi

CODE=$(prop versionCode); NAME=$(prop versionName)
./gradlew --no-daemon -q :app:clean :app:assembleRelease
OUT="dist/chytrolin-${CODE}-${NAME}.apk"
cp app/build/outputs/apk/release/app-release.apk "$OUT"
echo "Hotovo: android/$OUT"
echo "versionCode=$CODE versionName=$NAME"
echo "SHA-256: $(sha256sum "$OUT" | cut -d' ' -f1)"
echo "Nahrajte v adminu: Aplikace → Nahrát novou verzi. Při dalším vydání zvyšte versionCode."
