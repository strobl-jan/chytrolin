# Příprava tabletu (Blackview Tab 20, Android 15)

Cíl: po zapnutí naběhne Chytrolín přes celý displej, nedá se z něj odejít, mikrofon je povolený
a aktualizace APK se instalují bez dotazu. Aplikace k tomu musí být **device owner** – to jde
nastavit jen na tabletu **bez Google účtu**, typicky hned po továrním resetu.

## 0. Co budete potřebovat
- Počítač s `adb` (Android platform-tools) a USB kabel.
- Hotový web na VPS a spárovací token z adminu (Zařízení → Přidat).
- Release APK podepsané vaším klíčem (`android/build-release.sh`).

## 1. Podpisový klíč (jen jednou, pak ho pečlivě uschovejte)
```bash
keytool -genkeypair -v -keystore ~/keys/chytrolin.jks -alias chytrolin \
  -keyalg RSA -keysize 4096 -validity 36500
```
- Keystore a hesla **nikdy necommitovat**, zálohujte je mimo server.
- Když klíč ztratíte, aktualizace nepůjde nainstalovat – bude nutný tovární reset tabletu.

## 2. Sestavení APK
```bash
cp android/chytrolin.properties.example android/chytrolin.properties
nano android/chytrolin.properties     # baseUrl, versionCode, versionName, cesta ke keystore + hesla
ANDROID_HOME=~/android-sdk ./android/build-release.sh
```
Výsledek: `android/dist/chytrolin-<versionCode>-<versionName>.apk`.
Stejný soubor nahrajte i v adminu (Aplikace → Nahrát), aby o něm věděla aktualizace.

## 3. Tovární reset a první spuštění
1. Nastavení → Systém → Resetovat → Vymazat všechna data.
2. Průvodce: jazyk **čeština**, Wi-Fi mámy. **Google účet NEPŘIHLAŠOVAT** (Přeskočit).
   S účtem nejde nastavit device ownera.
3. Datum a čas: automaticky, časové pásmo Praha.

## 4. Vývojářské volby a USB ladění
1. Nastavení → O tabletu → 7× ťuknout na „Číslo sestavení“.
2. Nastavení → Systém → Pro vývojáře → **Ladění USB** zapnout.
3. Připojit kabel, na tabletu potvrdit otisk počítače.

## 5. Instalace a device owner
```bash
adb devices                                   # tablet musí být „device“
adb install android/dist/chytrolin-1-1.0.0.apk
adb shell dpm set-device-owner cz.vaswebar.chytrolin/.KioskAdminReceiver
```
Očekávaný výstup: `Success: Device owner set to package cz.vaswebar.chytrolin`.
Chyba „already some accounts on the device“ = je přihlášený účet → odebrat ho, nebo reset.

## 6. Spárování s webem
```bash
adb shell am start -n cz.vaswebar.chytrolin/.MainActivity --es pair <TOKEN_Z_ADMINU>
```
Aplikace si uloží cookie zařízení. Od teď se tablet hlásí v adminu (Zařízení: baterie, verze).

## 7. Český hlas (čtení nahlas)
Aplikace čte přes systémový převod textu na řeč.
1. Nastavení → Systém → Jazyky → **Převod textu na řeč** → preferovaný modul: *Speech Services by Google*.
2. Jazyk **čeština**, stáhnout hlasová data (bez Google účtu se stáhnou přes Wi-Fi).
3. Test: tlačítko „Přehrát ukázku“.
Pokud čeština chybí, aplikace zkusí hlas prohlížeče; a když nejde ani ten, jede dál bez hlasu.

## 8. Restart a kontrola
```bash
adb reboot
```
Po startu musí:
- naběhnout Chytrolín přes celý displej (bez lišty a tlačítek),
- tlačítko Zpět/gesta nic nedělají,
- v adminu se objeví baterie a verze APK.

Pak vypnout Ladění USB (Nastavení → Pro vývojáře) – stačí, když zůstane zapnuté pro servis.

## Servisní odchod z aplikace
5× rychle ťuknout do **levého horního rohu** → číselník → PIN `KIOSK_EXIT_PIN` z `server/config.php`.
Otevřou se systémová Nastavení. Návrat do kiosku: tlačítko Domů (Chytrolín je domovská obrazovka).

## Aktualizace
- **Web:** `./server/deploy.sh` na VPS. Tablet se obnoví sám do 5 min (v klidu).
- **APK:** zvýšit `versionCode` → `build-release.sh` → admin Aplikace → Nahrát →
  „Aktualizovat APK na tabletech teď“ (jinak do 6 hodin). Instalace proběhne bez dotazu.

## Zrušení kiosku (např. před prodejem tabletu)
Device ownera nejde odebrat přes `adb` (to funguje jen u testovacích aplikací).
Spolehlivá cesta je **tovární reset** (servisní odchod → Nastavení → Systém → Resetovat).
