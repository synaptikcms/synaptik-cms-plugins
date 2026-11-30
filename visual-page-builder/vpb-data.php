<?php
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) { http_response_code(403); exit; }

if (defined('VPB_DATA_LOADED')) return;
define('VPB_DATA_LOADED', true);

const VPB_OPTIONS_MAX = 1000;
const VPB_NEST_MAX = 3;
const VPB_COLLECTION_LIMITS = ['3', '4', '6', '8', '12', '24'];
const VPB_COLLECTION_SORTS = ['date_desc', 'date_asc', 'title', 'manual'];
const VPB_COLLECTION_DISPLAYS = ['cards', 'list', 'bands', 'features'];
const VPB_BIND_FIELD_TYPES = ['text', 'textarea', 'image', 'link'];
const VPB_DATA_BLOCKS = ['record', 'collection', 'layout_ref'];

function vpb_registry(): array
{
    static $registry = null;
    if ($registry !== null) return $registry;
    $decoded = json_decode((string)@file_get_contents(vpb_root() . '/data/content-types.json'), true);
    return $registry = is_array($decoded) ? $decoded : [];
}

function vpb_type_slugs(): array
{
    static $slugs = null;
    if ($slugs !== null) return $slugs;
    $slugs = ['page', 'article', 'project'];
    foreach (array_keys(vpb_registry()) as $slug) {
        $slug = (string)$slug;
        if (preg_match('/^[a-z0-9_-]{1,40}$/', $slug) && !in_array($slug, $slugs, true)) $slugs[] = $slug;
    }
    return $slugs;
}

function vpb_type_exists(string $type): bool
{
    return in_array($type, vpb_type_slugs(), true);
}

function vpb_is_custom_type(string $type): bool
{
    return vpb_type_exists($type) && !in_array($type, ['page', 'article', 'project'], true);
}

function vpb_type_dir(string $type): string
{
    return in_array($type, ['page', 'article', 'project'], true) ? $type . 's' : $type;
}

function vpb_type_label(string $type, bool $plural = true): string
{
    if (!vpb_is_custom_type($type)) {
        return vpb_t('vpb_type_' . $type, ucfirst($type) . 's');
    }
    $definition = vpb_registry()[$type] ?? [];
    $label = (string)($definition[$plural ? 'label_plural' : 'label_singular'] ?? '');
    if ($label === '') $label = (string)($definition[$plural ? 'label_singular' : 'label_plural'] ?? '');
    return $label !== '' ? $label : ucfirst(str_replace(['-', '_'], ' ', $type));
}

function vpb_index_rows(string $type): array
{
    if (!vpb_type_exists($type)) return [];
    $rows = json_decode((string)@file_get_contents(vpb_root() . '/data/' . vpb_type_dir($type) . '/_index.json'), true);
    return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
}

function vpb_dynamic_options(string $name): array
{
    static $cache = [];
    if (isset($cache[$name])) return $cache[$name];
    $out = [];
    if ($name === 'content_types') {
        foreach (vpb_type_slugs() as $type) $out[$type] = vpb_type_label($type, true);
    } elseif ($name === 'categories' || $name === 'tags') {
        $store = json_decode((string)@file_get_contents(vpb_root() . '/data/' . $name . '.json'), true);
        foreach (is_array($store) ? $store : [] as $slug => $row) {
            $slug = (string)$slug;
            if (!preg_match('/^[A-Za-z0-9_-]{1,120}$/', $slug)) continue;
            $label = is_array($row) ? (string)($row['name'] ?? $slug) : (string)$row;
            $out[$slug] = $label !== '' ? $label : $slug;
        }
    } elseif ($name === 'records') {
        foreach (vpb_type_slugs() as $type) {
            foreach (vpb_index_rows($type) as $row) {
                $slug = !empty($row['custom_slug']) ? (string)$row['custom_slug'] : (string)($row['slug'] ?? '');
                if (!preg_match('/^[A-Za-z0-9._-]{1,120}$/', $slug)) continue;
                $out[$type . ':' . $slug] = vpb_type_label($type, true) . ' — ' . (string)($row['title'] ?? $slug);
                if (count($out) >= VPB_OPTIONS_MAX) break 2;
            }
        }
    } elseif ($name === 'layouts') {
        $manifest = vpb_manifest();
        $targets  = $manifest !== null ? vpb_targets($manifest) : [];
        foreach (glob(vpb_layouts_dir() . '/*.json') ?: [] as $file) {
            $key = basename($file, '.json');
            if (!vpb_valid_key($key)) continue;
            $out[$key] = (string)($targets[$key]['label'] ?? $key);
        }
    }
    return $cache[$name] = $out;
}

function vpb_is_dynamic_options($options): bool
{
    return is_string($options) && $options !== '' && $options[0] === '@';
}

function vpb_client_dyn(): array
{
    $out = [];
    foreach (array_keys($GLOBALS['_vpb_dyn_used'] ?? []) as $name) {
        $out[$name] = vpb_dynamic_options((string)$name);
    }
    return $out;
}

function vpb_record_ref_parse(string $ref): ?array
{
    if (!preg_match('/^([a-z0-9_-]{1,40}):([A-Za-z0-9._-]{1,120})$/', $ref, $m)) return null;
    return vpb_type_exists($m[1]) ? [$m[1], $m[2]] : null;
}

function vpb_bind_defaults(): array
{
    return [
        'title' => 'title', 'name' => 'title', 'eyebrow' => 'category',
        'body' => 'content', 'text' => 'summary', 'lead' => 'summary', 'description' => 'summary', 'summary' => 'summary',
        'src' => 'image', 'alt' => 'image_alt',
        'url' => 'url', 'cta1_url' => 'url', 'date' => 'date',
        'cta1_label' => 'readmore', 'label' => 'readmore',
    ];
}

function vpb_bind_source_valid(string $source): bool
{
    return (bool)preg_match('/^(title|content|summary|image|image_alt|category|date|url|readmore|custom:[a-z0-9_-]{1,60})$/', $source);
}

function vpb_parse_bindmap(string $raw): array
{
    $map = [];
    foreach (preg_split('/[;,\n]+/', $raw) ?: [] as $pair) {
        $parts = explode('=', $pair, 2);
        if (count($parts) !== 2) continue;
        $field  = trim($parts[0]);
        $source = trim($parts[1]);
        if (preg_match('/^[a-z0-9_]{1,40}$/', $field) && vpb_bind_source_valid($source)) $map[$field] = $source;
        if (count($map) >= 20) break;
    }
    return $map;
}

function vpb_clean_bindmap($input): string
{
    $pairs = [];
    foreach (vpb_parse_bindmap(is_string($input) ? mb_substr($input, 0, 600) : '') as $field => $source) {
        $pairs[] = $field . '=' . $source;
    }
    return implode('; ', $pairs);
}

function vpb_item_url(string $type, array $item): string
{
    $slug     = sl_effective_slug($item);
    $category = $type !== 'page' && !empty($item['category']) ? sanitizeSlug((string)$item['category']) : null;
    return cleanUrl($type, $slug, null, $category);
}

function vpb_record_values(string $type, array $item): array
{
    $content = trim((string)($item['content'] ?? ''));
    if ($content === '<!-- vpb -->') $content = '';
    $summary = trim((string)($item['summary'] ?? $item['description'] ?? ''));
    if ($summary === '' && $content !== '' && function_exists('_clean_excerpt')) {
        $summary = trim((string)_clean_excerpt((string)preg_replace('~</(p|div|li|h[1-6]|blockquote|tr)>~i', '$0 ', $content), 200));
    }
    $category = (string)($item['category'] ?? '');
    if ($category !== '') {
        $store    = function_exists('sl_load_categories') ? sl_load_categories() : [];
        $category = (string)($store[sanitizeSlug($category)]['name'] ?? $category);
    }
    $title  = (string)($item['title'] ?? '');
    $values = [
        'title'     => $title,
        'content'   => $content,
        'summary'   => $summary,
        'image'     => (string)($item['image'] ?? ''),
        'image_alt' => (string)($item['image_alt'] ?? '') !== '' ? (string)$item['image_alt'] : $title,
        'category'  => $category,
        'date'      => !empty($item['date']) ? (string)format_date($item['date']) : '',
        'url'       => vpb_item_url($type, $item),
        'format'    => (string)($item['content_format'] ?? ''),
    ];
    foreach (is_array($item['custom_fields'] ?? null) ? $item['custom_fields'] : [] as $key => $value) {
        if (is_scalar($value) && preg_match('/^[a-z0-9_-]{1,60}$/', (string)$key)) $values['custom:' . $key] = (string)$value;
    }
    return $values;
}

function vpb_record_load(string $ref): ?array
{
    static $cache = [];
    if (array_key_exists($ref, $cache)) return $cache[$ref];
    $parsed = vpb_record_ref_parse($ref);
    if ($parsed === null || !function_exists('sl_load_item_by_slug') || !sl_content_type_exists($parsed[0])) return $cache[$ref] = null;
    $item = sl_load_item_by_slug($parsed[0], $parsed[1]);
    if (!is_array($item)) return $cache[$ref] = null;
    return $cache[$ref] = ['type' => $parsed[0], 'item' => $item, 'values' => vpb_record_values($parsed[0], $item)];
}

function vpb_bind_body(array $values): string
{
    if ($values['content'] === '') return '';
    return $values['format'] === 'markdown' ? $values['content'] : '<div class="vpb-raw">' . $values['content'] . '</div>';
}

function vpb_unwrap_raw_html($html, $item = null)
{
    if (!is_string($html) || strpos($html, 'vpb-raw') === false) return $html;
    $html = preg_replace('~<p>\s*(<div class="vpb-raw">)~', '$1', $html);
    return (string)preg_replace('~(</div>)\s*</p>~', '$1', $html);
}

function vpb_bind_apply(array $defs, array $b, array $v): array
{
    $ref = trim((string)($v['bind'] ?? ''));
    if ($ref === '') return $b;
    $record = vpb_record_load($ref);
    return $record === null ? $b : vpb_bind_fill($defs, $b, $v, $record['values']);
}

function vpb_bind_fill(array $defs, array $b, array $v, array $values): array
{
    $map      = vpb_parse_bindmap((string)($v['bindmap'] ?? ''));
    $defaults = vpb_bind_defaults();
    $labels   = ['cta1_label' => 'cta1_url', 'label' => 'url'];
    $pending  = [];
    foreach ($defs as $def) {
        $k = (string)($def['k'] ?? '');
        if ($k === '' || !in_array($def['t'] ?? 'text', VPB_BIND_FIELD_TYPES, true) || !isset($b[$k]) || $b[$k] !== '') continue;
        $source = $map[$k] ?? $defaults[$k] ?? (isset($values['custom:' . $k]) ? 'custom:' . $k : '');
        if ($source === '') continue;
        if ($source === 'readmore') {
            $pending[$k] = true;
            continue;
        }
        $value = $source === 'content' ? vpb_bind_body($values) : (string)($values[$source] ?? '');
        if ($value !== '') $b[$k] = $value;
    }
    $readMore = function_exists('__t') ? __t('read_more', 'Read more') : 'Read more';
    foreach (array_keys($pending) as $k) {
        $paired = $labels[$k] ?? '';
        if ($paired === '' || (($b[$paired] ?? '') !== '')) $b[$k] = $readMore;
    }
    return $b;
}

function vpb_with_bind_fields(array $manifest): array
{
    foreach ($manifest['types'] ?? [] as $name => $def) {
        if (in_array($name, VPB_DATA_BLOCKS, true) || !empty($def['no_bind'])) continue;
        $fields = is_array($def['fields'] ?? null) ? $def['fields'] : [];
        $has = false;
        $taken = [];
        foreach ($fields as $field) {
            $taken[(string)($field['k'] ?? '')] = true;
            if (in_array($field['t'] ?? 'text', VPB_BIND_FIELD_TYPES, true)) $has = true;
        }
        if (!$has || isset($taken['bind']) || isset($taken['bindmap'])) continue;
        $manifest['types'][$name]['fields'][] = ['k' => 'bind', 't' => 'select', 'o' => '@records'];
        $manifest['types'][$name]['fields'][] = ['k' => 'bindmap', 't' => 'bindmap'];
    }
    return $manifest;
}

function vpb_record_html(string $type, array $item, array $o = []): string
{
    $values = vpb_record_values($type, $item);
    $card   = ($o['display'] ?? 'band') === 'card';
    $full   = ($o['show'] ?? 'full') !== 'summary';
    $tag    = (int)($o['level'] ?? 2) === 3 ? 'h3' : 'h2';
    $body   = '';
    if ($full && $values['content'] !== '') {
        $body = render_content_html($values['content'], $item);
    } elseif ($values['summary'] !== '') {
        $body = '<p>' . hsc($values['summary']) . '</p>';
    }
    $btn = !empty($o['link']) && $values['url'] !== ''
        ? vpb_btn(function_exists('__t') ? __t('read_more', 'Read more') : 'Read more', $values['url'], $card)
        : '';
    $image = $values['image'] !== ''
        ? '<img src="' . hsc(vpb_img_url($values['image'])) . '" alt="' . hsc($values['image_alt']) . '" loading="lazy" decoding="async">'
        : '';
    $text = ($values['category'] !== '' ? '<p class="vpb-c-eyebrow">' . hsc($values['category']) . '</p>' : '')
        . ($values['title'] !== '' ? '<' . $tag . ' class="vpb-c-title">' . hsc($values['title']) . '</' . $tag . '>' : '')
        . ($body !== '' ? '<div class="vpb-c-body">' . $body . '</div>' : '')
        . ($btn !== '' ? '<div class="vpb-c-btns">' . $btn . '</div>' : '');
    if ($card) {
        return '<article class="vpb-c-card vpb-c-rec-card">' . ($image !== '' ? '<div class="vpb-c-rec-img">' . $image . '</div>' : '') . $text . '</article>';
    }
    $class = 'vpb-c-mt vpb-c-rec' . (!empty($o['reverse']) ? ' vpb-c-rec--rev' : '') . ($image === '' ? ' vpb-c-rec--noimg' : '');
    return '<div class="' . $class . '"><div class="vpb-c-mt-text">' . $text . '</div>' . ($image !== '' ? '<div class="vpb-c-mt-media">' . $image . '</div>' : '') . '</div>';
}

function vpb_collection_items(string $type, string $category, string $tag, string $sort, int $limit): array
{
    if (!vpb_type_exists($type) || !function_exists('sl_load_index') || !sl_content_type_exists($type)) return [];
    $category = $category !== '' ? sanitizeSlug($category) : '';
    $tag      = $tag !== '' ? sanitizeSlug($tag) : '';
    $allowed  = null;
    if ($category !== '') {
        $store   = function_exists('sl_load_categories') ? sl_load_categories() : [];
        $allowed = array_flip(array_merge([$category], function_exists('getCategoryDescendants') ? getCategoryDescendants($category, $store) : []));
    }
    $self     = is_array($GLOBALS['_vpb_item'] ?? null) ? sl_effective_slug($GLOBALS['_vpb_item']) : '';
    $selfType = (string)($GLOBALS['type'] ?? '');
    $rows = [];
    foreach (sl_load_index($type) as $entry) {
        if (!is_array($entry)) continue;
        if ($self !== '' && $selfType === $type && sl_effective_slug($entry) === $self) continue;
        if ($allowed !== null && !isset($allowed[sanitizeSlug((string)($entry['category'] ?? ''))])) continue;
        if ($tag !== '') {
            $tags = array_map(static fn($t) => sanitizeSlug((string)$t), is_array($entry['tags'] ?? null) ? $entry['tags'] : []);
            if (!in_array($tag, $tags, true)) continue;
        }
        $entry['_content_type'] = $type;
        $rows[] = $entry;
    }
    $time = static fn(array $e): int => (int)(strtotime((string)($e['date'] ?? '')) ?: 0);
    if ($sort === 'date_asc') {
        usort($rows, static fn($a, $b) => $time($a) <=> $time($b));
    } elseif ($sort === 'title') {
        usort($rows, static fn($a, $b) => strnatcasecmp((string)($a['title'] ?? ''), (string)($b['title'] ?? '')));
    } elseif ($sort === 'manual') {
        usort($rows, static fn($a, $b) => [(int)($a['menu_order'] ?? 0), -$time($a)] <=> [(int)($b['menu_order'] ?? 0), -$time($b)]);
    } else {
        usort($rows, static fn($a, $b) => $time($b) <=> $time($a));
    }
    return array_slice($rows, 0, max(1, $limit));
}

function vpb_collection_html(array $b): string
{
    $type    = (string)($b['source'] ?? '');
    $limit   = in_array((string)($b['limit'] ?? ''), VPB_COLLECTION_LIMITS, true) ? (int)$b['limit'] : 6;
    $sort    = in_array((string)($b['sort'] ?? ''), VPB_COLLECTION_SORTS, true) ? (string)$b['sort'] : 'date_desc';
    $display = in_array((string)($b['display'] ?? ''), VPB_COLLECTION_DISPLAYS, true) ? (string)$b['display'] : 'cards';
    $cols    = in_array((string)($b['columns'] ?? ''), ['2', '4'], true) ? (int)$b['columns'] : 3;
    $items   = vpb_collection_items($type, (string)($b['cat'] ?? ''), (string)($b['tag'] ?? ''), $sort, $limit);
    if (!$items) return '';
    $readMore = function_exists('__t') ? __t('read_more', 'Read more') : 'Read more';
    $html = '';
    if ($display === 'cards') {
        foreach ($items as $entry) {
            $html .= $type === 'project' ? render_project_card($entry) : render_article_card($entry);
        }
        $listTag = preg_match('/^\s*<li\b/i', $html) ? 'ul' : 'div';
        return '<' . $listTag . ' class="vpb-c-cardgrid" style="--vpb-n:' . $cols . '">' . $html . '</' . $listTag . '>';
    }
    if ($display === 'list') {
        $html .= '<ul class="vpb-c-rec-list">';
        foreach ($items as $entry) {
            $date = !empty($entry['date']) && !empty($entry['show_date']) ? '<span class="vpb-c-rec-date">' . hsc(format_date($entry['date'])) . '</span>' : '';
            $html .= '<li>' . $date . '<a href="' . hsc(vpb_item_url($type, $entry)) . '">' . hsc((string)($entry['title'] ?? '')) . '</a></li>';
        }
        return $html . '</ul>';
    }
    if ($display === 'features') {
        $html .= '<div class="vpb-c-grid" style="--vpb-n:' . $cols . '">';
        foreach ($items as $entry) {
            $summary = get_article_summary($entry, 120);
            $html .= '<div class="vpb-c-card"><h3><a href="' . hsc(vpb_item_url($type, $entry)) . '">' . hsc((string)($entry['title'] ?? '')) . '</a></h3>'
                . ($summary !== '' ? '<p>' . $summary . '</p>' : '') . '</div>';
        }
        return $html . '</div>';
    }
    foreach (array_values($items) as $i => $entry) {
        $full = sl_load_item($type, sl_file_slug($entry));
        if (!is_array($full)) continue;
        $html .= '<div class="vpb-c-rec-band">' . vpb_record_html($type, $full, ['display' => 'band', 'show' => 'summary', 'level' => 3, 'link' => true, 'reverse' => $i % 2 === 1]) . '</div>';
    }
    return $html;
}

function vpb_layout_ref_html(string $key): string
{
    static $stack = [];
    if (!vpb_valid_key($key) || $key === ($GLOBALS['_vpb_current_key'] ?? '') || in_array($key, $stack, true) || count($stack) >= VPB_NEST_MAX) return '';
    $layout   = vpb_load_layout($key);
    $manifest = $layout !== null ? vpb_manifest() : null;
    if ($layout === null || $manifest === null) return '';
    $stack[] = $key;
    $preview = $GLOBALS['_vpb_preview_active'] ?? null;
    $GLOBALS['_vpb_preview_active'] = false;
    try {
        $lang = vpb_active_lang();
        $html = '';
        foreach ($layout['blocks'] as $i => $block) {
            if (is_array($block)) $html .= vpb_render_block($block, $manifest, $lang, (int)$i);
        }
        return $html;
    } finally {
        array_pop($stack);
        if ($preview === null) unset($GLOBALS['_vpb_preview_active']); else $GLOBALS['_vpb_preview_active'] = $preview;
    }
}
