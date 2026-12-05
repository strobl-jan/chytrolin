<?php
/**
 * Zajímavosti a poučky: databáze krátkých textů (spravuje Jan v adminu).
 * Každý den jedna „zajímavost dne“ – přečte ji Chytrolín v ranním pozdravu a je na domovské obrazovce.
 * Vybírá se náhodně z těch, které se ukázaly nejméně krát, takže se neopakují, dokud se nevystřídají všechny.
 */
declare(strict_types=1);

const FACT_CATEGORIES = [
    'priroda'  => 'Příroda',
    'cesko'    => 'Česko',
    'zvirata'  => 'Zvířata',
    'svet'     => 'Svět',
    'jidlo'    => 'Jídlo',
    'historie' => 'Historie',
    'serialy'  => 'Staré seriály a filmy',
    'veda'     => 'Věda a člověk',
    'poucka'   => 'Poučky a rady',
];
const FACT_MAX_LEN = 600;

function fact_public(array $r): array
{
    return ['id' => (int) $r['id'], 'category' => $r['category'],
        'category_label' => FACT_CATEGORIES[$r['category']] ?? $r['category'], 'text' => $r['text']];
}

/** Náhodná zajímavost (z nejméně ukázaných), volitelně z jednoho tématu. Započítá se jako ukázaná. */
function fact_random(?string $category = null): ?array
{
    $category = $category !== null ? fact_category_key($category) : null;
    $where = 'active = 1' . ($category ? ' AND category = ?' : '');
    $params = $category ? [$category] : [];
    $min = db_one("SELECT MIN(shown_count) AS m FROM facts WHERE $where", $params);
    if (!$min || $min['m'] === null) {
        return $category ? fact_random(null) : null;
    }
    $row = db_one("SELECT * FROM facts WHERE $where AND shown_count = ? ORDER BY RAND() LIMIT 1", [...$params, (int) $min['m']]);
    if (!$row) {
        return null;
    }
    db_query('UPDATE facts SET shown_count = shown_count + 1, last_shown_on = ? WHERE id = ?', [now()->format('Y-m-d'), $row['id']]);
    return fact_public($row);
}

/** „zvířata“, „Zvířata“, „zvirata“ → klíč tématu (nebo null). */
function fact_category_key(string $category): ?string
{
    $want = text_fold($category);
    foreach (FACT_CATEGORIES as $key => $label) {
        if ($want === $key || $want === text_fold($label) || str_starts_with(text_fold($label), $want)) {
            return $key;
        }
    }
    return null;
}

/** Zajímavost dne – pro celý den stejná. */
function fact_of_day(): ?array
{
    $today = now()->format('Y-m-d');
    $saved = setting('FACT_OF_DAY');
    if (is_array($saved) && ($saved['date'] ?? '') === $today) {
        $row = db_one('SELECT * FROM facts WHERE id = ?', [(int) $saved['id']]);
        if ($row) {
            return fact_public($row);
        }
    }
    $fact = fact_random();
    if ($fact) {
        setting_save('FACT_OF_DAY', ['date' => $today, 'id' => $fact['id']]);
    }
    return $fact;
}
