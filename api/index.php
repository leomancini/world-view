<?php
// GET /api/config, GET /api/layout and PUT /api/layout. The app itself is the static dist folder.
require __DIR__ . '/../lib/http.php';

// The layout saved from the app, and the starting one that comes with the code.
const SAVED_LAYOUT = __DIR__ . '/../data/layout.json';
const DEFAULT_LAYOUT = __DIR__ . '/../layout.default.json';

$hasAccess = same_key($_GET['key'] ?? null, env_value('ACCESS_KEY'));

switch ($_SERVER['REQUEST_METHOD'] . ' ' . request_path()) {
    // The Decart key is only given to a page opened with the right ?key=.
    case 'GET /api/config':
        if (!$hasAccess) {
            send_json(['error' => 'Invalid or missing access key'], 403);
        }
        send_json(['decartApiKey' => env_value('DECART_API_KEY')]);

    case 'GET /api/layout':
        $file = is_file(SAVED_LAYOUT) ? SAVED_LAYOUT : DEFAULT_LAYOUT;
        send_json(['sections' => json_decode((string) @file_get_contents($file), true) ?? []]);

    case 'PUT /api/layout':
        if (!$hasAccess) {
            send_json(['error' => 'Invalid or missing access key'], 403);
        }
        $sections = json_body()['sections'] ?? null;
        if (!valid_sections($sections)) {
            send_json(['error' => 'Invalid sections payload'], 400);
        }
        $temporary = SAVED_LAYOUT . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($temporary, to_json($sections, true)) === false || !rename($temporary, SAVED_LAYOUT)) {
            send_json(['error' => 'Could not save the layout'], 500);
        }
        send_json(['ok' => true, 'count' => count($sections)]);

    default:
        not_found();
}

function valid_sections(mixed $sections): bool
{
    if (!is_array($sections) || !$sections || !array_is_list($sections)) {
        return false;
    }
    foreach ($sections as $section) {
        if (!is_array($section) || !is_string($section['name'] ?? null)) {
            return false;
        }
        foreach (['x', 'y', 'w', 'h'] as $side) {
            if (!is_int($section[$side] ?? null) && !is_float($section[$side] ?? null)) {
                return false;
            }
        }
    }
    return true;
}
