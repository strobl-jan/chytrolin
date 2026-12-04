<?php
/**
 * Zprávy pro mámu z rodinné appky: hlasové (nahrané v mobilu) a textové.
 * Tablet se ptá každých 20 s, novou zprávu ukáže přes celou obrazovku se zvukem; po přehrání / „Rozumím“
 * se zpráva označí jako slyšená a odesílatel to vidí v appce.
 * Hlasové zprávy jsou na serveru (malé, soukromé) a po MESSAGES_KEEP_DAYS dnech se samy smažou.
 */
declare(strict_types=1);

const MESSAGES_KEEP_DAYS = 60;
const MESSAGE_MAX_BYTES = 8 * 1024 * 1024;   // ~3 minuty i v horší kvalitě
const MESSAGE_MAX_SECONDS = 180;
const MESSAGE_TEXT_MAX = 1000;
const MESSAGE_AUDIO_TYPES = ['audio/mp4' => 'm4a', 'video/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/aac' => 'aac',
    'audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/wav' => 'wav', 'audio/x-wav' => 'wav'];

function message_dir(): string
{
    return storage_path('messages');
}

function message_public(array $m, bool $forSender = false): array
{
    $out = [
        'id' => (int) $m['id'],
        'from' => $m['sender_name'],
        'kind' => $m['kind'],
        'text' => $m['text'],
        'duration' => $m['duration_s'] === null ? null : (int) $m['duration_s'],
        'audio' => $m['kind'] === 'voice' ? '/api/message_audio.php?id=' . (int) $m['id'] : null,
        'at' => (new DateTimeImmutable($m['created_at']))->format('c'),
        'when' => message_when_text(new DateTimeImmutable($m['created_at'])),
    ];
    if ($forSender) {
        $out['shown'] = $m['shown_at'] !== null;
        $out['heard'] = $m['heard_at'] !== null;
        $out['heard_when'] = $m['heard_at'] ? message_when_text(new DateTimeImmutable($m['heard_at'])) : null;
    }
    return $out;
}

/** „dnes v 14:05“, „včera v 9:30“, „3. 12. v 18:00“ */
function message_when_text(DateTimeImmutable $t): string
{
    $today = now()->setTime(0, 0);
    $day = $t->setTime(0, 0);
    $time = $t->format('G:i');
    if ($day == $today) {
        return "dnes v $time";
    }
    if ($day == $today->modify('-1 day')) {
        return "včera v $time";
    }
    return $t->format('j. n.') . " v $time";
}

function message_add_text(array $user, string $text): int
{
    $text = trim($text);
    if ($text === '' || mb_strlen($text) > MESSAGE_TEXT_MAX) {
        throw new InvalidArgumentException('Zpráva musí mít 1 až ' . MESSAGE_TEXT_MAX . ' znaků.');
    }
    db_query("INSERT INTO messages (user_id, sender_name, kind, text, created_at) VALUES (?, ?, 'text', ?, ?)",
        [$user['id'], $user['name'], $text, db_datetime(now())]);
    return (int) db()->lastInsertId();
}

/** Uloží nahranou hlasovou zprávu (pole z $_FILES). Volitelný text = popisek. */
function message_add_voice(array $user, array $upload, ?string $text, ?int $duration): int
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
        throw new InvalidArgumentException('Nahrávka nedorazila celá, zkus to znovu.');
    }
    if ($upload['size'] > MESSAGE_MAX_BYTES) {
        throw new InvalidArgumentException('Nahrávka je moc dlouhá (nejvýš 3 minuty).');
    }
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    $ext = MESSAGE_AUDIO_TYPES[$mime] ?? null;
    if (!$ext) {
        throw new InvalidArgumentException("Tohle není zvuková nahrávka ($mime).");
    }
    $file = bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($upload['tmp_name'], message_dir() . '/' . $file)) {
        throw new RuntimeException('Nahrávku se nepodařilo uložit.');
    }
    $text = trim((string) $text);
    $playMime = ['m4a' => 'audio/mp4', 'webm' => 'audio/webm'][$ext] ?? $mime;
    db_query("INSERT INTO messages (user_id, sender_name, kind, text, file, mime, duration_s, created_at) VALUES (?, ?, 'voice', ?, ?, ?, ?, ?)",
        [$user['id'], $user['name'], $text === '' ? null : mb_substr($text, 0, MESSAGE_TEXT_MAX), $file, $playMime,
         $duration ? max(1, min(MESSAGE_MAX_SECONDS, $duration)) : null, db_datetime(now())]);
    messages_cleanup();
    return (int) db()->lastInsertId();
}

/** Nepřehrané zprávy pro tablet (nejstarší první). */
function messages_pending(): array
{
    return array_map('message_public', db_all('SELECT * FROM messages WHERE heard_at IS NULL ORDER BY created_at, id LIMIT 20'));
}

/** Posledních pár zpráv pro tablet (přehrát znovu). */
function messages_recent(int $limit = 20): array
{
    return array_map('message_public', db_all('SELECT * FROM messages ORDER BY created_at DESC, id DESC LIMIT ' . max(1, min(50, $limit))));
}

function message_mark(int $id, string $what): void
{
    $col = $what === 'heard' ? 'heard_at' : 'shown_at';
    db_query("UPDATE messages SET $col = COALESCE($col, ?) WHERE id = ?", [db_datetime(now()), $id]);
    if ($what === 'heard') {
        db_query('UPDATE messages SET shown_at = COALESCE(shown_at, heard_at) WHERE id = ?', [$id]);
    }
}

/** Smazat staré zprávy i nahrávky. */
function messages_cleanup(): void
{
    $limit = db_datetime(now()->modify('-' . MESSAGES_KEEP_DAYS . ' days'));
    foreach (db_all('SELECT id, file FROM messages WHERE created_at < ?', [$limit]) as $m) {
        if ($m['file']) {
            @unlink(message_dir() . '/' . basename($m['file']));
        }
        db_query('DELETE FROM messages WHERE id = ?', [$m['id']]);
    }
}
