<?php
/**
 * Pomocníci pro JSON API.
 */
declare(strict_types=1);

/** Nastaví hlavičky a ošetření chyb pro JSON endpoint. */
function api_boot(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    set_exception_handler(static function (Throwable $e): void {
        app_log('error', $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine(), 'uri' => $_SERVER['REQUEST_URI'] ?? '']);
        if (!headers_sent()) {
            http_response_code(500);
        }
        echo json_encode(['error' => 'Chyba serveru, zkuste to prosím za chvíli.'], JSON_UNESCAPED_UNICODE);
    });
}

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_error(string $message, int $status = 400): never
{
    json_out(['error' => $message], $status);
}

/** Načte JSON tělo požadavku. */
function json_input(): array
{
    $raw = file_get_contents('php://input') ?: '';
    if ($raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        json_error('Neplatná data.');
    }
    return $data;
}

function request_method(): string
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

/**
 * Pro zápisové požadavky z tabletu vyžadujeme vlastní hlavičku.
 * Cizí stránka ji nemůže poslat bez CORS preflightu → ochrana proti CSRF.
 */
function require_app_header(): void
{
    if (($_SERVER['HTTP_X_CHYTROLIN'] ?? '') !== '1') {
        json_error('Chybí hlavička aplikace.', 403);
    }
}
