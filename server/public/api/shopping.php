<?php
/**
 * Nákupní seznam – společný pro tablet a rodinnou appku.
 * GET                       seznam
 * POST {add: [..]}          přidat položky
 * POST {id, done: bool}     koupeno / vrátit
 * POST {delete: id}         smazat položku
 * POST {clear_done: true}   smazat koupené
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
$by = null;                                  // tablet = máma
if (!current_device()) {
    $by = require_family('can_shopping')['name'];
}

if (request_method() === 'POST') {
    require_app_header();
    $in = json_input();
    try {
        if (isset($in['add'])) {
            shopping_add(array_slice((array) $in['add'], 0, 50), $by);
        } elseif (isset($in['delete'])) {
            shopping_delete((int) $in['delete']);
        } elseif (!empty($in['clear_done'])) {
            shopping_clear_done();
        } else {
            shopping_set_done((int) ($in['id'] ?? 0), !empty($in['done']), $by ?? mom_name());
        }
    } catch (InvalidArgumentException $e) {
        json_error($e->getMessage(), 422);
    }
}
json_out(['items' => shopping_list()]);
