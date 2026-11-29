<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

if (request_method() === 'POST') {
    csrf_verify();
    admin_logout();
}
redirect('/admin/login.php');
