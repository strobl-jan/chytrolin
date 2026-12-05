<?php
/**
 * Společný nákupní seznam: máma přidává na tabletu (nebo hlasem přes Chytrolína),
 * rodina v mobilu vidí, co koupit, a odškrtává. Koupené položky zůstanou den vidět, pak zmizí.
 */
declare(strict_types=1);

const SHOPPING_MAX_LEN = 120;
const SHOPPING_KEEP_DONE_HOURS = 24;
const SHOPPING_MAX_ITEMS = 100;

/** Seznam: nekoupené (nejstarší první), pak koupené za poslední den. */
function shopping_list(): array
{
    db_query('DELETE FROM shopping_items WHERE done_at IS NOT NULL AND done_at < ?',
        [db_datetime(now()->modify('-' . SHOPPING_KEEP_DONE_HOURS . ' hours'))]);
    $rows = db_all('SELECT * FROM shopping_items ORDER BY done_at IS NOT NULL, done_at DESC, created_at, id');
    return array_map(static fn ($r) => [
        'id' => (int) $r['id'],
        'text' => $r['text'],
        'added_by' => $r['added_by'],
        'done' => $r['done_at'] !== null,
        'done_by' => $r['done_by'],
    ], $rows);
}

/** Text položky: bez odrážek a mezer navíc, první písmeno velké. */
function shopping_clean(string $text): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    $text = trim(preg_replace('/^[-–•*·\d.)\s]+(?=\D)/u', '', $text) ?? $text);
    $text = mb_substr($text, 0, SHOPPING_MAX_LEN);
    return $text === '' ? '' : mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1);
}

/**
 * Přidá položky (co už na seznamu nekoupené je, se nepřidá znovu).
 * @param string[] $items
 * @return string[] co se opravdu přidalo
 */
function shopping_add(array $items, ?string $by): array
{
    $open = [];
    foreach (db_all('SELECT text FROM shopping_items WHERE done_at IS NULL') as $r) {
        $open[text_fold($r['text'])] = true;
    }
    if (count($open) >= SHOPPING_MAX_ITEMS) {
        throw new InvalidArgumentException('Na seznamu je už moc položek.');
    }
    $added = [];
    foreach ($items as $item) {
        $text = shopping_clean((string) $item);
        $key = text_fold($text);
        if ($text === '' || isset($open[$key])) {
            continue;
        }
        db_query('INSERT INTO shopping_items (text, added_by, created_at) VALUES (?, ?, ?)', [$text, $by, db_datetime(now())]);
        $open[$key] = true;
        $added[] = $text;
    }
    return $added;
}

function shopping_set_done(int $id, bool $done, ?string $by): bool
{
    return db_query('UPDATE shopping_items SET done_at = ?, done_by = ? WHERE id = ?',
        [$done ? db_datetime(now()) : null, $done ? $by : null, $id])->rowCount() > 0;
}

/** Odškrtne položku podle názvu (pro Chytrolína: „mléko už mám“). Vrací název, nebo null. */
function shopping_done_by_text(string $text, ?string $by): ?string
{
    $want = text_fold(shopping_clean($text));
    if ($want === '') {
        return null;
    }
    foreach (db_all('SELECT id, text FROM shopping_items WHERE done_at IS NULL') as $r) {
        $have = text_fold($r['text']);
        if ($have === $want || str_contains($have, $want) || str_contains($want, $have)) {
            shopping_set_done((int) $r['id'], true, $by);
            return $r['text'];
        }
    }
    return null;
}

function shopping_delete(int $id): void
{
    db_query('DELETE FROM shopping_items WHERE id = ?', [$id]);
}

function shopping_clear_done(): void
{
    db_query('DELETE FROM shopping_items WHERE done_at IS NOT NULL');
}
