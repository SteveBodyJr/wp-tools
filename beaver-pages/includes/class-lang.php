<?php
/**
 * Sites in several languages (Beaver Press, TranslatePress): which words have no translation yet, asked before a publish.
 * With "only complete pages" in Beaver Press, one text without a translation shows the whole page in the first language.
 *
 * Only reads the translations. Other translation plugins: the filters beaver_pages_languages and beaver_pages_untranslated.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Lang
{
    /** More than one page ever holds; the rest is not looked up. */
    private const MAX = 1500;

    private static function part(string $name)
    {
        return class_exists('TRP_Translate_Press') ? TRP_Translate_Press::get_trp_instance()->get_component($name) : null;
    }

    /** [code of the site's first language, codes of the others that visitors can choose]. */
    private static function codes(): array
    {
        $s = self::part('settings') ? (array) self::part('settings')->get_settings() : [];
        $own = (string) ($s['default-language'] ?? '');
        return [$own, array_values(array_diff(array_filter((array) ($s['publish-languages'] ?? []), 'is_string'), [$own]))];
    }

    /** For the editor: own => name, others => names, whole => one missing text shows the whole page in the first language,
     *  itself => new words are translated by themselves. Null = a site in one language. */
    public static function info(): ?array
    {
        [$own, $others] = self::codes();
        $names = $others ? (array) self::part('languages')->get_language_names(array_merge([$own], $others), 'english_name') : [];
        $info  = $others ? [
            'own'    => (string) ($names[$own] ?? $own),
            'others' => array_map(static fn($c) => (string) ($names[$c] ?? $c), $others),
            'whole'  => class_exists('BP_Complete') && BP_Complete::enabled(),
            'itself' => class_exists('BP_Auto') && BP_Auto::enabled() && class_exists('BP_Run') && BP_Run::blocker() === '' && ! array_diff($others, BP_Auto::started_languages()),
        ] : null;
        return apply_filters('beaver_pages_languages', $info);
    }

    /** The ways a theme or WordPress may have written the same words in the page. */
    private static function forms(string $t): array
    {
        $typo = ["\u{2018}" => '&#8216;', "\u{2019}" => '&#8217;', "\u{201C}" => '&#8220;', "\u{201D}" => '&#8221;', "\u{2013}" => '&#8211;', "\u{2014}" => '&#8212;', "\u{2026}" => '&#8230;'];
        $name = ["\u{2018}" => '&lsquo;', "\u{2019}" => '&rsquo;', "\u{201C}" => '&ldquo;', "\u{201D}" => '&rdquo;', "\u{2013}" => '&ndash;', "\u{2014}" => '&mdash;', "\u{2026}" => '&hellip;', "\u{00A9}" => '&copy;', "\u{00AE}" => '&reg;', "\u{2122}" => '&trade;'];
        $out  = [];
        foreach ([$t, esc_html($t), str_replace('&', '&amp;', $t), str_replace('&', '&#038;', $t), str_replace('&#039;', "'", esc_html($t))] as $f) {
            array_push($out, $f, strtr($f, $typo), strtr($f, $name));
        }
        return array_values(array_unique($out));
    }

    /** Words that need no translation: numbers, addresses. The same rule as Beaver Press. */
    private static function needs(string $t): bool
    {
        return class_exists('BP_Complete') && method_exists('BP_Complete', 'needs_translation') ? (bool) BP_Complete::needs_translation($t)
            : (bool) preg_match('/\p{L}{2}/u', $t) && ! is_email($t) && ! filter_var($t, FILTER_VALIDATE_URL);
    }

    /** Texts without a translation: [[text, [names of the languages]], ...]. */
    public static function missing(array $texts): array
    {
        global $wpdb;
        $want = [];
        foreach (array_slice($texts, 0, self::MAX) as $t) {
            $t = is_string($t) ? Beaver_Pages_Html::plain(wp_check_invalid_utf8($t)) : '';
            if ($t !== '' && strlen($t) < 20000 && self::needs($t)) {
                $want[$t] = [];
            }
        }
        [$own, $others] = self::codes();
        if ($want && $others) {
            $names = (array) self::part('languages')->get_language_names($others, 'english_name');
            $forms = array_merge(...array_map([self::class, 'forms'], array_map('strval', array_keys($want))));
            foreach ($others as $code) {
                $table = (string) self::part('query')->get_table_name($code, $own);
                $have  = [];
                if (preg_match('/^\w+$/D', $table) && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
                    foreach (array_chunk($forms, 200) as $some) {
                        $in = implode(',', array_fill(0, count($some), '%s'));
                        foreach ((array) $wpdb->get_col($wpdb->prepare("SELECT original FROM `$table` WHERE status <> 0 AND translated <> '' AND original IN ($in)", ...$some)) as $o) { // phpcs:ignore WordPress.DB -- name checked above, placeholders
                            $have[Beaver_Pages_Html::plain((string) $o)] = true; // MySQL sees "Trip" and "trip" as equal: compared again here
                        }
                    }
                }
                foreach ($want as $t => $_) {
                    if (! isset($have[(string) $t])) {
                        $want[$t][] = (string) ($names[$code] ?? $code);
                    }
                }
            }
        }
        $out = [];
        foreach (array_filter($want) as $t => $l) {
            $out[] = [(string) $t, $l];
        }
        return (array) apply_filters('beaver_pages_untranslated', $out, array_map('strval', array_keys($want)));
    }
}
