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

    /**
     * Questions, answers and steps that the page also prints as data for Google (JSON-LD) get the changed words too, so
     * both say the same. Nothing else in that data changes: names of the company, menus and paths may hold the same words.
     * $words: coded words => new words. The rest of the data keeps every byte.
     */
    public static function questions(string $html, array $words): string
    {
        if (! $words || stripos($html, 'ld+json') === false) {
            return $html;
        }
        $same = static fn(string $s): string => strtr(Beaver_Pages_Html::plain($s), ["\u{2018}" => "'", "\u{2019}" => "'", "\u{201C}" => '"', "\u{201D}" => '"', "\u{2026}" => '...']);
        $to   = [];
        foreach ($words as $old => $new) {
            $to[$same((string) $old)] = (string) $new;
        }
        $alt = array_filter(array_map('strval', array_keys($to)), static fn($s) => mb_strlen($s) >= 12);
        usort($alt, static fn($a, $b) => strlen($b) <=> strlen($a));
        $alt = $alt ? '/(?:^|[>\n]|(?<=[.!?:])\s)\s*\K(?:' . implode('|', array_map(static fn($s) => preg_quote($s, '/'), $alt)) . ')(?=\s*(?:$|[<\n])|(?<=[.!?:])\s)/uD' : '';
        $swap = static function (string $s) use ($to, $same, $alt): string {
            $p = $same($s);
            if (isset($to[$p])) {
                return $to[$p];
            }
            // One paragraph of a longer answer.
            $t = strtr($s, ["\u{2018}" => "'", "\u{2019}" => "'", "\u{201C}" => '"', "\u{201D}" => '"', "\u{2026}" => '...']);
            $n = $alt === '' ? $t : preg_replace_callback($alt, static fn($m) => str_contains($s, '<') ? esc_html($to[$m[0]]) : $to[$m[0]], $t);
            return is_string($n) && $n !== $t ? $n : $s;
        };
        $out = preg_replace_callback('~(<script\b[^>]*\bapplication/ld\+json\b[^>]*>)(.*?)(</script>)~is', static function (array $m) use ($swap): string {
            $data = json_decode($m[2], true);
            $new  = [];
            $walk = static function ($d) use (&$walk, &$new, $swap): void {
                foreach (is_array($d) ? $d : [] as $v) {
                    $walk($v);
                }
                $type = is_array($d) ? (array) ($d['@type'] ?? []) : [];
                foreach (array_intersect(['Question', 'Answer', 'HowToStep'], $type) ? ['name', 'text'] : [] as $k) {
                    if (is_string($d[$k] ?? null) && $swap($d[$k]) !== $d[$k]) {
                        $new[$d[$k]] = $swap($d[$k]);
                    }
                }
            };
            $walk($data);
            if (! $new) {
                return $m[0];
            }
            $body = preg_replace_callback('~"(?:[^"\\\\]++|\\\\.)*+"(\s*:)?~s', static function (array $q) use ($new): string {
                $s = isset($q[1]) ? null : json_decode($q[0]); // "name": is a key, not a text
                return is_string($s) && isset($new[$s]) ? (string) wp_json_encode($new[$s], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) : $q[0];
            }, $m[2]);
            return is_string($body) && json_decode($body) !== null ? $m[1] . $body . $m[3] : $m[0];
        }, $html);
        return is_string($out) ? $out : $html;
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
