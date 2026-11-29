<?php
/**
 * GET ?id=N                          detail receptu
 * GET ?q=…&category=N&page=N         seznam (6 na stránku) + kategorie
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();

if (isset($_GET['id'])) {
    $recipe = recipe_get((int) $_GET['id']);
    if (!$recipe || $recipe['status'] !== 'published') {
        json_error('Recept nenalezen.', 404);
    }
    json_out(recipe_public($recipe));
}

$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$category = isset($_GET['category']) ? (int) $_GET['category'] : null;
$page = max(1, (int) ($_GET['page'] ?? 1));

json_out(recipes_list($q, $category ?: null, $page) + [
    'categories' => array_map(static fn ($c) => ['id' => (int) $c['id'], 'name' => $c['name']], recipe_categories()),
]);
