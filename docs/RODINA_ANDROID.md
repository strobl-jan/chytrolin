# Appka Rodina pro Android (`android/family`)

Samostatná aplikace do telefonů s Androidem (Jan, sestra). Uvnitř je stejná rodinná appka jako
na webu `/rodina/`: zprávy pro mámu (hlas i text), její odpovědi, kalendář, fotky a nákup.
Na rozdíl od webu v Chrome má:
- **upozornění přes Firebase Cloud Messaging** (spolehlivě i při zavřené appce a úsporném režimu),
- vlastní ikonu „Rodina“ v seznamu aplikací,
- výběr fotek z galerie a nahrávání hlasu přímo v appce.

Sestra s iPhonem dál používá web přidaný na plochu (Web Push). Obojí jde přes stejné účty i server.

## Jak to funguje
- APK je jen tenký obal (WebView). Vzhled i funkce jsou na serveru, takže **novinky na webu se v appce
  objeví samy** a nové APK je potřeba jen při změně v Kotlinu.
- Načítá jen vlastní doménu (`baseUrl`), odkazy jinam otevře v prohlížeči.
- Upozornění: appka si od Firebase vyžádá token telefonu a web ho pošle na server
  (`POST /api/family_push.php {subscribe_fcm}`). Server pak posílá datovou zprávu přes FCM HTTP v1 API
  (`server/src/fcm.php`) a appka z ní sama udělá upozornění. Ťuknutí otevře appku na správné záložce.
- Údaje Firebase projektu pro appku (nejsou tajné) posílá server (`FCM_CLIENT` v configu), takže APK
  nemá v sobě `google-services.json` a nepotřebuje google-services plugin. Jediná knihovna je
  `com.google.firebase:firebase-messaging`.
- Tajný je jen **JSON klíč servisního účtu** – patří do `secrets/`, nikdy do repa ani do `public/`.
- Mikrofon: appka ho povolí jen stránce z vlastní domény a web ho zapne až po ťuknutí na nahrávání.
- Po odhlášení se token telefonu ze serveru smaže (odhlášený telefon nedostává cizí upozornění).

## 1. Firebase projekt (jednou, ~10 minut, zdarma)
Popis odpovídá konzoli Firebase k prosinci 2026; názvy tlačítek se můžou drobně lišit.
1. <https://console.firebase.google.com> → **Přidat projekt** (např. `chytrolin-rodina`). Google Analytics vypnout.
2. V projektu **Přidat aplikaci → Android**. Název balíčku: **`cz.vaswebar.chytrolin.rodina`**.
   SHA-1 není potřeba. Stáhnout `google-services.json` – **do APK ho nedávej**, jen z něj opiš tři hodnoty:
   - `api_key` = `client[0].api_key[0].current_key` (začíná `AIza`)
   - `app_id` = `client[0].client_info.mobilesdk_app_id` (tvar `1:číslo:android:…`)
   - `sender_id` = `project_info.project_number`
3. **Nastavení projektu → Cloud Messaging**: *Firebase Cloud Messaging API (V1)* musí být **Povoleno**
   (u nových projektů bývá). Staré „legacy“ API nepotřebujeme.
4. **Nastavení projektu → Účty služeb → Vygenerovat nový soukromý klíč** → stáhne se JSON.
   Ten nahraj na server (z vlastního počítače):

```bash
scp chytrolin-rodina-*.json jan@chytrolin.vaswebar.cz:/tmp/firebase-service-account.json
```

```bash
sudo install -o chytrolin -g chytrolin -m 600 /tmp/firebase-service-account.json /var/www/chytrolin.vaswebar.cz/secrets/firebase-service-account.json && rm /tmp/firebase-service-account.json
```

5. Do `server/config.php` na serveru doplň:

```php
'FCM_SERVICE_ACCOUNT_FILE' => '/var/www/chytrolin.vaswebar.cz/secrets/firebase-service-account.json',
'FCM_CLIENT' => ['api_key' => 'AIza…', 'app_id' => '1:…:android:…', 'sender_id' => '…'],
```

6. `sudo chytrolin-deploy` (migrace `016_fcm.sql`). Server musí mít odchozí přístup na
   `oauth2.googleapis.com` a `fcm.googleapis.com` (HTTPS).

## 2. Sestavení APK
V `android/chytrolin.properties` stačí to, co už je pro tablet (`baseUrl`, keystore). Appka má vlastní verzi
(`familyVersionCode`, `familyVersionName`). Podepisuje se stejným klíčem jako tablet – keystore **nikdy neměnit**,
jinak telefon aktualizaci odmítne.

```bash
ANDROID_HOME=~/android-sdk ./android/build-release.sh rodina
```

Výsledek: `android/dist/rodina-1-1.0.0.apk`.

## 3. Instalace do telefonu
1. Pošli APK do telefonu (třeba přes Google Disk, e-mail nebo kabel).
2. Ťukni na soubor. Android se zeptá, jestli smí aplikace (Soubory / Chrome / Disk) **instalovat neznámé aplikace** → povolit → Instalovat.
   Play Protect může upozornit na „neznámou aplikaci“ → *Přesto nainstalovat* (appka není v Obchodě Play, to je v pořádku).
3. Otevřít **Rodina** → přihlásit se účtem z adminu (*Rodina*). Hned se nabídne **Zapnout upozornění** → Povolit.
4. Ťuknout na **Zkusit** – do pár vteřin musí přijít „Funguje to!“.
5. Kvůli spolehlivosti: Nastavení telefonu → Aplikace → Rodina → Baterie → **Neomezeno**
   (hlavně Xiaomi, Huawei, Samsung – jinak můžou upozornění chodit pozdě).

## Aktualizace
Webová část se aktualizuje sama s `chytrolin-deploy`. Nové APK (zvýšit `familyVersionCode`) se instaluje
stejně jako poprvé, přes starou verzi – přihlášení i upozornění zůstanou.

## Když upozornění nechodí
- V appce zvoneček → je tam „✓ Upozornění jsou zapnutá“? Když ne, zapnout znovu.
- „Upozornění pro Android zatím nejsou na serveru nastavená“ → chybí `FCM_SERVICE_ACCOUNT_FILE` nebo `FCM_CLIENT`.
- Log serveru (`storage/logs/app-*.log`): `FCM: Google odmítl přihlášení servisního účtu` = špatný/zrušený JSON klíč;
  `FCM: služba odmítla upozornění` s `NOT_FOUND`/`UNREGISTERED` = appka odinstalovaná, odběr se smaže sám.
- Telefon bez Google Play služeb (např. novější Huawei) FCM neumí – tam použít web v Chrome.
