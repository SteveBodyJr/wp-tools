<?php
/** Saving: /wp-json/beaver-pages/v1/<page>/draft | publish | restore | page | hide | words | rewrite, /new, /look, /alt, /ai (settings of class-ai.php) and small look-ups. */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Rest
{
    public static function init(): void
    {
        add_action('rest_api_init', static function (): void {
            $can = static fn(WP_REST_Request $r): bool => Beaver_Pages_Store::can((int) $r['id']);
            $pub = static fn(WP_REST_Request $r): bool => $can($r) && current_user_can(get_post_type_object(get_post_type((int) $r['id']))->cap->publish_posts);
            foreach (['draft' => $can, 'words' => $can, 'rewrite' => $can, 'publish' => $pub, 'restore' => $pub, 'page' => $pub, 'hide' => $pub] as $name => $perm) {
                register_rest_route('beaver-pages/v1', '/(?P<id>\d+)/' . $name, ['methods' => 'POST', 'callback' => [self::class, $name], 'permission_callback' => $perm]);
            }
            register_rest_route('beaver-pages/v1', '/alt', ['methods' => 'POST', 'callback' => [self::class, 'alt'], 'permission_callback' => static fn(WP_REST_Request $r): bool => is_numeric($r['id']) && wp_attachment_is_image((int) $r['id']) && current_user_can('edit_post', (int) $r['id'])]);
            register_rest_route('beaver-pages/v1', '/ai', ['methods' => 'POST', 'callback' => [self::class, 'ai'], 'permission_callback' => static fn(): bool => current_user_can('manage_options')]);
            $any  = static fn(): bool => current_user_can('edit_pages');
            $site = static fn(): bool => current_user_can('publish_pages'); // the look is for every page
            foreach (['find' => 'GET', 'from' => 'GET', 'pages' => 'GET', 'links' => 'GET', 'new' => 'POST', 'look' => 'POST', 'saved' => 'POST', 'export' => 'POST', 'import' => 'POST'] as $name => $how) {
                register_rest_route('beaver-pages/v1', '/' . $name, ['methods' => $how, 'callback' => [self::class, $name === 'new' ? 'create' : $name], 'permission_callback' => $name === 'look' || $name === 'saved' ? $site : $any]);
            }
        });
    }

    /** A word from the request, whatever was sent. */
    private static function s(WP_REST_Request $r, string $k): string
    {
        return is_scalar($r[$k]) ? (string) $r[$k] : '';
    }

    /** A request that lost its content on the way (too big for the server, a firewall) must not count as "no changes". */
    private static function whole(WP_REST_Request $r): ?WP_Error
    {
        if (! is_array($r['state'])) {
            return new WP_Error('lost', 'The server did not receive your changes. The page may be too big for this server.', ['status' => 400]);
        }
        Beaver_Pages_Store::$cut = '';
        Beaver_Pages_Store::clean((int) $r['id'], $r['state']);
        return Beaver_Pages_Store::$cut === '' ? null : new WP_Error('many', Beaver_Pages_Store::$cut, ['status' => 400]);
    }

    /** A list of keys from the request. */
    private static function l(WP_REST_Request $r, string $k): ?array
    {
        return is_array($r[$k]) ? array_map('strval', array_filter($r[$k], 'is_scalar')) : null;
    }

    private static function newer(WP_REST_Request $r): ?WP_Error
    {
        $who = empty($r['force']) ? Beaver_Pages_Store::newer((int) $r['id'], self::s($r, 'rev'), self::s($r, 'tab')) : '';
        return $who !== '' ? new WP_Error('newer', $who, ['status' => 409]) : null;
    }

    public static function draft(WP_REST_Request $r)
    {
        $id = (int) $r['id'];
        return Beaver_Pages_Store::alone($id, static function () use ($r, $id) {
            $no = self::whole($r) ?? self::newer($r);
            if ($no) {
                return $no;
            }
            $rev = Beaver_Pages_Store::save_draft($id, $r['state'], self::s($r, 'base'), self::s($r, 'tab'));
            if ($rev === null) {
                return new WP_Error('store', 'The database did not take these changes. Copy your last words, remove them and try again.', ['status' => 500]);
            }
            require_once ABSPATH . 'wp-admin/includes/post.php';
            if (! wp_check_post_lock($id)) {
                wp_set_post_lock($id); // colleagues see that somebody works on it
            }
            return ['rev' => $rev] + Beaver_Pages_Editor::frames($id);
        });
    }

    public static function publish(WP_REST_Request $r)
    {
        return Beaver_Pages_Store::alone((int) $r['id'], static fn() => self::put($r));
    }

    private static function put(WP_REST_Request $r)
    {
        $id = (int) $r['id'];
        $no = self::whole($r) ?? self::newer($r);
        if ($no) {
            return $no;
        }
        if (empty($r['force']) && self::s($r, 'base') !== (string) get_post($id)->post_modified) {
            return new WP_Error('changed', 'This page was saved somewhere else after you started.', ['status' => 409]);
        }
        $state = Beaver_Pages_Store::clean($id, $r['state']);
        if (Beaver_Pages_Store::is_empty($state) && ! in_array(get_post_status($id), ['draft', 'pending'], true)) {
            return new WP_Error('empty', 'There is nothing to publish.', ['status' => 400]);
        }
        $nowhere = Beaver_Pages_Ask::nowhere(Beaver_Pages_Page::merge(Beaver_Pages_Page::saved($id), $state));
        if ($nowhere) {
            return new WP_Error('mail', 'The enquiry form has no email address to send the messages to. Select the form and fill in "Send enquiries to this email".', ['status' => 400]);
        }
        $check = Beaver_Pages_Engine::check([$state['f'], array_column($state['x'], 'v'), $state['blocks']]);
        if (! Beaver_Pages_Store::publish($id, $state, self::l($r, 'alive'), self::l($r, 'own') ?? [], self::s($r, 'name'))) {
            return new WP_Error('store', 'The database did not take these changes, so nothing was published. Your draft is still here.', ['status' => 500]);
        }
        return ['content' => Beaver_Pages_Store::content($id), 'check' => $check];
    }

    public static function restore(WP_REST_Request $r)
    {
        $id = (int) $r['id'];
        return Beaver_Pages_Store::alone($id, static function () use ($r, $id) {
            if (empty($r['force']) && Beaver_Pages_Store::changed_since($id)) {
                return new WP_Error('later', 'This page was also changed in WordPress after that publish.', ['status' => 409]);
            }
            if (! Beaver_Pages_Store::restore($id, self::s($r, 'version'))) {
                return new WP_Error('none', 'There is no earlier version to bring back.', ['status' => 400]);
            }
            return ['content' => Beaver_Pages_Store::content($id)];
        });
    }

    /** Which of these texts have no translation yet (class-lang.php). */
    public static function words(WP_REST_Request $r): array
    {
        return ['missing' => Beaver_Pages_Lang::missing(is_array($r['texts']) ? $r['texts'] : [])];
    }

    /** Other versions of some texts of this page (class-ai.php). Nothing is stored. */
    public static function rewrite(WP_REST_Request $r)
    {
        return Beaver_Pages_Ai::rewrite(['page' => (int) $r['id']] + (array) $r->get_json_params());
    }

    /** The AI writing screen: do = save | test | models | learn. */
    public static function ai(WP_REST_Request $r)
    {
        $id = self::s($r, 'id');
        switch (self::s($r, 'do')) {
            case 'test':
                return Beaver_Pages_Ai::test($id);
            case 'models':
                $l = Beaver_Pages_Ai::models($id);
                return is_wp_error($l) ? new WP_Error('models', $l->get_error_message(), ['status' => 400]) : ['models' => $l];
            case 'learn':
                return Beaver_Pages_Ai::learn(self::s($r, 'sample'));
        }
        return Beaver_Pages_Ai::save((array) $r->get_json_params());
    }

    /** The description of a photo that has none yet, kept in the photo library. */
    public static function alt(WP_REST_Request $r)
    {
        $id  = (int) $r['id'];
        $now = trim((string) get_post_meta($id, '_wp_attachment_image_alt', true));
        $alt = mb_substr(sanitize_text_field(self::s($r, 'alt')), 0, 300);
        if ($now === '' && $alt !== '') { // another one may be in use on other pages: changed in the library only
            update_post_meta($id, '_wp_attachment_image_alt', wp_slash($alt));
            $now = $alt;
        }
        return ['alt' => $now];
    }

    /** Name of the page; its address too, as long as it is not on the site (links keep working). */
    public static function page(WP_REST_Request $r)
    {
        $id    = (int) $r['id'];
        $title = sanitize_text_field(self::s($r, 'title'));
        if ($title === '') {
            return new WP_Error('name', 'The page needs a name.', ['status' => 400]);
        }
        $post = ['ID' => $id, 'post_title' => wp_slash($title)];
        if (get_post_status($id) !== 'publish') {
            $post['post_name'] = sanitize_title(self::s($r, 'slug')) ?: sanitize_title($title);
        }
        Beaver_Pages_Store::save_post($post);
        return ['content' => Beaver_Pages_Store::content($id)];
    }

    /** Who needs this page on the site ('' = nobody that is known). */
    private static function needed(int $id): string
    {
        $why = [];
        if ((int) get_option('wp_page_for_privacy_policy') === $id) {
            $why[] = 'It is the privacy policy of this site.';
        }
        foreach (function_exists('wc_get_page_id') ? ['cart' => 'the cart', 'checkout' => 'the checkout', 'myaccount' => 'the customer accounts', 'terms' => 'the terms'] : [] as $k => $name) {
            if ((int) wc_get_page_id($k) === $id) {
                $why[] = 'The shop uses it for ' . $name . '.';
            }
        }
        $menus = [];
        foreach (get_posts(['post_type' => 'nav_menu_item', 'post_status' => 'publish', 'numberposts' => 20, 'meta_query' => [['key' => '_menu_item_object_id', 'value' => (string) $id], ['key' => '_menu_item_type', 'value' => 'post_type']]]) as $m) {
            foreach ((array) wp_get_object_terms($m->ID, 'nav_menu', ['fields' => 'names']) as $n) {
                $menus[(string) $n] = true;
            }
        }
        if ($menus) {
            $why[] = 'It is in the menu "' . html_entity_decode(implode('" and "', array_keys($menus)), ENT_QUOTES, 'UTF-8') . '": take it out there too, or visitors meet a dead link.';
        }
        return implode(' ', $why);
    }

    /** Take a page off the site (it stays as a draft). */
    public static function hide(WP_REST_Request $r)
    {
        $id = (int) $r['id'];
        if ((int) get_option('page_on_front') === $id) {
            return new WP_Error('front', 'The homepage has to stay on the site.', ['status' => 400]);
        }
        $why = empty($r['force']) ? self::needed($id) : '';
        if ($why !== '') {
            return new WP_Error('needed', $why, ['status' => 409]);
        }
        Beaver_Pages_Store::save_post(['ID' => $id, 'post_status' => 'draft']);
        return ['content' => Beaver_Pages_Store::content($id)];
    }

    public static function create(WP_REST_Request $r)
    {
        $copy = (int) $r['copy'];
        $id   = Beaver_Pages_Store::create(self::s($r, 'title'), $copy && Beaver_Pages_Store::can($copy) ? $copy : 0);
        return is_wp_error($id) ? $id : ['url' => Beaver_Pages_Editor::url($id) . '&start=' . sanitize_key(self::s($r, 'start'))];
    }

    /** Sections to use again: keep one (name, type, data), or remove one (remove = its number). Returns the whole list. */
    public static function saved(WP_REST_Request $r)
    {
        $l = self::s($r, 'remove') !== '' ? Beaver_Pages_Saved::remove(self::s($r, 'remove')) : Beaver_Pages_Saved::add(self::s($r, 'name'), $r['type'], $r['data']);
        return is_wp_error($l) ? $l : ['saved' => $l];
    }

    public static function export(WP_REST_Request $r)
    {
        $c = Beaver_Pages_Saved::export($r['type'], $r['data']);
        return is_wp_error($c) ? $c : ['code' => $c];
    }

    public static function import(WP_REST_Request $r)
    {
        return Beaver_Pages_Saved::import(self::s($r, 'code'));
    }

    public static function look(WP_REST_Request $r): array
    {
        return ['css' => Beaver_Pages_Look::save($r['look']) ? Beaver_Pages_Look::css() : ''];
    }

    /** Tours (or other posts) by title, for the pickers. */
    public static function find(WP_REST_Request $r): array
    {
        $types = array_values(array_filter(array_map('sanitize_key', explode(',', self::s($r, 'type'))), static fn($t) => post_type_exists($t) && is_post_type_viewable($t)));
        $ids   = $types ? get_posts(['post_type' => $types, 'post_status' => 'publish', 's' => sanitize_text_field(self::s($r, 'q')), 'numberposts' => 20, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids']) : [];
        return array_values(array_filter(array_map([Beaver_Pages_Store::class, 'card'], $ids)));
    }

    /** The screens hold the newest 500 of each kind; on a bigger site the rest is looked up by title. */
    public static function pages(WP_REST_Request $r): array
    {
        $q = trim(sanitize_text_field(self::s($r, 'q')));
        return ['list' => mb_strlen($q) < 2 ? [] : Beaver_Pages_Editor::listed($q)];
    }

    public static function links(WP_REST_Request $r): array
    {
        $q = trim(sanitize_text_field(self::s($r, 'q')));
        return ['links' => mb_strlen($q) < 2 ? [] : Beaver_Pages_Editor::links($q)];
    }

    /** Where a card on the page comes from: its title and where to edit it. */
    public static function from(WP_REST_Request $r): array
    {
        $id = url_to_postid(esc_url_raw(self::s($r, 'url')));
        return $id && current_user_can('edit_post', $id)
            ? ['title' => html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8'), 'edit' => Beaver_Pages_Store::can($id) ? Beaver_Pages_Editor::url($id) : get_edit_post_link($id, 'raw')]
            : ['title' => '', 'edit' => ''];
    }
}
