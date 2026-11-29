# Nasazení Chytrolína na VPS

## Požadavky
- PHP **8.2+** s rozšířeními: `pdo_mysql`, `curl`, `mbstring`, `gd`, `exif`, `json`, `session`
  (ověření: `php -m`). `intl` ani `calendar` nejsou potřeba.
- MariaDB 10.5+ (nebo MySQL 8).
- LiteSpeed nebo Apache s povoleným `.htaccess` (`AllowOverride All`).
- HTTPS certifikát (Let's Encrypt). Bez HTTPS nefunguje offline režim (service worker) ani mikrofon.

## 1. Kód
```bash
cd /var/www
git clone git@github.com:strobl-jan/chytrolin.git
cd chytrolin
```
Document root subdomény nastavte na **`/var/www/chytrolin/server/public`**.
Nic mimo `public/` (config, src, storage) nesmí být dostupné z webu.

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
nano server/config.php     # DB heslo, BASE_URL (https://…), případně město
```
`config.php` je v `.gitignore` – nikdy ho necommitujte.

## 4. Storage a práva
Webový server (uživatel PHP, např. `www-data` nebo `nobody` u LiteSpeedu) musí zapisovat do `server/storage`:
```bash
mkdir -p server/storage/{cache,logs,recipes}
chown -R www-data:www-data server/storage
```

## 5. Migrace a admin účet
```bash
./server/deploy.sh                        # migrace + zapsání verze (git pull proběhne naprázdno)
php server/bin/create_admin.php jan       # zeptá se na heslo (min. 10 znaků)
```

## 6. Cron
```cron
# Počasí předem (tablet pak nikdy nečeká na Open-Meteo)
0,15,30,45 * * * * php /var/www/chytrolin/server/cron/weather.php >/dev/null 2>&1
```
Připomínky cron nepotřebují – tablet se ptá serveru každých 30 s.

## 7. Spárování tabletu
1. Admin → **Zařízení** → Přidat (např. „Tablet máma“).
2. Zobrazí se odkaz `https://…/?pair=…` (jen jednou). Otevřete ho na tabletu.
3. Prohlížeč si uloží cookie zařízení. Smazáním zařízení v adminu se přístup zruší.

Pro test v počítači klidně přidejte druhé zařízení „Prohlížeč Jan“.

## Aktualizace
```bash
cd /var/www/chytrolin && ./server/deploy.sh
```
Skript udělá `git pull`, zkontroluje syntaxi PHP, aplikuje nové migrace (`server/sql/migrations`,
tabulka `schema_version`) a zapíše verzi do `storage/version.txt`. Tablety si novou verzi
načtou samy do 5 minut, až budou v klidu (domovská obrazovka nebo spořič). Okamžitě:
Admin → Zařízení → **Obnovit tablet**.

## Zálohy
```bash
mysqldump chytrolin | gzip > zaloha-$(date +%F).sql.gz
tar czf storage-$(date +%F).tgz server/storage/recipes
```

## Kontrola po nasazení
- `https://…/admin/` – přihlášení, na Přehledu je vidět počasí a jmeniny.
- `server/storage/logs/app-RRRR-MM.log` – chyby (Open-Meteo, DB…).
- Počasí: data z [Open-Meteo](https://open-meteo.com) (CC BY 4.0, nekomerční použití,
  limit 10 000 volání denně – s cache 15 min jde o ~100).

## Lokální vývoj
```bash
cp server/config.example.php server/config.php   # upravte DB
php server/bin/migrate.php
php -S 127.0.0.1:8080 -t server/public
```
Na `localhost` funguje i service worker (localhost se počítá jako zabezpečený původ).
