<?php
/**
 * Drafts, publishing and going back.
 *
 * Draft ("state"): ['f' => the theme's own fields, 'x' => other words, photos and links, 'layout', 'blocks'], only what
 * changed. On publish the theme's fields are written as ACF writes them. Another text is first looked for in the page's
 * own content (a field, the text): when it stands once on the page and is one whole piece of text in one place there, it
 * is changed there, so wp-admin shows the same words. The name of the page changes only when the person says so.
 * It is always also kept in the page's own change list, which does nothing once the coded words are really changed.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Store
{
    public const DRAFT   = '_beaver_pages_draft';
    /** Where the undo copies stood before 0.5.1: every visitor of the page loaded them. Now in an option of their own, see history(). */
    public const HISTORY = '_beaver_pages_history';
    public const UNDO    = 'beaver_pages_history_';
    /** The words that this plugin last wrote into the page's text (templates/page.php), to see what was typed there later. */
    public const TEXT    = '_beaver_pages_text';
    private const KEEP   = 5;
    /** How long a change waits for words that are not on the page (a greeting of the evening, a season). */
    private const WAIT   = 180 * DAY_IN_SECONDS;
    /** Set by clean() when something did not fit: nothing is ever cut off quietly, see Beaver_Pages_Rest::whole(). */
    public static string $cut = '';
    /** Addresses as they are typed (no \\/): the search and replace that moves a site to its real address finds them. */
    private const JSON   = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** Any page or post with its own address, except the page that lists the articles. */
    public static function can(int $post_id): bool
    {
        $p = $post_id > 0 ? get_post($post_id) : null;
        return $p && $p->post_type !== 'attachment' && is_post_type_viewable($p->post_type) && in_array($p->post_status, ['publish', 'draft', 'pending', 'private', 'future'], true)
            && (int) get_option('page_for_posts') !== $post_id && ! (function_exists('wc_get_page_id') && (int) wc_get_page_id('shop') === $post_id) // lists, not pages
            && current_user_can('edit_post', $post_id) && apply_filters('beaver_pages_can', true, $post_id);
    }

    public static function is_new_kind(int $post_id): bool
    {
        return get_post_meta($post_id, '_wp_page_template', true) === Beaver_Pages_Page::TEMPLATE;
    }

    public static function clean(int $post_id, $s): array
    {
        $s = is_array($s) ? $s : [];
        return ['f' => Beaver_Pages_Engine::clean($post_id, $s['f'] ?? null)] + Beaver_Pages_Page::clean($s, static fn(): array => self::stored($post_id));
    }

    /** The added sections of a page as they are in the database, the draft over the published ones: number => section. */
    private static function stored(int $post_id): array
    {
        $draft = json_decode((string) get_post_meta($post_id, self::DRAFT, true), true);
        $draft = array_filter((array) ($draft['state']['blocks'] ?? []), static fn($b) => is_array($b) && is_scalar($b['uid'] ?? null) && is_scalar($b['type'] ?? null) && is_array($b['data'] ?? null));
        return array_column($draft, null, 'uid') + array_column(Beaver_Pages_Page::saved($post_id)['blocks'], null, 'uid');
    }

    public static function is_empty(array $s): bool
    {
        return ! $s['f'] && ! $s['x'] && $s['layout'] === null && $s['blocks'] === null;
    }

    /** What is on the site now (the coded words come with the page itself, assets/frame.js). */
    public static function content(int $post_id): array
    {
        $saved   = Beaver_Pages_Page::saved($post_id);
        $values  = Beaver_Pages_Engine::values($post_id);
        $history = self::history($post_id);
        if (metadata_exists('post', $post_id, self::HISTORY)) {
            self::keep($post_id, $history);
        }
        $post    = get_post($post_id);
        return [
            'modified' => (string) $post->post_modified,
            'status'   => (string) $post->post_status,
            'title'    => html_entity_decode($post->post_title, ENT_QUOTES, 'UTF-8'),
            'slug'     => (string) $post->post_name,
            'live'     => (string) get_permalink($post_id),
            'values'   => (object) $values,
            'x'        => (object) $saved['x'],
            'layout'   => $saved['layout'],
            'blocks'   => $saved['blocks'],
            'media'    => (object) self::media([$values, $saved]),
            'posts'    => (object) self::posts($saved['blocks']),
            'versions' => array_reverse(array_map(static fn($h) => [
                'id'   => self::version_id($h),
                'when' => wp_date('j M Y, H:i', (int) ($h['time'] ?? 0)),
                'who'  => (string) (get_userdata((int) ($h['user'] ?? 0))->display_name ?? ''),
                'back' => ! empty($h['back']),
            ], $history)),
            'typed'    => self::typed($post_id, $saved),
        ];
    }

    /**
     * Words typed in the text box of WordPress on a page made here, after the last publish: visitors do not see them, and
     * the next publish writes over them. [] = none.
     */
    private static function typed(int $post_id, array $saved): array
    {
        $was = (string) get_post_meta($post_id, self::TEXT, true);
        if ($was === '' || ! $saved['blocks'] || ! self::is_new_kind($post_id) || $was === self::text_print($post_id)) {
            return [];
        }
        $now = Beaver_Pages_Html::plain(wp_strip_all_tags(Beaver_Pages_Page::copy($saved, $post_id)));
        $out = [];
        foreach ((array) preg_split('~<!--.*?-->|</?(?:p|div|h[1-6]|li|ul|ol|dl|dt|dd|table|tr|td|th|blockquote|figure|figcaption|section|details|summary|br|span|small|b|a)\b[^>]*>|\n~is', (string) get_post_field('post_content', $post_id, 'raw')) as $t) {
            $t = Beaver_Pages_Html::plain(wp_strip_all_tags((string) $t));
            if (mb_strlen($t) > 1 && ! str_contains($now, $t)) {
                $out[$t] = mb_substr($t, 0, 400);
            }
        }
        return array_slice(array_values($out), 0, 20);
    }

    /** Only the words: the addresses in the text change when a site moves. */
    private static function text_print(int $post_id): string
    {
        return md5(Beaver_Pages_Html::plain(wp_strip_all_tags((string) get_post_field('post_content', $post_id, 'raw'))));
    }

    /** Photos named anywhere in some content: id => small and large address, description. */
    public static function media(array $data): array
    {
        $out = [];
        self::prime($data);
        array_walk_recursive($data, static function ($id) use (&$out): void {
            if (is_int($id) && $id > 0 && ! isset($out[$id]) && wp_attachment_is_image($id)) {
                $out[$id] = ['thumb' => (string) wp_get_attachment_image_url($id, 'medium'), 'url' => (string) wp_get_attachment_image_url($id, 'large'), 'alt' => trim((string) get_post_meta($id, '_wp_attachment_image_alt', true))];
            }
        });
        return $out;
    }

    /** Load all photos and posts named in some content with two questions to the database, not two for each. */
    public static function prime(array $data): void
    {
        $ids = [];
        array_walk_recursive($data, static function ($id) use (&$ids): void {
            if (is_int($id) && $id > 0) {
                $ids[$id] = $id;
            }
        });
        if (count($ids) < 2) {
            return;
        }
        _prime_post_caches(array_values($ids), false, true);
        $photos = array_filter(array_map(static fn($id) => get_post_type($id) === 'attachment' ? 0 : (int) get_post_meta($id, '_thumbnail_id', true), $ids));
        if (count($photos) > 1) {
            _prime_post_caches(array_values(array_unique($photos)), false, true);
        }
    }

    /** Tours, places... chosen in sections: id => title and photo. */
    public static function posts(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $b) {
            foreach (array_merge((array) ($b['data']['ids'] ?? []), (array) ($b['data']['tour'] ?? [])) as $id) {
                $out[(int) $id] = self::card((int) $id);
            }
        }
        return array_filter($out);
    }

    public static function card(int $id): ?array
    {
        return $id > 0 && get_post($id) && (get_post_status($id) === 'publish' || current_user_can('read_post', $id)) ? ['id' => $id, 'title' => html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8'), 'thumb' => (string) get_the_post_thumbnail_url($id, 'thumbnail')] : null;
    }

    /* ---------------------------------------------------------------- */

    /** ['state' => , 'base' => the page's last change when the draft was started, 'user' => , 'time' => ] */
    public static function draft(int $post_id): ?array
    {
        $d = json_decode((string) get_post_meta($post_id, self::DRAFT, true), true);
        return is_array($d) && isset($d['state']) ? ['state' => self::clean($post_id, $d['state'])] + $d : null;
    }

    /** Returns the mark of this version of the draft ('' = no draft any more), null when the database did not take it. */
    public static function save_draft(int $post_id, $state, string $base, string $tab = ''): ?string
    {
        $state = self::clean($post_id, $state);
        if (self::is_empty($state)) {
            delete_post_meta($post_id, self::DRAFT);
            return '';
        }
        $rev  = wp_generate_password(10, false);
        $json = wp_json_encode(['state' => $state, 'base' => $base, 'user' => get_current_user_id(), 'time' => time(), 'rev' => $rev, 'tab' => $tab], self::JSON);
        return $json && update_post_meta($post_id, self::DRAFT, wp_slash($json)) ? $rev : null;
    }

    /** Who saved a newer draft than the one this editor knows ('' = nobody). */
    public static function newer(int $post_id, string $rev, string $tab): string
    {
        $d   = json_decode((string) get_post_meta($post_id, self::DRAFT, true), true);
        $now = is_array($d) && is_string($d['rev'] ?? null) ? $d['rev'] : '';
        if ($now === $rev || ($tab !== '' && ($d['tab'] ?? '') === $tab)) {
            return '';
        }
        $user = (int) ($d['user'] ?? 0);
        $name = $user ? (string) (get_userdata($user)->display_name ?? '') : '';
        return $user && $user !== get_current_user_id() && $name !== '' ? $name . ' changed this page after you opened it.' : 'This page was changed in another tab or on another device after you opened it here.';
    }

    /** One save of a page at a time; the second waits and then sees what the first did. */
    public static function alone(int|string $post_id, callable $run)
    {
        global $wpdb;
        $name = 'beaver_pages_' . md5(DB_NAME . $wpdb->posts) . '_' . $post_id;
        if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 15)', $name)) === '0') {
            return new WP_Error('busy', 'This page is being saved by somebody else. Try again in a moment.', ['status' => 503]);
        }
        try {
            if (is_int($post_id) && $post_id) {
                clean_post_cache($post_id);
                self::fresh(self::UNDO . $post_id);
            }
            return $run();
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
    }

    /** The next get_option() asks the database, also when this request has read (or missed) it before. */
    public static function fresh(string $option): void
    {
        wp_cache_delete($option, 'options');
        $no = wp_cache_get('notoptions', 'options');
        if (is_array($no) && isset($no[$option])) {
            unset($no[$option]);
            wp_cache_set('notoptions', $no, 'options');
        }
    }

    /**
     * Save the post itself. Its text is always one that was already stored (new words never hold code, see source()),
     * so maps and embeds in it are not filtered out when a colleague with fewer rights saves.
     */
    public static function save_post(array $post): void
    {
        $off = [];
        foreach (['content_save_pre', 'excerpt_save_pre', 'content_filtered_save_pre'] as $hook) {
            if (has_filter($hook, 'wp_filter_post_kses') !== false) {
                $off[] = $hook;
                remove_filter($hook, 'wp_filter_post_kses');
            }
        }
        self::$writing = true;
        try {
            wp_update_post($post);
        } finally {
            self::$writing = false;
            foreach ($off as $hook) {
                add_filter($hook, 'wp_filter_post_kses');
            }
        }
    }

    /** This plugin itself is saving a post now. */
    private static bool $writing = false;

    /**
     * Somebody typed old words again in wp-admin, after a publish had changed them in the text itself: that is what they
     * want now, so the change must not be made once more. (tidy() does this too, but only when the page was opened in the
     * editor after the publish.)
     */
    public static function typed_again(int $post_id, string $now, string $before): void
    {
        if (self::$writing || $now === $before || ! metadata_exists('post', $post_id, Beaver_Pages_Page::META)) {
            return;
        }
        $now    = Beaver_Pages_Html::plain(wp_strip_all_tags($now));
        $before = Beaver_Pages_Html::plain(wp_strip_all_tags($before));
        $left   = static function (array $page) use ($now, $before): array {
            $page['x'] = array_filter($page['x'], static function ($x) use ($now, $before): bool {
                $old = Beaver_Pages_Html::plain((string) $x['o']);
                return empty($x['s']) || $old === '' || str_contains($before, $old) || ! str_contains($now, $old);
            });
            return $page;
        };
        $page = Beaver_Pages_Page::saved($post_id);
        if (count($left($page)['x']) === count($page['x'])) {
            return;
        }
        self::alone($post_id, static function () use ($post_id, $left): void {
            $page = $left(Beaver_Pages_Page::saved($post_id));
            if ($page['x'] || $page['blocks'] || $page['layout'] !== null) {
                update_post_meta($post_id, Beaver_Pages_Page::META, wp_slash((string) wp_json_encode($page, self::JSON)));
            } else {
                delete_post_meta($post_id, Beaver_Pages_Page::META);
            }
        });
    }

    /** Fingerprints of stored values, to see later whether somebody changed them. */
    private static function prints(int $post_id, array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $k = (string) $k;
            $out[$k] = md5((string) maybe_serialize($k[0] === '@' ? (string) get_post_field(substr($k, 1), $post_id, 'raw') : (metadata_exists('post', $post_id, $k) ? get_post_meta($post_id, $k, true) : null)));
        }
        return $out;
    }

    /**
     * The undo copies. An option for each page, never loaded by itself: WordPress reads all fields of a page for every
     * visitor, and these can be larger than everything else together.
     */
    private static function history(int $post_id): array
    {
        $h = metadata_exists('post', $post_id, self::HISTORY) ? get_post_meta($post_id, self::HISTORY, true) : get_option(self::UNDO . $post_id, []);
        return array_values(array_filter((array) $h, static fn($h) => is_array($h) && ! empty($h['metas'])));
    }

    private static function keep(int $post_id, array $history): void
    {
        $history = array_slice($history, -self::KEEP);
        update_option(self::UNDO . $post_id, $history, false);
        if (maybe_serialize(get_option(self::UNDO . $post_id)) !== maybe_serialize($history)) {
            delete_option(self::UNDO . $post_id); // too big for the database: no undo rather than a wrong one
        }
        delete_post_meta($post_id, self::HISTORY);
    }

    /** The page is deleted for good. */
    public static function gone(int $post_id): void
    {
        delete_option(self::UNDO . $post_id);
    }

    /** Write meta (null = remove; '@post_title' and '@post_content' = the post itself) and return what was there before. */
    private static function write(int $post_id, array $metas, string $status = ''): array
    {
        $before = [];
        $post   = ['ID' => $post_id] + ($status !== '' ? ['post_status' => $status] : []);
        foreach ($metas as $k => $v) {
            $k = (string) $k;
            if ($k[0] === '@') {
                $before[$k] = (string) get_post_field(substr($k, 1), $post_id, 'raw');
                $post[substr($k, 1)] = wp_slash((string) $v);
                continue;
            }
            $before[$k] = metadata_exists('post', $post_id, $k) ? get_post_meta($post_id, $k, true) : null;
            if ($v === null) {
                delete_post_meta($post_id, $k);
            } elseif ($before[$k] !== $v) {
                update_post_meta($post_id, $k, wp_slash($v));
            }
        }
        // The normal "page saved" moment: page cache, translation queue and last-changed date follow it.
        self::save_post($post);
        return $before;
    }

    /**
     * A stored text with everything covered that visitors do not read as words: tags with their attributes, comments, scripts,
     * styles, shortcodes. Every letter keeps its place.
     */
    private static function covered(string $v): string
    {
        $out = preg_replace_callback('~<!--.*?(?:-->|\z)|<(script|style|textarea|template|noscript|iframe|svg|title|xmp|noembed|noframes)\b.*?(?:</\1\s*>|\z)|</?[a-z](?:[^>"\']++|"[^"]*+(?:"|\z)|\'[^\']*+(?:\'|\z))*+(?:>|\z)|<[!?][^>]*+>?|\[/?[a-z][^\]]*+\]~is', static fn($m) => str_repeat("\x01", strlen($m[0])), $v);
        return is_string($out) ? $out : '';
    }

    /** Where a coded text lives in this page's own content: ['key' => new value] ([] = nowhere, or in several places). */
    private static function source(int $post_id, string $old, string $new, array $metas): array
    {
        if (mb_strlen($old) < 8 || ! str_contains($old, ' ')) {
            return []; // too short to be sure
        }
        if (strpbrk($new, '<>[]\\') !== false) {
            return []; // could be read as code or a shortcode there: stays in the change list, which prints it as plain words
        }
        $all = []; // the name of the page counts (then it is not sure), but is never changed here: see publish()
        foreach ((array) get_post_meta($post_id) as $k => $v) {
            $k = (string) $k;
            if ($k !== '' && $k[0] !== '_' && ! str_contains($k, 'seo') && is_string($v[0] ?? null) && ! is_serialized($v[0])
                && ! (preg_match('/^\s*[\[{]/', $v[0]) && json_decode($v[0]) !== null)) { // data of other plugins: left alone
                $all[$k] = array_key_exists($k, $metas) ? (string) (is_scalar($metas[$k]) ? $metas[$k] : '') : $v[0];
            }
        }
        // A page builder shows its own data; the page's text is then a copy that nobody sees. Changing it would only make
        // WordPress keep one more version with the whole builder page in it, and drop an older one that somebody may need.
        $built = get_post_meta($post_id, '_elementor_edit_mode', true) === 'builder' || get_post_meta($post_id, '_fl_builder_enabled', true) || get_post_meta($post_id, '_bricks_editor_mode', true) === 'bricks';
        foreach ($built ? ['post_title'] : ['post_title', 'post_content'] as $k) {
            $all['@' . $k] = (string) ($metas['@' . $k] ?? get_post_field($k, $post_id, 'raw'));
        }
        $hits = [];
        foreach ($all as $k => $v) {
            if (Beaver_Pages_Html::plain($v) === $old) {
                $hits[$k] = $new;
            }
        }
        if (! $hits && mb_strlen($old) >= 20) {
            // In a longer text: the words as typed, or as the visual editor stores them. Only a whole piece between tags or
            // line ends, as the page shows it: the same words in the middle of a sentence are another text.
            $code = current_user_can('unfiltered_html');
            foreach ($all as $k => $v) {
                if (! $code && preg_match('/<(?:script|style)\b/i', $v)) {
                    continue; // WordPress would not let this person save a text with code in it: the change list holds the new words
                }
                $see = strpbrk($v, '<[') === false ? $v : self::covered($v);
                foreach (array_unique([$old, esc_html($old), str_replace('&#039;', "'", esc_html($old)), str_replace("\u{2019}", "'", $old)]) as $form) {
                    $at = strpos($see, $form);
                    if ($at !== false && substr_count($v, $form) === 1 && preg_match('/(?:^|[\x01\n])\s*' . preg_quote($form, '/') . '\s*(?:$|[\x01\n])/uD', $see)) {
                        $hits[$k] = substr_replace($v, str_contains($v, '<') ? esc_html($new) : $new, $at, strlen($form));
                        break;
                    }
                }
            }
        }
        return count($hits) === 1 && ! isset($hits['@post_title']) ? $hits : [];
    }

    /**
     * $alive: keys of the words the page has now (null = not known). $own: those that stand only once on it.
     * $name: key of the main heading, when the page itself is renamed with it ('' = only the heading changes).
     */
    public static function publish(int $post_id, array $state, ?array $alive, array $own = [], string $name = ''): bool
    {
        $f     = $state['f'];
        $metas = Beaver_Pages_Engine::flatten($post_id, $f);
        $metas += array_fill_keys(Beaver_Pages_Engine::stale($post_id, $f, $metas), null);
        $metas = Beaver_Pages_Head::fields($state['x']) + $metas;
        $page  = Beaver_Pages_Page::merge(Beaver_Pages_Page::saved($post_id), $state);
        foreach ($page['x'] as $k => $x) {
            unset($page['x'][$k]['g']);
            if ((is_string($x['v']) && $x['v'] === (string) $x['o']) || $x['v'] === '' || ($k === Beaver_Pages_Head::IMAGE && ! $x['v'])) {
                unset($page['x'][$k]); // back to the coded words
            } elseif ($alive !== null && ! in_array((string) $k, $alive, true)) {
                // Words the page does not show now. Changed at their source too: done. Others may come back: they wait.
                $gone = is_int($x['g'] ?? null) ? $x['g'] : time();
                if (! empty($x['s']) || $gone < time() - self::WAIT) {
                    unset($page['x'][$k]);
                } else {
                    $page['x'][$k]['g'] = $gone;
                }
            }
        }
        $olds = array_map(static fn($x) => Beaver_Pages_Html::plain((string) $x['o']), $page['x']);
        foreach ($state['x'] as $k => $x) {
            if (str_starts_with((string) $k, 'head~')) {
                continue; // for Google: not words of the page
            }
            $new = $x['v']; // a link stays in the change list: with new words in the text, its new address would no longer be found
            // Words that some change looks for (two headings that change places) are not written into the text: they would be changed twice.
            if (is_string($new) && $new !== '' && $new !== $x['o'] && ! in_array(Beaver_Pages_Html::plain($new), $olds, true)) {
                if ((string) $k === $name) {
                    $hit = strpbrk($new, '<>[]\\') === false ? ['@post_title' => $new] : [];
                } else {
                    $hit = in_array((string) $k, $own, true) ? self::source($post_id, (string) $x['o'], $new, $metas) : [];
                }
                if ($hit && isset($page['x'][$k])) {
                    $page['x'][$k]['s'] = 1; // also changed at its source, see tidy()
                }
                $metas = array_merge($metas, $hit);
            }
        }
        $any = $page['x'] || $page['blocks'] || $page['layout'] !== null;
        $metas[Beaver_Pages_Page::META] = $any ? (string) wp_json_encode($page, self::JSON) : null;

        if (self::is_new_kind($post_id)) {
            $metas['@post_content'] = Beaver_Pages_Page::copy($page, $post_id);
        }
        $was    = (string) get_post_status($post_id);
        $first  = in_array($was, ['draft', 'pending'], true); // a private or planned page stays that
        $before = self::write($post_id, $metas, $first ? 'publish' : '');
        if ($any && get_post_meta($post_id, Beaver_Pages_Page::META, true) !== $metas[Beaver_Pages_Page::META]) {
            self::write($post_id, $before, $first ? $was : '');
            return false; // the database did not take it: everything back, the draft is kept
        }
        // A page that was never on the site has nothing to go back to, unless it had words of its own.
        if (! $first || trim((string) ($before['@post_content'] ?? '')) !== '') {
            self::remember($post_id, $before);
        }
        self::wrote($post_id);
        delete_post_meta($post_id, self::DRAFT);
        do_action('beaver_pages_published', $post_id, $state);
        return true;
    }

    /**
     * Changes that were also made at their source, and whose old words are no longer on the page, have done their work.
     * Kept, they would change the same words again when somebody types them in wp-admin one day.
     * Also stores the changes under the keys the page has now, when a theme update moved its sections ($now).
     * $draft: somebody is working on the page, so done changes stay until the next publish.
     */
    public static function tidy(int $post_id, array $seen, array $now, bool $draft): void
    {
        $fresh = static function (array $page) use ($seen, $now, $draft): array {
            $page      = Beaver_Pages_Page::rekey($page, $now[0], $now[1]);
            $page['x'] = array_filter($page['x'], static fn($x, $k) => $draft || empty($x['s']) || in_array((string) $k, $seen, true), ARRAY_FILTER_USE_BOTH);
            return $page;
        };
        $page = Beaver_Pages_Page::saved($post_id);
        if ((! $page['x'] && $page['layout'] === null) || $fresh($page) === $page) {
            return;
        }
        self::alone($post_id, static function () use ($post_id, $fresh): void {
            $page = $fresh(Beaver_Pages_Page::saved($post_id));
            if ($page['x'] || $page['blocks'] || $page['layout'] !== null) {
                update_post_meta($post_id, Beaver_Pages_Page::META, wp_slash((string) wp_json_encode($page, self::JSON)));
            } else {
                delete_post_meta($post_id, Beaver_Pages_Page::META);
            }
            $history = self::history($post_id);
            $n       = count($history) - 1;
            if (isset($history[$n]['after'][Beaver_Pages_Page::META])) {
                $history[$n]['after'] = array_merge($history[$n]['after'], self::prints($post_id, [Beaver_Pages_Page::META]));
                self::keep($post_id, $history);
            }
        });
    }

    /** Whether the same content was changed again after the last publish, for example in wp-admin. */
    public static function changed_since(int $post_id): bool
    {
        $history = self::history($post_id);
        $after   = (array) (end($history)['after'] ?? []);
        return $after && array_diff_assoc($after, self::prints($post_id, array_keys($after)));
    }

    /** Keep what was replaced, so that it can come back. $back: it was replaced by an earlier version. */
    private static function remember(int $post_id, array $before, bool $back = false): void
    {
        $history   = self::history($post_id);
        $history[] = ['id' => wp_generate_password(10, false), 'time' => time(), 'user' => get_current_user_id(), 'metas' => $before, 'after' => self::prints($post_id, array_keys($before))] + ($back ? ['back' => 1] : []);
        self::keep($post_id, $history);
    }

    /** The text of a page made here is now what this plugin wrote. */
    private static function wrote(int $post_id): void
    {
        if (self::is_new_kind($post_id)) {
            update_post_meta($post_id, self::TEXT, self::text_print($post_id));
        }
    }

    private static function version_id(array $h): string
    {
        return (string) ($h['id'] ?? $h['time'] ?? '');
    }

    /** The page as it was before one of the kept publishes: name => value (null = there was none). '' = the last one. Null = not there. */
    public static function version(int $post_id, string $id = ''): ?array
    {
        $history = self::history($post_id);
        $from    = $id === '' ? count($history) - 1 : array_search($id, array_map([self::class, 'version_id'], $history), true);
        if ($from === false || $from < 0) {
            return null;
        }
        $metas = [];
        foreach (array_slice($history, (int) $from) as $h) { // each one holds only what it changed; the oldest says how it was then
            $metas += $h['metas'];
        }
        return $metas;
    }

    /** Put an earlier version back. What it replaces is kept too, so going back can be undone. */
    public static function restore(int $post_id, string $id = ''): bool
    {
        $metas = self::version($post_id, $id);
        if ($metas === null) {
            return false;
        }
        self::remember($post_id, self::write($post_id, $metas), true);
        self::wrote($post_id);
        delete_post_meta($post_id, self::DRAFT);
        return true;
    }

    /** A new page, not on the site yet: empty, or with the sections of another page made here. */
    public static function create(string $title, int $copy = 0)
    {
        $title = sanitize_text_field($title);
        $title = $title !== '' ? $title : 'New page';
        $id    = wp_insert_post(['post_type' => 'page', 'post_status' => 'draft', 'post_title' => wp_slash($title), 'post_name' => sanitize_title($title)], true);
        if (is_wp_error($id)) {
            return $id;
        }
        update_post_meta($id, '_wp_page_template', Beaver_Pages_Page::TEMPLATE);
        if ($copy && self::is_new_kind($copy)) {
            $draft = self::draft($copy);
            $page  = Beaver_Pages_Page::merge(Beaver_Pages_Page::saved($copy), $draft ? $draft['state'] : []);
            self::save_draft($id, ['blocks' => $page['blocks'], 'layout' => $page['layout']], (string) get_post($id)->post_modified);
        }
        return $id;
    }
}
