<?php
/**
 * Recepty a kategorie.
 *
 * Suroviny: text, jedna surovina na řádek.
 * Postup: JSON pole kroků (v adminu jeden krok na řádek).
 * Vyhledávání: sloupec search_text (malá písmena bez diakritiky), aby fungovalo i bez háčků.
 */
declare(strict_types=1);

const RECIPES_PER_PAGE = 6;

function recipe_categories(): array
{
    return db_all('SELECT id, name, sort FROM recipe_categories ORDER BY sort, name');
}

/** Seznam publikovaných receptů s hledáním a stránkováním. */
function recipes_list(string $q = '', ?int $categoryId = null, int $page = 1, int $perPage = RECIPES_PER_PAGE, bool $includeDrafts = false): array
{
    $where = [];
    $params = [];
    if (!$includeDrafts) {
        $where[] = "r.status = 'published'";
    }
    if ($categoryId) {
        $where[] = 'r.category_id = ?';
        $params[] = $categoryId;
    }
    foreach (array_slice(array_filter(explode(' ', text_fold($q))), 0, 5) as $word) {
        $where[] = 'r.search_text LIKE ?';
        $params[] = '%' . $word . '%';
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $total = (int) db_one("SELECT COUNT(*) AS n FROM recipes r $whereSql", $params)['n'];
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $offset = ($page - 1) * $perPage;

    $items = db_all(
        "SELECT r.id, r.title, r.photo, r.minutes, r.servings, r.status, r.updated_at, c.name AS category
         FROM recipes r LEFT JOIN recipe_categories c ON c.id = r.category_id
         $whereSql ORDER BY r.title LIMIT $perPage OFFSET $offset",
        $params
    );
    return ['items' => array_map('recipe_public_summary', $items), 'total' => $total, 'page' => $page, 'pages' => $pages];
}

function recipe_public_summary(array $r): array
{
    return [
        'id'       => (int) $r['id'],
        'title'    => $r['title'],
        'category' => $r['category'],
        'minutes'  => $r['minutes'] === null ? null : (int) $r['minutes'],
        'servings' => $r['servings'],
        'status'   => $r['status'],
        'photo'    => $r['photo'] ? recipe_photo_url((int) $r['id'], 'thumb', (string) $r['photo']) : null,
    ];
}

function recipe_photo_url(int $id, string $size, string $photo): string
{
    // Název souboru v URL kvůli cache – při změně fotky se změní i adresa
    return '/api/recipe_photo.php?id=' . $id . '&size=' . $size . '&v=' . substr(md5($photo), 0, 8);
}

function recipe_get(int $id): ?array
{
    $r = db_one('SELECT r.*, c.name AS category FROM recipes r LEFT JOIN recipe_categories c ON c.id = r.category_id WHERE r.id = ?', [$id]);
    if (!$r) {
        return null;
    }
    $r['steps'] = json_decode((string) $r['steps'], true) ?: [];
    $r['ingredients_list'] = recipe_lines((string) $r['ingredients']);
    return $r;
}

/** Detail pro tablet. */
function recipe_public(array $r): array
{
    return [
        'id'          => (int) $r['id'],
        'title'       => $r['title'],
        'category'    => $r['category'],
        'minutes'     => $r['minutes'] === null ? null : (int) $r['minutes'],
        'servings'    => $r['servings'],
        'note'        => $r['note'],
        'ingredients' => $r['ingredients_list'],
        'steps'       => $r['steps'],
        'photo'       => $r['photo'] ? recipe_photo_url((int) $r['id'], 'full', (string) $r['photo']) : null,
    ];
}

function recipe_lines(string $text): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text) ?: []), 'strlen'));
}

/** Ověří vstup. Vrací [data, chyby]. */
function recipe_validate(array $in): array
{
    $errors = [];
    $title = trim((string) ($in['title'] ?? ''));
    if ($title === '' || mb_strlen($title) > 150) {
        $errors['title'] = 'Zadejte název (max. 150 znaků).';
    }
    $ingredients = recipe_lines((string) ($in['ingredients'] ?? ''));
    $steps = is_array($in['steps'] ?? null) ? array_values(array_filter(array_map('trim', $in['steps']), 'strlen'))
        : recipe_lines((string) ($in['steps'] ?? ''));
    if (!$steps) {
        $errors['steps'] = 'Recept potřebuje aspoň jeden krok postupu.';
    }
    $categoryId = filter_var($in['category_id'] ?? null, FILTER_VALIDATE_INT) ?: null;
    if ($categoryId && !db_one('SELECT id FROM recipe_categories WHERE id = ?', [$categoryId])) {
        $categoryId = null;
    }
    $minutes = filter_var($in['minutes'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]) ?: null;
    $servings = trim((string) ($in['servings'] ?? ''));
    $note = trim((string) ($in['note'] ?? ''));
    $status = ($in['status'] ?? 'published') === 'draft' ? 'draft' : 'published';

    return [[
        'title'       => $title,
        'category_id' => $categoryId,
        'ingredients' => implode("\n", $ingredients),
        'steps'       => json_encode($steps, JSON_UNESCAPED_UNICODE),
        'minutes'     => $minutes,
        'servings'    => $servings === '' ? null : mb_substr($servings, 0, 40),
        'note'        => $note === '' ? null : $note,
        'status'      => $status,
        'search_text' => text_fold($title . ' ' . implode(' ', $ingredients)),
    ], $errors];
}

function recipe_save(array $data, ?int $id = null, string $source = 'admin'): int
{
    $now = db_datetime(now());
    $cols = ['title', 'category_id', 'ingredients', 'steps', 'minutes', 'servings', 'note', 'status', 'search_text'];
    $values = array_map(static fn ($c) => $data[$c], $cols);
    if ($id) {
        $set = implode(', ', array_map(static fn ($c) => "$c = ?", $cols));
        db_query("UPDATE recipes SET $set, updated_at = ? WHERE id = ?", [...$values, $now, $id]);
        return $id;
    }
    db_query(
        'INSERT INTO recipes (' . implode(', ', $cols) . ', source, created_at, updated_at) VALUES ('
        . str_repeat('?, ', count($cols)) . '?, ?, ?)',
        [...$values, $source, $now, $now]
    );
    return (int) db()->lastInsertId();
}

function recipe_delete(int $id): void
{
    $r = db_one('SELECT photo FROM recipes WHERE id = ?', [$id]);
    if ($r && $r['photo']) {
        recipe_photo_remove((string) $r['photo']);
    }
    db_query('DELETE FROM recipes WHERE id = ?', [$id]);
}

function recipe_photo_path(string $photo, string $size): string
{
    $name = basename($photo);
    return storage_path('recipes/' . ($size === 'thumb' ? $name . '_t' : $name) . '.jpg');
}

function recipe_photo_remove(string $photo): void
{
    @unlink(recipe_photo_path($photo, 'full'));
    @unlink(recipe_photo_path($photo, 'thumb'));
}

/** Uloží nahranou fotku receptu. Vrací null, nebo chybovou hlášku. */
function recipe_photo_store(int $id, array $upload): ?string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ($upload['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 'Fotka je příliš velká.' : 'Fotku se nepodařilo nahrát.';
    }
    $name = 'r' . $id . '-' . bin2hex(random_bytes(4));
    $err = image_save_resized($upload['tmp_name'], recipe_photo_path($name, 'full'), 1280, 800);
    if ($err) {
        return $err;
    }
    image_save_resized($upload['tmp_name'], recipe_photo_path($name, 'thumb'), 480, 360);
    $old = db_one('SELECT photo FROM recipes WHERE id = ?', [$id]);
    db_query('UPDATE recipes SET photo = ?, updated_at = ? WHERE id = ?', [$name, db_datetime(now()), $id]);
    if ($old && $old['photo']) {
        recipe_photo_remove((string) $old['photo']);
    }
    return null;
}
