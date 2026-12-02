# Nasazení Chytrolína na VPS

## Požadavky
- **PHP 8.2+** s rozšířeními: `pdo_mysql`, `curl`, `mbstring`, `gd`, `exif`, `openssl`, `simplexml` (balík php-xml), `session`.
  Volitelně `imagick` s podporou HEIC (fotky z iPhonu) – bez něj se HEIC fotky přeskočí a zalogují.
  Kontrola: `php -m`, HEIC: `php -r 'var_dump(in_array("HEIC", Imagick::queryFormats("HEI*")));'`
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
Vyplňte: `DB_PASS`, `BASE_URL` (https://…), `KIOSK_EXIT_PIN`, `GEMINI_API_KEY`, `DRIVE_FOLDER_ID`, `DRIVE_KEY_FILE`.
`config.php` je v `.gitignore` – nikdy ho necommitujte.

## 4. Storage a práva
```bash
mkdir -p server/storage/{cache,logs,recipes,photos} server/public/apk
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

## 7. Google Disk (fotky)
1. https://console.cloud.google.com → nový projekt „Chytrolin“ → **APIs & Services → Enable APIs** → *Google Drive API*.
2. **IAM & Admin → Service Accounts → Create** (bez rolí) → **Keys → Add key → JSON**. Stáhne se soubor s klíčem.
3. Klíč uložte mimo web: `sudo mkdir -p /etc/chytrolin && sudo mv klic.json /etc/chytrolin/drive-service-account.json`
   a `sudo chown root:www-data … && sudo chmod 640 …`. Cestu dejte do `DRIVE_KEY_FILE`.
4. Ve sdílené rodinné složce na Disku → **Sdílet** → e-mail service accountu (`…@….iam.gserviceaccount.com`) jako *Čtenář*.
5. ID složky z adresy `https://drive.google.com/drive/folders/<ID>` → `DRIVE_FOLDER_ID`.
6. Test: `php server/cron/drive_sync.php` nebo admin → Fotky → *Synchronizovat teď*.

## 7b. Naše videa (vlastní videa z Google Disku nebo OneDrivu)
Tablet přehrává jen videa z našeho serveru. Cron je stáhne z Disku a převede na MP4 (H.264 + AAC stereo),
protože MKV, dabing v AC3/DTS ani HEVC Android WebView spolehlivě nepřehraje. Převod jednoho 45min dílu trvá podle
CPU zhruba 10–45 minut (běží s nízkou prioritou), převedený díl má typicky 0,4–1 GB.
1. `sudo apt install ffmpeg`
2. **Varianta Google Disk:** stejný service account jako u fotek (krok 7) – složku s videi mu nasdílejte jako *Čtenář*.
3. ID složky (`https://drive.google.com/drive/folders/<ID>`) → `DRIVE_VIDEO_FOLDER_ID` v `config.php`.
4. Cron `video_sync.php` (níže). Ručně s výpisem: `sudo -u www-data php server/cron/video_sync.php -v`
5. Stav, přejmenování dílů a smazání: admin → **Naše videa**.

**Varianta OneDrive (bez Google Cloudu a bez platební karty)** – přes [rclone](https://rclone.org/onedrive/), který má
pro OneDrive vlastní přihlašovací aplikaci (vlastní registrace u Microsoftu by chtěla Azure účet s kartou):
1. Na VPS aktuální rclone (balík v apt bývá starý): `sudo -v ; curl https://rclone.org/install.sh | sudo bash`
2. Na svém počítači s prohlížečem (rclone pro Windows/Mac z rclone.org) spusťte `rclone config`:
   `n` (nový) → název `onedrive` → typ `onedrive` → client_id a client_secret prázdné →
   *Edit advanced config?* `y` → u `access_scopes` zvolte **Read only access** (`Files.Read Files.Read.All Sites.Read.All offline_access`),
   ostatní Enter → přihlášení v prohlížeči → `OneDrive Personal or Business` → vyberte svůj disk → potvrďte.
3. Sekci `[onedrive]` ze souboru, který ukáže `rclone config file`, zkopírujte na VPS:
   `sudo mkdir -p /etc/chytrolin/rclone && sudo nano /etc/chytrolin/rclone/rclone.conf`
   `sudo chown -R www-data: /etc/chytrolin/rclone && sudo chmod 700 /etc/chytrolin/rclone && sudo chmod 600 /etc/chytrolin/rclone/rclone.conf`
   (složka musí být zapisovatelná pro www-data – rclone do ní ukládá obnovený token). Soubor je tajný, nikdy do gitu.
4. Test: `sudo -u www-data rclone --config /etc/chytrolin/rclone/rclone.conf lsf onedrive:maminka/videa`
5. `config.php`: `'RCLONE_VIDEO_REMOTE' => 'onedrive:maminka/videa'`, `'RCLONE_CONFIG' => '/etc/chytrolin/rclone/rclone.conf'`.
   Prohledávají se i podsložky. Přihlášení se při každém běhu cronu obnoví; nepoužité vyprší zhruba po 90 dnech (pak znovu krok 2–3).

Bez cloudu jde video nahrát rovnou na server do `server/storage/video-inbox/` (scp/SFTP, vlastník www-data);
cron ho převede a originál ze schránky smaže. Smazání videa v cloudu ho smaže i z tabletu.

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
2,17,32,47 * * * * php /var/www/chytrolin/server/cron/drive_sync.php >/dev/null 2>&1
8,23,38,53 * * * * php /var/www/chytrolin/server/cron/video_sync.php >/dev/null 2>&1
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
tar czf storage-$(date +%F).tgz server/storage/recipes server/storage/photos
```
Plus `server/config.php`, `/etc/chytrolin/drive-service-account.json` a **podpisový keystore APK** (mimo server).

## Kontrola po nasazení
- `https://…/admin/` – Přehled ukazuje počasí a jmeniny; Fotky ukazují poslední synchronizaci; Asistent má „klíč nastaven“.
- `server/storage/logs/app-RRRR-MM.log` – chyby (Open-Meteo, RSS, Drive, Gemini).
- Na tabletu `https://…/wake-test.html` – ladění oslovení (živý přepis, aktivace).

## Lokální vývoj
```bash
cp server/config.example.php server/config.php   # upravte DB
php server/bin/migrate.php && server/bin/fetch-vosk.sh
php -S 127.0.0.1:8080 -t server/public
```
Na `localhost` funguje i service worker a mikrofon (localhost se počítá jako zabezpečený původ).
