<?php
/**
 * Konfigurace Chytrolína.
 *
 * Zkopírujte tento soubor na `server/config.php` a vyplňte hodnoty.
 * Soubor config.php se NIKDY necommituje (je v .gitignore).
 *
 * Část hodnot (jméno asistenta, oslovení, noční režim, město) jde přepsat
 * v administraci – uložené nastavení v databázi má přednost před tímto souborem.
 */
return [
    // Databáze (MariaDB)
    'DB_DSN'  => 'mysql:host=localhost;dbname=chytrolin;charset=utf8mb4',
    'DB_USER' => 'chytrolin',
    'DB_PASS' => 'ZMENTE-ME',

    // Veřejná adresa aplikace bez lomítka na konci (použije se v párovacím odkazu)
    'BASE_URL' => 'https://chytrolin.example.cz',

    // Složka pro fotky, cache a logy (mimo public/)
    'STORAGE_DIR' => __DIR__ . '/storage',

    'TIMEZONE' => 'Europe/Prague',

    // Asistent – jméno a oslovení (pracovní, dají se změnit i v adminu)
    'ASSISTANT_NAME' => 'Chytrolín',
    'WAKE_PHRASES'   => ['hej chytrolíne', 'ahoj chytrolíne', 'chytrolíne'],
    'WAKE_THRESHOLD' => 0.75,  // práh záložní fuzzy shody (používá se, jen když je WAKE_GRAMMAR prázdná)
    // Hlavní detekce: oslovení přepsané slovy, která český Vosk model zná. „Chytrolín“ ve slovníku
    // není, model ho slyší jako „chytrý lín“. Ověřeno testem: 0 falešných aktivací z běžné řeči.
    // Při změně jména otestujte nové fráze na /wake-test.html.
    'WAKE_GRAMMAR'   => ['hej chytrý lín', 'ahoj chytrý lín', 'hej chytré lín', 'ahoj chytré lín'],
    // Citlivost oslovení (jde měnit i v adminu → Nastavení). Potlačení šumu v prohlížeči v testu
    // „spolklo“ oslovení z dálky, proto je ve výchozím stavu vypnuté.
    'WAKE_NOISE_SUPPRESSION' => false,
    'WAKE_MIN_CONF'  => 0.6,
    'WAKE_MIC_GAIN'  => 1,
    'WAKE_PARTIAL'   => false,

    // Počasí
    'CITY_NAME' => 'České Budějovice',
    'LATITUDE'  => 48.9745,
    'LONGITUDE' => 14.4743,

    // Chování tabletu
    'NIGHT_START'         => '22:00',
    'NIGHT_END'           => '06:00',
    'IDLE_HOME_SECONDS'   => 120,  // po této době nečinnosti návrat domů
    'SCREENSAVER_SECONDS' => 300,  // po této době spořič obrazovky

    // Gemini (Google AI Studio → API key). Volá se jen ze serveru, tablet klíč nikdy nedostane.
    // Free tier: Google může data použít ke zlepšení služeb – máma o tom ví.
    // Model ověřen 11/2026: gemini-3.8-flash = stabilní, free tier, vstup audio i obrázky, function calling.
    'GEMINI_API_KEY' => '',
    'GEMINI_MODEL'   => 'gemini-3.8-flash',
    // Záložní modely, když hlavní vrátí 503/500/504 (přetížení) nebo 429 (limit free tieru je na model).
    'GEMINI_FALLBACK_MODELS' => ['gemini-3.6-flash', 'gemini-3.5-flash-lite'],
    'GEMINI_API_URL' => 'https://generativelanguage.googleapis.com/v1/interactions',
    // Přirozený hlas Chytrolína (Gemini TTS, ověřeno 12/2026). '' = vypnuto → mluví hlas Androidu.
    // Hlasy: Puck (veselý), Charon (klidný), Kore, Fenrir, Orus… Styl je pokyn, jak mluvit.
    'GEMINI_TTS_MODEL' => 'gemini-3.8-flash-tts',
    'GEMINI_TTS_VOICE' => 'Puck',
    'GEMINI_TTS_STYLE' => 'přátelsky, klidně a přirozeně, jako dobrý kamarád; česky',

    // OneDrive přes rclone (fotky i Naše videa). Návod na přihlášení: docs/DEPLOY.md krok 7.
    // Hodnota = název remote v rclone + složka. Prázdné = vypnuto.
    'RCLONE_PHOTOS_REMOTE' => '',          // např. 'onedrive:Maminka_tablet/Fotky' (podsložky = od koho fotka je)
    'RCLONE_VIDEO_REMOTE'  => '',          // např. 'onedrive:Maminka_tablet/Videa' (převádí je ffmpeg: apt install ffmpeg)
    // Soubor s přihlášením k OneDrivu – TAJNÉ, mimo git a public/, zapisovatelný pro www-data (rclone do něj ukládá obnovený token).
    'RCLONE_CONFIG'        => '/etc/chytrolin/rclone/rclone.conf',
    // 'GRAPH_API_URL' => 'https://graph.microsoft.com/v1.0',   // jen pro testy

    // Rodinná appka: jak se máma ukáže v upozorněních („Máma ti odpověděla“)
    'MOM_NAME' => 'Máma',
    // Upozornění do mobilu (Web Push). Klíč se vytvoří sám; subject = mailto: nebo https adresa (výchozí BASE_URL).
    // 'VAPID_SUBJECT' => 'https://chytrolin.example.cz',
    // 'VAPID_KEY_FILE' => '/cesta/mimo/public/vapid.pem',
    // Upozornění do Android appky Rodina (Firebase Cloud Messaging), návod v docs/RODINA_ANDROID.md.
    // JSON klíč servisního účtu je TAJNÝ: patří do secrets/, nikdy do repa ani do public/.
    // 'FCM_SERVICE_ACCOUNT_FILE' => '/var/www/chytrolin.vaswebar.cz/secrets/firebase-service-account.json',
    // Veřejné údaje Firebase aplikace (Nastavení projektu → Vaše aplikace → Android), appka si je stáhne sama:
    // 'FCM_CLIENT' => ['api_key' => 'AIza…', 'app_id' => '1:1234567890:android:abc…', 'sender_id' => '1234567890'],
    // Po kolika minutách bez spojení přijde upozornění „Tablet se neozývá“
    'MONITOR_OFFLINE_MINUTES' => 30,
    // 'RCLONE_BIN' => 'rclone',
    // 'FFMPEG_BIN'  => 'ffmpeg',
    // 'FFPROBE_BIN' => 'ffprobe',

    // SearXNG (Docker, jen na localhostu – viz docs/searxng/)
    'SEARXNG_URL' => 'http://127.0.0.1:8888',

    // Skrytý odchod z kiosku pro Jana: 5× ťuknout do levého horního rohu + tento PIN
    'KIOSK_EXIT_PIN' => 'ZMENTE-ME',
];
