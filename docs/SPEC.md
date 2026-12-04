# Chytrolín – specifikace

## 1. Cíl
Tablet Blackview Tab 20 WiFi (10,1", 1280×800, Android 15) u mámy v kuchyni/obýváku.
Po zapnutí se spustí vlastní aplikace přes celý displej a nedá se z ní omylem odejít.
Ukazuje počasí, svátky, kalendář, recepty, zprávy a rodinné fotky. Hlasový asistent
**Chytrolín** reaguje na „Hej Chytrolíne“.

Jméno asistenta i oslovení jsou zatím pracovní a půjdou změnit v configu.

## 2. Architektura
```
Tablet (APK obal: WebView + kiosk)  ──HTTPS──►  VPS (PHP + MariaDB)
   └ Vosk WASM: lokální detekce oslovení            ├─ Gemini API (free tier)
   └ speechSynthesis cs-CZ: hlas                    ├─ SearXNG (self-hosted, localhost)
                                                    ├─ Open-Meteo, RSS
                                                    └─ OneDrive (rclone, jen čtení)
```
Celá aplikace je web na VPS. APK se mění jen výjimečně.

### Struktura repa
```
server/
  public/            # document root
    index.php        # aplikace pro tablet
    admin/           # administrace pro Jana
    api/             # JSON endpointy
    assets/css, assets/js, assets/icons, assets/vosk/
    wake-test.html   # ladění oslovení
  src/               # knihovny (db, auth, gemini, searx, rclone, weather, news, namedays…)
  cron/              # photos_sync, video_sync, weather, news, reminders
  sql/               # schema.sql + migrations/NNN_*.sql
  storage/           # cache, logy, recepty (mimo git)
  config.example.php
android/             # Kotlin projekt
docs/                # SPEC, DEPLOY, TABLET_SETUP
```

## 3. Moduly tabletu

### Domovská obrazovka
Hodiny + datum, svátek dnes/zítra (+ státní svátek), počasí teď + 3 dny, dnešní a zítřejší
události, dlaždice s rodinnými fotkami (prolínání), dlaždice Recepty / Zprávy / Kalendář,
tlačítko „Mluvit“ + stav asistenta.

### Počasí
Open-Meteo, České Budějovice (48.9745, 14.4743), `timezone=Europe/Prague`. Hodinová předpověď
(24 h) a 7 dní. WMO kódy → český text + vlastní SVG ikony. Cache na serveru 15 min.

### Svátky
Tabulka jmenin (365 dní, český kalendář) jako seed v SQL. **Data ověř proti spolehlivému zdroji.**
Státní svátky ČR počítat v PHP (včetně Velkého pátku a Velikonočního pondělí).

### Kalendář
Měsíc + seznam. Události: název, začátek/konec, celý den, opakování (žádné / ročně – narozeniny),
připomenutí (minuty předem). Připomínka = velké okno přes obrazovku + zvuk + Chytrolín ji přečte;
zavírá se tlačítkem „Rozumím“. Přidávání z tabletu (formulář s velkými prvky), hlasem i z adminu.

### Recepty
Seznam s fotkami, kategorie, fulltext. Detail: suroviny + postup.
**Vařicí režim:** jeden krok na obrazovku, obří písmo, hlasem „další“ / „zpátky“ / „přečti“,
displej nezhasíná. Nový recept: diktování (Gemini rozdělí na název/suroviny/kroky → koncept k
potvrzení) nebo v adminu z fotky papírového receptu (Gemini → koncept).

### Zprávy
Titulky z RSS (ČT24, iROZHLAS – **URL ověř**). Cache 15 min. Seznam titulků + perex,
Chytrolín je umí přečíst. Bez odkazů ven (nikam se nenaviguje).

### Fotky
Zdroj: Janova složka na OneDrivu (změna 12/2026 – Google Disk se service accountem dělal problémy, odstraněn).
Cron `photos_sync.php` každých 15 min:
- seznam přes rclone (`lsjson -R`), přihlášení výchozí aplikací rclone (zápis jen kvůli převodu videí), `rclone.conf` mimo git a web,
- na serveru se fotky neukládají (Janovo rozhodnutí 12/2026): jen seznam; tablet dostane dočasný odkaz na náhled
  od OneDrivu (Graph `thumbnails`, c1280x800 / c480x300, OneDrive zvládne i HEIC),
- od koho fotka je = název podsložky („Nová fotka · Honza“, jméno se neskloňuje),
- soubory smazané na OneDrivu skrýt.
Tablet: dlaždice s prolínáním + spořič obrazovky. U nové fotky popisek „Nová fotka · jméno“ (24 h).
Videa v1 ignorovat.

## 4. Chytrolín (hlas)

### Detekce oslovení (tablet, offline)
- `vosk-browser` (WASM) + malý český Vosk model, mikrofon přes `getUserMedia` + AudioWorklet. **Ověř dostupnost a licenci modelu.**
- Malý model má pevný slovník, „Chytrolín“ v něm nejspíš není → **fuzzy match** průběžného přepisu proti `WAKE_PHRASES` (normalizace bez diakritiky, Levenshtein / prefix „chytr“), práh v configu.
- `wake-test.html`: živý přepis, skóre shody, počítadlo aktivací – na ladění u mámy.
- Při mluvení Chytrolína je detekce pozastavená.

### Dotaz
1. Oslovení → krátký zvuk + vizuální stav „Poslouchám“.
2. Nahrávání (MediaRecorder) do ticha (energetický VAD), max 20 s; v diktovacím režimu max 3 min.
3. `POST /api/assistant` (audio) → server pošle audio do Gemini s function callingem.
4. Odpověď: text na displeji + `speechSynthesis` (cs-CZ). Na displeji vždy „Rozuměl jsem: …“.

### Gemini
- Model v configu (ověř aktuální model ID pro free tier). Systémový prompt česky: krátké odpovědi
  k přečtení nahlas, vykat, při nejistotě se doptat, akce měnící data vždy potvrdit.
- Nástroje: `get_weather`, `list_events`, `add_event`*, `delete_event`*, `find_recipe`, `open_recipe`,
  `save_recipe_draft`*, `get_news`, `web_search`, `open_module`, `call_for_help` (fáze 5).
  (* = vyžaduje potvrzení „ano/ne“ na displeji nebo hlasem)
- `web_search` → SearXNG (Docker, bind na 127.0.0.1, JSON formát), top 5 výsledků jako snippety.
- 429 / timeout / výpadek → přátelská hláška („Teď mi to nejde, zkuste to za chvíli“), zbytek aplikace jede.
- Free tier: Google může data použít ke zlepšení služeb. Máma o tom bude vědět. Log dotazů v DB s retencí 30 dní.

## 5. Chování kiosku a UX
- Landscape 1280×800. Písmo min. 22 px, tlačítka min. 96 px, vysoký kontrast, světlé téma.
- Žádná gesta, skryté menu ani swipe. Na každé obrazovce velké tlačítko **Domů**.
- Po 2 min nečinnosti návrat domů, po 5 min spořič s fotkami.
- Noční režim (konfigurovatelný, výchozí 22–6): ztlumený displej, jen hodiny; detekce oslovení běží.
- Bez internetu: service worker drží shell, moduly ukazují cache + banner „Bez internetu“.
- Barvy klidné a čitelné. Čitelnost má přednost před efekty (žádný sklo/blur přes text).

## 6. Admin (pro Jana)
Přihlášení, přehled zařízení (naposledy online, baterie, nabíjení, verze webu/APK), kalendář CRUD,
recepty CRUD + import z fotky, fotky (skrýt), log asistenta, nastavení (jméno, oslovení, práh,
noční režim, město), tlačítka **Obnovit tablet** a **Aktualizovat APK**.

## 7. Aktualizace
- **Web:** `/api/version` (hash nasazení). Tablet kontroluje každých 5 min a obnoví se, až je v klidu.
- **APK:** `/apk/latest.json` `{versionCode, url, sha256}`. Kontrola každých 6 h + při příznaku z adminu
  (vrací heartbeat). Stáhnout → ověřit sha256 → `PackageInstaller` session (device owner = tichá instalace).
- Podepisovací keystore mimo repo, pořád stejný (jinak update nepůjde).
- Deploy serveru: `git pull` + migrace (`sql/migrations`, tabulka `schema_version`) – skript `deploy.sh`.

## 8. Android obal
- Kotlin, `targetSdk` 35, balíček např. `cz.vaswebar.chytrolin`.
- `MainActivity`: fullscreen WebView (immersive), lock task mode, `FLAG_KEEP_SCREEN_ON`, načítá jen
  vlastní doménu (ostatní URL blokovat), povolení mikrofonu jen pro vlastní origin.
- `DeviceAdminReceiver` (device owner): lock task whitelist, auto-grant `RECORD_AUDIO`, tichá instalace update.
- `BootReceiver`: start po zapnutí.
- Obnova po výpadku sítě/chybě WebView (retry se zobrazením „Připojuji…“).
- JS bridge minimální: verze APK, baterie/nabíjení, `exitKiosk(pin)` – skrytý odchod pro Jana
  (5× ťuknout do rohu + PIN z configu).
- `docs/TABLET_SETUP.md`: tovární reset, **nepřihlašovat Google účet**, vývojářské volby,
  `adb install`, `adb shell dpm set-device-owner …`.

## 9. Databáze (návrh)
`devices`, `events`, `reminders_sent`, `recipes`, `recipe_categories`, `photos`, `namedays`,
`assistant_log`, `settings` (key/value), `admin_users`, `schema_version`, `help_requests` (fáze 5).

## 10. Fáze a kritéria hotovo
1. **Základ:** repo, schema, config, admin login, API, domovská obrazovka, počasí, svátky, kalendář
   (vč. připomínek), recepty, deploy skript. *Hotovo:* běží v prohlížeči na VPS, admin plní data.
2. **Android obal:** kiosk, boot, mikrofon, heartbeat, aktualizace webu i APK. *Hotovo:* na tabletu po
   restartu naběhne aplikace, nedá se z ní odejít, APK update projde bez dotazu.
3. **Chytrolín:** `wake-test.html`, detekce oslovení, nahrávání, Gemini + nástroje, TTS, potvrzování,
   diktování receptu. *Hotovo:* 10 dotazů po sobě z 3 m vzdálenosti funguje, falešné aktivace z TV jen výjimečně.
4. **Fotky + zprávy + hledání:** sync fotek (OneDrive), spořič, RSS, SearXNG. *Hotovo:* fotka nahraná z mobilu je do 15 min na tabletu.
5. **Volitelné – nouze:** „Chytrolíne, pomoc“ → notifikace rodině přes self-hosted **ntfy** + e-mail.
   **Čeká na Janovo rozhodnutí.** Pouze doplněk, ne náhrada nouzového tlačítka / mobilu.

## 11. Co dodá Jan
Subdoména + SSL, DB, Gemini API klíč (AI Studio), OneDrive se složkou pro fotky a videa (rclone), Docker pro SearXNG, Android SDK na dev serveru (bez GUI), tablet, seznam narozenin, recepty, fotky.
