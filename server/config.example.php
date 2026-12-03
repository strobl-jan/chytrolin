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

    // Fotky z Google Disku: service account (JSON klíč MIMO public/ a mimo git, např. /etc/chytrolin/drive.json)
    // a ID sdílené složky (z adresy https://drive.google.com/drive/folders/<ID>). Složku nasdílejte na e-mail service accountu.
    'DRIVE_KEY_FILE'  => '/etc/chytrolin/drive-service-account.json',
    'DRIVE_FOLDER_ID' => '',

    // Naše videa: složka s videi na Disku (stejný service account, složku mu nasdílejte jako Čtenář).
    // Prázdné = jen videa nahraná přímo na server do server/storage/video-inbox. Převádí je ffmpeg (apt install ffmpeg).
    'DRIVE_VIDEO_FOLDER_ID' => '',
    // Naše videa z OneDrivu (nebo jiného úložiště) přes rclone: název remote + složka a soubor s přihlášením
    // (mimo git, zapisovatelný pro www-data – rclone do něj ukládá obnovený token). Návod: docs/DEPLOY.md krok 7b.
    'RCLONE_VIDEO_REMOTE' => '',          // např. 'onedrive:maminka/videa'
    'RCLONE_CONFIG'       => '/etc/chytrolin/rclone/rclone.conf',
    // 'RCLONE_BIN' => 'rclone',
    // 'FFMPEG_BIN'  => 'ffmpeg',
    // 'FFPROBE_BIN' => 'ffprobe',

    // SearXNG (Docker, jen na localhostu – viz docs/searxng/)
    'SEARXNG_URL' => 'http://127.0.0.1:8888',

    // Skrytý odchod z kiosku pro Jana: 5× ťuknout do levého horního rohu + tento PIN
    'KIOSK_EXIT_PIN' => 'ZMENTE-ME',
];
