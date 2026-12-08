# Chytrolín

Domácí kiosk tablet pro mámu: hodiny, svátky, počasí, kalendář s připomínkami, recepty s vařicím
režimem, zprávy, rodinné fotky a hlasový asistent „Chytrolín“. Specifikace: [`docs/SPEC.md`](docs/SPEC.md).

| Část | Kde | Technologie |
|---|---|---|
| Web pro tablet + admin + API | `server/` | PHP 8.2+, MariaDB, čisté HTML/CSS/JS (ES moduly) |
| Android obal (kiosk) | `android/` | Kotlin, bez knihoven (WebView, device owner, PackageInstaller, TextToSpeech) |
| Dokumentace | `docs/` | [DEPLOY](docs/DEPLOY.md), [TABLET_SETUP](docs/TABLET_SETUP.md), [SearXNG](docs/searxng/) |

## Stav fází
1. **Základ** – hotovo: kalendář s připomínkami, počasí, svátky (zákon 245/2000 Sb.), jmeniny (366 dní), recepty, admin, offline režim.
2. **Android obal** – hotovo: kiosk (lock task), start po zapnutí, mikrofon bez dotazu, heartbeat, tichá aktualizace APK. Sestaveno, lint bez chyb.
3. **Chytrolín** – hotovo: oslovení offline (Vosk), dotazy přes Gemini s nástroji, potvrzování Ano/Ne (i hlasem), diktování receptu, recept z fotky, vařicí režim hlasem.
4. **Fotky, zprávy, hledání** – hotovo: fotky přímo z OneDrivu (server drží jen seznam), dlaždice a spořič s fotkami, RSS ČT24 + iROZHLAS, SearXNG.
5. **Nouze (ntfy)** – čeká na rozhodnutí.

**Verze 3 (12/2026)** – nový vzhled a „mini televize“:
- levé menu se vším, karty z mléčného skla nad obrázkem pozadí (výchozí krajina, vlastní fotka v adminu → Nápady a média → Pozadí), světle zelený akcent, písmo Inter, večer tmavá varianta;
- Chytrolín tyká, mluví v malém panelu vedle menu (obrazovka zůstává vidět), po otázce poslouchá dál bez oslovení, mluví přirozeným hlasem (Gemini TTS, záložně hlas Androidu) a během rozhovoru ztlumí rádio / pozastaví video;
- **Co uvařit**: vlastní databáze 99 nápadů (ne receptů) s rychlými filtry a náhodným výběrem, také hlasem („co mám uvařit z kuřete?“);
- **Radar** ČHMÚ (poslední hodina po 5 min) na ztlumené mapě OpenStreetMap;
- **Rádio** (9 ověřených HTTPS streamů, hraje dál v mini přehrávači v menu) a **Videa** (hledání na YouTube přes SearXNG, přehrávač youtube-nocookie, oblíbená videa z adminu). Obojí jde i hlasem („pusť Dvojku“, „pusť dechovku“).

## Co bylo ověřeno (11/2026)
- **Open-Meteo**: parametry, WMO kódy, podmínky (nekomerční, < 10 000 volání/den, CC BY 4.0). Pozor: při `timezone`
  API ignoruje přechod letní/zimní čas → používáme `timeformat=unixtime` a čas převádíme v PHP.
- **Svátky**: aktuální znění zákona 245/2000 Sb. (13 dnů volna). Velikonoce vlastním algoritmem (otestováno 1990–2100).
- **Jmeniny**: oficiální kalendář od roku 1989 neexistuje. Tabulka = shoda 3 ze 4 nezávislých zdrojů, kontrola proti Wikipedii.
- **RSS**: `https://ct24.ceskatelevize.cz/rss`, `https://www.irozhlas.cz/rss/irozhlas`.
- **Vosk**: `vosk-browser` 0.0.8 (Apache-2.0), model `vosk-model-small-cs-0.4-rhasspy` (MIT, 44 MB).
- **Gemini**: Interactions API v1 (`generateContent` je už „legacy“), model `gemini-3.8-flash` (free tier, audio + obrázky, function calling).
- **OneDrive**: seznam přes rclone (`lsjson -R`), odkazy ke stažení a náhledy přes Microsoft Graph (`@microsoft.graph.downloadUrl`, `thumbnails` c1280x800) s tokenem z rclone; výchozí přihlašovací aplikace rclone, právo zápisu jen kvůli převedeným videím. Google Disk byl v 12/2026 odstraněn (problémy se service accountem).
- **SearXNG**: `/search?format=json` (formát nutno povolit v settings.yml).
- **Android**: AGP 9.5.3, Gradle 9.9.3, compileSdk 36, targetSdk 35, minSdk 30.

## Rozhodnutí, která se liší od specifikace (k odsouhlasení)
- **Detekce oslovení**: fuzzy shoda nad volným přepisem dávala v testu falešné aktivace („chytrý a líný“) a oslovení
  nechytala. Hlavní detekce je proto **gramatika Vosku**: oslovení přepsané slovy, která model zná („hej chytrý lín“),
  plus ~150 běžných slov jako „návnady“. V testu 0 falešných aktivací ze 3 vět, oslovení zachyceno. Fuzzy shoda zůstala
  jako záloha (vypnutá). Fráze jsou v adminu → Nastavení (`WAKE_GRAMMAR`). Testováno syntetickou řečí – **u mámy doladit na `/wake-test.html`**.
- **Hlas**: Android WebView nemusí umět `speechSynthesis`, proto aplikace čte přes nativní Android TextToSpeech (most),
  záložně přes prohlížeč. Na tabletu je potřeba stáhnout český hlas (TABLET_SETUP krok 7).
- **CSP** tabletu povoluje `unsafe-eval` + `wasm-unsafe-eval` + `worker-src blob:` – vyžaduje to Vosk (WASM ve workeru).
  Od v3 navíc `media-src https:` (streamy rádií), `frame-src https://www.youtube-nocookie.com` a `img-src https://i.ytimg.com` (náhledy videí).
- **Radar bez předpovědi**: předpovědní snímky ČHMÚ (`fct_maxz`) mají hlavičku a legendu a nesedí na mapu, proto ukazujeme jen poslední hodinu měření.
  Podkladová mapa je z OpenStreetMap (CARTO od 12/2026 chce API klíč); složí se jednou a uloží.
- **Ladění poslechu** (admin → Nastavení): pauza v řeči, po které se přestane poslouchat (`VOICE_SILENCE_MS`, výchozí 1,5 s),
  a přepínač, který na 3 dny ukládá nahrávky dotazů na náš server, aby šly v adminu → Asistent přehrát. Ve výchozím stavu je vypnutý;
  máma by měla vědět, když je zapnutý. Údaje o poslechu (spuštění, kdy začala řeč, proč nahrávka skončila, úrovně) se logují vždy, bez zvuku.
- **Navazující poslech**: po odpovědi, která čeká na reakci, mikrofon ~5 s poslouchá bez oslovení (nahrávka jde ven jen když někdo mluví).
  Je to přímé pokračování rozhovoru, který začal oslovením nebo tlačítkem – v duchu pravidla „zvuk ven až po oslovení“. Kdyby to Jan nechtěl, stačí v `assistant.js` nastavit `MAX_FOLLOW_UPS = 0`.
- **Domovská obrazovka**: místo dlaždice „Přidat“ jsou Zprávy; přidání události je v Kalendáři (tlačítko nahoře).
- **Fotky** na domovské obrazovce jsou v kartě s hodinami (bez textu přes fotku); ťuknutím se spustí prezentace.
- Připomínky běží bez cronu (tablet se ptá serveru každých 30 s).
- **Upozornění a minutka** („upozorni mě za 10 minut“, „za 4 hodiny“, „ve 20:00 na léky“): Chytrolín je nastaví hned, bez Ano/Ne
  (na rozdíl od kalendáře). Může jich běžet víc, v levém menu je vidět odpočet a jde je zrušit. V čas zvoní budík přes celou
  obrazovku, dokud se neodklikne („Vypnout“ / „Za 5 minut“, nebo hlasem „vypni“, „stop“). Na domovské obrazovce je tlačítko Minutka.
  Uložené jsou na serveru, takže přežijí restart tabletu; zmeškané (tablet byl vypnutý) zazvoní po zapnutí, nejvýš 12 h zpětně.
- **Citlivost oslovení** (admin → Nastavení): potlačení šumu prohlížečem je ve výchozím stavu vypnuté – v testu se simulovanou
  vzdáleností (útlum, ozvěna, šum; syntetický hlas) zlepšilo zachycení z dálky. Dále jistota, zesílení mikrofonu a „stačí část oslovení“.
- **Naše videa** (Videa → nahoře): vlastní videa ze složky na OneDrivu. Tablet je hraje přímo z OneDrivu (server dá jen
  dočasný odkaz; když vyprší, přehrávač si vezme nový a pokračuje). Co WebView neumí (MKV, AC3/DTS dabing, HEVC), server
  jednou převede na MP4 H.264 720p + AAC stereo (česká stopa má přednost) a nahraje zpět do `_prevedeno_pro_tablet/`.
  Pamatuje si, kde máma skončila, „Velký obraz“ přes celý displej. Chytrolín na „pusť To je vražda“ pustí rozkoukaný
  nebo první neviděný díl. Videa i fotky zůstávají jen na OneDrivu, server si drží jen seznam.

- **Rodinná appka v mobilu** (`/rodina/`, PWA bez App Storu): hlasové zprávy a vzkazy pro mámu (tablet zazvoní,
  „Jan ti posílá zprávu“, odesílatel vidí „✓ Slyšela“), mámin kalendář na dálku a nahrávání fotek do galerie
  (rovnou na OneDrive). Máma odpoví hlasem nebo rychlou odpovědí, dá srdíčko fotce; společný nákupní seznam;
  upozornění do mobilu (Web Push) a hlídání tabletu (offline, baterie). Účty v adminu → Rodina. Viz `docs/RODINA.md`.
- **Appka Rodina pro Android** (`android/family`): totéž jako aplikace v telefonu s upozorněním přes Firebase. Viz `docs/RODINA_ANDROID.md`.
- **Ranní pozdrav a zajímavosti:** při prvním dotyku dne Chytrolín řekne svátek, počasí, program, narozeniny, nové fotky
  a zajímavost dne (databáze 140+ zajímavostí a pouček, admin → Zajímavosti).
- **Nákupní seznam** na tabletu, hlasem i z receptu; **videa** (i z YouTube) pokračují tam, kde máma skončila.

## Co musí dodat / udělat Jan
- [ ] Subdoména + HTTPS, document root `server/public`, PHP 8.2+ s rozšířeními (DEPLOY), MariaDB.
- [ ] `server/config.php`: DB, `BASE_URL`, `KIOSK_EXIT_PIN`, `GEMINI_API_KEY`, `RCLONE_*`, `SEARXNG_URL`.
- [ ] rclone + přihlášení k OneDrivu, složky `Maminka_tablet/Fotky` a `Maminka_tablet/Videa` (DEPLOY krok 7).
- [ ] Docker + SearXNG (DEPLOY krok 8), cron (krok 9).
- [ ] Naše videa: `sudo apt install ffmpeg`, cron `video_sync.php` (DEPLOY krok 7b).
- [ ] Podpisový keystore pro APK (TABLET_SETUP krok 1) – uschovat, nikdy necommitovat.
- [ ] Android SDK na dev serveru, `android/chytrolin.properties`, `android/build-release.sh`.
- [ ] Tablet: tovární reset, **bez Google účtu**, device owner, spárování, český hlas (TABLET_SETUP).
- [ ] Data: narozeniny do kalendáře, recepty (ručně / z fotky / diktováním), fotky na OneDrive.
- [ ] U mámy: doladit oslovení na `/wake-test.html` (10 dotazů z 3 m, falešné aktivace z TV).
- [ ] Založit účty rodiny (admin → Rodina) a přidat appku na plochu telefonu (`docs/RODINA.md`).
- [ ] Firebase projekt + `FCM_*` v configu, sestavit a nainstalovat appku Rodina do Android telefonů (`docs/RODINA_ANDROID.md`).
- [ ] V appce v telefonu zapnout upozornění (zvoneček) a zkusit *Zkusit*; cron `monitor.php`.
- [ ] Rozhodnout fázi 5 (nouze přes ntfy) a 4 sporné dny jmenin (6. 1., 28. 10., 2. 11., 7. 12.).
