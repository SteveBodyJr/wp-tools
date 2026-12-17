<?php
/**
 * The editor screens (menu Beaver Pages), the links that open them, and the real page inside the editor:
 * ?beaver_pages=<page id>&bpn=<nonce>[&view=1] (view=1 = the draft without the editing marks, the Preview button;
 * with &bpv=<version> an earlier version instead of the draft).
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Editor
{
    private const PATH = 'M22 3h33v12a12 12 0 0 0 12 12h17v56a10 10 0 0 1-10 10H22a10 10 0 0 1-10-10V13A10 10 0 0 1 22 3zM62 4l21 17H67a5 5 0 0 1-5-5zM28 34.8H38.2V82.8H28C26.34 82.8 25 81.46 25 79.8V37.8C25 36.14 26.34 34.8 28 34.8ZM41.8 34.8H55.6C61.73 34.8 66.7 39.77 66.7 45.9C66.7 52.03 61.73 57 55.6 57H41.8V34.8ZM55 42.3C53.01 42.3 51.4 43.91 51.4 45.9C51.4 47.89 53.01 49.5 55 49.5C56.99 49.5 58.6 47.89 58.6 45.9C58.6 43.91 56.99 42.3 55 42.3ZM41.8 60.6H59.5C65.63 60.6 70.6 65.57 70.6 71.7C70.6 77.83 65.63 82.8 59.5 82.8H41.8V60.6Z';
    private const MARK = '<span class="ab-icon" aria-hidden="true" style="top:3px;margin-right:6px"><svg viewBox="0 0 96 96" width="18" height="18" style="display:block"><path fill="currentColor" fill-rule="evenodd" d="' . self::PATH . '"/></svg></span>';

    private static function label(): string
    {
        return 'Edit with ' . BEAVER_PAGES_NAME;
    }

    public static function url(int $post_id): string
    {
        return admin_url('admin.php?page=beaver-pages&edit=' . $post_id);
    }

    public static function init(): void
    {
        add_action('admin_menu', static function (): void {
            // WordPress gives the icon the colours of its own menu.
            $icon = 'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96"><path fill="black" fill-rule="evenodd" d="' . self::PATH . '"/></svg>'); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- an icon
            $hook = add_menu_page(BEAVER_PAGES_NAME, BEAVER_PAGES_NAME, 'edit_pages', 'beaver-pages', '__return_null', $icon, 21);
            add_action('load-' . $hook, [self::class, 'open']);
            if (! Beaver_Pages_Ask::engine()) {
                add_submenu_page('beaver-pages', BEAVER_PAGES_NAME, 'Pages', 'edit_pages', 'beaver-pages', '__return_null', 0);
            }
        });
        if (! Beaver_Pages_Ask::engine()) {
            Beaver_Pages_Ask::register();
        }
        add_action('admin_init', static function (): void { // the address before 0.3, when it stood under Pages
            if (($_GET['page'] ?? '') === 'beaver-pages' && ($GLOBALS['pagenow'] ?? '') === 'edit.php') {
                wp_safe_redirect(empty($_GET['edit']) ? admin_url('admin.php?page=beaver-pages') : self::url((int) $_GET['edit']));
                exit;
            }
        });
        add_filter('plugin_action_links_' . plugin_basename(BEAVER_PAGES_DIR . '/beaver-pages.php'), static fn(array $l): array => ['open' => '<a href="' . esc_url(admin_url('admin.php?page=beaver-pages')) . '">Open</a>'] + $l);
        add_action('admin_bar_menu', static function (WP_Admin_Bar $bar): void {
            $id = is_admin() ? (($GLOBALS['pagenow'] ?? '') === 'post.php' ? (int) ($_GET['post'] ?? 0) : 0) : Beaver_Pages_Page::current();
            if ($id && Beaver_Pages_Store::can($id)) {
                $bar->add_node(['id' => 'beaver-pages', 'title' => self::MARK . esc_html(self::label()), 'href' => self::url($id)]);
            }
        }, 81);
        $row = static function (array $actions, WP_Post $post): array {
            return Beaver_Pages_Store::can($post->ID) ? ['beaver_pages' => '<a href="' . esc_url(self::url($post->ID)) . '">' . esc_html(self::label()) . '</a>'] + $actions : $actions;
        };
        add_filter('page_row_actions', $row, 10, 2);
        add_filter('post_row_actions', $row, 10, 2);
        // WordPress shows row links only under the mouse: this one is a button that is always there.
        add_action('admin_head-edit.php', static function (): void {
            echo '<style>.row-actions:has(.beaver_pages){position:static!important;left:auto!important;opacity:1!important;visibility:visible!important;display:flex;flex-wrap:wrap;align-items:center;gap:4px;padding-top:6px}'
                . '.row-actions:has(.beaver_pages)>span:not(.beaver_pages){visibility:hidden}tr:hover .row-actions>span:not(.beaver_pages),.row-actions:focus-within>span:not(.beaver_pages){visibility:visible!important}'
                . '.row-actions .beaver_pages{font-size:0}.row-actions .beaver_pages a{display:inline-block;margin-right:8px;padding:4px 10px;border:1px solid #2271b1;border-radius:3px;background:#f6f7f7;color:#2271b1!important;font-size:13px;font-weight:400;line-height:1.5;text-decoration:none}.row-actions .beaver_pages a:hover,.row-actions .beaver_pages a:focus{background:#f0f0f1;border-color:#0a4b78;color:#0a4b78!important}'
                . '@media(max-width:782px){.row-actions>span:not(.beaver_pages){visibility:visible!important}}</style>';
        });
        add_action('edit_form_after_title', static function ($post): void {
            if ($post instanceof WP_Post && $post->post_status !== 'auto-draft' && Beaver_Pages_Store::can($post->ID)) {
                echo '<p><a class="button button-primary" href="' . esc_url(self::url($post->ID)) . '">' . esc_html(self::label()) . '</a> <span class="description">' . (Beaver_Pages_Store::is_new_kind($post->ID) ? 'The words and photos of this page are in the page editor, so there is no text box here.' : 'See the page while you change it.') . '</span></p>';
            }
        });

        // The text box of WordPress holds only a copy of a page made here: what is typed there would not be on the site.
        $ours = static fn(int $id): bool => $id > 0 && Beaver_Pages_Store::is_new_kind($id) && (metadata_exists('post', $id, Beaver_Pages_Page::META) || metadata_exists('post', $id, Beaver_Pages_Store::DRAFT));
        add_filter('use_block_editor_for_post', static fn($use, $post) => $post instanceof WP_Post && $ours($post->ID) ? false : $use, PHP_INT_MAX, 2);
        add_action('load-post.php', static function () use ($ours): void {
            $id = (int) ($_GET['post'] ?? 0);
            if ($ours($id)) {
                remove_post_type_support((string) get_post_type($id), 'editor');
            }
        });

        $id = self::previewed();
        if ($id) {
            if (! defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true);
            }
            add_action('send_headers', 'nocache_headers');
            add_filter('show_admin_bar', '__return_false');
            add_filter('redirect_canonical', '__return_false');
            $light = static function (): void { // Elementor's own admin tools (about 1 MB) are of no use inside this editor
                wp_dequeue_script(['elementor-common', 'elementor-app-loader', 'elementor-web-cli', 'elementor-admin-bar']);
                wp_dequeue_style(['elementor-common', 'elementor-admin-bar']);
            };
            add_action('wp_enqueue_scripts', $light, PHP_INT_MAX);
            add_action('wp_footer', $light, 19);
            add_action('wp_loaded', static function () use ($id): void { // after every content type exists: the draft is checked against them
                if (self::version() !== '') {
                    self::show($id, Beaver_Pages_Store::version($id, self::version()));
                    return;
                }
                $draft = Beaver_Pages_Store::draft($id);
                $over  = $draft ? Beaver_Pages_Engine::flatten($id, $draft['state']['f']) : [];
                if ($over) {
                    add_filter('get_post_metadata', static fn($v, $post, $key) => (int) $post === $id && is_string($key) && array_key_exists($key, $over) ? [$over[$key]] : $v, 5, 3);
                }
            }, 99);
            if (empty($_GET['view'])) {
                add_action('wp_head', static function (): void {
                    echo '<link rel="stylesheet" href="' . esc_url(self::src('frame.css')) . '">';
                }, 999);
            }
        }
    }

    /** The earlier version this request asks for ('' = none). Only for looking at, without the editing marks. */
    private static function version(): string
    {
        return ! empty($_GET['view']) && is_string($_GET['bpv'] ?? null) ? (string) preg_replace('/[^A-Za-z0-9]/', '', $_GET['bpv']) : '';
    }

    /** Show a page with other stored values in this one request: nothing is written. */
    private static function show(int $id, ?array $metas): void
    {
        if ($metas === null) {
            wp_die('This earlier version is no longer kept.', '', ['response' => 404]);
        }
        add_filter('get_post_metadata', static function ($v, $post, $key, $single) use ($id, $metas) {
            if ((int) $post !== $id || ! is_string($key) || ! array_key_exists($key, $metas)) {
                return $v;
            }
            return $metas[$key] !== null ? [$metas[$key]] : ($single ? false : []); // false: there is none
        }, 5, 4);
        $post = array_intersect_key(['post_title' => $metas['@post_title'] ?? null, 'post_content' => $metas['@post_content'] ?? null], array_filter(['post_title' => isset($metas['@post_title']), 'post_content' => isset($metas['@post_content'])]));
        add_filter('the_posts', static function ($list) use ($id, $post) {
            foreach (is_array($list) ? $list : [] as $p) {
                if ($p instanceof WP_Post && $p->ID === $id) {
                    foreach ($post as $k => $v) {
                        $p->$k = $v;
                    }
                }
            }
            return $list;
        }, 1);
        if (isset($post['post_title'])) {
            add_filter('the_title', static fn($t, $of = 0) => (int) $of === $id ? $post['post_title'] : $t, 1, 2);
        }
    }

    /** The page this request shows for the editor (0 = a normal visit). */
    public static function previewed(): int
    {
        static $id = null;
        if ($id === null) {
            if (empty($_GET['beaver_pages'])) {
                return $id = 0;
            }
            if (! did_action('init') && ! doing_action('init')) {
                return 0; // asked too early to know who it is
            }
            $n  = (int) $_GET['beaver_pages'];
            $id = $n > 0 && ! is_admin() && wp_verify_nonce(sanitize_key($_GET['bpn'] ?? ''), 'beaver_pages_' . $n) && current_user_can('edit_post', $n) ? $n : 0;
        }
        return $id;
    }

    /** The theme's finished page -> what goes out (templates/wrap.php). */
    public static function finish(string $html): string
    {
        return Beaver_Pages_Css::finish(self::page($html));
    }

    private static function page(string $html): string
    {
        $id    = Beaver_Pages_Page::current();
        $saved = Beaver_Pages_Page::saved($id);
        try {
            if (self::previewed() !== $id) {
                if (post_password_required($id)) {
                    return $html; // what was added here is behind the password too
                }
                return Beaver_Pages_Page::render($html, $id, $saved);
            }
            $draft = self::version() === '' ? Beaver_Pages_Store::draft($id) : null;
            $out   = Beaver_Pages_Page::render($html, $id, $saved, empty($_GET['view']), $draft['state'] ?? []);
            if (empty($_GET['view']) && Beaver_Pages_Page::$seen) {
                Beaver_Pages_Store::tidy($id, Beaver_Pages_Page::$seen, Beaver_Pages_Page::$now, (bool) $draft);
            }
            return $out;
        } catch (Throwable $e) {
            error_log('beaver-pages: page ' . $id . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
            return $html; // never a broken page: the theme's own
        }
    }

    /** Addresses of the page inside the editor, with a fresh key. */
    public static function frames(int $post_id): array
    {
        return ['frame' => self::frame($post_id), 'view' => self::frame($post_id, true)];
    }

    private static function frame(int $post_id, bool $view = false): string
    {
        $url = get_post_status($post_id) === 'publish' ? get_permalink($post_id) : add_query_arg(get_post_type($post_id) === 'page' ? ['page_id' => $post_id] : ['p' => $post_id, 'post_type' => get_post_type($post_id)], home_url('/'));
        return add_query_arg(array_filter(['beaver_pages' => $post_id, 'bpn' => wp_create_nonce('beaver_pages_' . $post_id), 'view' => $view ? 1 : 0]), $url);
    }

    private static function src(string $f): string
    {
        return BEAVER_PAGES_URL . 'assets/' . $f . '?v=' . filemtime(BEAVER_PAGES_DIR . '/assets/' . $f);
    }

    /** Ready page plans: sections in order, with headings that are ready to use. */
    private static function starters(): array
    {
        $s = [
            ['id' => 'trip', 'label' => 'Trip or offer', 'note' => 'One trip with its days, what is included and the price.', 'blocks' => ['hero' => ['look' => 'split'], 'facts' => [], 'text_photo' => ['title' => 'About this trip', 'side' => 'right'], 'days' => ['bg' => 'soft'], 'stays' => [], 'included' => ['bg' => 'soft'], 'prices' => [], 'faq' => ['bg' => 'soft'], 'cta' => []]],
            ['id' => 'place', 'label' => 'Place', 'note' => 'A park, town or beach: what to see, when to go, how to visit.', 'blocks' => ['hero' => [], 'text_photo' => ['title' => 'About this place'], 'tiles' => ['title' => 'What you can see', 'bg' => 'soft'], 'photos' => [], 'months' => ['bg' => 'soft'], 'trips' => [], 'stays' => ['bg' => 'soft'], 'faq' => [], 'cta' => []]],
            ['id' => 'landing', 'label' => 'Landing page', 'note' => 'One message and one button, for an advert or a campaign.', 'blocks' => ['hero' => [], 'tiles' => ['title' => 'Why travel with us'], 'trips' => ['bg' => 'soft'], 'steps' => [], 'ask' => ['title' => 'Plan your trip with us']]],
            ['id' => 'guide', 'label' => 'Guide', 'note' => 'Advice for guests: text, photos and questions.', 'blocks' => ['hero' => ['look' => 'plain'], 'free' => ['title' => 'Start here'], 'text_photo' => ['side' => 'right', 'bg' => 'soft'], 'steps' => ['title' => 'Step by step'], 'note' => [], 'faq' => [], 'posts' => ['bg' => 'soft'], 'cta' => []]],
            ['id' => 'blank', 'label' => 'Empty page', 'note' => 'Only a title. Add the sections you want.', 'blocks' => ['hero' => ['look' => 'plain', 'btn1' => ['title' => '', 'url' => '', 'target' => '']]]],
        ];
        $types = Beaver_Pages_Blocks::types();
        if (! post_type_exists('safari_package')) {
            $s = array_values(array_filter($s, static fn($x) => ! in_array($x['id'], ['trip', 'place'], true)));
            $s[0]['blocks']['tiles']['title'] = 'Why choose us';
            $s[0]['blocks']['ask']['title'] = 'Write to us';
        }
        foreach ($s as $i => $one) {
            $s[$i]['blocks'] = array_values(array_filter(array_map(static fn($t, $d) => isset($types[$t]) ? ['type' => $t, 'data' => (object) $d] : null, array_keys($one['blocks']), $one['blocks'])));
        }
        return (array) apply_filters('beaver_pages_starters', $s);
    }

    private static function base(): array
    {
        return [
            'site'  => html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8'),
            'rest'  => esc_url_raw(rest_url('beaver-pages/v1/')),
            'nonce' => wp_create_nonce('wp_rest'),
            'pages' => admin_url('admin.php?page=beaver-pages'),
            'admin' => admin_url('edit.php?post_type=page'),
        ];
    }

    /** Every screen is its own small document, without the rest of wp-admin. */
    public static function open(): void
    {
        $id = (int) ($_GET['edit'] ?? 0);
        if (! empty($_GET['ai'])) {
            if (! current_user_can('manage_options')) {
                wp_die('Only an administrator can connect an AI.', '', ['back_link' => true, 'response' => 403]);
            }
            self::screen('AI writing', self::base() + ['ai' => Beaver_Pages_Ai::settings(), 'voices' => array_values(array_filter(Beaver_Pages_Voices::all(), static fn($v) => empty($v['own'])))], ['ui.js', 'ai.js']);
        }
        if (! $id) {
            $list = self::listed();
            self::screen(BEAVER_PAGES_NAME, self::base() + ['starters' => self::starters(), 'list' => $list, 'more' => self::more(), 'notice' => Beaver_Pages_Ask::notice(), 'ai' => current_user_can('manage_options') ? admin_url('admin.php?page=beaver-pages&ai=1') : ''], ['ui.js', 'pages.js']);
        }
        if (! Beaver_Pages_Store::can($id)) {
            wp_die('This page cannot be opened in the page editor.', '', ['back_link' => true]);
        }
        if (! empty($_GET['library'])) {
            self::library();
        }
        $lock = wp_check_post_lock($id);
        if (! $lock) {
            wp_set_post_lock($id);
        }
        $draft   = Beaver_Pages_Store::draft($id);
        $photos  = self::photos();
        $types   = [];
        $started = [];
        $saved   = Beaver_Pages_Saved::all();
        $used    = array_column(array_merge($saved, (array) ($draft['state']['blocks'] ?? []), Beaver_Pages_Page::saved($id)['blocks']), 'type');
        foreach (Beaver_Pages_Blocks::types() as $name => $t) {
            $few = Beaver_Pages_Blocks::few($name);
            if ($few && ! in_array($name, $used, true)) {
                continue;
            }
            $start     = Beaver_Pages_Blocks::start($name, $photos);
            $started[] = ['data' => $start];
            $types[]   = ['few' => $few, 'name' => $name, 'label' => $t['label'], 'group' => $t['group'] ?? 'Basic', 'fields' => Beaver_Pages_Engine::describe($t['sub']), 'start' => (object) $start];
        }
        $kept = array_merge(array_map(static fn($s) => ['data' => (array) $s['data']], $saved), $started, (array) ($draft['state']['blocks'] ?? []));
        $obj  = get_post_type_object(get_post_type($id));
        self::screen('Edit: ' . get_the_title($id), self::base() + [
            'id'         => $id,
            'kind'       => strtolower($obj->labels->singular_name),
            'ours'       => Beaver_Pages_Store::is_new_kind($id),
            'front'      => (int) get_option('page_on_front') === $id,
            'engine'     => (object) Beaver_Pages_Engine::structure($id),
            'types'      => $types,
            'saved'      => $saved,
            'canSave'    => current_user_can('publish_pages'),
            'icons'      => ['known' => Beaver_Pages_Blocks::icons(), 'all' => self::src('icons.json')],
            'starters'   => self::starters(),
            'start'      => sanitize_key($_GET['start'] ?? ''),
            'written'    => self::written($id, $draft),
            'askTo'      => ! Beaver_Pages_Ask::engine(),
            'langs'      => Beaver_Pages_Lang::info(),
            'ai'         => Beaver_Pages_Ai::info(),
            'content'    => Beaver_Pages_Store::content($id),
            'draft'      => $draft ? ['state' => $draft['state'], 'base' => (string) ($draft['base'] ?? ''), 'rev' => (string) ($draft['rev'] ?? '')] : null,
            'media'      => (object) Beaver_Pages_Store::media([$kept, $draft['state'] ?? []]),
            'posts'      => (object) Beaver_Pages_Store::posts($kept),
            'links'      => self::links(),
            'more'       => self::more(),
            'me'         => get_current_user_id(),
            'frame'      => self::frame($id),
            'view'       => self::frame($id, true),
            'library'    => self::url($id) . '&library=1',
            'back'       => get_edit_post_link($id, 'raw'),
            'menus'      => admin_url('nav-menus.php'),
            'home'       => home_url('/'),
            'look'       => (object) Beaver_Pages_Look::get(),
            'photos'     => $photos,
            'canPublish' => current_user_can($obj->cap->publish_posts),
            'lockedBy'   => $lock ? (string) (get_userdata($lock)->display_name ?? 'Somebody') : '',
        ], ['ui.js', 'look.js', 'rewrite.js', 'editor.js']);
    }

    /** Words written in wp-admin on a page that has no sections yet: the editor puts them in a first section, or they would be lost. */
    private static function written(int $id, ?array $draft): string
    {
        if ($draft || ! Beaver_Pages_Store::is_new_kind($id) || Beaver_Pages_Page::saved($id)['blocks'] || ! current_user_can(get_post_type_object(get_post_type($id))->cap->edit_posts)) {
            return '';
        }
        $t = trim((string) preg_replace('/<!--\s*\/?wp:.*?-->/s', '', (string) get_post_field('post_content', $id, 'raw')));
        return trim(wp_strip_all_tags($t)) === '' && ! preg_match('/<(img|iframe|video)\b|\[[a-z]/i', $t) ? '' : $t;
    }

    /** Photos for new sections: the site's own destinations, projects or articles. */
    private static function photos(): array
    {
        $types = array_values(array_intersect(['destination', 'safari_package', 'project', 'lt_project', 'post', 'page'], get_post_types(['public' => true])));
        foreach ($types as $t) {
            $ids = array_map('intval', array_map('get_post_thumbnail_id', get_posts(['post_type' => $t, 'post_status' => 'publish', 'numberposts' => 4, 'fields' => 'ids', 'meta_key' => '_thumbnail_id'])));
            $ids = array_values(array_unique(array_filter($ids, 'wp_attachment_is_image')));
            if (count($ids) > 2) {
                return $ids;
            }
        }
        return array_map('intval', get_posts(['post_type' => 'attachment', 'post_mime_type' => ['image/jpeg', 'image/webp'], 'post_status' => 'inherit', 'numberposts' => 4, 'fields' => 'ids']));
    }

    /** What this site has pages of: content type => name of the list (Pages, Tours, Articles...). */
    private static function kinds(): array
    {
        $out = ['page' => (string) get_post_type_object('page')->labels->name];
        foreach (get_post_types(['public' => true], 'objects') as $t) {
            if (! isset($out[$t->name]) && is_post_type_viewable($t) && ! in_array($t->name, ['attachment', 'elementor_library', 'e-floating-buttons', 'e-landing-page'], true)) {
                $out[$t->name] = html_entity_decode((string) $t->labels->name, ENT_QUOTES, 'UTF-8');
            }
        }
        return $out;
    }

    /** How many are shown at once of each kind; the rest is found by its title. */
    private const SHOWN = 500;

    private static function some(string $title): array
    {
        return $title === '' ? ['numberposts' => self::SHOWN] : ['numberposts' => 40, 's' => $title, 'search_columns' => ['post_title']];
    }

    /** Is there a kind with more pages than are shown? */
    private static function more(): bool
    {
        foreach (array_keys(self::kinds()) as $type) {
            if (array_sum(array_map('intval', array_intersect_key((array) wp_count_posts($type), ['publish' => 1, 'draft' => 1, 'pending' => 1, 'private' => 1, 'future' => 1]))) > self::SHOWN) {
                return true;
            }
        }
        return false;
    }

    /** Everything a button can open: [name, address, kind]. $title: only those with these words in their title. */
    public static function links(string $title = ''): array
    {
        $out = [];
        foreach (self::kinds() as $type => $label) {
            foreach (get_posts(['post_type' => $type, 'post_status' => 'publish', 'has_password' => false, 'orderby' => 'title', 'order' => 'ASC', 'update_post_meta_cache' => false, 'update_post_term_cache' => false] + self::some($title)) as $p) {
                $out[] = [html_entity_decode($p->post_title, ENT_QUOTES, 'UTF-8'), (string) get_permalink($p), $type === 'page' ? '' : $label];
            }
        }
        return $out;
    }

    /** Numbers of all posts with one post meta, without loading the meta of every post. */
    private static function with(string $key, string $value = ''): array
    {
        global $wpdb;
        return array_fill_keys(array_map('intval', $wpdb->get_col($value === '' ? $wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", $key) : $wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s", $key, $value))), true);
    }

    /** Pages, tours, articles... for the first screen, the last changed first. $title: only those with these words in their title. */
    public static function listed(string $title = ''): array
    {
        $out   = [];
        $kinds = self::kinds();
        $draft = self::with(Beaver_Pages_Store::DRAFT);
        $ours  = self::with('_wp_page_template', Beaver_Pages_Page::TEMPLATE);
        $all   = [];
        foreach (array_keys($kinds) as $type) {
            $all = array_merge($all, get_posts(['post_type' => $type, 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'], 'orderby' => 'modified', 'order' => 'DESC', 'update_post_meta_cache' => false, 'update_post_term_cache' => false] + self::some($title)));
        }
        usort($all, static fn($a, $b) => strcmp($b->post_modified, $a->post_modified));
        foreach ($all as $p) {
            if (Beaver_Pages_Store::can($p->ID)) {
                $out[] = [
                    'kind'  => $kinds[$p->post_type],
                    'id'    => $p->ID,
                    'title' => html_entity_decode(get_the_title($p), ENT_QUOTES, 'UTF-8') ?: 'Page ' . $p->ID,
                    'path'  => $p->post_status === 'publish' ? (string) wp_parse_url(get_permalink($p), PHP_URL_PATH) : (['private' => 'Private, only for your team', 'future' => 'Planned for later'][$p->post_status] ?? 'Not on the site yet'),
                    'when'  => human_time_diff((int) strtotime(get_gmt_from_date($p->post_modified) . ' UTC')) . ' ago',
                    'live'  => $p->post_status === 'publish',
                    'front' => (int) get_option('page_on_front') === $p->ID,
                    'ours'  => $p->post_type === 'page' && isset($ours[$p->ID]),
                    'draft' => isset($draft[$p->ID]),
                    'url'   => self::url($p->ID),
                ];
            }
        }
        return $out;
    }

    /**
     * The photo library of WordPress, asked for when the first photo is chosen (editor.js, library): most visits to the
     * editor only change words. Only WordPress's own files: what other plugins add there is heavy and not needed.
     */
    private static function library(): void
    {
        if (! current_user_can('upload_files')) {
            wp_die('Your account cannot use the photo library.', '', ['response' => 403]);
        }
        wp_enqueue_media();
        foreach ([wp_styles(), wp_scripts()] as $all) {
            foreach ($all->queue as $handle) {
                $src = (string) ($all->registered[$handle]->src ?? '');
                if ($src !== '' && ! preg_match('~^(?:' . preg_quote(site_url(), '~') . ')?/(?:wp-includes|wp-admin)/~', $src) && ! apply_filters('beaver_pages_library_keep', false, $handle)) {
                    $all->dequeue($handle);
                }
            }
        }
        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        wp_print_styles();
        wp_print_head_scripts();
        wp_print_media_templates();
        _wp_footer_scripts();
        exit;
    }

    private static function screen(string $title, array $data, array $scripts): void
    {
        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        // phpcs:disable WordPress.Security.EscapeOutput -- data as JSON, addresses escaped
        ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html($title); ?></title>
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url(self::src('logo.svg')); ?>">
<link rel="stylesheet" href="<?php echo esc_url(self::src('editor.css')); ?>">
</head>
<body class="wp-core-ui bp">
<div id="bp"></div>
<script>var ajaxurl = <?php echo wp_json_encode(admin_url('admin-ajax.php', 'relative')); ?>; window.BP = <?php echo wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE); ?>;</script>
<?php foreach ($scripts as $f) : ?><script src="<?php echo esc_url(self::src($f)); ?>"></script><?php endforeach; ?>

</body>
</html>
        <?php
        // phpcs:enable
        exit;
    }
}
