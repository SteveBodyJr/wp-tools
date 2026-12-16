<?php
/**
 * The child themes' own page fields, where a site has them (inc/fields/*.php read by <prefix>_t(), <prefix>_rows()...).
 * Nothing in the theme has to change: the fields are found by the engine's functions, whatever prefix the site uses.
 * Used for the settings panel (lists, photos, links) and for saving words where the Edit screen keeps them.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Engine
{
    /** Rows of a list without a limit of its own. */
    public const ROWS   = 300;
    private const LINKS = ['http', 'https', 'mailto', 'tel', 'sms', 'whatsapp', 'viber', 'skype', 'tg', 'geo'];

    /** Function prefix of the site's engine ('' = none). Every site renamed it: bes_, msf_, ry_, attf_, akf_... */
    public static function prefix(): string
    {
        static $prefix = null;
        if ($prefix === null) {
            $prefix = '';
            foreach (get_defined_functions()['user'] as $f) {
                if (! str_ends_with($f, '_field_index')) {
                    continue;
                }
                $p = substr($f, 0, -strlen('_field_index'));
                if (function_exists($p . '_schema_for_post') && function_exists($p . '_field_default')) {
                    $prefix = $p;
                    break;
                }
            }
        }
        return $prefix;
    }

    private static function fn(string $name, ...$args)
    {
        return (self::prefix() . '_' . $name)(...$args);
    }

    /** Sections of the page's schema: key => ['label', 'note', 'fields' => name => def]. */
    private static function schema(int $post_id): array
    {
        static $memo = [];
        if (! isset($memo[$post_id])) {
            $memo[$post_id] = [];
            if (self::prefix() !== '') {
                $id = (string) self::fn('schema_for_post', $post_id);
                $memo[$post_id] = $id !== '' ? (array) (self::fn('field_index')[$id] ?? []) : [];
            }
        }
        return $memo[$post_id];
    }

    /** name => def, without the engine's own layout and added-sections fields. */
    public static function fields(int $post_id): array
    {
        $f = (array) (self::schema($post_id)['fields'] ?? []);
        return array_filter(array_diff_key($f, ['layout' => 1, 'added' => 1]), static fn($d) => ! empty($d['meta']) && ! empty($d['key']));
    }

    /** One stored value, in the editor's shape. */
    private static function read(array $def, string $meta, int $post_id)
    {
        $raw = get_post_meta($post_id, $meta, true);
        switch ($def['type'] ?? 'text') {
            case 'repeater':
                $rows = [];
                for ($i = 0, $n = is_scalar($raw) ? (int) $raw : 0; $i < $n; $i++) {
                    $row = [];
                    foreach ((array) ($def['sub'] ?? []) as $s => $sdef) {
                        $row[$s] = self::read($sdef, $meta . '_' . $i . '_' . $s, $post_id);
                    }
                    $rows[] = $row;
                }
                return $rows;
            case 'image':
                return is_scalar($raw) ? (int) $raw : 0;
            case 'true_false':
                return (bool) $raw;
            case 'link':
                return is_array($raw) ? ['title' => (string) ($raw['title'] ?? ''), 'url' => (string) ($raw['url'] ?? ''), 'target' => (string) ($raw['target'] ?? '')] : ['title' => '', 'url' => '', 'target' => ''];
            case 'relationship':
            case 'post_object':
                return array_values(array_filter(array_map('intval', (array) $raw)));
            case 'checkbox':
                return array_values(array_filter((array) $raw));
            default:
                return is_scalar($raw) ? (string) $raw : '';
        }
    }

    /** A field as the page shows it: the saved value, or the theme's default. */
    private static function value(array $def, int $post_id)
    {
        $type    = $def['type'] ?? 'text';
        $default = self::fn('field_default', $def, $post_id);
        $value   = self::read($def, $def['meta'], $post_id);
        if ($type === 'repeater') {
            $rows = array_values(array_filter($value, static fn($r) => array_filter($r, static fn($v) => ! in_array($v, ['', null, false, [], 0], true))));
            return $rows ?: array_values(array_filter((array) ($default ?? []), 'is_array'));
        }
        $saved = metadata_exists('post', $post_id, $def['meta']);
        $empty = in_array($value, ['', 0, [], ['title' => '', 'url' => '', 'target' => '']], true);
        if ($default !== null && (! $saved || ($empty && empty($def['opt'])))) {
            return $type === 'image' ? (int) (is_scalar($default) ? $default : 0) : $default;
        }
        return $value;
    }

    public static function values(int $post_id): array
    {
        return array_map(static fn($def) => self::value($def, $post_id), self::fields($post_id));
    }

    /** Field definitions for the side panel (also for the plugin's own sections). */
    public static function describe(array $fields): array
    {
        $out = [];
        foreach ($fields as $name => $def) {
            $f = ['name' => (string) $name, 'type' => (string) ($def['type'] ?? 'text'), 'label' => (string) ($def['label'] ?? $name)];
            foreach (['help', 'opt', 'rows', 'min', 'max', 'button', 'post_type', 'swatch', 'half', 'style'] as $k) {
                if (! empty($def[$k])) {
                    $f[$k] = $def[$k];
                }
            }
            if (! empty($def['choices'])) {
                // As pairs: a JSON object would lose the order of number-like keys.
                $f['choices'] = array_map(static fn($k, $v) => [(string) $k, (string) $v], array_keys((array) $def['choices']), (array) $def['choices']);
            }
            if (isset($def['default']) && is_scalar($def['default'])) {
                $f['default'] = $def['default'];
            }
            if (! empty($def['sub'])) {
                $f['sub'] = self::describe((array) $def['sub']);
            }
            $out[] = $f;
        }
        return $out;
    }

    /** Engine sections with their fields: key => ['label', 'note', 'fields']. */
    public static function structure(int $post_id): array
    {
        $out = [];
        foreach ((array) (self::schema($post_id)['sections'] ?? []) as $key => $sec) {
            $own = array_intersect_key((array) ($sec['fields'] ?? []), self::fields($post_id));
            if ($own && $key !== 'seo') {
                $out[(string) $key] = ['label' => (string) ($sec['label'] ?? $key), 'note' => wp_strip_all_tags((string) ($sec['note'] ?? '')), 'fields' => self::describe($own)];
            }
        }
        return $out;
    }

    /** Every text and photo of the fields with the path the editor uses: [texts: plain => paths], [photos: id => path], [field => section]. */
    public static function where(int $post_id, array $values): array
    {
        $fields = self::fields($post_id);
        $texts  = $photos = $owner = [];
        $walk   = static function (array $def, $v, string $path) use (&$walk, &$texts, &$photos): void {
            switch ($def['type'] ?? 'text') {
                case 'text':
                case 'textarea':
                    $p = Beaver_Pages_Html::plain(str_replace('**', '', is_scalar($v) ? (string) $v : ''));
                    if ($p !== '') {
                        $texts[$p][] = $path;
                    }
                    break;
                case 'link':
                    if (is_array($v) && ($v['title'] ?? '') !== '') {
                        $texts[Beaver_Pages_Html::plain((string) $v['title'])][] = $path . '.title';
                    }
                    break;
                case 'image':
                    if (is_numeric($v) && (int) $v > 0) {
                        $photos[(int) $v][] = $path;
                    }
                    break;
                case 'repeater':
                    foreach (is_array($v) ? array_values($v) : [] as $i => $row) {
                        foreach ((array) ($def['sub'] ?? []) as $s => $sdef) {
                            if (is_array($row) && isset($row[$s])) {
                                $walk($sdef, $row[$s], $path . '.' . $i . '.' . $s);
                            }
                        }
                    }
            }
        };
        foreach ((array) (self::schema($post_id)['sections'] ?? []) as $key => $sec) {
            foreach ($key === 'seo' ? [] : array_keys((array) ($sec['fields'] ?? [])) as $name) {
                if (isset($fields[$name])) {
                    $owner[$name] = (string) $key;
                    $walk($fields[$name], $values[$name] ?? null, 'f:' . $name);
                }
            }
        }
        return [$texts, $photos, $owner];
    }

    /* ---------------------------------------------------------------- *
     * Cleaning (what the browser sends)
     * ---------------------------------------------------------------- */

    public static function clean_text($v): string
    {
        $v = wp_check_invalid_utf8(is_scalar($v) ? (string) $v : '');
        // As in WordPress itself: only people who may use any HTML keep embeds and scripts that are in a text.
        return str_contains($v, '<') && ! current_user_can('unfiltered_html') ? wp_kses_post($v) : $v;
    }

    public static function clean_url($url): string
    {
        return esc_url_raw(trim(is_scalar($url) ? (string) $url : ''), self::LINKS);
    }

    public static function clean_value(array $def, $v)
    {
        switch ($def['type'] ?? 'text') {
            case 'repeater':
                $rows = [];
                $v    = is_array($v) ? array_values($v) : [];
                $max  = (int) ($def['max'] ?? 0) ?: self::ROWS;
                if (count($v) > $max) {
                    Beaver_Pages_Store::$cut = 'The list "' . wp_strip_all_tags((string) ($def['label'] ?? 'Items')) . '" can hold ' . $max . ' lines; here are ' . count($v) . '. Nothing was saved. Remove some first.';
                }
                foreach (array_slice($v, 0, $max) as $row) {
                    $out = [];
                    foreach ((array) ($def['sub'] ?? []) as $s => $sdef) {
                        $out[$s] = self::clean_value($sdef, is_array($row) ? ($row[$s] ?? null) : null);
                    }
                    $rows[] = $out;
                }
                return $rows;
            case 'image':
                return is_numeric($v) && wp_attachment_is_image((int) $v) ? (int) $v : 0;
            case 'true_false':
                return (bool) $v;
            case 'link':
                $v = is_array($v) ? $v : [];
                return ['title' => trim(self::clean_text($v['title'] ?? '')), 'url' => self::clean_url($v['url'] ?? ''), 'target' => ($v['target'] ?? '') === '_blank' ? '_blank' : ''];
            case 'relationship':
            case 'post_object':
                $types = (array) ($def['post_type'] ?? []);
                $ids   = array_values(array_unique(array_filter(array_map('intval', is_array($v) ? $v : [$v]), static fn($id) => $id > 0 && (! $types || in_array(get_post_type($id), $types, true)))));
                return ! empty($def['max']) ? array_slice($ids, 0, (int) $def['max']) : $ids;
            case 'checkbox':
                return array_values(array_map('sanitize_text_field', array_filter(is_array($v) ? $v : [], 'is_scalar')));
            case 'select':
                $v = sanitize_text_field(is_scalar($v) ? (string) $v : '');
                $c = (array) ($def['choices'] ?? []);
                // Lists of pages are only filled inside wp-admin (one empty choice elsewhere): taken as typed there.
                return count($c) > 1 && ! isset($c[$v]) ? (string) ($def['default'] ?? array_key_first($c)) : $v;
            case 'icon':
                $v = is_scalar($v) ? (string) $v : '';
                return preg_match('/^[a-z0-9-]{1,40}(?:\|[MmLlHhVvCcSsQqTtAaZz0-9 .,+-]{1,1700})?$/D', $v) ? $v : (string) ($def['default'] ?? 'check');
            case 'url':
                return self::clean_url($v);
            case 'wysiwyg':
                return trim(self::clean_text($v));
            case 'textarea':
                return trim(str_replace("\r\n", "\n", self::clean_text($v)));
            default:
                return trim((string) preg_replace('/\s*[\r\n]+\s*/', ' ', self::clean_text($v)));
        }
    }

    /** Only fields this page has. */
    public static function clean(int $post_id, $f): array
    {
        $fields = self::fields($post_id);
        $out    = [];
        foreach (is_array($f) ? $f : [] as $name => $v) {
            if (isset($fields[$name])) {
                $out[$name] = self::clean_value($fields[$name], $v);
            }
        }
        return $out;
    }

    /* ---------------------------------------------------------------- *
     * Post meta, exactly as ACF stores it
     * ---------------------------------------------------------------- */

    private static function flatten_value(array $def, string $meta, string $key, $v, array &$out): void
    {
        $out['_' . $meta] = $key;
        switch ($def['type'] ?? 'text') {
            case 'repeater':
                $out[$meta] = (string) count((array) $v);
                foreach (array_values((array) $v) as $i => $row) {
                    foreach ((array) ($def['sub'] ?? []) as $s => $sdef) {
                        self::flatten_value($sdef, $meta . '_' . $i . '_' . $s, $key . '__' . $s, $row[$s] ?? '', $out);
                    }
                }
                return;
            case 'image':
                $out[$meta] = (int) $v > 0 ? (string) (int) $v : '';
                return;
            case 'true_false':
                $out[$meta] = $v ? '1' : '0';
                return;
            case 'link':
                $out[$meta] = is_array($v) && ($v['url'] ?? '') !== '' ? $v : '';
                return;
            case 'post_object':
                $out[$meta] = $v ? (string) ((array) $v)[0] : '';
                return;
            case 'relationship':
            case 'checkbox':
                $out[$meta] = $v ? array_map('strval', (array) $v) : '';
                return;
            default:
                $out[$meta] = $v;
        }
    }

    /** Changed fields -> post meta (name => value). */
    public static function flatten(int $post_id, array $f): array
    {
        $fields = self::fields($post_id);
        $out    = [];
        foreach ($f as $name => $v) {
            if (isset($fields[$name])) {
                self::flatten_value($fields[$name], $fields[$name]['meta'], $fields[$name]['key'], $v, $out);
            }
        }
        return $out;
    }

    /** Rows of a list left over from before it became shorter: to be removed. */
    public static function stale(int $post_id, array $f, array $new): array
    {
        $fields = self::fields($post_id);
        $lists  = [];
        foreach (array_keys($f) as $name) {
            if (($fields[$name]['type'] ?? '') === 'repeater') {
                $lists[] = preg_quote($fields[$name]['meta'], '/');
            }
        }
        if (! $lists) {
            return [];
        }
        $re = '/^_?(?:' . implode('|', $lists) . ')_\d+_/';
        return array_values(array_filter(array_map('strval', array_keys((array) get_post_meta($post_id))), static fn($k) => ! array_key_exists($k, $new) && preg_match($re, $k)));
    }

    /** Words that need proof (ratings, awards...), by the theme's own list. */
    public static function check(array $data): array
    {
        $hits = [];
        $scan = self::prefix() . '_trust_scan';
        if (self::prefix() !== '' && function_exists($scan)) {
            $scan($data, $hits);
        }
        return array_keys($hits);
    }
}
