<?php
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) { http_response_code(403); exit; }
/**
 * Form Builder Plugin — Data Layer
 *
 * Flat-file storage, split into two responsibilities:
 *
 *  - data/forms/{form_id}.json        — one file per form (label + field schema)
 *  - data/forms/_index.json           — lightweight index (id, name, field count)
 *  - data/submissions/{form_id}/      — one JSON file per submission, newest first
 *      by filename sort ({timestamp}-{random}.json)
 *
 * Mirrors the core's own split-file index/item pattern (see data-layer.php)
 * rather than one giant JSON blob, so listing forms or paging submissions
 * never requires reading everything into memory.
 */

if (defined('FB_DATA_LAYER_LOADED')) return;
define('FB_DATA_LAYER_LOADED', true);

require_once __DIR__ . '/formbuilder-functions.php';

function fb_data_dir(): string
{
    return __DIR__ . '/data';
}

function fb_forms_dir(): string
{
    return fb_data_dir() . '/forms';
}

function fb_submissions_dir(): string
{
    return fb_data_dir() . '/submissions';
}

/**
 * Creates the plugin's data directories on first use, each protected by
 * its own deny-all .htaccess — submissions may contain personal data
 * (names, emails, free-text answers) and must never be web-accessible.
 */
function fb_ensure_dirs(): void
{
    foreach ([fb_data_dir(), fb_forms_dir(), fb_submissions_dir()] as $dir) {
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
    }

    $rules = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n"
           . "<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n";
    @file_put_contents(fb_data_dir() . '/.htaccess', $rules);
}

/**
 * Atomic write helper: write to a temp file then rename, avoiding a
 * corrupted file if the PHP process is interrupted mid-write.
 */
function fb_write_json(string $path, array $data): bool
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return false;

    $tmp = $path . '.' . getmypid() . '.tmp';
    if (file_put_contents($tmp, $json, LOCK_EX) === false) return false;

    return rename($tmp, $path);
}

function fb_read_json(string $path): ?array
{
    if (!file_exists($path)) return null;
    $decoded = json_decode(file_get_contents($path), true);
    return is_array($decoded) ? $decoded : null;
}

/**
 * Validates a form/submission ID: lowercase letters, numbers, hyphens only.
 * Used both to sanitize new IDs and to reject any path-traversal attempt
 * before it ever touches the filesystem.
 */
function fb_is_valid_id(string $id): bool
{
    return $id !== '' && preg_match('/^[a-z0-9-]{1,64}$/', $id) === 1;
}

// ─── Forms ──────────────────────────────────────────────────────────────────

/**
 * Returns the lightweight form index: [id => ['id', 'name', 'field_count', 'created_at']].
 * Rebuilt from disk if missing rather than trusted blindly, so a manually
 * deleted form file never leaves a stale index entry pointing nowhere.
 */
function fb_load_form_index(): array
{
    fb_ensure_dirs();
    $indexPath = fb_forms_dir() . '/_index.json';
    $index     = fb_read_json($indexPath);

    if ($index !== null) {
        return $index;
    }

    return fb_rebuild_form_index();
}

function fb_rebuild_form_index(): array
{
    fb_ensure_dirs();
    $index   = [];
    $entries = @scandir(fb_forms_dir()) ?: [];

    foreach ($entries as $entry) {
        if (!str_ends_with($entry, '.json') || $entry === '_index.json') continue;
        $form = fb_load_form(substr($entry, 0, -5));
        if ($form === null || empty($form['id'])) continue;

        $index[$form['id']] = [
            'id'          => $form['id'],
            'name'        => $form['name'] ?? '',
            'field_count' => fb_count_inputs($form['fields'] ?? []),
            'created_at'  => $form['created_at'] ?? '',
        ];
    }

    fb_write_json(fb_forms_dir() . '/_index.json', $index);
    return $index;
}

function fb_save_form_index(array $index): bool
{
    fb_ensure_dirs();
    return fb_write_json(fb_forms_dir() . '/_index.json', $index);
}

/**
 * Loads a single form's full definition (name, recipient override, field
 * schema). Returns null if the ID is invalid or the form does not exist.
 */
function fb_load_form(string $id): ?array
{
    if (!fb_is_valid_id($id)) return null;
    $form = fb_read_json(fb_forms_dir() . '/' . $id . '.json');
    if ($form === null) return null;
    $form['fields'] = array_map(fn($f) => fb_normalize_field(is_array($f) ? $f : []), (array)($form['fields'] ?? []));
    return $form;
}

function fb_load_all_forms(): array
{
    $forms = [];
    foreach (array_keys(fb_load_form_index()) as $id) {
        $form = fb_load_form($id);
        if ($form !== null) $forms[$id] = $form;
    }
    return $forms;
}

function fb_field_types(): array
{
    return ['text', 'textarea', 'email', 'tel', 'number', 'url', 'dropdown', 'checkbox'];
}

function fb_layout_types(): array
{
    return ['section', 'note', 'divider', 'spacer'];
}

function fb_field_widths(): array
{
    return ['full', 'threequarters', 'twothirds', 'half', 'third', 'quarter'];
}

function fb_note_tones(): array
{
    return ['info', 'tip', 'warn'];
}

function fb_is_layout_type(string $type): bool
{
    return in_array($type, fb_layout_types(), true);
}

function fb_count_inputs(array $fields): int
{
    return count(array_filter($fields, fn($f) => !fb_is_layout_type((string)($f['type'] ?? ''))));
}

function fb_default_field(): array
{
    return [
        'key'         => '',
        'label'       => '',
        'type'        => 'text',
        'required'    => false,
        'options'     => [],
        'width'       => 'full',
        'help'        => '',
        'placeholder' => '',
        'tone'        => 'info',
        'link_label'  => '',
        'link_url'    => '',
    ];
}

function fb_normalize_field(array $field): array
{
    $type = (string)($field['type'] ?? 'text');
    if ($type === 'separator') {
        $type = ($field['style'] ?? 'space') === 'line' ? 'divider' : 'spacer';
    }
    if (!in_array($type, array_merge(fb_field_types(), fb_layout_types()), true)) {
        $type = 'text';
    }
    $layout = fb_is_layout_type($type);

    $options = [];
    if ($type === 'dropdown') {
        foreach (array_slice((array)($field['options'] ?? []), 0, 100) as $option) {
            $option = mb_substr(trim((string)$option), 0, 200);
            if ($option !== '') $options[] = $option;
        }
    }

    $width = (string)($field['width'] ?? 'full');
    if (!in_array($width, fb_field_widths(), true) || $layout) {
        $width = 'full';
    }

    $labelMax = $type === 'note' ? 600 : 200;
    $label = in_array($type, ['divider', 'spacer'], true) ? '' : mb_substr(trim((string)($field['label'] ?? '')), 0, $labelMax);
    $tone = (string)($field['tone'] ?? 'info');

    return [
        'key'         => (string)($field['key'] ?? ''),
        'label'       => $label,
        'type'        => $type,
        'required'    => !$layout && !empty($field['required']),
        'options'     => $options,
        'width'       => $width,
        'help'        => $layout ? '' : mb_substr(trim((string)($field['help'] ?? '')), 0, 300),
        'placeholder' => in_array($type, ['text', 'textarea', 'email', 'tel', 'number', 'url'], true) ? mb_substr(trim((string)($field['placeholder'] ?? '')), 0, 200) : '',
        'tone'        => $type === 'note' && in_array($tone, fb_note_tones(), true) ? $tone : 'info',
        'link_label'  => $type === 'checkbox' ? mb_substr(trim((string)($field['link_label'] ?? '')), 0, 150) : '',
        'link_url'    => $type === 'checkbox' ? fb_sanitize_url((string)($field['link_url'] ?? '')) : '',
    ];
}

function fb_normalize_fields(array $fields): array
{
    $seenKeys = [];
    $result   = [];
    $layoutN  = 0;

    foreach (array_slice($fields, 0, 200) as $raw) {
        if (!is_array($raw)) continue;
        $field = fb_normalize_field($raw);

        if (fb_is_layout_type($field['type'])) {
            if ($field['type'] === 'section' && $field['label'] === '') continue;
            if ($field['type'] === 'note' && $field['label'] === '') continue;
            do {
                $layoutN++;
                $key = $field['type'] . '_' . $layoutN;
            } while (isset($seenKeys[$key]));
            $seenKeys[$key] = true;
            $field['key'] = $key;
            $result[] = $field;
            continue;
        }

        $key = fb_sanitize_field_key($field['key']);
        $derived = false;
        if ($key === '') {
            $key = fb_sanitize_field_key($field['label']);
            $derived = true;
        }
        if ($key === '') continue;
        $key = substr($key, 0, 60);
        if (isset($seenKeys[$key])) {
            if (!$derived) continue;
            $base = $key;
            $i = 2;
            while (isset($seenKeys[$base . '_' . $i])) $i++;
            $key = $base . '_' . $i;
        }
        $seenKeys[$key] = true;
        $field['key'] = $key;
        $result[] = $field;
    }

    return $result;
}

function fb_fields_from_schema($schema): array
{
    $fields   = [];
    $sections = is_array($schema) && is_array($schema['sections'] ?? null) ? array_slice($schema['sections'], 0, 100) : [];

    foreach ($sections as $section) {
        if (!is_array($section)) continue;
        $title = trim((string)($section['title'] ?? ''));
        if ($title !== '') {
            $fields[] = ['type' => 'section', 'label' => $title];
        }
        foreach (is_array($section['fields'] ?? null) ? $section['fields'] : [] as $field) {
            if (is_array($field)) $fields[] = $field;
        }
    }

    return $fields;
}

function fb_sections_from_fields(array $fields): array
{
    $sections = [];
    foreach ($fields as $field) {
        if (($field['type'] ?? '') === 'section') {
            $sections[] = ['title' => (string)$field['label'], 'fields' => []];
            continue;
        }
        if (!$sections) {
            $sections[] = ['title' => '', 'fields' => []];
        }
        $sections[count($sections) - 1]['fields'][] = $field;
    }
    return $sections ?: [['title' => '', 'fields' => []]];
}

function fb_save_form(array $form): ?string
{
    fb_ensure_dirs();

    $id = $form['id'] ?? '';
    if ($id === '' || !fb_is_valid_id($id)) {
        $id = fb_generate_form_id($form['name'] ?? 'form');
    }

    $fields   = fb_normalize_fields((array)($form['fields'] ?? []));
    $existing = fb_load_form($id);

    $record = [
        'id'                => $id,
        'name'              => trim((string)($form['name'] ?? '')),
        'recipient_email'   => trim((string)($form['recipient_email'] ?? '')),
        'success_message'   => trim((string)($form['success_message'] ?? '')),
        'notify_by_email'   => !empty($form['notify_by_email']),
        'fields'            => $fields,
        'created_at'        => $existing['created_at'] ?? date('c'),
        'updated_at'        => date('c'),
    ];

    if (!fb_write_json(fb_forms_dir() . '/' . $id . '.json', $record)) {
        return null;
    }

    $index = fb_load_form_index();
    $index[$id] = [
        'id'          => $id,
        'name'        => $record['name'],
        'field_count' => fb_count_inputs($fields),
        'created_at'  => $record['created_at'],
    ];
    fb_save_form_index($index);

    return $id;
}

/**
 * Sanitizes a field key for safe use as an array key and PDF/email label
 * lookup: lowercase letters, numbers, underscores only.
 */
function fb_sanitize_field_key(string $key): string
{
    $key = strtolower(trim($key));
    $key = preg_replace('/[^a-z0-9_]+/', '_', $key);
    $key = trim($key, '_');
    return $key ?? '';
}

/**
 * Generates a unique, URL-safe form ID from its name, falling back to a
 * short numeric suffix on collision.
 */
function fb_generate_form_id(string $name): string
{
    $base = strtolower(trim($name));
    $base = preg_replace('/[^a-z0-9]+/', '-', $base);
    $base = trim($base, '-');
    if ($base === '') $base = 'form';
    $base = substr($base, 0, 40);

    $index = fb_load_form_index();
    $id    = $base;
    $i     = 2;
    while (isset($index[$id])) {
        $id = $base . '-' . $i;
        $i++;
    }

    return $id;
}

function fb_sanitize_form_id(string $id): string
{
    $id = strtolower(trim($id));
    $id = preg_replace('/[^a-z0-9]+/', '-', $id);
    return substr(trim((string)$id, '-'), 0, 64);
}

function fb_rename_form(string $oldId, string $newId): bool
{
    if (!fb_is_valid_id($oldId) || !fb_is_valid_id($newId) || $oldId === $newId) return false;

    $oldPath = fb_forms_dir() . '/' . $oldId . '.json';
    $newPath = fb_forms_dir() . '/' . $newId . '.json';
    $oldSubs = fb_submissions_dir() . '/' . $oldId;
    $newSubs = fb_submissions_dir() . '/' . $newId;

    $form = fb_read_json($oldPath);
    if ($form === null || file_exists($newPath)) return false;
    if (is_dir($newSubs)) {
        if (count(array_diff(@scandir($newSubs) ?: ['.'], ['.', '..'])) > 0 || !@rmdir($newSubs)) return false;
    } elseif (file_exists($newSubs)) {
        return false;
    }

    $form['id'] = $newId;
    if (!fb_write_json($newPath, $form)) return false;

    if (is_dir($oldSubs) && !@rename($oldSubs, $newSubs)) {
        @unlink($newPath);
        return false;
    }

    @unlink($oldPath);

    $index = fb_load_form_index();
    unset($index[$oldId]);
    $index[$newId] = [
        'id'          => $newId,
        'name'        => $form['name'] ?? '',
        'field_count' => fb_count_inputs($form['fields'] ?? []),
        'created_at'  => $form['created_at'] ?? '',
    ];
    fb_save_form_index($index);

    return true;
}

/**
 * Deletes a form definition and its index entry. Does not delete past
 * submissions — those remain on disk as a record, browsable from the
 * Submissions tab by selecting "All forms" even after the form itself is
 * removed from the builder.
 */
function fb_delete_form(string $id): bool
{
    if (!fb_is_valid_id($id)) return false;

    $path = fb_forms_dir() . '/' . $id . '.json';
    if (file_exists($path)) {
        @unlink($path);
    }

    $index = fb_load_form_index();
    unset($index[$id]);
    fb_save_form_index($index);

    return true;
}

// ─── Submissions ────────────────────────────────────────────────────────────

/**
 * Persists a submission to data/submissions/{form_id}/{timestamp}-{rand}.json.
 * The filename sorts newest-first when read in reverse alphabetical order,
 * avoiding a separate index file for something append-only and rarely
 * filtered beyond "which form" and "how recent".
 */
function fb_save_submission(string $formId, array $values, string $ip): ?string
{
    fb_ensure_dirs();
    if (!fb_is_valid_id($formId)) return null;

    $dir = fb_submissions_dir() . '/' . $formId;
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true);
    }

    $filename = date('Y-m-d-His') . '-' . bin2hex(random_bytes(3)) . '.json';

    $record = [
        'form_id'      => $formId,
        'submitted_at' => date('c'),
        'ip'           => $ip,
        'values'       => $values,
    ];

    if (!fb_write_json($dir . '/' . $filename, $record)) {
        return null;
    }

    return $filename;
}

/**
 * Lists submissions for a form (or all forms when $formId is null),
 * newest first, capped at $limit. Full record contents are loaded lazily
 * so the list view stays fast even with a large submission history.
 */
function fb_list_submissions(?string $formId = null, int $limit = 50, int $offset = 0): array
{
    fb_ensure_dirs();

    $entries = [];
    if ($formId !== null) {
        if (!fb_is_valid_id($formId)) return [];
        $dir = fb_submissions_dir() . '/' . $formId;
        if (!is_dir($dir)) return [];
        foreach (@scandir($dir) ?: [] as $file) {
            if (str_ends_with($file, '.json')) {
                $entries[] = ['form_id' => $formId, 'file' => $file];
            }
        }
    } else {
        foreach (@scandir(fb_submissions_dir()) ?: [] as $sub) {
            if ($sub === '.' || $sub === '..' || $sub === '.htaccess') continue;
            $dir = fb_submissions_dir() . '/' . $sub;
            if (!is_dir($dir)) continue;
            foreach (@scandir($dir) ?: [] as $file) {
                if (str_ends_with($file, '.json')) {
                    $entries[] = ['form_id' => $sub, 'file' => $file];
                }
            }
        }
    }

    usort($entries, fn($a, $b) => strcmp($b['file'], $a['file'])); // newest first
    $entries = array_slice($entries, $offset, $limit);

    $results = [];
    foreach ($entries as $entry) {
        $record = fb_read_json(fb_submissions_dir() . '/' . $entry['form_id'] . '/' . $entry['file']);
        if ($record === null) continue;
        $record['_file'] = $entry['file'];
        $results[] = $record;
    }

    return $results;
}

/**
 * Loads a single submission by form ID and filename, validating both
 * against path traversal before touching the filesystem.
 */
function fb_load_submission(string $formId, string $file): ?array
{
    if (!fb_is_valid_id($formId)) return null;
    if (!preg_match('/^[0-9-]+-[a-f0-9]{6}\.json$/', $file)) return null;

    return fb_read_json(fb_submissions_dir() . '/' . $formId . '/' . $file);
}

function fb_delete_submission(string $formId, string $file): bool
{
    if (!fb_is_valid_id($formId)) return false;
    if (!preg_match('/^[0-9-]+-[a-f0-9]{6}\.json$/', $file)) return false;

    $path = fb_submissions_dir() . '/' . $formId . '/' . $file;
    if (!file_exists($path)) return false;

    return @unlink($path);
}

// ─── Settings ───────────────────────────────────────────────────────────────

function fb_settings_path(): string
{
    return fb_data_dir() . '/config.json';
}

function fb_default_settings(): array
{
    return [
        'from_email'      => '', // falls back to noreply@{host} when empty
        'from_name'       => '', // falls back to the site title when empty
        'button_color'    => '', // falls back to the active theme's colors when empty
        'highlight_color' => '', // falls back to the active theme's colors when empty
        'smtp'            => fb_default_smtp(),
    ];
}

function fb_default_smtp(): array
{
    return [
        'enabled'    => false,
        'host'       => '',
        'port'       => 587,
        'encryption' => 'tls',
        'auth'       => true,
        'username'   => '',
    ];
}

function fb_load_settings(): array
{
    if (isset($GLOBALS['_fb_config_cache'])) {
        return $GLOBALS['_fb_config_cache'];
    }

    $settings = fb_default_settings();
    $decoded  = fb_read_json(fb_settings_path());
    if ($decoded !== null) {
        $settings = array_merge($settings, $decoded);
        $settings['smtp'] = array_merge(fb_default_smtp(), is_array($decoded['smtp'] ?? null) ? $decoded['smtp'] : []);
    }

    $GLOBALS['_fb_config_cache'] = $settings;
    return $settings;
}

function fb_save_settings(array $settings): bool
{
    fb_ensure_dirs();
    $success = fb_write_json(fb_settings_path(), $settings);
    if ($success) {
        unset($GLOBALS['_fb_config_cache']);
    }
    return $success;
}
