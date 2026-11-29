<?php
/** GET: viditelné rodinné fotky pro dlaždici a spořič (nejnovější první). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
json_out(['photos' => photos_visible()]);
