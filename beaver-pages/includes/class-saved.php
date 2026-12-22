<?php
/**
 * Sections kept to use again: one list for the whole site (option beaver_pages_saved), always used as a copy.
 * And the text that carries a section to another site, with its photos (by address), tours and places (by name in the link).
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Saved
{
    private const OPTION = 'beaver_pages_saved';
    private const MAX    = 60;
    private const MARK   = 'BEAVER1:';
    /** The biggest photo that is brought over: a small file can hold a photo that fills the memory of the server. */
    private const BYTES  = 20 * MB_IN_BYTES;
    private const PIXELS = 60000000;
    private const JSON   = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    /** Photos that came from another site: meta with their first address, so a second time nothing is loaded twice. */
    private const FROM   = '_beaver_pages_from';

    private static function raw(): array
    {
        $l = json_decode((string) get_option(self::OPTION, ''), true);
        return is_array($l) ? array_values(array_filter($l, static fn($s) => is_array($s) && is_string($s['id'] ?? null) && is_scalar($s['name'] ?? null) && is_array($s['data'] ?? null))) : [];
    }

    /** [['id', 'name', 'type', 'data'], ...]: only sections this site can show, the last saved first. */
    public static function all(): array
    {
        $out = [];
        foreach (self::raw() as $s) {
            $b = self::block($s['type'] ?? '', $s['data']);
            if ($b) {
                $out[] = ['id' => $s['id'], 'name' => (string) $s['name'], 'type' => $b['type'], 'data' => (object) $b['data']];
            }
        }
        return array_reverse($out);
    }

    /** One section, cleaned like those on a page. */
    private static function block($type, $data): ?array
    {
        return Beaver_Pages_Blocks::clean([['uid' => 'one', 'type' => $type, 'data' => is_array($data) ? $data : []]])[0] ?? null;
    }

    private static function store(callable $change): bool
    {
        $r = Beaver_Pages_Store::alone(0, static function () use ($change) {
            wp_cache_delete(self::OPTION, 'options');
            return update_option(self::OPTION, (string) wp_json_encode($change(self::raw()), self::JSON), false);
        });
        return $r === true;
    }

    public static function add(string $name, $type, $data)
    {
        $b    = self::block($type, $data);
        $name = mb_substr(sanitize_text_field($name), 0, 80);
        if (! $b) {
            return new WP_Error('type', 'This section cannot be saved.', ['status' => 400]);
        }
        if (count(self::raw()) >= self::MAX) {
            return new WP_Error('full', 'You already have ' . self::MAX . ' saved sections. Remove one first.', ['status' => 400]);
        }
        $new = ['id' => wp_generate_password(8, false), 'name' => $name !== '' ? $name : 'Saved section', 'type' => $b['type'], 'data' => $b['data'], 'time' => time()];
        return self::store(static fn(array $l) => array_merge($l, [$new])) ? self::all() : new WP_Error('store', 'The database did not take this section. Try again.', ['status' => 500]);
    }

    public static function remove(string $id): array
    {
        self::store(static fn(array $l) => array_values(array_filter($l, static fn($s) => $s['id'] !== $id)));
        return self::all();
    }

    /* ---------------------------------------------------------------- *
     * To another site
     * ---------------------------------------------------------------- */

    /** Every photo number and post number in a section goes through $photo and $post. */
    private static function walk(array $sub, array $data, callable $photo, callable $post): array
    {
        foreach ($sub as $k => $def) {
            $v = $data[$k] ?? null;
            if ($def['type'] === 'image') {
                $data[$k] = $photo($v);
            } elseif ($def['type'] === 'relationship' || $def['type'] === 'post_object') {
                $data[$k] = array_values(array_filter(array_map($post, (array) $v)));
            } elseif ($def['type'] === 'repeater') {
                $data[$k] = array_map(static fn($r) => self::walk((array) $def['sub'], (array) $r, $photo, $post), array_slice((array) $v, 0, Beaver_Pages_Engine::ROWS));
            }
        }
        return $data;
    }

    public static function export($type, $data)
    {
        $b = self::block($type, $data);
        if (! $b) {
            return new WP_Error('type', 'This section cannot be copied.', ['status' => 400]);
        }
        $def    = Beaver_Pages_Blocks::types()[$b['type']];
        $photos = [];
        $posts  = [];
        self::walk($def['sub'], $b['data'], static function ($id) use (&$photos) {
            $p = (int) $id > 0 ? get_post((int) $id) : null;
            if ($p && wp_attachment_is_image($p->ID)) {
                $photos[$p->ID] = ['url' => (string) wp_get_attachment_url($p->ID), 'alt' => (string) get_post_meta($p->ID, '_wp_attachment_image_alt', true), 'title' => $p->post_title, 'caption' => $p->post_excerpt];
            }
            return $id;
        }, static function ($id) use (&$posts) {
            $p = (int) $id > 0 ? get_post((int) $id) : null;
            if ($p && $p->post_status === 'publish') {
                $posts[$p->ID] = [$p->post_type, $p->post_name];
            }
            return $id;
        });
        $pack = ['home' => home_url(), 'type' => $b['type'], 'label' => $def['label'], 'data' => $b['data'], 'photos' => $photos, 'posts' => $posts];
        return self::MARK . base64_encode((string) wp_json_encode($pack, self::JSON)); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- one unbroken word survives chat programs
    }

    /** Returns the section for this site: ['type', 'data', 'media', 'posts', 'notes' => what to look at]. */
    public static function import(string $code)
    {
        $code = (string) preg_replace('/\s+/', '', $code);
        $p    = str_starts_with($code, self::MARK) && strlen($code) < 2000000 ? json_decode((string) base64_decode(substr($code, strlen(self::MARK)), true), true) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
        if (! is_array($p) || ! is_array($p['data'] ?? null) || ! is_string($p['type'] ?? null) || ! is_string($p['home'] ?? null)) {
            return new WP_Error('code', 'This is not a copied section, or a part of it is missing. Copy it again on the other site.', ['status' => 400]);
        }
        $type = Beaver_Pages_Blocks::types()[$p['type']] ?? null;
        if (! $type) {
            return new WP_Error('type', 'This site does not have the section "' . sanitize_text_field(is_scalar($p['label'] ?? null) ? (string) $p['label'] : $p['type']) . '".', ['status' => 400]);
        }
        // Somebody else wrote this, also when an administrator pastes it: only what may stand in a normal text.
        $p['data'] = Beaver_Pages_Embed::store($p['data']); // maps and videos of known sites come along
        array_walk_recursive($p['data'], static function (&$v): void {
            $v = is_string($v) && preg_match('/<[a-z!\/?]/i', $v) ? trim(wp_kses_post((string) preg_replace('~<(script|style|iframe|svg|math|object|template)\b.*?(?:</\1\s*>|\z)~is', '', $v))) : $v;
        });
        $here   = untrailingslashit($p['home']) === untrailingslashit(home_url());
        $photos = is_array($p['photos'] ?? null) ? $p['photos'] : [];
        $posts  = is_array($p['posts'] ?? null) ? $p['posts'] : [];
        $known  = [];
        $lost   = 0;
        $gone   = 0;
        $left   = 14; // photos to load in one go
        if (function_exists('set_time_limit')) {
            @set_time_limit(180); // phpcs:ignore
        }
        $data = self::walk($type['sub'], $p['data'], static function ($id) use ($here, $photos, &$known, &$lost, &$left): int {
            $id = is_numeric($id) ? (int) $id : 0;
            if ($id < 1 || $here) {
                return $id;
            }
            $known[$id] ??= is_array($photos[$id] ?? null) && $left-- > 0 ? self::photo($photos[$id]) : 0;
            $lost += $known[$id] ? 0 : 1;
            return $known[$id];
        }, static function ($id) use ($here, $posts, &$gone): int {
            $id = is_numeric($id) ? (int) $id : 0;
            if ($here) {
                return $id;
            }
            $t    = $posts[$id][0] ?? '';
            $slug = $posts[$id][1] ?? '';
            $hit  = is_string($t) && is_string($slug) && $slug !== '' && post_type_exists($t) ? get_page_by_path(sanitize_title($slug), OBJECT, $t) : null;
            $hit  = $hit && $hit->post_status === 'publish' ? $hit : null;
            $gone += $hit ? 0 : 1;
            return $hit ? (int) $hit->ID : 0;
        });
        $notes = $here ? [] : self::settle($p, $data, $lost, $gone);
        $b     = self::block($p['type'], $data);
        return $b ? ['type' => $b['type'], 'data' => (object) $b['data'], 'media' => (object) Beaver_Pages_Store::media([$b['data']]), 'posts' => (object) Beaver_Pages_Store::posts([$b]), 'notes' => $notes] : new WP_Error('type', 'This section cannot be used here.', ['status' => 400]);
    }

    /** Links of the other site become links of this one; its phone numbers and emails are pointed out. */
    private static function settle(array $p, array &$data, int $lost, int $gone): array
    {
        $bare = (string) preg_replace('~^https?://~', '', untrailingslashit(esc_url_raw($p['home'], ['http', 'https'])));
        $own  = false;
        array_walk_recursive($data, static function (&$v) use ($bare, &$own): void {
            if (is_string($v)) {
                $v   = $bare !== '' ? (string) preg_replace('~https?://' . preg_quote($bare, '~') . '(?=[/?#"\'\s<]|$)~i', untrailingslashit(home_url()), $v) : $v;
                $own = $own || preg_match('~wa\.me/|api\.whatsapp\.com|mailto:|tel:|[\w.+-]+@[\w-]+\.\w+|\+\d[\d\s().-]{7,}~i', $v);
            }
        });
        if ($p['type'] === 'ask') { // enquiries must never go to the other site's owner
            $data = array_merge($data, ['whatsapp' => Beaver_Pages_Ask::whatsapp(), 'to' => '']);
            $own  = (bool) preg_match('~@[\w-]+\.\w|\+\d[\d\s().-]{7,}~', (string) wp_json_encode(array_diff_key($data, ['whatsapp' => 1])));
        }
        $notes = [];
        if ($own) {
            $notes[] = 'It has a phone number, email or WhatsApp link from the other site. Change it to this site\'s own.';
        }
        if ($lost) {
            $notes[] = $lost . ($lost === 1 ? ' photo' : ' photos') . ' could not be brought over. Choose a photo from this site there.';
        }
        if ($gone) {
            $notes[] = $gone . ($gone === 1 ? ' card is' : ' cards are') . ' left out: this site has no page with the same name.';
        }
        return $notes;
    }

    /** An address inside the server's own network (cloud servers keep keys at 169.254.169.254). This site itself is fine. */
    public static function inside(string $url): bool
    {
        $host = strtolower(trim((string) wp_parse_url($url, PHP_URL_HOST), '[]'));
        if ($host === '') {
            return ! str_starts_with($url, '/');
        }
        if ($host === strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST))) {
            $port = static fn(string $u): int => (int) (wp_parse_url($u, PHP_URL_PORT) ?: (str_starts_with(strtolower($u), 'https') ? 443 : 80));
            return ! in_array($port($url), [80, 443, $port(home_url())], true); // another door of this server is not this site
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (array) (gethostbynamel($host) ?: []);
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return true;
            }
        }
        return ! $ips;
    }

    /** A photo of the other site in this site's library (0 = it did not work). */
    private static function photo(array $p): int
    {
        $s   = static fn(string $k): string => is_scalar($p[$k] ?? null) ? (string) $p[$k] : '';
        $url = esc_url_raw($s('url'), ['http', 'https']);
        if ($url === '') {
            return 0;
        }
        $had = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids', 'meta_key' => self::FROM, 'meta_value' => $url]);
        if ($had && wp_attachment_is_image($had[0])) {
            return (int) $had[0];
        }
        if (! current_user_can('upload_files')) {
            return 0;
        }
        foreach (['file', 'media', 'image'] as $f) {
            require_once ABSPATH . 'wp-admin/includes/' . $f . '.php';
        }
        if (self::inside($url)) {
            return 0;
        }
        // WordPress's own loader: only image files. It lets some inside addresses through, also after a redirect.
        $stop = static function ($to): void {
            if (is_string($to) && self::inside($to)) {
                throw new \WpOrg\Requests\Exception('This address is inside the server.', 'beaver_pages_inside');
            }
        };
        add_action('requests-requests.before_redirect', $stop);
        // The name is looked up once: the address that was checked is the one that is asked, also when the name changes meanwhile.
        $pin = static function ($curl): void {
            $u    = (string) curl_getinfo($curl, CURLINFO_EFFECTIVE_URL);
            $host = strtolower(trim((string) wp_parse_url($u, PHP_URL_HOST), '[]'));
            if ($host === '' || $host === strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST))) {
                return;
            }
            $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : (string) (gethostbynamel($host)[0] ?? '');
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new \WpOrg\Requests\Exception('This address is inside the server.', 'beaver_pages_inside');
            }
            if (! filter_var($host, FILTER_VALIDATE_IP)) {
                $port = wp_parse_url($u, PHP_URL_PORT) ?: (str_starts_with(strtolower($u), 'https') ? 443 : 80);
                curl_setopt($curl, CURLOPT_RESOLVE, [$host . ':' . $port . ':' . $ip]);
            }
        };
        add_action('http_api_curl', $pin);
        $less = static fn($a) => ['limit_response_size' => self::BYTES + 1] + (array) $a;
        add_filter('http_request_args', $less);
        $size = static function ($file) {
            $path = (string) ($file['tmp_name'] ?? '');
            $px   = $path !== '' ? @getimagesize($path) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors -- no photo: WordPress refuses it
            if (is_array($file) && ((int) @filesize($path) > self::BYTES || ($px && $px[0] * $px[1] > self::PIXELS))) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
                $file['error'] = 'This photo is too big.';
            }
            return $file;
        };
        add_filter('wp_handle_sideload_prefilter', $size);
        try {
            $id = media_sideload_image($url, 0, sanitize_text_field($s('title')), 'id');
        } finally {
            remove_action('requests-requests.before_redirect', $stop);
            remove_action('http_api_curl', $pin);
            remove_filter('http_request_args', $less);
            remove_filter('wp_handle_sideload_prefilter', $size);
        }
        if (is_wp_error($id) || ! wp_attachment_is_image((int) $id)) {
            return 0;
        }
        update_post_meta((int) $id, self::FROM, wp_slash($url));
        update_post_meta((int) $id, '_wp_attachment_image_alt', wp_slash(sanitize_text_field($s('alt'))));
        if ($s('caption') !== '') { // the photographer's name often stands there
            wp_update_post(wp_slash(['ID' => (int) $id, 'post_excerpt' => sanitize_text_field($s('caption'))]));
        }
        return (int) $id;
    }
}
