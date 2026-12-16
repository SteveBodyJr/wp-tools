<?php
/**
 * Title and description for Google (also used when the page is shared). They are two "words" of the page like any other:
 * change keys head~title and head~desc, so drafts, undo and going back work as for the rest.
 *
 * Written over whatever the theme or an SEO plugin printed. Themes of the African Travel Tour engine have own fields for
 * them (seo_meta_title, seo_meta_description): those get the same words, and when somebody changes them in wp-admin
 * later, wp-admin wins.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Head
{
    public const TITLE  = 'head~title';
    public const DESC   = 'head~desc';
    private const FIELD = [self::TITLE => 'seo_meta_title', self::DESC => 'seo_meta_description'];

    public static function clean($v): string
    {
        $v = wp_check_invalid_utf8(is_scalar($v) ? (string) $v : '');
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', wp_strip_all_tags(html_entity_decode($v, ENT_QUOTES, 'UTF-8')))), 0, 400);
    }

    /** [the page with the new words, the words it had] */
    public static function apply(string $html, array $x): array
    {
        $end = stripos($html, '</head>');
        $was = [self::TITLE => '', self::DESC => ''];
        if ($end === false) {
            return [$html, $was];
        }
        $new = [];
        foreach ($was as $k => $_) {
            $v       = $x[$k]['v'] ?? '';
            $new[$k] = is_string($v) ? self::clean($v) : '';
        }
        $titles = 0;
        $descs  = 0;
        $head   = preg_replace_callback('~(<title\b[^>]*>)(.*?)</title>~is', static function (array $m) use (&$was, &$titles, $new): string {
            if ($titles++) {
                return $m[0];
            }
            $was[self::TITLE] = self::clean($m[2]);
            return $new[self::TITLE] === '' ? $m[0] : $m[1] . esc_html($new[self::TITLE]) . '</title>';
        }, substr($html, 0, $end));
        $head = preg_replace_callback('~<meta\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>~i', static function (array $m) use (&$was, &$descs, $new): string {
            $a    = wp_kses_hair(rtrim(substr($m[0], 5, -1), '/ '), ['http', 'https']);
            $name = strtolower((string) ($a['name']['value'] ?? $a['property']['value'] ?? ''));
            $k    = ['description' => self::DESC, 'og:description' => self::DESC, 'twitter:description' => self::DESC, 'og:title' => self::TITLE, 'twitter:title' => self::TITLE][$name] ?? '';
            if ($k === '') {
                return $m[0];
            }
            if ($name === 'description' && ! $descs++) {
                $was[self::DESC] = self::clean($a['content']['value'] ?? '');
            }
            return $new[$k] === '' ? $m[0] : '<meta ' . (isset($a['property']) ? 'property' : 'name') . '="' . $name . '" content="' . esc_attr($new[$k]) . '" />';
        }, (string) $head);
        if (! is_string($head) || $head === '') { // too strange to read: left alone
            return [$html, $was];
        }
        $head .= (! $titles && $new[self::TITLE] !== '' ? '<title>' . esc_html($new[self::TITLE]) . "</title>\n" : '')
            . (! $descs && $new[self::DESC] !== '' ? '<meta name="description" content="' . esc_attr($new[self::DESC]) . "\" />\n" : '');
        return [$head . substr($html, $end), $was];
    }

    /** The theme's own field holds the title without the site name, which the theme adds itself. */
    private static function bare(string $k, string $v): string
    {
        $site = html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8');
        return $k === self::TITLE && $site !== '' ? trim((string) preg_replace('/\s*[|\x{2013}\x{2014}\x{00B7}-]\s*' . preg_quote($site, '/') . '$/iu', '', $v)) : $v;
    }

    /** What to write into the theme's own fields when these changes are published. */
    public static function fields(array $x): array
    {
        $out = [];
        if (function_exists('att_theme_seo_description')) {
            foreach (self::FIELD as $k => $meta) {
                if (isset($x[$k])) {
                    $v          = self::bare($k, self::clean($x[$k]['v'] ?? ''));
                    $out[$meta] = $v === '' ? null : $v;
                }
            }
        }
        return $out;
    }

    /** Saved changes without the ones that were changed in wp-admin afterwards. */
    public static function current(array $x, int $post_id): array
    {
        if ((isset($x[self::TITLE]) || isset($x[self::DESC])) && function_exists('att_theme_seo_description')) {
            foreach (self::FIELD as $k => $meta) {
                if (isset($x[$k]) && (string) get_post_meta($post_id, $meta, true) !== self::bare($k, self::clean($x[$k]['v']))) {
                    unset($x[$k]);
                }
            }
        }
        return $x;
    }
}
