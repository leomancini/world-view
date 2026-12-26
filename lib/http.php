<?php
// Small helpers shared by this app's PHP files.

// Answer HEAD requests like GET ones; Apache leaves out the body.
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
    $_SERVER['REQUEST_METHOD'] = 'GET';
}

// Reads .env from the app folder (it sits outside the public folder).
function env_value(string $name, string $default = ''): string
{
    static $values = null;
    if ($values === null) {
        $values = [];
        $lines = @file(dirname(__DIR__) . '/.env', FILE_IGNORE_NEW_LINES) ?: [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*([A-Za-z0-9_]+)\s*=\s*(.*?)\s*$/', $line, $m)) {
                $values[$m[1]] = preg_replace('/^(["\'])(.*)\1$/', '$2', $m[2]);
            }
        }
    }
    return $values[$name] ?? $default;
}

function request_path(): string
{
    return rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
}

// The JSON body as an array, or null if there isn't one.
function json_body(): ?array
{
    $raw = file_get_contents('php://input');
    if (trim($raw) === '') {
        return null;
    }
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        send_json(['error' => 'Invalid JSON'], 400);
    }
    return $body;
}

function to_json(mixed $data, bool $pretty = false): string
{
    $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
    if (!$pretty) {
        return json_encode($data, $flags);
    }
    // Two-space indents, like the files the earlier Node version wrote.
    return preg_replace_callback(
        '/^ +/m',
        fn($m) => str_repeat(' ', intdiv(strlen($m[0]), 2)),
        json_encode($data, $flags | JSON_PRETTY_PRINT)
    );
}

function send(string $body, string $type, int $status = 200): never
{
    http_response_code($status);
    header("Content-Type: $type; charset=utf-8");
    header('Content-Length: ' . strlen($body));
    echo $body;
    exit;
}

function send_json(mixed $data, int $status = 200): never
{
    send(to_json($data), 'application/json', $status);
}

// Answers right away, then lets the script carry on with slower work.
function send_json_and_continue(mixed $data): void
{
    ignore_user_abort(true);
    $body = to_json($data);
    if (function_exists('apache_setenv')) {
        apache_setenv('no-gzip', '1');
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Length: ' . strlen($body));
    header('Connection: close');
    echo $body;
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
}

function not_found(): never
{
    send('Not found', 'text/plain', 404);
}

function same_key(mixed $given, string $expected): bool
{
    return is_string($given) && $expected !== '' && hash_equals($expected, $given);
}

// Lets web pages on other sites call this API, and answers preflight requests.
function allow_cors(bool $withCredentials = false): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    header('Access-Control-Allow-Origin: ' . ($withCredentials && $origin !== '' ? $origin : '*'));
    if ($withCredentials && $origin !== '') {
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        header('Access-Control-Allow-Methods: GET,HEAD,PUT,PATCH,POST,DELETE,OPTIONS');
        header('Access-Control-Allow-Headers: ' . ($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? 'Content-Type'));
        http_response_code(204);
        exit;
    }
}

// Makes one HTTP request. Returns [status, body]; throws if there was no answer.
function http_request(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 60): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_ENCODING => '',
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    $response = curl_exec($ch);
    if ($response === false) {
        throw new RuntimeException('Request failed: ' . curl_error($ch));
    }
    return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $response];
}
