# Chytrolín – požadavky na server (podklad pro správce)

## Co to je
Chytrolín je **soukromá webová aplikace pro jeden domácí tablet** (kuchyňský displej pro Janovu mámu).
Tablet ukazuje hodiny, počasí, kalendář s připomínkami, recepty, zprávy a rodinné fotky.
Má i hlasového asistenta: na tabletu se rozpozná oslovení, dotaz se pošle na server a server se zeptá Google Gemini.

- Celá logika běží na serveru. Tablet je jen obal s prohlížečem (WebView).
- Server zároveň poskytuje **administraci pro Jana** (`/admin/`).
- Kód je v repozitáři `strobl-jan/chytrolin`, nasazuje se `git pull` + skript `server/deploy.sh`.

## Co server dělat BUDE
- Servírovat web pro 1 tablet a administraci pro 1–2 lidi.
- Ukládat data do MariaDB: kalendář, recepty, nastavení, log asistenta.
- Každých 15 minut přes cron stáhnout počasí, zprávy (RSS) a nové fotky ze složky na OneDrivu (rclone).
- Zmenšovat fotky (PHP GD) a ukládat je na disk.
- Volat Google Gemini API, když se máma na něco zeptá (desítky dotazů denně).
- Volitelně provozovat **SearXNG** v Dockeru pro hledání na internetu. Poslouchá jen na `127.0.0.1`.
- Distribuovat aktualizace Android aplikace (soubor APK ~3 MB).

## Co server dělat NEBUDE
- Žádní veřejní uživatelé, registrace ani přihlašování zvenku kromě admina. Tablet se ověřuje tajným tokenem.
- Žádné odesílání e-mailů (zatím). Pokud se později schválí nouzová notifikace, přibude self-hosted **ntfy**. Bude to samostatné rozhodnutí.
- Žádné příchozí porty kromě 80/443.
- Žádné ukládání nahrávek hlasu. Zvuk dotazu se jen přepošle do Gemini a zahodí, v databázi zůstane textový přepis (smaže se po 30 dnech).
- Žádný Node.js, build krok, Composer ani frameworky. Jen čisté PHP.

## Technické požadavky

### Systém a software
| Položka | Požadavek |
|---|---|
| OS | Linux (Ubuntu/Debian) |
| Webserver | LiteSpeed nebo Apache s povoleným `.htaccess` (`AllowOverride All`). Nginx jde také, pravidla z `.htaccess` je ale nutné přepsat ručně. |
| PHP | **8.2 nebo novější** (PHP-FPM nebo LSAPI) + PHP CLI pro cron a skripty |
| Rozšíření PHP | `pdo_mysql`, `curl`, `mbstring`, `gd`, `exif`, `openssl`, `simplexml` (php-xml), `session`, `fileinfo` |
| Volitelně | `imagick` s podporou HEIC (libheif), aby šly fotky z iPhonu. Bez něj se HEIC fotky jen přeskočí. |
| Databáze | MariaDB 10.5+ (nebo MySQL 8), 1 databáze + 1 uživatel |
| Docker | Volitelně, jen pro SearXNG. Bez něj asistent funguje, jen neumí hledat na internetu. |
| Nástroje | `git`, `curl`, `unzip`, `tar`, `sha256sum`, `cron` |
| Videa | `ffmpeg` (převod vlastních videí pro tablet; bez něj se sekce Naše videa nenaplní) |
| Fotky a videa z OneDrivu | `rclone` (aktuální verze z rclone.org), jen odchozí HTTPS na Microsoft |

### Výkon a místo
Zátěž je velmi malá (jedno zařízení).

| Prostředek | Odhad |
|---|---|
| CPU | zanedbatelné, krátké špičky při zmenšování fotek; při převodu nového videa desítky minut plné vytížení 1–2 jader (s nízkou prioritou `nice`) |
| RAM | PHP + MariaDB ~200 MB; SearXNG ~300–500 MB navíc |
| Disk | aplikace ~70 MB (z toho model rozpoznávání řeči ~46 MB) + fotky ~0,4 MB/kus (1 000 fotek ≈ 400 MB). **Doporučeno 5 GB volných.** Naše videa navíc ~0,4–1 GB na 45min díl (při převodu dočasně i velikost originálu). |
| Provoz | jednotky MB denně. Tablet se ptá serveru každých 30 s (malé JSON), zbytek po 5 minutách. |

Aplikaci jde klidně dát na existující VPS vedle jiných webů.

### Nastavení PHP
Je v `server/public/.user.ini`. U mod_php je nutné ho zadat do `php.ini`:
```
upload_max_filesize = 20M
post_max_size = 25M
max_execution_time = 120
memory_limit = 256M
```

## Doména a HTTPS
- **Subdoména**, např. `chytrolin.<domena>.cz`. Jméno je na vás.
- **Document root:** `<repo>/server/public`. Nic mimo `public/` (konfigurace, knihovny, data) nesmí být z webu dostupné.
- **HTTPS je povinné** (Let's Encrypt stačí). Bez něj na tabletu nefunguje mikrofon, offline režim ani aktualizace aplikace.
- HTTP → HTTPS přesměrování.

## Síť
**Příchozí:** jen 80/443.

**Odchozí** (server se připojuje na):
| Host | Účel |
|---|---|
| `api.open-meteo.com` | počasí |
| `ct24.ceskatelevize.cz`, `www.irozhlas.cz` | zprávy (RSS) |
| `generativelanguage.googleapis.com` | Google Gemini (asistent) |
| `login.microsoftonline.com`, `graph.microsoft.com` a úložiště OneDrivu (`*.1drv.com`, `*.sharepoint.com`) | OneDrive přes rclone (fotky, videa) |
| `github.com` | `git pull` při nasazení |
| `registry.npmjs.org`, `alphacephei.com` | jednorázové stažení knihovny a modelu pro rozpoznávání řeči (ověřeno kontrolním součtem) |
| vyhledávače (Google, Bing, DuckDuckGo…) | jen kontejner SearXNG |

## Tajné údaje a bezpečnost
- Hesla a klíče jsou v `server/config.php` (není v gitu): heslo k DB, klíč Gemini, PIN pro servisní odchod z kiosku.
- Přihlášení k OneDrivu (rclone): `/etc/chytrolin/rclone/rclone.conf` **mimo web root**, vlastník uživatel PHP, složka `700`, soubor `600` (rclone do něj zapisuje obnovený token).
- `server/storage/` (fotky, cache, logy) a `server/public/apk/` musí být zapisovatelné pro uživatele PHP.
- **Admin:** přihlášení heslem (bcrypt), CSRF ochrana, omezení počtu pokusů.
- **Tablet:** tajný token zařízení.
- **SearXNG** je vázaný na `127.0.0.1:8888`, zvenku nedostupný.
- Logy aplikace: `server/storage/logs/app-RRRR-MM.log`.

## Data a soukromí
- **Ukládá se:** kalendář, recepty, zmenšené rodinné fotky, textový log asistenta (30 dní), stav tabletu (baterie, verze).
- **Google Gemini běží na free tieru**, takže Google může dotazy použít ke zlepšení služeb. Máma o tom ví. Placený tier to vypne, kdyby bylo potřeba.
- Fotky se stahují **jen ke čtení** ze složky na OneDrivu (rclone s oprávněním jen ke čtení).

## Cron (uživatel PHP)
```cron
0,15,30,45 * * * * php /cesta/server/cron/weather.php    >/dev/null 2>&1
5,20,35,50 * * * * php /cesta/server/cron/news.php       >/dev/null 2>&1
2,17,32,47 * * * * php /cesta/server/cron/photos_sync.php >/dev/null 2>&1
```

## Zálohy
- Denně dump databáze (`mysqldump chytrolin`). Je malá, jednotky MB.
- Adresáře `server/storage/recipes` a `server/storage/photos`. Fotky jsou zároveň na OneDrivu, takže jdou stáhnout znovu.
- Soubor `server/config.php` a `/etc/chytrolin/rclone/rclone.conf`.

## Údržba
- Aktualizace: `cd <repo> && ./server/deploy.sh` (git pull, kontrola PHP, migrace databáze). Tablet se obnoví sám.
- Jinak bez pravidelné údržby. Kontrolovat volné místo kvůli fotkám a funkčnost cronu (admin → Fotky ukazuje poslední synchronizaci).

## Co potřebujeme od správce
1. Vybrat VPS a **subdoménu**, nasměrovat DNS a zařídit HTTPS.
2. PHP 8.2+ s rozšířeními výše, MariaDB s databází a uživatelem.
3. Webový uživatel s přístupem ke git repozitáři (deploy klíč na GitHub, jen pro čtení).
4. Cron (3 řádky výše).
5. Volitelně Docker pro SearXNG a Imagick s HEIC.
6. Předat Janovi: adresu, přístup k DB (nebo vyplnit `config.php` spolu s ním) a SSH pro `deploy.sh`.

Podrobný postup instalace je v [`DEPLOY.md`](DEPLOY.md).
