<?php
/**
 * The styles of the added sections, written into the page itself: only the rules this page uses. A visitor downloads no
 * extra file. The editor gets the whole assets/sections.css, because any section can be added there.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Css
{
    /** Printed in the <head>; finish() puts the styles here when the whole page is known. */
    public const SPOT = '<!--beaver-pages-css-->';

    public static function finish(string $html): string
    {
        $at = strpos($html, self::SPOT);
        if ($at === false) {
            return $html;
        }
        $from = strpos($html, '<div class="bpx ', $at);
        $css  = '';
        if ($from !== false) {
            preg_match_all('/\sclass="([^"]*)"/', substr($html, $from), $m);
            $all = (string) file_get_contents(BEAVER_PAGES_DIR . '/assets/sections.css');
            $css = '<style id="bpx-css">' . (self::used($all, array_flip(preg_split('/\s+/', implode(' ', $m[1])))) ?: $all) . Beaver_Pages_Look::css() . '</style>';
        }
        return substr_replace($html, $css, $at, strlen(self::SPOT));
    }

    /** The rules of $css that can match something on a page with these classes. */
    private static function used(string $css, array $has): string
    {
        $css = (string) preg_replace(['/\/\*.*?\*\//s', '/\s+/', '/\s*([{};,])\s*/', '/(?<=[{;])([\w-]+):\s+/'], ['', ' ', '$1', '$1:'], $css);
        $out = '';
        // A rule, or an @media with rules in it.
        preg_match_all('/([^{}]+)\{((?:[^{}]|\{[^{}]*\})*)\}/', $css, $m, PREG_SET_ORDER);
        foreach ($m as [, $head, $body]) {
            $head = trim($head);
            if ($head[0] === '@') {
                $in   = self::used($body, $has);
                $out .= $in === '' ? '' : $head . '{' . $in . '}';
                continue;
            }
            $keep = array_filter(self::split($head), static fn($s) => self::can($s, $has));
            $out .= $keep ? implode(',', $keep) . '{' . rtrim($body, ';') . '}' : '';
        }
        return $out;
    }

    /** Can this selector match? Every class in it must be on the page; :is() and :where() need one of their choices. */
    private static function can(string $sel, array $has): bool
    {
        $ok  = true;
        $sel = (string) preg_replace_callback('/:(not|is|where)(\((?:[^()]|(?2))*\))/', static function (array $m) use (&$ok, $has): string {
            $ok = $ok && ($m[1] === 'not' || (bool) array_filter(self::split(substr($m[2], 1, -1)), static fn($s) => self::can($s, $has)));
            return '';
        }, $sel);
        preg_match_all('/\.([a-zA-Z][\w-]*)/', $sel, $m);
        return $ok && ! array_diff_key(array_flip($m[1]), $has);
    }

    /** A selector list at its commas, not at those inside brackets. */
    private static function split(string $list): array
    {
        return preg_split('/(\((?:[^()]|(?1))*\))(*SKIP)(*FAIL)|,/', $list) ?: [$list];
    }
}
