# CLAUDE.md – Chytrolín

Domácí kiosk tablet pro Janovu mámu (59 let, tablet ovládá na uživatelské úrovni).
Vánoční dárek – **musí být hotové a otestované na tabletu do 20. 12. 2026.**
Kompletní specifikace: `docs/SPEC.md`. Před každou fází si ji přečti.

## Stack – závazná pravidla
- **Server:** vanilla PHP 8.2+, MariaDB, PDO s prepared statements. Žádné frameworky, žádný Composer.
- **Frontend:** čisté HTML/CSS/JS (nativní ES moduly). Žádný React, npm ani build krok.
- **Android:** Kotlin, minimum závislostí (žádné velké knihovny). APK je jen tenký obal, logika patří na server.
- **Hosting:** Janův VPS (LiteSpeed/Apache, Ubuntu/Debian). Vlastní/self-hosted řešení mají přednost před službami třetích stran.
- Identifikátory v kódu anglicky, komentáře a celé UI česky.

## Bezpečnost
- Tajné údaje (Gemini klíč, Drive JSON klíč, DB heslo, keystore) **nikdy necommitovat**. Patří do `server/config.php` (v repu je jen `config.example.php`) a mimo `public/`.
- Gemini/Drive/SearXNG se volají **jen ze serveru**. Tablet nemá žádný cizí klíč.
- Tablet se autentizuje tokenem zařízení, admin přihlášením (password_hash) + CSRF.
- Mikrofon: zvuk se posílá ven **až po detekci oslovení**. Nikdy jinak.

## Produkce
Příkazy pro Jana piš pro skutečný server: uživatel `chytrolin` (ne www-data), repo `/var/www/chytrolin.vaswebar.cz/app`,
PHP `/usr/local/lsws/lsphp83/bin/php`, tajné soubory v `/var/www/chytrolin.vaswebar.cz/secrets/`, nasazení `sudo chytrolin-deploy`.
Podrobně `docs/DEPLOY.md` → Produkční server.

## Pracovní postup
- Pracuj po fázích ze `docs/SPEC.md`. Na začátku fáze krátký plán, na konci ověření kritérií hotovo.
- Externí API, URL feedů, verze knihoven a modely **ověř**, nehádej (Open-Meteo, RSS ČT24/iROZHLAS, vosk-browser + český model, Gemini model ID a free tier limity).
- Malé commity s českým popisem. Před commitem zkontroluj, že nejde ven žádný secret.
- Když něco ze specifikace nejde nebo je to špatný nápad, řekni to Janovi, neobcházej to potichu.
- Jméno asistenta a oslovení jsou v configu (`ASSISTANT_NAME`, `WAKE_PHRASES`), nikde natvrdo.

## Priorita
Spolehlivost a čitelnost pro mámu > funkce > efekty. Když AI nebo internet nefunguje, zbytek aplikace musí normálně běžet.
