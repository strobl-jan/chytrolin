# Nasazení Chytrolína na VPS

## Požadavky
- **PHP 8.2+** s rozšířeními: `pdo_mysql`, `curl`, `mbstring`, `gd`, `exif`, `openssl`, `simplexml` (balík php-xml), `session`.
  Kontrola: `php -m`.
- **MariaDB 10.5+**.
- **LiteSpeed nebo Apache** s povoleným `.htaccess` (`AllowOverride All`).
- **HTTPS** (Let's Encrypt) – bez něj nefunguje mikrofon, offline režim (service worker) ani tichá aktualizace APK.
- **Docker** – jen pro SearXNG (hledání na internetu pro asistenta).
- Nástroje pro `deploy.sh`: `git`, `curl`, `unzip`, `tar`, `sha256sum`.

## 1. Kód
```bash
cd /var/www
git clone git@github.com:strobl-jan/chytrolin.git
cd chytrolin
```
Document root subdomény: **`/var/www/chytrolin/server/public`**. Nic mimo `public/` nesmí být z webu dostupné.
Limity PHP (upload APK, diktování) nastavuje `server/public/.user.ini` – u mod_php je zadejte do `php.ini`.

## 2. Databáze
```sql
CREATE DATABASE chytrolin CHARACTER SET utf8mb4 COLLATE utf8mb4_czech_ci;
CREATE USER 'chytrolin'@'localhost' IDENTIFIED BY 'silne-heslo';
GRANT ALL PRIVILEGES ON chytrolin.* TO 'chytrolin'@'localhost';
```

## 3. Konfigurace
```bash
cp server/config.example.php server/config.php
chmod 640 server/config.php
nano server/config.php
```
Vyplňte: `DB_PASS`, `BASE_URL` (https://…), `KIOSK_EXIT_PIN`, `GEMINI_API_KEY`, `RCLONE_*` (krok 7).
`config.php` je v `.gitignore` – nikdy ho necommitujte.

## 4. Storage a práva
```bash
mkdir -p server/storage/{cache,logs,recipes,backgrounds,library/tmp} server/public/apk
chown -R www-data:www-data server/storage server/public/apk     # uživatel PHP (LiteSpeed často nobody)
```

## 5. Nasazení, migrace, admin
```bash
./server/deploy.sh                        # git pull, kontrola PHP, migrace, stažení Vosk modelu, verze
php server/bin/create_admin.php jan       # heslo min. 10 znaků
```
`deploy.sh` stáhne i rozpoznávač řeči (`server/bin/fetch-vosk.sh`, ~50 MB, ověřené SHA-256) do `public/assets/vosk/`.

## 6. Gemini (asistent)
1. https://aistudio.google.com → **Get API key** (Google účet Jana, ne mámy).
2. Klíč do `GEMINI_API_KEY`. Model `GEMINI_MODEL` (výchozí `gemini-3.8-flash` – ověřeno 11/2026: free tier, vstup audio + obrázek, function calling).
3. Free tier: Google může data použít ke zlepšení služeb – máma o tom ví. Log dotazů v adminu, maže se po 30 dnech.
Bez klíče aplikace normálně běží, asistent jen řekne „Asistent zatím není nastavený“.

## 7. OneDrive (rodinné fotky a Naše videa)
**Fotky a videa zůstávají jen na OneDrivu – na serveru se neukládají.** Server si pamatuje jen seznam (a kde máma
ve videu skončila); tablet dostane od serveru dočasný odkaz (platí minuty) a obrázek či video si stáhne přímo od Microsoftu.
Fotky zmenšuje OneDrive (umí i HEIC z iPhonu). Přihlášení k OneDrivu má jen server.
Seznam čte [rclone](https://rclone.org/onedrive/), odkazy server získává přes Microsoft Graph s tokenem z přihlášení rclone.
rclone má pro OneDrive vlastní přihlašovací aplikaci, takže není potřeba nic registrovat u Microsoftu ani zadávat kartu.
Přihlášení potřebuje **i právo zápisu**: videa, která tablet neumí přehrát, server převede a nahraje zpět (krok 7b).
Ve OneDrivu si založte složky, např. `Maminka_tablet/Fotky` (podsložka = od koho fotka je: `Fotky/Honza/…` → na tabletu
„Nová fotka · Honza“) a `Maminka_tablet/Videa` (i s podsložkami, např. pro seriál). rclone rozlišuje velká a malá písmena.

> Příkazy níže počítají s uživatelem PHP `www-data` a cestou `/var/www/chytrolin`. Na Janově produkci je to jinak –
> viz **Produkční server** na konci tohoto souboru.

1. Na VPS aktuální rclone (balík v apt bývá starý): `sudo -v ; curl https://rclone.org/install.sh | sudo bash`
2. Složka pro přihlášení – tajná, mimo git i web, zapisovatelná pro www-data (rclone do ní ukládá obnovený token):
   `sudo mkdir -p /etc/chytrolin/rclone && sudo chown www-data: /etc/chytrolin/rclone && sudo chmod 700 /etc/chytrolin/rclone`
3. Na VPS spusťte průvodce jako www-data: `sudo -u www-data rclone --config /etc/chytrolin/rclone/rclone.conf config`
   - `n` (nový remote) → název `onedrive` → typ `onedrive` → `client_id` a `client_secret` prázdné (Enter) → region `global`
   - *Edit advanced config?* `n`
   - *Use web browser to automatically authenticate?* `n` – rclone čeká na token (`config_token>`)
4. Na svém počítači s prohlížečem (rclone z https://rclone.org/downloads/ – stačí rozbalit) spusťte
   `./rclone authorize "onedrive" --onedrive-access-scopes "Files.Read Files.ReadWrite Files.Read.All Files.ReadWrite.All offline_access"`,
   přihlaste se do Microsoftu a povolte přístup. Vypsaný token (blok mezi `--->` a `<---`) vložte na VPS do `config_token>`.
   (Rozsah bez SharePointu – rclone ho nabízí jako „Read and write access to all resources, without the ability to browse SharePoint sites“.)
5. Dál na VPS: `OneDrive Personal or Business` → vyberte svůj disk → potvrďte `y` → `q`.
6. Test: `sudo -u www-data rclone --config /etc/chytrolin/rclone/rclone.conf lsf onedrive:Maminka_tablet`
7. `config.php`:
   ```php
   'RCLONE_PHOTOS_REMOTE' => 'onedrive:Maminka_tablet/Fotky',
   'RCLONE_VIDEO_REMOTE'  => 'onedrive:Maminka_tablet/Videa',
   'RCLONE_CONFIG'        => '/etc/chytrolin/rclone/rclone.conf',
   ```
8. Stejný rozsah zapište i do konfigurace (rclone ho používá při obnově tokenu) – pod řádek `[onedrive]`:
   `access_scopes = Files.Read Files.ReadWrite Files.Read.All Files.ReadWrite.All offline_access`
9. Fotky: `sudo -u www-data php server/cron/photos_sync.php` nebo admin → Fotky → *Synchronizovat teď*.
   Fotky z prvního načtení se neukazují jako „nové“.

Přihlášení se při každém běhu cronu samo obnoví; kdyby se nepoužilo déle než ~90 dní, vyprší – pak znovu kroky 3–5
(u existujícího remote: `rclone config reconnect onedrive:` → `n` → token z kroku 4). Soubor `rclone.conf` je tajný (přístup k OneDrivu) – nikdy do gitu.

## 7b. Naše videa
Tablet hraje videa přímo z OneDrivu (`RCLONE_VIDEO_REMOTE`, krok 7). Android WebView ale spolehlivě přehraje jen MP4
s obrazem H.264 a zvukem AAC – MKV, dabing v AC3/DTS ani HEVC ne. Cron proto u každého nového videa zjistí formát
(ffprobe přečte jen kousek souboru přímo z OneDrivu). Vhodné video se hraje tak, jak je; ostatní se jednou převede
(H.264 720p + AAC stereo, česká zvuková stopa má přednost) a MP4 se nahraje zpět na OneDrive do podsložky
`_prevedeno_pro_tablet/`. Na serveru je video jen dočasně během převodu (potřeba volného místa ≈ 2× velikost videa).
Převod 45min dílu trvá podle CPU zhruba 10–45 minut (běží s nízkou prioritou). Kdo chce převod vynechat, nahraje rovnou MP4
(H.264 + AAC), např. z HandBraku (předvolba *Fast 720p30*).
1. `sudo apt install ffmpeg`
2. Cron `video_sync.php` (krok 9). Ručně s výpisem: `sudo -u www-data php server/cron/video_sync.php -v`
3. Stav, přejmenování dílů a skrytí: admin → **Naše videa**.

Smazání videa na OneDrivu ho smaže i z tabletu (a smaže i jeho převedenou verzi).

## 7c. Rodinná appka v mobilu
Adresa `https://…/rodina/`. Účty zakládá admin → **Rodina**. Podrobnosti v `docs/RODINA.md`.
Nahrávání fotek z mobilu potřebuje v PHP `upload_max_filesize` aspoň 20M a `post_max_size` aspoň 25M
(viz VPS_POZADAVKY). Hlasové zprávy se ukládají do `server/storage/messages/` (zapisovatelné pro uživatele PHP).
Odpovědi mámy z tabletu převádí na M4A `ffmpeg` (stejný jako pro videa).
Upozornění do mobilu (Web Push): klíč se vytvoří sám v `server/storage/vapid.pem`. Volitelně v configu
`VAPID_SUBJECT` (`mailto:…` nebo https adresa; jinak se použije `BASE_URL` – musí být https) a `VAPID_KEY_FILE`.
Server musí smět ven na `web.push.apple.com` a `fcm.googleapis.com` (HTTPS). Hlídání tabletu: cron `monitor.php` (krok 9)
a u účtu v adminu → Rodina zaškrtnout *Hlídání tabletu*. Jméno mámy v upozorněních: `MOM_NAME` (výchozí „Máma“).
Android appka **Rodina** (APK pro telefony sourozenců, upozornění přes Firebase): `FCM_SERVICE_ACCOUNT_FILE` (JSON klíč
v `secrets/`) a `FCM_CLIENT` v configu, odchozí HTTPS na `oauth2.googleapis.com`. Celý postup v `docs/RODINA_ANDROID.md`.

## 8. SearXNG (hledání pro asistenta)
```bash
sudo mkdir -p /opt/searxng && sudo cp -r docs/searxng/* /opt/searxng/ && cd /opt/searxng
sudo sed -i "s/ZMENTE-ME/$(openssl rand -hex 32)/" config/settings.yml
sudo docker compose up -d
curl 'http://127.0.0.1:8888/search?q=test&format=json' | head -c 200     # musí vrátit JSON
```
Port je vázaný jen na `127.0.0.1` – zvenku není dostupný. `SEARXNG_URL` = `http://127.0.0.1:8888`.

## 9. Cron
```cron
# crontab -e (uživatel PHP, např. www-data)
0,15,30,45 * * * * php /var/www/chytrolin/server/cron/weather.php    >/dev/null 2>&1
5,20,35,50 * * * * php /var/www/chytrolin/server/cron/news.php       >/dev/null 2>&1
2,17,32,47 * * * * php /var/www/chytrolin/server/cron/photos_sync.php >/dev/null 2>&1
8,23,38,53 * * * * php /var/www/chytrolin/server/cron/video_sync.php >/dev/null 2>&1
1-56/5 * * * * php /var/www/chytrolin/server/cron/monitor.php       >/dev/null 2>&1
```
Připomínky cron nepotřebují – tablet se serveru ptá každých 30 s.

## 10. Spárování tabletu
Admin → **Zařízení → Přidat** → odkaz/token. Postup pro tablet je v `docs/TABLET_SETUP.md`.
Pro test v počítači přidejte druhé zařízení („Prohlížeč Jan“) a otevřete jeho odkaz.

## Aktualizace
```bash
cd /var/www/chytrolin && ./server/deploy.sh
```
Tablety si novou verzi načtou samy do 5 minut, až budou v klidu. Hned: Admin → Zařízení → *Obnovit tablet*.

## Zálohy
```bash
mysqldump chytrolin | gzip > zaloha-$(date +%F).sql.gz
tar czf storage-$(date +%F).tgz server/storage/recipes server/storage/backgrounds
```
Plus `server/config.php`, `/etc/chytrolin/rclone/rclone.conf` a **podpisový keystore APK** (mimo server).

## Kontrola po nasazení
- `https://…/admin/` – Přehled ukazuje počasí a jmeniny; Fotky ukazují poslední synchronizaci; Asistent má „klíč nastaven“.
- `server/storage/logs/app-RRRR-MM.log` – chyby (Open-Meteo, RSS, OneDrive, Gemini).
- Na tabletu `https://…/wake-test.html` – ladění oslovení (živý přepis, aktivace).

## Lokální vývoj
```bash
cp server/config.example.php server/config.php   # upravte DB
php server/bin/migrate.php && server/bin/fetch-vosk.sh
php -S 127.0.0.1:8080 -t server/public
```
Na `localhost` funguje i service worker a mikrofon (localhost se počítá jako zabezpečený původ).

## Produkční server (chytrolin.vaswebar.cz)
Skutečné hodnoty na Janově VPS (OpenLiteSpeed) – návody výše je nutné takto přeložit:

| | Obecně v návodu | Produkce |
|---|---|---|
| Uživatel PHP / cronu | `www-data` | `chytrolin` |
| Repozitář | `/var/www/chytrolin` | `/var/www/chytrolin.vaswebar.cz/app` |
| PHP v příkazové řádce | `php` | `/usr/local/lsws/lsphp83/bin/php` |
| Přihlášení k OneDrivu | `/etc/chytrolin/rclone/rclone.conf` | `/var/www/chytrolin.vaswebar.cz/secrets/rclone/rclone.conf` |
| Nasazení | `./server/deploy.sh` | `sudo chytrolin-deploy` |

Ruční běh cronu (HOME kvůli rclone):
```bash
sudo -u chytrolin -H env HOME=/var/www/chytrolin.vaswebar.cz/tmp /usr/local/lsws/lsphp83/bin/php /var/www/chytrolin.vaswebar.cz/app/server/cron/photos_sync.php
```
