<?php
/**
 * The sections this plugin can add to any page. Plain markup (class bpx), styled by assets/sections.css with the
 * fonts, colours, buttons and spacing measured on the site itself (Beaver_Pages_Look), so they look at home anywhere.
 *
 * 'start' => what a newly added section holds. Headings are ready to use; every other text starts with "For example" or
 * "Write", so the editor can warn before publishing. Live cards (tours, places, lodges, articles) always show the
 * photo, name and price of the post itself.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Blocks
{
    /** Added sections on one page. More are refused with a message. */
    private const MAX    = 200;
    private const LEVELS = ['' => 'Not set', '4' => 'Excellent', '3' => 'Very good', '2' => 'Good', '1' => 'Quiet'];
    private const ICONS  = [
        'check' => ['Tick', 'M5 12.5l4.5 4.5L19 7.5'],
        'calendar' => ['Calendar', 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4'],
        'clock' => ['Clock', 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18M12 7v5l3 2'],
        'pin' => ['Place', 'M12 21s-7-6-7-11a7 7 0 0 1 14 0c0 5-7 11-7 11zM12 7.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5'],
        'route' => ['Route', 'M6 17a2 2 0 1 0 0 4 2 2 0 0 0 0-4M18 3a2 2 0 1 0 0 4 2 2 0 0 0 0-4M8 19h7a3.5 3.5 0 0 0 0-7H9a3.5 3.5 0 0 1 0-7h7'],
        'bed' => ['Bed', 'M3 18v-5h18v5M3 13V6M21 18v2M3 18v2M6 13v-3h6v3M12 10h5a3 3 0 0 1 3 3'],
        'tent' => ['Tent', 'M3 20 12 4l9 16zM12 4v16M9 20l3-6 3 6'],
        'people' => ['People', 'M9 5a3 3 0 1 0 0 6 3 3 0 0 0 0-6M3 20c0-4 2.5-6 6-6s6 2 6 6M16 6a2.6 2.6 0 1 1 0 5.2M17 14c2.700 .4 4 2.300 4 5'],
        'car' => ['Vehicle', 'M3 16v-4l3-1 2-5h9l2 5 2 1v4zM7 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4M17 14a2 2 0 1 0 0 4 2 2 0 0 0 0-4M8 11h10'],
        'food' => ['Meals', 'M7 3v8M5 3v5a2 2 0 0 0 4 0V3M7 11v10M17 3c-2 1-3 4-3 7h3M17 3v18'],
        'price' => ['Price', 'M4 4h8l8 8-8 8-8-8zM8 7a1 1 0 1 0 0 2 1 1 0 0 0 0-2'],
        'shield' => ['Shield', 'M12 3l8 3v6c0 5-3.500 7.500-8 9-4.500-1.500-8-4-8-9V6zM9 12l2 2 4-4'],
        'leaf' => ['Nature', 'M5 19c0-9 5-14 15-14 0 10-5 14-12 14M5 21c1-5 4-8 9-10'],
        'camera' => ['Camera', 'M4 8h4l1.500-3h5L16 8h4v11H4zM12 10a3.500 3.500 0 1 0 0 7 3.500 3.500 0 0 0 0-7'],
        'heart' => ['Heart', 'M12 20s-8-5-8-11a4.500 4.500 0 0 1 8-2.500A4.500 4.500 0 0 1 20 9c0 6-8 11-8 11z'],
        'phone' => ['Phone', 'M6 3h4l2 5-2.500 1.500a11 11 0 0 0 5 5L16 12l5 2v4a3 3 0 0 1-3 3C10 21 3 14 3 6a3 3 0 0 1 3-3'],
    ];
    private const WHATSAPP = 'M3 21l1.65 -3.8a9 9 0 1 1 3.4 2.9l-5.05 .9M9 10a.5 .5 0 0 0 1 0v-1a.5 .5 0 0 0 -1 0v1a5 5 0 0 0 5 5h1a.5 .5 0 0 0 0 -1h-1a.5 .5 0 0 0 0 1';
    /** Live cards: section => [post type, the line above the name, the line under it]. */
    private const LIVE = [
        'trips'  => ['safari_package', 'duration', 'price'],
        'places' => ['destination', 'destination_region', 'destination_subtitle'],
        'stays'  => ['accommodation', 'accommodation_level', 'accommodation_location'],
        'posts'  => ['post', 'date', 'excerpt'],
    ];

    /** Content type and card lines of a section that shows the site's own posts: [type, small line, line]. */
    private static function source(string $name): ?array
    {
        return self::LIVE[$name] ?? (str_starts_with($name, 'own_') ? [substr($name, 4), '', $name === 'own_product' ? 'shop_price' : 'excerpt'] : null);
    }

    /** A section with cards of one of those types that has hardly any posts: not offered, but kept where it is used. */
    public static function few(string $name): bool
    {
        return str_starts_with($name, 'own_') && post_type_exists(substr($name, 4)) && (int) wp_count_posts(substr($name, 4))->publish < 2;
    }

    /** Content types of this site that have no section above: projects, services, team, products... */
    private static function others(): array
    {
        $out = [];
        foreach (get_post_types(['public' => true], 'objects') as $t) {
            if (! in_array($t->name, array_merge(['page', 'attachment', 'elementor_library', 'e-floating-buttons', 'testimonial'], array_column(self::LIVE, 0)), true) && is_post_type_viewable($t)) {
                $out[$t->name] = html_entity_decode((string) $t->labels->name, ENT_QUOTES, 'UTF-8');
            }
        }
        return $out;
    }

    /** Widgets stay as their shortcode. */
    public static bool $plain = false;
    private static bool $edit = false;
    private static string $uid = '';
    private static bool $h1 = false;

    private static function some(string $type, int $n): array
    {
        $ids = get_posts(['post_type' => $type, 'post_status' => 'publish', 'numberposts' => $n * 4, 'fields' => 'ids', 'meta_key' => '_thumbnail_id', 'suppress_filters' => true]);
        return array_slice(array_map('intval', array_values(array_filter($ids, 'has_post_thumbnail'))), 0, $n);
    }

    /** All sections this site can use: name => ['label', 'group', 'sub', 'start']. */
    public static function types(): array
    {
        static $types = null;
        if ($types !== null) {
            return $types;
        }
        $bg    = ['bg' => ['type' => 'select', 'label' => 'Background', 'choices' => ['white' => 'Plain', 'soft' => 'Soft', 'dark' => 'Dark'], 'swatch' => true, 'default' => 'white', 'style' => true]];
        $head  = ['title' => ['type' => 'text', 'label' => 'Heading'], 'intro' => ['type' => 'textarea', 'label' => 'Text under the heading (optional)', 'rows' => 2]];
        $icon  = ['type' => 'icon', 'label' => 'Icon', 'default' => 'check'];
        $text  = static fn(string $label): array => ['type' => 'text', 'label' => $label];
        $area  = static fn(string $label, int $rows = 2): array => ['type' => 'textarea', 'label' => $label, 'rows' => $rows];
        $link  = static fn(string $label): array => ['type' => 'link', 'label' => $label];
        $photo = static fn(string $label): array => ['type' => 'image', 'label' => $label];
        $list  = static fn(string $label, string $button, int $max, array $sub): array => ['type' => 'repeater', 'label' => $label, 'button' => $button, 'min' => 1, 'max' => $max, 'sub' => $sub];
        $side  = static fn(array $c, string $d, string $label): array => ['type' => 'select', 'label' => $label, 'choices' => $c, 'default' => $d, 'style' => true];
        $w     = 'Write your own words here. One or two short, true sentences are enough.';
        $three = static fn(array $row): array => [$row, $row, $row];
        $lines = static fn(string ...$t): array => array_map(static fn($x) => ['t' => $x], $t);
        $ask   = ['title' => 'Plan my trip', 'url' => '@contact', 'target' => ''];
        $month = [];
        for ($i = 1; $i <= 12; $i++) {
            $month['m' . $i] = ['type' => 'select', 'label' => date_i18n('F', gmmktime(12, 0, 0, $i, 15, 2026)), 'choices' => self::LEVELS, 'default' => '', 'half' => true];
        }

        $t = [
            'hero' => ['label' => 'Top of a page', 'group' => 'Basic', 'sub' => [
                'look'  => $side(['photo' => 'Wide photo', 'split' => 'Half photo', 'plain' => 'Words only'], 'photo', 'Look'),
                'title' => $text('Page title'), 'intro' => $area('Text under the title'), 'image' => $photo('Photo'), 'btn1' => $link('Button'), 'btn2' => $link('Second button (optional)'),
            ], 'start' => ['title' => 'Write the page title', 'intro' => $w, 'image' => '@photo0', 'btn1' => $ask]],
            'text_photo' => ['label' => 'Text and photo', 'group' => 'Basic', 'sub' => $bg + ['side' => $side(['left' => 'Left', 'right' => 'Right', 'none' => 'No photo'], 'left', 'Photo side')] + $head + [
                'text' => ['type' => 'wysiwyg', 'label' => 'Text'], 'image' => $photo('Photo'), 'btn1' => $link('Button'), 'btn2' => $link('Second button (optional)'),
            ], 'start' => ['title' => 'Write your heading here', 'text' => '<p>' . $w . '</p>', 'image' => '@photo0', 'btn1' => $ask]],
            'free' => ['label' => 'Text or embed', 'group' => 'Basic', 'sub' => $bg + $head + ['text' => ['type' => 'wysiwyg', 'label' => 'Text', 'help' => 'A video or a map: paste its address (YouTube, Vimeo, Google Maps) on a line of its own, or the embed code. Shortcodes work too, for example a real reviews widget.']], 'start' => ['title' => 'Write your heading here', 'text' => '<p>' . $w . '</p>']],
            'photos' => ['label' => 'Photo row', 'group' => 'Basic', 'sub' => $bg + $head + ['items' => $list('Photos', 'Add photo', 8, ['image' => $photo('Photo'), 'caption' => $text('Caption (optional)')])],
                'start' => ['items' => [['image' => '@photo0', 'caption' => ''], ['image' => '@photo1', 'caption' => ''], ['image' => '@photo2', 'caption' => '']]]],
            'cards' => ['label' => 'Photo links', 'group' => 'Basic', 'sub' => $bg + $head + ['items' => $list('Cards', 'Add card', 8, ['image' => $photo('Photo'), 'title' => $text('Title'), 'text' => $text('Small line (optional)'), 'link' => $link('Opens')])],
                'start' => ['title' => 'Write your heading here', 'items' => array_map(static fn($i) => ['image' => '@photo' . $i, 'title' => 'Write a short title', 'text' => '', 'link' => ['title' => 'Explore', 'url' => '@contact', 'target' => '']], [0, 1, 2])]],
            'tiles' => ['label' => 'Icon tiles', 'group' => 'Basic', 'sub' => $bg + $head + ['items' => $list('Tiles', 'Add tile', 8, ['icon' => $icon, 'title' => $text('Title'), 'text' => $area('Text')])],
                'start' => ['title' => 'Write your heading here', 'items' => array_map(static fn($i) => ['icon' => $i, 'title' => 'Write a short title', 'text' => $w], ['shield', 'people', 'leaf'])]],
            'steps' => ['label' => 'Steps', 'group' => 'Basic', 'sub' => $bg + $head + ['items' => $list('Steps', 'Add step', 8, ['title' => $text('Step'), 'text' => $area('Text')])],
                'start' => ['title' => 'How it works', 'items' => $three(['title' => 'Write a short title', 'text' => $w])]],
            'faq' => ['label' => 'Questions', 'group' => 'Basic', 'sub' => $bg + $head + ['items' => $list('Questions', 'Add question', 30, ['question' => $text('Question'), 'answer' => ['type' => 'wysiwyg', 'label' => 'Answer']])],
                'start' => ['title' => 'Questions guests ask', 'items' => $three(['question' => 'Write a question your guests often ask?', 'answer' => '<p>' . $w . '</p>'])]],
            'note' => ['label' => 'Note', 'group' => 'Basic', 'sub' => $bg + ['title' => $text('Small heading'), 'text' => $area('Note', 3), 'link' => $link('Link (optional)')], 'start' => ['bg' => 'soft', 'title' => 'Good to know', 'text' => $w]],
            'cta' => ['label' => 'Call to action', 'group' => 'Basic', 'sub' => ['title' => $text('Heading'), 'text' => $area('Text'), 'btn1' => $link('Button'), 'btn2' => $link('Second button (optional)')], 'start' => ['title' => 'Write what guests should do next', 'text' => $w, 'btn1' => $ask]],

            'ask' => ['label' => 'Enquiry form', 'group' => 'Basic', 'sub' => $bg + ['look' => $side(['split' => 'Words beside', 'center' => 'Words above'], 'split', 'Look')] + $head + [
                'image' => $photo('Photo under the words (optional)'),
                'ask'   => ['type' => 'checkbox', 'label' => 'Also ask for', 'choices' => array_map(static fn($q) => str_replace(' (optional)', '', $q[0]), Beaver_Pages_Ask::extra())],
                'send'  => $text('Words on the button'), 'small' => $text('Small line under the button (optional)'), 'thanks' => $area('What people see after sending'),
                'whatsapp' => ['type' => 'text', 'label' => 'WhatsApp number (optional)', 'help' => 'With the country code, for example +255 7... Empty = no WhatsApp button.'], 'wa_text' => $text('Words on the WhatsApp button'),
            ] + (Beaver_Pages_Ask::engine() ? [] : ['to' => ['type' => 'text', 'label' => 'Send enquiries to this email', 'help' => 'Needed before the page can be published. Every enquiry is also kept under Beaver Pages, Enquiries.']]),
                'start' => ['title' => 'Plan your trip with us', 'intro' => 'Tell us your dates, the places you have in mind and who is coming.', 'image' => '@photo0', 'ask' => array_keys(Beaver_Pages_Ask::extra()), 'send' => 'Send my message', 'small' => 'We use your details only to answer you.', 'thanks' => 'Thank you. We have your message and will write back to you.', 'whatsapp' => '@whatsapp', 'wa_text' => 'Write on WhatsApp']],

            'facts' => ['label' => 'Key facts', 'group' => 'Trips', 'sub' => $bg + ['items' => $list('Facts', 'Add fact', 6, ['icon' => $icon, 'label' => $text('Name'), 'value' => $text('Fact')])],
                'start' => ['items' => [['icon' => 'clock', 'label' => 'Length', 'value' => 'For example, 7 days'], ['icon' => 'pin', 'label' => 'Places', 'value' => 'For example, 3 parks'], ['icon' => 'bed', 'label' => 'Where you sleep', 'value' => 'For example, lodges'], ['icon' => 'route', 'label' => 'Starts and ends', 'value' => 'For example, Arusha']]]],
            'days' => ['label' => 'Day by day', 'group' => 'Trips', 'sub' => $bg + $head + (post_type_exists('safari_package') ? ['tour' => ['type' => 'relationship', 'label' => 'Take the days from a tour (optional)', 'post_type' => ['safari_package'], 'max' => 1, 'help' => 'The days of that tour are shown and stay up to date. Leave it empty to write your own days below.']] : []) + [
                'items' => $list('Your own days', 'Add a day', 30, ['day' => $text('Day'), 'title' => $text('Title'), 'text' => $area('What happens', 3), 'stay' => $text('Night at (optional)'), 'meals' => $text('Meals (optional)'), 'image' => $photo('Photo (optional)')]),
            ], 'start' => ['title' => 'Day by day', 'items' => array_map(static fn($d) => ['day' => 'Day ' . $d, 'title' => 'Write where the day goes', 'text' => 'Write what guests see and do, in two or three short sentences.', 'stay' => 'For example, the name of the lodge', 'meals' => '', 'image' => 0], [1, 2, 3])]],
            'included' => ['label' => 'What is included', 'group' => 'Trips', 'sub' => $bg + $head + [
                'yes_title' => $text('First list: heading'), 'yes' => $list('First list', 'Add a line', 16, ['t' => $text('Line')]), 'no_title' => $text('Second list: heading'), 'no' => $list('Second list', 'Add a line', 16, ['t' => $text('Line')]),
            ], 'start' => ['title' => 'What the price covers', 'yes_title' => 'Included', 'no_title' => 'Not included', 'yes' => $lines('For example, park fees', 'For example, all meals on safari', 'For example, your guide and vehicle'), 'no' => $lines('For example, flights', 'For example, visa', 'For example, travel insurance')]],
            'prices' => ['label' => 'Prices', 'group' => 'Trips', 'sub' => $bg + $head + [
                'items' => $list('Prices', 'Add a price', 12, ['name' => $text('Name'), 'note' => $text('Small line (optional)'), 'price' => $text('Price')]),
                'note'  => ['type' => 'textarea', 'label' => 'Line under the prices', 'rows' => 2, 'help' => 'Say what the price is per (person, group, night) and when it can change.'], 'btn' => $link('Button (optional)'),
            ], 'start' => ['title' => 'Prices per person', 'items' => array_map(static fn($n) => ['name' => 'For example, ' . $n . ' guests', 'note' => '', 'price' => '$0,000'], [2, 4, 6]), 'note' => 'Write what the price is per, and the months it is for.']],
            'months' => ['label' => 'Best months', 'group' => 'Trips', 'sub' => $bg + $head + $month + ['note' => $area('Line under the months (optional)')], 'start' => ['title' => 'Best months to go']],
            'trips' => ['label' => 'Tour cards', 'group' => 'From your site', 'sub' => [], 'start' => ['title' => 'Trips you can take']],
            'places' => ['label' => 'Places', 'group' => 'From your site', 'sub' => [], 'start' => ['title' => 'Places to see']],
            'stays' => ['label' => 'Lodges and camps', 'group' => 'From your site', 'sub' => [], 'start' => ['title' => 'Where you sleep']],
            'posts' => ['label' => 'Articles', 'group' => 'From your site', 'sub' => [], 'start' => ['title' => 'Worth reading']],
        ];
        foreach (self::others() as $type => $label) {
            $t['own_' . $type] = ['label' => $label, 'group' => 'From your site', 'sub' => [], 'start' => ['title' => $label]];
        }
        if (! post_type_exists('safari_package')) { // not a travel site
            unset($t['days'], $t['included'], $t['months']);
            $t['facts']['group'] = $t['prices']['group'] = 'Basic';
            $t['facts']['start']['items'] = array_map(static fn($i) => ['icon' => $i, 'label' => 'For example, opening hours', 'value' => 'Write the fact'], ['clock', 'pin', 'people', 'check']);
            $t['faq']['start']['title'] = 'Questions people ask';
            $t['prices']['start'] = ['title' => 'Prices', 'items' => array_fill(0, 3, ['name' => 'For example, the small package', 'note' => '', 'price' => '$0,000']), 'note' => 'Write what the price covers.'];
            array_walk_recursive($t, static function (&$v): void {
                $v = is_string($v) ? strtr($v, ['Plan my trip' => 'Contact us', 'Plan your trip with us' => 'Write to us', 'Tell us your dates, the places you have in mind and who is coming.' => 'Tell us what you need.', 'your guests often' => 'people often', 'what guests should do' => 'what people should do']) : $v;
            });
        }
        foreach (array_keys($t) as $name) {
            $type = (self::source($name) ?? [''])[0];
            if ($type === '') {
                continue;
            }
            if (! post_type_exists($type)) {
                unset($t[$name]);
                continue;
            }
            $t[$name]['sub'] = $bg + $head + ['ids' => ['type' => 'relationship', 'label' => $t[$name]['label'], 'post_type' => [$type], 'max' => 8, 'help' => 'Photo and words come from each one\'s own page, so they are always up to date.'], 'link' => $link('Button under the cards (optional)')];
        }
        return $types = (array) apply_filters('beaver_pages_sections', $t);
    }

    /** Start content, with this site's own posts and month levels in it. */
    public static function start(string $name, array $photos): array
    {
        $type = self::types()[$name];
        $data = [];
        foreach ($type['sub'] as $f => $def) {
            $empty    = ['link' => ['title' => '', 'url' => '', 'target' => ''], 'repeater' => [], 'relationship' => [], 'checkbox' => [], 'image' => 0][$def['type']] ?? '';
            $data[$f] = $type['start'][$f] ?? $def['default'] ?? $empty;
        }
        if (self::source($name)) {
            $data['ids'] = self::some(self::source($name)[0], $name === 'places' ? 4 : 3);
        }
        if ($name === 'months' && function_exists('alens_month_slugs') && function_exists('alens_month_data')) {
            foreach (array_values(alens_month_slugs()) as $i => $slug) {
                $lv = (int) (((array) alens_month_data($slug))['level'] ?? 0);
                $data['m' . ($i + 1)] = isset(self::LEVELS[(string) $lv]) ? (string) $lv : '';
            }
        }
        $ask = self::contact();
        array_walk_recursive($data, static function (&$v) use ($photos, $ask): void {
            if ($v === '@contact') {
                $v = $ask;
            } elseif ($v === '@whatsapp') {
                $v = Beaver_Pages_Ask::whatsapp();
            } elseif (is_string($v) && preg_match('/^@photo(\d)$/', $v, $m)) {
                $v = $photos ? (int) $photos[(int) $m[1] % count($photos)] : 0;
            }
        });
        return $data;
    }

    /** The site's enquiry or contact page. */
    public static function contact(): string
    {
        static $url = null;
        if ($url === null) {
            $url = home_url('/');
            foreach (['inquire', 'enquire', 'inquiry', 'enquiry', 'plan-your-safari', 'contact', 'contact-us', 'get-involved', 'request-a-quote'] as $slug) {
                $p = get_page_by_path($slug);
                if ($p && $p->post_status === 'publish') {
                    $url = (string) get_permalink($p);
                    break;
                }
            }
        }
        return $url;
    }

    /**
     * $kept gives the sections that are stored: uid => section. One whose type is not there now (its plugin or theme is switched
     * off for a while) stays as it was stored, whatever was sent: it shows again when the type is back.
     */
    public static function clean(array $blocks, ?callable $kept = null): array
    {
        $out  = [];
        $seen = [];
        if (count($blocks) > self::MAX) {
            Beaver_Pages_Store::$cut = 'A page can hold ' . self::MAX . ' added sections; here are ' . count($blocks) . '. Nothing was saved. Delete some first, or make a second page.';
        }
        foreach (array_slice($blocks, 0, self::MAX) as $b) {
            $uid  = is_array($b) ? (string) preg_replace('/[^A-Za-z0-9_-]/', '', is_scalar($b['uid'] ?? null) ? (string) $b['uid'] : '') : '';
            $type = self::types()[is_array($b) && is_scalar($b['type'] ?? null) ? (string) $b['type'] : ''] ?? null;
            if ($uid === '' || isset($seen[$uid])) {
                continue;
            }
            if (! $type) {
                $old = $kept ? ($kept()[$uid] ?? null) : null;
                if ($old && is_scalar($b['type'] ?? null) && (string) $old['type'] === (string) $b['type']) {
                    $seen[$uid] = true;
                    $out[]      = ['uid' => $uid, 'type' => (string) $old['type'], 'data' => $old['data']];
                }
                continue;
            }
            $seen[$uid] = true;
            $data = [];
            foreach ($type['sub'] as $f => $def) {
                $data[$f] = Beaver_Pages_Engine::clean_value($def, Beaver_Pages_Embed::store($b['data'][$f] ?? null));
            }
            $out[] = ['uid' => $uid, 'type' => (string) $b['type'], 'data' => $data];
        }
        return $out;
    }

    /* ---------------------------------------------------------------- *
     * Printing
     * ---------------------------------------------------------------- */

    /** A text of the section, with its mark in the editor. */
    private static function t(array $a, string $k, string $at = ''): string
    {
        $v = trim(is_scalar($a[$k] ?? '') ? (string) ($a[$k] ?? '') : '');
        if ($v === '') {
            return '';
        }
        return self::$edit ? Beaver_Pages_Page::wrap('b:' . self::$uid . '.' . $at . $k, esc_html($v)) : esc_html($v);
    }

    private static function html(array $a, string $k, string $at = ''): string
    {
        $v = trim((string) ($a[$k] ?? ''));
        if ($v === '') {
            return '';
        }
        [$v, $held] = Beaver_Pages_Embed::hold($v, self::$plain, self::$edit);
        $short = (bool) preg_match('/\[[a-z]/i', $v);
        $out   = wp_kses_post(wpautop($v));
        $out   = $short && ! self::$plain ? do_shortcode($out) : $out;
        $out   = Beaver_Pages_Embed::put($out, $held);
        return '<div class="bpx-prose"' . (self::$edit ? ($short || $held ? ' data-bp-p' : ' data-bp-html') . '="' . esc_attr('b:' . self::$uid . '.' . $at . $k) . '"' : '') . '>' . $out . '</div>';
    }

    private static function btn(array $a, string $k, string $class = 'bpx-btn', string $at = ''): string
    {
        $l = is_array($a[$k] ?? null) ? $a[$k] : [];
        if (($l['url'] ?? '') === '' || ($l['title'] ?? '') === '') {
            return '';
        }
        return '<a class="' . $class . '" href="' . esc_url($l['url']) . '"' . (! empty($l['target']) ? ' target="_blank" rel="noopener"' : '') . '>' . self::t($l, 'title', $at . $k . '.') . '</a>';
    }

    private static function img(array $a, string $k, string $sizes, string $at = '', bool $first = false): string
    {
        $id = (int) ($a[$k] ?? 0);
        if ($id < 1) {
            return '';
        }
        $at = self::$edit ? ['data-bp-photo' => 'b:' . self::$uid . '.' . $at . $k] : [];
        return wp_get_attachment_image($id, $first ? '2048x2048' : 'large', false, ['sizes' => $sizes, 'loading' => $first ? 'eager' : 'lazy'] + ($first ? ['fetchpriority' => 'high'] : []) + $at);
    }

    /** A name from ICONS, or one of the library (assets/icons.json) with its own drawing: 'tent|M3 20...'. */
    public static function icon(string $name): string
    {
        if ($name === 'none') {
            return '';
        }
        $own = explode('|', $name, 2)[1] ?? '';
        return '<svg class="bpx-ic" viewBox="0 0 24 24" aria-hidden="true"><path d="' . ($own !== '' ? esc_attr($own) : (self::ICONS[$name] ?? self::ICONS['check'])[1]) . '"/></svg>';
    }

    /** For the editor: name => [label, drawing]. */
    public static function icons(): array
    {
        return self::ICONS;
    }

    private static function rows(array $d, string $k): array
    {
        return is_array($d[$k] ?? null) ? array_filter($d[$k], 'is_array') : [];
    }

    private static function head(array $d, string $tag = 'h2'): string
    {
        $t = self::t($d, 'title');
        $i = self::t($d, 'intro');
        return $t . $i === '' ? '' : '<div class="bpx-head">' . ($t !== '' ? "<$tag class=\"bpx-h\">$t</$tag>" : '') . ($i !== '' ? "<p>$i</p>" : '') . '</div>';
    }

    /** One section ('' = nothing to show yet). */
    public static function render(array $b, bool $edit = false): string
    {
        $type = self::types()[$b['type'] ?? ''] ?? null;
        if (! $type) {
            return '';
        }
        self::$edit = $edit;
        self::$uid  = (string) $b['uid'];
        $d  = (array) $b['data'];
        $bg = in_array($d['bg'] ?? '', ['soft', 'dark'], true) ? $d['bg'] : 'white';
        $in = isset($type['render']) ? (string) call_user_func($type['render'], $d) : self::body((string) $b['type'], $d);
        if ($in === '') {
            return '';
        }
        $more = $b['type'] === 'hero' ? ' bpx--look-' . (empty($d['image']) ? 'plain' : sanitize_html_class((string) $d['look'])) : '';
        return '<div class="bpx bpx--' . sanitize_html_class((string) $b['type']) . ' bpx--' . $bg . $more . '">' . $in . '</div>'; // not a <section>: themes give those rules of their own
    }

    private static function body(string $type, array $d): string
    {
        $box  = static fn(string $s, string $class = ''): string => $s === '' ? '' : '<div class="bpx-in' . $class . '">' . $s . '</div>';
        $grid = static fn(string $tag, string $class, array $list): string => $list ? "<$tag class=\"bpx-grid $class\" style=\"--n:" . count($list) . '" data-n="' . count($list) . '">' . implode('', $list) . "</$tag>" : '';
        $btns = static fn(string $s): string => $s === '' ? '' : '<p class="bpx-btns">' . $s . '</p>';
        switch ($type) {
            case 'hero':
                $look = (string) ($d['look'] ?? 'photo');
                $top  = ! self::$h1 && Beaver_Pages_Store::is_new_kind(Beaver_Pages_Page::current()); // one main title per page
                self::$h1 = true;
                $img  = $look === 'plain' ? '' : self::img($d, 'image', $look === 'split' ? '(max-width: 860px) 100vw, 50vw' : '100vw', '', true);
                return ($look === 'photo' ? $img : '') . $box('<div class="bpx-words">' . self::head($d, $top ? 'h1' : 'h2') . $btns(self::btn($d, 'btn1') . self::btn($d, 'btn2', 'bpx-btn bpx-btn--line')) . '</div>' . ($look === 'split' && $img !== '' ? '<figure>' . $img . '</figure>' : ''));

            case 'text_photo':
                $side = (string) ($d['side'] ?? 'left');
                $img  = $side === 'none' ? '' : self::img($d, 'image', '(max-width: 860px) 100vw, 620px');
                $in   = self::head($d) . self::html($d, 'text') . $btns(self::btn($d, 'btn1') . self::btn($d, 'btn2', 'bpx-btn bpx-btn--line'));
                return $in . $img === '' ? '' : $box(($img !== '' ? '<figure>' . $img . '</figure>' : '') . '<div class="bpx-words">' . $in . '</div>', $img !== '' ? ' bpx-half bpx-half--' . sanitize_html_class($side) : ' bpx-narrow');

            case 'free':
                return $box(self::head($d) . self::html($d, 'text'), ' bpx-narrow');

            case 'note':
                $t = self::t($d, 'text');
                return $t === '' ? '' : $box('<div class="bpx-note">' . (self::t($d, 'title') !== '' ? '<h3>' . self::t($d, 'title') . '</h3>' : '') . '<p>' . $t . '</p>' . self::btn($d, 'link', 'bpx-link') . '</div>', ' bpx-narrow');

            case 'cta':
                return $box('<h2 class="bpx-h">' . self::t($d, 'title') . '</h2>' . (self::t($d, 'text') !== '' ? '<p>' . self::t($d, 'text') . '</p>' : '') . $btns(self::btn($d, 'btn1') . self::btn($d, 'btn2', 'bpx-btn bpx-btn--line')));

            case 'ask':
                $chat = Beaver_Pages_Ask::chat((string) ($d['whatsapp'] ?? ''), 'Hello, I am writing from this page: ' . html_entity_decode(get_the_title(Beaver_Pages_Page::current()), ENT_QUOTES, 'UTF-8'));
                $chat = $chat !== '' && self::t($d, 'wa_text') !== '' ? $btns('<a class="bpx-btn bpx-btn--line" href="' . esc_url($chat) . '" target="_blank" rel="noopener"><svg class="bpx-ic" viewBox="0 0 24 24" aria-hidden="true"><path d="' . self::WHATSAPP . '"/></svg>' . self::t($d, 'wa_text') . '</a>') : '';
                if (self::$plain) { // the copy in the page's own text: a form does nothing there
                    return $box(self::head($d) . $chat);
                }
                $split = ($d['look'] ?? 'split') !== 'center';
                $img   = $split ? self::img($d, 'image', '(max-width: 860px) 100vw, 560px') : '';
                $form  = Beaver_Pages_Ask::form(self::$uid, $d, self::t($d, 'send') ?: 'Send', self::t($d, 'small'));
                return $split ? $box('<div class="bpx-words">' . self::head($d) . $chat . ($img !== '' ? '<figure>' . $img . '</figure>' : '') . '</div>' . $form, ' bpx-ask') : $box(self::head($d) . $form . $chat, ' bpx-narrow');

            case 'photos':
            case 'cards':
            case 'tiles':
            case 'steps':
            case 'facts':
                $out = [];
                foreach (self::rows($d, 'items') as $i => $r) {
                    $at = "items.$i.";
                    $in = '';
                    if ($type === 'photos') {
                        $img = self::img($r, 'image', '(max-width: 640px) 50vw, 400px', $at);
                        $in  = $img === '' ? '' : '<figure>' . $img . (self::t($r, 'caption') !== '' ? '<figcaption>' . self::t($r, 'caption', $at) . '</figcaption>' : '') . '</figure>';
                    } elseif ($type === 'cards') {
                        $l  = is_array($r['link'] ?? null) ? $r['link'] : [];
                        $in = self::t($r, 'title') === '' ? '' : self::card((string) ($l['url'] ?? ''), self::img($r, 'image', '(max-width: 640px) 50vw, 400px', $at), '', self::t($r, 'title', $at), self::t($r, 'text', $at), ($l['title'] ?? '') !== '' ? self::t($l, 'title', $at . 'link.') : '', ! empty($l['target']));
                    } elseif ($type === 'tiles') {
                        $in = self::t($r, 'title') . self::t($r, 'text') === '' ? '' : '<div>' . self::icon((string) ($r['icon'] ?? '')) . '<h3>' . self::t($r, 'title', $at) . '</h3><p>' . self::t($r, 'text', $at) . '</p></div>';
                    } elseif ($type === 'steps') {
                        $in = self::t($r, 'title') . self::t($r, 'text') === '' ? '' : '<li><span class="bpx-num" aria-hidden="true">' . ($i + 1) . '</span><h3>' . self::t($r, 'title', $at) . '</h3><p>' . self::t($r, 'text', $at) . '</p></li>';
                    } else {
                        $in = self::t($r, 'label') . self::t($r, 'value') === '' ? '' : '<div>' . self::icon((string) ($r['icon'] ?? '')) . '<dt>' . self::t($r, 'label', $at) . '</dt><dd>' . self::t($r, 'value', $at) . '</dd></div>';
                    }
                    $out[] = $in;
                }
                $out = array_values(array_filter($out, 'strlen'));
                $tag = ['steps' => 'ol', 'facts' => 'dl'][$type] ?? 'div';
                return $out ? $box(self::head($d) . $grid($tag, 'bpx-' . $type, $out)) : '';

            case 'faq':
                $out = '';
                foreach (self::rows($d, 'items') as $i => $r) {
                    if (self::t($r, 'question') !== '') {
                        $out .= '<details><summary>' . self::t($r, 'question', "items.$i.") . '</summary>' . self::html($r, 'answer', "items.$i.") . '</details>';
                    }
                }
                return $out === '' ? '' : $box(self::head($d) . '<div class="bpx-faq">' . $out . '</div>', ' bpx-narrow');

            case 'days':
                $tour = (int) (((array) ($d['tour'] ?? []))[0] ?? 0);
                $days = $tour ? self::tour_days($tour) : self::rows($d, 'items');
                $edit = self::$edit;
                self::$edit = $edit && ! $tour;
                $out  = '';
                foreach ($days as $i => $r) {
                    $at = "items.$i.";
                    if (self::t($r, 'title') . self::t($r, 'text') === '') {
                        continue;
                    }
                    $img  = ! empty($r['src']) ? '<img src="' . esc_url($r['src']) . '" alt="" loading="lazy">' : self::img($r, 'image', '(max-width: 860px) 100vw, 280px', $at);
                    $more = (self::t($r, 'stay') !== '' ? '<li>' . self::icon('bed') . self::t($r, 'stay', $at) . '</li>' : '') . (self::t($r, 'meals') !== '' ? '<li>' . self::icon('food') . self::t($r, 'meals', $at) . '</li>' : '');
                    $out .= '<li' . ($img !== '' ? ' class="has-photo"' : '') . '><p class="bpx-day">' . (self::t($r, 'day', $at) ?: esc_html('Day ' . ($i + 1))) . '</p><div><h3>' . self::t($r, 'title', $at) . '</h3>' . (self::t($r, 'text') !== '' ? '<p>' . self::t($r, 'text', $at) . '</p>' : '') . ($more !== '' ? "<ul>$more</ul>" : '') . '</div>' . $img . '</li>';
                }
                self::$edit = $edit;
                return $out === '' ? '' : $box(self::head($d) . '<ol class="bpx-days">' . $out . '</ol>' . ($tour ? $btns('<a class="bpx-btn bpx-btn--line" href="' . esc_url((string) get_permalink($tour)) . '">See the whole trip</a>') : ''));

            case 'included':
                $out = '';
                foreach (['yes', 'no'] as $k) {
                    $l = '';
                    foreach (self::rows($d, $k) as $i => $r) {
                        $l .= self::t($r, 't') !== '' ? '<li>' . '<svg class="bpx-ic" viewBox="0 0 24 24" aria-hidden="true"><path d="' . ($k === 'yes' ? self::ICONS['check'][1] : 'M7 7l10 10M17 7 7 17') . '"/></svg><span>' . self::t($r, 't', "$k.$i.") . '</span></li>' : '';
                    }
                    $out .= $l !== '' ? "<div class=\"bpx-incl--$k\"><h3>" . self::t($d, $k . '_title') . "</h3><ul>$l</ul></div>" : '';
                }
                return $out === '' ? '' : $box(self::head($d) . '<div class="bpx-incl">' . $out . '</div>');

            case 'prices':
                $out = '';
                foreach (self::rows($d, 'items') as $i => $r) {
                    $at   = "items.$i.";
                    $out .= self::t($r, 'name') !== '' && self::t($r, 'price') !== '' ? '<li><span><b>' . self::t($r, 'name', $at) . '</b>' . (self::t($r, 'note') !== '' ? '<small>' . self::t($r, 'note', $at) . '</small>' : '') . '</span><strong>' . self::t($r, 'price', $at) . '</strong></li>' : '';
                }
                return $out === '' ? '' : $box(self::head($d) . '<ul class="bpx-prices">' . $out . '</ul>' . (self::t($d, 'note') !== '' ? '<p class="bpx-foot">' . self::t($d, 'note') . '</p>' : '') . $btns(self::btn($d, 'btn')), ' bpx-narrow');

            case 'months':
                $out = '';
                $any = false;
                for ($i = 1; $i <= 12; $i++) {
                    $l    = (string) ($d['m' . $i] ?? '');
                    $any  = $any || $l !== '';
                    $out .= '<li class="is-l' . (int) $l . '"><b>' . esc_html(date_i18n('M', gmmktime(12, 0, 0, $i, 15, 2026))) . '</b><span>' . ($l !== '' ? esc_html(self::LEVELS[$l] ?? '') : '&ndash;') . '</span></li>';
                }
                return $any ? $box(self::head($d) . '<ol class="bpx-months">' . $out . '</ol>' . (self::t($d, 'note') !== '' ? '<p class="bpx-foot">' . self::t($d, 'note') . '</p>' : '')) : '';
        }
        if (self::source($type)) {
            $out = array_values(array_filter(array_map(static fn($id) => self::live($type, (int) $id), (array) ($d['ids'] ?? [])), 'strlen'));
            return $out ? $box(self::head($d) . $grid('div', 'bpx-cards', $out) . $btns(self::btn($d, 'link', 'bpx-btn bpx-btn--line'))) : '';
        }
        return '';
    }

    /** One card: photo, small line, name, line, word. All arguments but the address are ready markup. */
    private static function card(string $url, string $img, string $small, string $name, string $line, string $word, bool $new = false): string
    {
        $tag = $url !== '' ? 'a' : 'div';
        return "<$tag class=\"bpx-card\"" . ($url !== '' ? ' href="' . esc_url($url) . '"' . ($new ? ' target="_blank" rel="noopener"' : '') : '') . '><span class="bpx-card__ph">' . $img . '</span><span class="bpx-card__b">'
            . ($small !== '' ? "<small>$small</small>" : '') . "<b>$name</b>" . ($line !== '' ? "<span>$line</span>" : '') . ($word !== '' ? "<em>$word</em>" : '') . "</span></$tag>";
    }

    /** Everybody may read it: on the site and without a password. */
    private static function open(int $id): bool
    {
        return get_post_status($id) === 'publish' && (string) get_post_field('post_password', $id, 'raw') === '';
    }

    /** Card of one of the site's own tours, places, lodges or articles. */
    private static function live(string $type, int $id): string
    {
        [$pt, $a, $b] = self::source($type);
        if ($id < 1 || get_post_type($id) !== $pt || ! self::open($id) || (metadata_exists('post', $id, 'show_tour') && (string) get_post_meta($id, 'show_tour', true) === '0')) {
            return '';
        }
        $line = static function (string $k) use ($id): string {
            $m = static fn(string $x): string => trim(is_scalar($v = get_post_meta($id, $x, true)) ? (string) $v : '');
            switch ($k) {
                case 'duration':
                    $n = (int) $m('duration_days');
                    return $m('duration_label') ?: ($n ? $n . ($n === 1 ? ' day' : ' days') : '');
                case 'price':
                    $p = (float) $m('from_price');
                    return $p > 0 && $m('show_price') !== '0' ? 'From $' . number_format_i18n($p) . ' per person' : '';
                case '':
                    return '';
                case 'shop_price':
                    $p = function_exists('wc_get_product') ? wc_get_product($id) : null;
                    return $p ? html_entity_decode(wp_strip_all_tags((string) $p->get_price_html()), ENT_QUOTES, 'UTF-8') : '';
                case 'date':
                    return (string) get_the_date('', $id);
                case 'excerpt':
                    return wp_trim_words(html_entity_decode(wp_strip_all_tags(get_the_excerpt($id)), ENT_QUOTES, 'UTF-8'), 16, '...');
                case 'accommodation_level':
                    return (string) preg_replace('/^.*\((.*)\).*$/', '$1', $m($k));
                default:
                    return $m($k);
            }
        };
        return self::card((string) get_permalink($id), get_the_post_thumbnail($id, 'medium_large', ['alt' => '', 'loading' => 'lazy', 'sizes' => '(max-width: 640px) 50vw, 400px']), esc_html($line($a)), esc_html(html_entity_decode(get_the_title($id), ENT_QUOTES, 'UTF-8')), esc_html($line($b)), '');
    }

    /** Days of a tour (att-core itinerary) in the shape of the "own days" list. */
    private static function tour_days(int $id): array
    {
        $out = [];
        foreach ($id > 0 && self::open($id) && function_exists('get_field') ? (array) get_field('itinerary_days', $id) : [] as $i => $d) {
            if (! is_array($d) || trim((string) ($d['day_title'] ?? '')) === '') {
                continue;
            }
            $dec   = static fn($v): string => html_entity_decode(wp_strip_all_tags(is_scalar($v) ? (string) $v : ''), ENT_QUOTES, 'UTF-8');
            $stay  = $d['accommodation_post'] ?? 0;
            $out[] = [
                'day'   => 'Day ' . ($i + 1),
                'title' => $dec($d['day_title']),
                'text'  => wp_trim_words($dec($d['day_description'] ?? ''), 60, '...'),
                'stay'  => trim($dec($d['accommodation_text'] ?? '')) ?: ($stay ? $dec(get_the_title($stay)) : ''),
                'meals' => ucfirst(implode(', ', array_filter((array) ($d['meals'] ?? []), 'is_string'))),
                'src'   => function_exists('att_get_itinerary_day_image') ? (string) att_get_itinerary_day_image($id, $d, 'medium_large') : '',
            ];
        }
        return $out;
    }
}
