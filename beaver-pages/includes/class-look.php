<?php
/**
 * The look of this site: fonts, colours, button, spacing. Measured by the editor on the site's own pages (assets/look.js)
 * and given to the added sections as CSS variables, so one stylesheet fits every site.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Look
{
    public const OPTION = 'beaver_pages_look';
    private const NAMES = ['h-font', 'h-size', 'h-weight', 'h-color', 'h-case', 'h-space', 'h-line', 'h3-size', 'h3-weight', 't-font', 't-size', 't-color', 't-line', 'width', 'pad', 'soft', 'dark', 'accent', 'on-accent', 'b-radius', 'b-pad', 'b-font', 'b-size', 'b-weight', 'b-case', 'b-space', 'b-dark', 'on-b-dark', 'radius', 'line'];

    public static function get(): array
    {
        $l = get_option(self::OPTION, []);
        return (array) apply_filters('beaver_pages_look', is_array($l) ? $l : []);
    }

    public static function save($look): array
    {
        $out = [];
        foreach (self::NAMES as $n) {
            $v = is_array($look) && is_scalar($look[$n] ?? null) ? trim((string) $look[$n]) : '';
            if ($v !== '' && strlen($v) < 200 && preg_match('/^(?:[\w\s.,#%-]|"[\w\s.,-]*"|\'[\w\s.,-]*\'|(?:rgba?|hsla?)\([\d\s.,%\/]*\))+$/', $v)) {
                $out[$n] = $v;
            }
        }
        if ($out) { // nothing readable: the look that was there stays
            update_option(self::OPTION, $out);
        }
        return $out;
    }

    public static function css(): string
    {
        $out = '';
        foreach (self::get() as $k => $v) {
            $out .= '--bx-' . $k . ':' . $v . ';';
        }
        return $out === '' ? '' : '.bpx{' . $out . '}';
    }
}
