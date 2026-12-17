<?php
/**
 * One page as printed by the theme, with the owner's changes on it.
 *
 * Works on the finished page, so it does not matter how a theme was coded: the sections are the children of <main>.
 * Saved in one post meta (Beaver_Pages_Page::META):
 *   x:      text, photo and link changes that have no field of their own: key => ['o' => the coded words, 'v' => new value]
 *   layout: [[section key | 'add:' . uid, shown], ...]
 *   blocks: sections of this plugin: [['uid', 'type', 'data'], ...] (class-blocks.php)
 *   secs:   section key => what was in it (prints()), to find the same section again after a theme update
 * A key holds a fingerprint of the coded words: when the theme's words change later, the old change simply stops
 * applying and the new words show. Sections of one kind, and equal words in one section, are told apart by a number
 * in the key ("card-2", "...~2"). That number is only their place, so rekey() looks at what is in and around them.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Page
{
    public const META     = '_beaver_pages';
    public const TEMPLATE = 'beaver-pages';
    /** Keys of everything on the last page shown in the editor. */
    public static array $seen = [];
    /** The same page: [prints(), around()]. */
    public static array $now = [[], []];
    public const BLANK    = ['x' => [], 'layout' => null, 'blocks' => [], 'secs' => []];
    /** More than this is refused with a message (Beaver_Pages_Store::$cut), never cut off quietly. */
    private const MAX_WORDS = 3000;
    private const MAX_ROWS  = 600;

    public static function saved(int $post_id): array
    {
        $d = json_decode((string) get_post_meta($post_id, self::META, true), true);
        $d = is_array($d) ? $d : [];
        $l = static fn($v): array => is_array($v) ? array_filter($v, 'is_array') : [];
        // Only what has the right shape: damaged data never breaks a page.
        return [
            'x'      => Beaver_Pages_Head::current(array_filter($l($d['x'] ?? null), static fn($x) => array_key_exists('v', $x) && is_scalar($x['o'] ?? '')), $post_id),
            'layout' => is_array($d['layout'] ?? null) ? array_values(array_filter($l($d['layout']), static fn($r) => is_scalar($r[0] ?? null))) : null,
            'blocks' => array_values(array_filter($l($d['blocks'] ?? null), static fn($b) => is_scalar($b['uid'] ?? null) && is_scalar($b['type'] ?? null) && is_array($b['data'] ?? null))),
            'secs'   => self::clean_secs($d['secs'] ?? null),
        ];
    }

    /** Page number of the address being shown (0 = a list or archive). */
    public static function current(): int
    {
        return is_singular() && ! is_embed() ? (int) get_queried_object_id() : 0;
    }

    private static function hash(string $s): string
    {
        return substr(md5($s), 0, 9);
    }

    private static function file(string $url): string
    {
        return (string) preg_replace('/(-\d+x\d+|-scaled)?\.\w+$/', '', basename((string) strtok($url, '?')));
    }

    /** A steady name for every section: its id, label or first own class. Returns [keys, names without the number]. */
    private static function keys(Beaver_Pages_Html $doc, array $secs): array
    {
        $keys = $seen = $names = [];
        foreach ($secs as $n) {
            $name = $doc->attr($n, 'id');
            $name = $name !== '' && ! preg_match('/\d{3,}/', $name) ? $name : $doc->attr($n, 'aria-labelledby');
            if ($name === '') {
                $cls  = preg_split('/\s+/', $doc->attr($n, 'class'), -1, PREG_SPLIT_NO_EMPTY);
                $name = implode('-', array_slice($cls, 0, 3)) ?: $doc->el[$n]['tag'];
            }
            $name   = trim((string) preg_replace('/[^a-z0-9_-]+/', '-', strtolower($name)), '-') ?: 'part';
            $i      = $seen[$name] = ($seen[$name] ?? 0) + 1;
            $keys[]  = $name . ($i > 1 ? '-' . $i : '');
            $names[] = $name;
        }
        return [$keys, $names];
    }

    /* ---------------------------------------------------------------- *
     * The same section, the same words, after the theme changed
     * ---------------------------------------------------------------- */

    /** The words of an item, or the file name of its photo. */
    private static function says(array $it): string
    {
        return is_array($it['now']) ? $it['now']['title'] : ($it['kind'] === 'text' ? $it['now'] : self::file($it['now']));
    }

    /** What is in each section: key => "name|fingerprints of its first words and photos". */
    private static function prints(array $keys, array $names, array $items): array
    {
        $in = array_fill(0, count($keys), []);
        foreach ($items as $it) {
            if (count($in[$it['sec']]) < 16) {
                $in[$it['sec']][substr(md5(self::says($it)), 0, 6)] = true;
            }
        }
        $out = [];
        foreach ($keys as $i => $k) {
            $out[$k] = $names[$i] . '|' . implode('.', array_map('strval', array_keys($in[$i])));
        }
        return $out;
    }

    /** The words before and after each item, and how many equal ones its section has: item key => "before.after.number". */
    private static function around(array $items): array
    {
        $base = static fn(string $k): string => (string) preg_replace('/(~[tai][0-9a-f]{9})~\d+$/', '$1', $k);
        usort($items, static fn($a, $b) => $a['sec'] <=> $b['sec'] ?: $a['at'] <=> $b['at']);
        $n    = array_count_values(array_map(static fn($it) => $base($it['key']), $items));
        $near = static function (int $i, int $step) use ($items, $base): string {
            $me = $base($items[$i]['key']);
            for ($j = $i + $step, $left = 12; $left > 0 && isset($items[$j]) && $items[$j]['sec'] === $items[$i]['sec']; $j += $step, $left--) {
                if (in_array($items[$j]['kind'], ['text', 'link'], true) && $base($items[$j]['key']) !== $me) {
                    return substr(md5(self::says($items[$j])), 0, 6);
                }
            }
            return '';
        };
        $out = [];
        foreach ($items as $i => $it) {
            $out[$it['key']] = $near($i, -1) . '.' . $near($i, 1) . '.' . $n[$base($it['key'])];
        }
        return $out;
    }

    /** Which section of now is which of before: old key => new key ('' = it is gone). Only sections of one kind can swap. */
    private static function same(array $was, array $now): array
    {
        $kinds = static function (array $l): array {
            $out = [];
            foreach ($l as $k => $p) {
                [$name, $in] = explode('|', $p, 2) + ['', ''];
                $out[$name][(string) $k] = $in === '' ? [] : explode('.', $in);
            }
            // Words that stand in several of them ("Read more") say nothing.
            foreach ($out as $name => $secs) {
                $n = array_count_values(array_merge(...array_values($secs)));
                foreach ($secs as $k => $in) {
                    $out[$name][$k] = array_filter($in, static fn($h) => $n[$h] === 1);
                }
            }
            return $out;
        };
        $now = $kinds($now);
        $map = [];
        foreach ($kinds($was) as $name => $a) {
            $b   = $now[$name] ?? [];
            $one = count($a) === count($b);
            if ($one && count($a) === 1) {
                $map[array_key_first($a)] = (string) array_key_first($b);
                continue;
            }
            $pairs = [];
            foreach ($a as $k => $in) {
                foreach ($b as $l => $on) {
                    $hits = count(array_intersect($in, $on));
                    if ($hits) {
                        $pairs[] = [$hits, $k === $l ? 1 : 0, (string) $k, (string) $l];
                    }
                }
            }
            usort($pairs, static fn($x, $y) => $y[0] <=> $x[0] ?: $y[1] <=> $x[1]);
            $free = $b;
            foreach ($pairs as [, , $k, $l]) {
                if (! isset($map[$k]) && isset($free[$l])) {
                    $map[$k] = $l;
                    unset($free[$l]);
                }
            }
            foreach ($a as $k => $in) { // all its words are new, or it has none of its own
                $k = (string) $k;
                if (isset($map[$k])) {
                    continue;
                }
                $l = $one ? (string) array_key_first($free) : (! $in && isset($free[$k]) ? $k : '');
                $map[$k] = $l;
                unset($free[$l]);
            }
        }
        return $map;
    }

    /**
     * Saved changes with the keys the page has now. $now = prints(), $ctx = around(). What cannot be told apart any more
     * stops applying: a change that is gone can be made again, one that lands on the wrong card is not noticed.
     */
    public static function rekey(array $page, array $now, array $ctx): array
    {
        $was = $page['secs'] ?? [];
        $map = $was ? self::same($was, $now) : [];
        if (is_array($page['layout'] ?? null)) {
            $rows = [];
            foreach ($page['layout'] as $r) {
                $k = (string) $r[0];
                $k = isset($map[$k]) ? ($map[$k] !== '' ? $map[$k] : (isset($now[$k]) ? null : $k)) : $k;
                if ($k !== null) {
                    $rows[] = [$k, ! empty($r[1])];
                }
            }
            $page['layout'] = $rows;
        }
        $split  = static fn(string $k): array => preg_match('/^(.+~[tai][0-9a-f]{9})(?:~\d+)?$/', $k, $m) ? [$m[1], $k] : [$k, $k];
        $groups = [];
        foreach ($ctx as $k => $c) {
            $groups[$split((string) $k)[0]][(string) $k] = explode('.', $c) + ['', '', ''];
        }
        $out = $taken = [];
        foreach ($page['x'] ?? [] as $k => $x) {
            $k = (string) $k;
            if (str_starts_with($k, 'head~')) {
                $out[$k] = $x;
                continue;
            }
            [$sec, $rest] = explode('~', $k, 2) + ['', ''];
            if (isset($map[$sec])) {
                if ($map[$sec] === '') { // its section is gone; kept for when it comes back, unless another one has its name
                    if (! isset($now[$sec])) {
                        $out[$k] = $x;
                    }
                    continue;
                }
                $k = $map[$sec] . '~' . $rest;
            }
            $group = $groups[$split($k)[0]] ?? [];
            if (! $group) { // not on the page now (words that change by themselves): kept
                $out[$k] = $x;
                continue;
            }
            if (! empty($x['c'])) {
                [$a, $b, $n] = explode('.', (string) $x['c']) + ['', '', ''];
                if (count($group) > 1 || (int) $n > 1) {
                    $only = [array_count_values(array_column($group, 0)), array_count_values(array_column($group, 1))];
                    $best = [0, 0, ''];
                    foreach ($group as $g => [$p, $q]) {
                        if (! isset($taken[$g])) {
                            $hits = ($p !== '' && $p === $a && $only[0][$p] === 1 ? 1 : 0) + ($q !== '' && $q === $b && $only[1][$q] === 1 ? 1 : 0);
                            $try  = [$hits, (string) $g === $k ? 1 : 0, (string) $g];
                            $best = $try[0] > $best[0] || ($try[0] === $best[0] && $try[1] > $best[1]) ? $try : $best;
                        }
                    }
                    if ($best[0] > 0) {
                        $k = $best[2];
                    } elseif ((int) $n !== count($group) || ! isset($group[$k])) {
                        continue; // another number of them, and nothing around it is the same
                    }
                }
            }
            if (isset($ctx[$k])) {
                $x['c']    = $ctx[$k];
                $taken[$k] = true;
            }
            $out[$k] = $x;
        }
        $page['x'] = $out;
        // Prints only where something refers to a coded section.
        $use = [];
        foreach ($page['layout'] ?? [] as $r) {
            $use[$r[0]] = true;
        }
        foreach ($out as $k => $_) {
            $use[explode('~', (string) $k, 2)[0]] = true;
        }
        $page['secs'] = array_intersect_key($now, $use) ? $now + array_intersect_key($was, $use) : array_intersect_key($was, $use);
        return $page;
    }

    /** Final order: saved rows first; sections the list does not know stand next to their neighbour; new blocks last. */
    public static function order(array $coded, array $uids, ?array $saved): array
    {
        $adds = array_map(static fn($u) => 'add:' . $u, $uids);
        $rows = [];
        foreach ($saved ?? [] as $r) {
            $k = (string) ($r[0] ?? '');
            if (! isset($rows[$k]) && (in_array($k, $coded, true) || in_array($k, $adds, true))) {
                $rows[$k] = [$k, ! empty($r[1])];
            }
        }
        $rows = array_values($rows);
        foreach ($coded as $i => $k) {
            $have = array_column($rows, 0);
            if (in_array($k, $have, true)) {
                continue;
            }
            $at = $saved === null ? count($rows) : 0;
            for ($b = $i - 1; $b >= 0; $b--) {
                $j = array_search($coded[$b], $have, true);
                if ($j !== false) {
                    $at = $j + 1;
                    break;
                }
            }
            array_splice($rows, $at, 0, [[$k, true]]);
        }
        foreach (array_diff($adds, array_column($rows, 0)) as $k) {
            $rows[] = [$k, true];
        }
        return $rows;
    }

    /* ---------------------------------------------------------------- *
     * What can be changed in the page
     * ---------------------------------------------------------------- */

    /**
     * Texts, links and photos per section. Each: ['kind', 'key', 'sec' => section no., 'now' => coded value,
     * 'at', 'end' => place in the page, 'el' => element no., 'text' => for links: place of the words].
     */
    private static function items(Beaver_Pages_Html $doc, array $secs, array $keys): array
    {
        $no  = array_flip($secs);
        $sec = [];
        foreach ($doc->el as $n => $e) {
            $sec[$n] = $no[$n] ?? ($e['up'] >= 0 ? $sec[$e['up']] : -1);
        }
        $out  = $seen = [];
        $name = static function (int $s, string $id) use (&$seen, $keys): string {
            $k = $keys[$s] . '~' . $id;
            $i = $seen[$k] = ($seen[$k] ?? 0) + 1;
            return $k . ($i > 1 ? '~' . $i : '');
        };
        $skip  = ['svg', 'option', 'script', 'style', 'noscript', 'template', 'code', 'iframe', 'textarea', 'title', 'canvas'];
        $words = []; // link element => its texts
        $texts = [];
        foreach ($doc->text as [$at, $end, $up]) {
            $s = $sec[$up] ?? -1;
            if ($s < 0) {
                continue;
            }
            $raw = substr($doc->html, $at, $end - $at);
            if (trim($raw) === '' || ! preg_match('/[\p{L}\p{N}]/u', $plain = Beaver_Pages_Html::plain($raw)) || $doc->inside($up, $skip)) {
                continue;
            }
            $lead = strlen($raw) - strlen(ltrim($raw));
            $t    = ['at' => $at + $lead, 'end' => $at + strlen(rtrim($raw)), 'up' => $up, 'sec' => $s, 'now' => $plain];
            $i    = count($texts);
            $texts[$i] = $t;
            for ($n = $up; $n >= 0 && $doc->el[$n]['tag'] !== 'main'; $n = $doc->el[$n]['up']) {
                if ($doc->el[$n]['tag'] === 'a') {
                    $words[$n][] = $i;
                    break;
                }
            }
        }
        $link = []; // text no. => link element, when it is all the link says
        foreach ($words as $n => $list) {
            if (count($list) === 1 && ! preg_match('/<(?:img|h[1-6]|p|div|picture)\b/i', substr($doc->html, $doc->el[$n]['in'], $doc->el[$n]['out'] - $doc->el[$n]['in']))) {
                $link[$list[0]] = $n;
            }
        }
        foreach ($texts as $i => $t) {
            if (isset($link[$i])) {
                $n     = $link[$i];
                $href  = $doc->attr($n, 'href');
                $out[] = ['kind' => 'link', 'key' => $name($t['sec'], 'a' . self::hash($t['now'] . '|' . (string) wp_parse_url($href, PHP_URL_PATH))), 'sec' => $t['sec'], 'now' => ['title' => $t['now'], 'url' => $href, 'target' => $doc->attr($n, 'target') === '_blank' ? '_blank' : ''], 'at' => $doc->el[$n]['at'], 'end' => $doc->el[$n]['in'], 'el' => $n, 'text' => [$t['at'], $t['end']]];
                continue;
            }
            $out[] = ['kind' => 'text', 'key' => $name($t['sec'], 't' . self::hash($t['now'])), 'sec' => $t['sec'], 'now' => $t['now'], 'at' => $t['at'], 'end' => $t['end'], 'el' => $t['up'], 'text' => [$t['at'], $t['end']]];
        }
        foreach ($doc->el as $n => $e) {
            $s = $sec[$n];
            if ($s < 0) {
                continue;
            }
            $src = '';
            if ($e['tag'] === 'img') {
                $src = $doc->attr($n, 'data-src') ?: $doc->attr($n, 'src');
                if ($src === '' || str_starts_with($src, 'data:') || preg_match('/\.svg(\?|$)/i', $src)) {
                    continue;
                }
            } elseif (stripos($e['attr'], 'background') === false || ! preg_match('/url\(\s*[\'"]?([^\'")]+\.(?:jpe?g|png|webp|avif)[^\'")]*)/i', $doc->attr($n, 'style'), $m)) {
                continue;
            } else {
                $src = $m[1];
            }
            $out[] = ['kind' => $e['tag'] === 'img' ? 'photo' : 'back', 'key' => $name($s, 'i' . self::hash(self::file($src))), 'sec' => $s, 'now' => $src, 'at' => $e['at'], 'end' => $e['in'], 'el' => $n];
        }
        return $out;
    }

    /** An opening tag with some attributes changed (null = removed). */
    private static function tag(string $tag, array $set): string
    {
        if (! preg_match('/^<[a-zA-Z0-9:-]+/', $tag, $m)) {
            return $tag;
        }
        $rest = substr($tag, strlen($m[0]));
        foreach (array_reverse(Beaver_Pages_Html::attrs($rest)) as [$name, , $at, $len]) {
            if (array_key_exists($name, $set)) {
                $rest = rtrim(substr($rest, 0, $at)) . substr($rest, $at + $len);
            }
        }
        $new = '';
        foreach ($set as $name => $value) {
            $new = $value === null ? $new : ' ' . $name . '="' . esc_attr($value) . '"' . $new;
        }
        return $m[0] . $new . $rest;
    }

    /** Places to replace in the page for one changed item. */
    private static function change(Beaver_Pages_Html $doc, array $it, $v): array
    {
        $open = substr($doc->html, $it['at'], $it['end'] - $it['at']);
        switch ($it['kind']) {
            case 'text':
                return is_string($v) ? [[$it['at'], $it['end'], esc_html($v)]] : [];
            case 'link':
                $v   = is_array($v) ? array_map('strval', array_filter($v, 'is_scalar')) + $it['now'] : $it['now'];
                if ($v['url'] !== $it['now']['url']) { // cleaned when saved; checked again here
                    $v['url'] = Beaver_Pages_Engine::clean_url($v['url']) ?: $it['now']['url'];
                }
                $out = [[$it['text'][0], $it['text'][1], esc_html($v['title'])]];
                if ($v['url'] !== $it['now']['url'] || $v['target'] !== $it['now']['target']) {
                    $out[] = [$it['at'], $it['end'], self::tag($open, ['href' => $v['url'], 'target' => $v['target'] ?: null] + ($v['target'] ? ['rel' => 'noopener'] : []))];
                }
                return $out;
            case 'photo':
                $img = (int) $v > 0 ? wp_get_attachment_image_src((int) $v, 'large') : false;
                if (! $img) {
                    return [];
                }
                $set = ['src' => $img[0], 'srcset' => wp_get_attachment_image_srcset((int) $v, 'large') ?: null, 'width' => (string) $img[1], 'height' => (string) $img[2], 'alt' => trim((string) get_post_meta((int) $v, '_wp_attachment_image_alt', true))];
                foreach (['data-src', 'data-srcset'] as $lazy) {
                    if ($doc->attr($it['el'], $lazy) !== '') {
                        $set[$lazy] = $lazy === 'data-src' ? $img[0] : null;
                    }
                }
                $out = [[$it['at'], $it['end'], self::tag($open, $set)]];
                $up  = $doc->el[$it['el']]['up'];
                foreach ($up >= 0 && $doc->el[$up]['tag'] === 'picture' ? $doc->el[$up]['kids'] : [] as $k) {
                    if ($doc->el[$k]['tag'] === 'source') {
                        $out[] = [$doc->el[$k]['at'], $doc->el[$k]['end'], ''];
                    }
                }
                return $out;
            default: // a photo behind an element
                $url = (int) $v > 0 ? (string) wp_get_attachment_image_url((int) $v, '2048x2048') : '';
                return $url !== '' ? [[$it['at'], $it['end'], self::tag($open, ['style' => str_replace($it['now'], $url, $doc->attr($it['el'], 'style'))])]] : [];
        }
    }

    /* ---------------------------------------------------------------- *
     * Printing
     * ---------------------------------------------------------------- */

    /** The page with the changes of $saved, and of $draft over them, on it. $edit: also the marks and the data the editor needs. */
    public static function render(string $html, int $post_id, array $saved, bool $edit = false, array $draft = []): string
    {
        $page = self::merge($saved, $draft);
        $f    = (array) ($draft['f'] ?? []);
        [$html, $head] = $edit || array_intersect_key($page['x'], [Beaver_Pages_Head::TITLE => 1, Beaver_Pages_Head::DESC => 1, Beaver_Pages_Head::IMAGE => 1]) ? Beaver_Pages_Head::apply($html, $page['x']) : [$html, []];
        $doc = new Beaver_Pages_Html($html);
        if (! $doc->ok()) {
            return $html;
        }
        $secs  = $doc->sections();
        if (! $secs && $doc->el[0]['tag'] !== 'main') {
            return $html; // no place for sections found
        }
        [$keys, $names] = self::keys($doc, $secs);
        $items = $edit || $page['x'] || ($page['layout'] !== null && $keys) ? self::items($doc, $secs, $keys) : [];
        $now   = $ctx = [];
        if ($items) {
            $now   = self::prints($keys, $names, $items);
            $ctx   = self::around($items);
            $old   = [$saved, $draft];
            $saved = self::rekey($saved, $now, $ctx);
            $draft = $draft ? self::rekey($draft, $now, $ctx) : [];
            $page  = self::merge($saved, $draft);
        }
        self::$seen = array_column($items, 'key');
        self::$now  = [$now, $ctx];
        $cuts  = [];
        $words = []; // changed words, for the data that Google reads
        foreach ($items as $i => $it) {
            $x = $page['x'][$it['key']] ?? null;
            if ($x !== null) {
                $cuts = array_merge($cuts, self::change($doc, $it, $x['v'] ?? null));
                $items[$i]['new'] = $x['v'] ?? null;
                $new = is_array($x['v'] ?? null) ? ($x['v']['title'] ?? '') : ($x['v'] ?? '');
                if (($it['kind'] === 'text' || $it['kind'] === 'link') && is_string($new) && $new !== '') {
                    $words[self::says($it)] = $new;
                }
            }
        }
        $data = $edit ? self::analyse($doc, $secs, $keys, $items, $post_id, $f, $cuts) : null;

        // Each section as text, with its replacements.
        usort($cuts, static fn($a, $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
        $piece = static function (int $from, int $to) use ($html, $cuts): string {
            $out = '';
            $at  = $from;
            foreach ($cuts as [$a, $b, $new]) {
                if ($a >= $at && $b <= $to) {
                    $out .= substr($html, $at, $a - $at) . $new;
                    $at   = $b;
                }
            }
            return $out . substr($html, $at, $to - $at);
        };
        $parts = [];
        $box   = $doc->el[$doc->box];
        $start = $secs ? $doc->el[$secs[0]]['at'] : $box['in'];
        $stop  = $secs ? $doc->el[end($secs)]['end'] : $box['in'];
        foreach ($secs as $i => $n) {
            $parts[$keys[$i]] = $piece($doc->el[$n]['at'], isset($secs[$i + 1]) ? $doc->el[$secs[$i + 1]]['at'] : $stop);
        }
        $blocks = [];
        foreach ($page['blocks'] as $b) {
            $blocks[$b['uid']] = $b;
        }
        $rows = self::order($keys, array_map('strval', array_keys($blocks)), $page['layout']);
        if ($keys) { // the top of a coded page always stays first
            $rows = array_values(array_filter($rows, static fn($r) => $r[0] !== $keys[0]));
            array_unshift($rows, [$keys[0], true]);
        }
        $out    = '';
        $queued = $blocks ? [wp_styles()->queue, wp_scripts()->queue] : [];
        Beaver_Pages_Store::prime(array_column($blocks, 'data'));
        foreach ($rows as [$k, $show]) {
            if (! $show) {
                continue;
            }
            $part = str_starts_with($k, 'add:') ? self::block($blocks[substr($k, 4)], $edit, $post_id) : $parts[$k];
            $out .= $edit ? '<!--bp+' . $k . '-->' . $part . '<!--bp-' . $k . '-->' : $part;
        }
        $out = substr($html, 0, $start) . $out . substr($html, $stop);
        if ($blocks) { // a widget in a section asks for its styles and scripts after the page was printed: they come at the end
            ob_start();
            wp_styles()->do_items(array_diff(wp_styles()->queue, $queued[0]));
            wp_scripts()->do_items(array_diff(wp_scripts()->queue, $queued[1]));
            $late = (string) ob_get_clean();
            $end  = strripos($out, '</body>');
            $out  = $late === '' || $end === false ? $out . $late : substr($out, 0, $end) . $late . substr($out, $end);
        }
        $out = Beaver_Pages_Head::questions($out, $words);
        if ($data === null) {
            return $out;
        }
        $data['share'] = $head[Beaver_Pages_Head::IMAGE] ?? '';
        if ($head) {
            $head[Beaver_Pages_Head::IMAGE] = $data['share'] !== '' ? self::photo_id($data['share']) : 0;
        }
        $data['layout'] = $rows;
        $data['x']      = $head + (array) $data['x'];
        $data['secs']   = (object) $now;
        $data['ctx']    = (object) array_intersect_key($ctx, $data['x']);
        // Changes that have another key than when they were saved: the editor goes on with these.
        $moved = static fn(array $a, array $b): bool => array_keys($a['x'] ?? []) !== array_keys($b['x'] ?? []) || ($a['layout'] ?? null) !== ($b['layout'] ?? null);
        foreach (['was' => [$old[0] ?? $saved, $saved], 'mine' => [$old[1] ?? $draft, $draft]] as $k => [$a, $b]) {
            if ($moved($a, $b)) {
                $data[$k] = ['x' => (object) $b['x'], 'layout' => $b['layout'] ?? null];
            }
        }
        $tail = '<script>window.BP_PAGE=' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) . ';</script><script src="' . esc_url(BEAVER_PAGES_URL . 'assets/frame.js?v=' . filemtime(BEAVER_PAGES_DIR . '/assets/frame.js')) . '"></script>';
        $end  = strripos($out, '</body>');
        return $end === false ? $out . $tail : substr($out, 0, $end) . $tail . substr($out, $end);
    }

    /**
     * The sections of a page made here as simple HTML for the page's own text: for the site search, for other plugins,
     * and for the day this plugin is switched off.
     */
    public static function copy(array $page, int $post_id): string
    {
        $blocks = array_column($page['blocks'], null, 'uid');
        $out    = '';
        Beaver_Pages_Blocks::$plain = true;
        foreach (self::order([], array_map('strval', array_keys($blocks)), $page['layout']) as [$k, $show]) {
            $out .= $show ? self::block($blocks[substr($k, 4)], false, $post_id) . "\n" : '';
        }
        Beaver_Pages_Blocks::$plain = false;
        $out = trim(wp_kses_post((string) preg_replace('~<svg\b.*?</svg>~s', '', $out)));
        return $out === '' ? '' : "<!-- wp:html -->\n" . $out . "\n<!-- /wp:html -->";
    }

    /** One added section. A widget in it that crashes takes only its own section away. */
    private static function block(array $b, bool $edit, int $post_id): string
    {
        $level = ob_get_level();
        try {
            return Beaver_Pages_Blocks::render($b, $edit);
        } catch (Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            error_log('beaver-pages: section ' . $b['type'] . ' on page ' . $post_id . ': ' . $e->getMessage());
            return '';
        }
    }

    /* ---------------------------------------------------------------- *
     * For the editor: where every word lives
     * ---------------------------------------------------------------- */

    private static function analyse(Beaver_Pages_Html $doc, array $secs, array $keys, array $items, int $post_id, array $f, array &$cuts): array
    {
        [$ftext, $fphoto, $owner] = Beaver_Pages_Engine::where($post_id, array_merge(Beaver_Pages_Engine::values($post_id), $f));
        $of = static fn(string $path): string => $owner[(string) strtok(substr($path, 2), '.')] ?? '';

        // Cards of other posts (tours, lodges, articles) show that post's own words: not edited here.
        $titles = self::titles($post_id);
        $live   = []; // [from, to]
        $cards  = []; // [from, to, address of the post, '' = reviews of guests]: cards and widgets that other plugins print
        foreach ($doc->el as $n => $e) {
            if ($e['attr'] !== '' && preg_match(self::REVIEWS, $doc->attr($n, 'class') . ' ' . $doc->attr($n, 'id') . ' ' . $doc->attr($n, 'itemtype'))) {
                $cards[] = [$e['at'], $e['end'], ''];
            }
        }
        foreach ($items as $it) {
            if ($it['kind'] === 'photo' || $it['kind'] === 'back') {
                continue;
            }
            $now = is_array($it['now']) ? $it['now']['title'] : $it['now'];
            if (! isset($titles[mb_strtolower($now)]) || isset($ftext[$now])) {
                continue;
            }
            for ($n = $it['el']; $n >= 0 && ! in_array($n, $secs, true); $n = $doc->el[$n]['up']) {
                if (in_array($doc->el[$n]['tag'], ['a', 'article', 'li'], true)) {
                    $len = strlen(Beaver_Pages_Html::plain(wp_strip_all_tags(substr($doc->html, $doc->el[$n]['in'], $doc->el[$n]['out'] - $doc->el[$n]['in']))));
                    if ($len < 1200) {
                        $live[] = [$doc->el[$n]['at'], $doc->el[$n]['end']];
                    }
                    if ($doc->el[$n]['tag'] !== 'a') {
                        break;
                    }
                }
            }
            $card = self::card($doc, $it, $titles[mb_strtolower($now)], $titles, $items, $secs);
            if ($card) {
                $cards[] = $card;
            }
        }
        $own_words = $cards ? self::own_words($post_id) : '';
        $card_of   = static function (array $it) use ($cards, $own_words): ?array {
            foreach ($cards as $c) {
                if ($it['at'] >= $c[0] && $it['end'] <= $c[1] && ! self::written_here($it, $own_words)) {
                    return $c;
                }
            }
            return null;
        };
        $is_live = static function (array $it) use ($live): bool {
            foreach ($live as [$a, $b]) {
                if ($it['at'] >= $a && $it['end'] <= $b) {
                    return true;
                }
            }
            return false;
        };

        // Words that stand in exactly one field of the page: that field. The fields then tell which part is which.
        $path  = [];
        $votes = [];
        $by    = []; // section no. | words => item numbers
        foreach ($items as $i => $it) {
            if (isset($it['new'])) {
                continue;
            }
            if ($it['kind'] === 'photo' || $it['kind'] === 'back') {
                foreach ($fphoto as $id => $paths) {
                    if (self::file((string) wp_get_attachment_url($id)) === self::file($it['now'])) {
                        $by[$it['sec'] . '|#' . $id][] = $i;
                        if (count($paths) === 1) {
                            $path[$i] = $paths[0];
                        }
                    }
                }
            } else {
                $now = is_array($it['now']) ? $it['now']['title'] : $it['now'];
                $by[$it['sec'] . '|' . $now][] = $i;
                if (count($ftext[$now] ?? []) === 1) {
                    $path[$i] = $ftext[$now][0];
                }
            }
            if (isset($path[$i]) && $of($path[$i]) !== '') {
                $votes[$it['sec']][$of($path[$i])] = ($votes[$it['sec']][$of($path[$i])] ?? 0) + 1;
            }
        }
        $top = [];
        foreach ($votes as $s => $v) {
            arsort($v);
            $top[$s] = (string) array_key_first($v);
        }
        $home = []; // engine section => the part of the page that shows most of it
        foreach ($votes as $s => $v) {
            foreach ($v as $o => $n) {
                if ($n > ($home[$o][1] ?? 0)) {
                    $home[$o] = [$s, $n];
                }
            }
        }
        foreach ($by as $group => $list) {
            [$s, $now] = explode('|', $group, 2);
            $all  = str_starts_with($now, '#') ? ($fphoto[(int) substr($now, 1)] ?? []) : ($ftext[$now] ?? []);
            $mine = array_values(array_filter($all, static fn($p) => ($home[$of($p)][0] ?? -1) === (int) $s || $of($p) === ($top[(int) $s] ?? '-')));
            if (count($all) > 1) { // the same words in several fields: in order, when it adds up
                foreach ($list as $j => $i) {
                    unset($path[$i]);
                    if (count($mine) === count($list)) {
                        $path[$i] = $mine[$j];
                    } elseif (count($mine) === 1) {
                        $path[$i] = $mine[0];
                    }
                }
            } elseif ($all && ! $mine) { // only looks like that field, which is shown somewhere else
                foreach ($list as $i) {
                    unset($path[$i]);
                }
            }
        }

        $times = []; // how often the same words stand on the page
        foreach ($items as $it) {
            if ($it['kind'] === 'text' || $it['kind'] === 'link') {
                $times[self::says($it)] = ($times[self::says($it)] ?? 0) + 1;
            }
        }
        self::find_photos(array_column(array_filter($items, static fn($it) => $it['kind'] === 'photo' || $it['kind'] === 'back'), 'now'));
        $called = [Beaver_Pages_Html::plain((string) get_post_field('post_title', $post_id, 'raw')), Beaver_Pages_Html::plain((string) get_the_title($post_id))];

        $shared  = self::shared();
        $numbers = self::numbers($post_id);
        $names  = ['h1' => 'Title', 'h2' => 'Heading', 'h3' => 'Heading', 'h4' => 'Heading', 'h5' => 'Heading', 'button' => 'Button', 'summary' => 'Question', 'li' => 'Line', 'dt' => 'Name', 'label' => 'Form label', 'figcaption' => 'Caption', 'th' => 'Table heading', 'td' => 'Table cell'];
        // own: words that stand only once on the page, so they can be changed where they are stored. name: the main heading, when it is the page's name.
        $out    = ['sections' => [], 'x' => [], 'media' => [], 'shared' => [], 'own' => [], 'name' => ''];
        foreach ($secs as $i => $n) {
            $out['sections'][$i] = ['key' => $keys[$i], 'label' => '', 'fixed' => $i === 0, 'engine' => [], 'fields' => []];
        }
        foreach ($home as $o => [$s]) {
            $out['sections'][$s]['engine'][] = $o;
        }
        foreach ($top as $s => $o) { // one group of settings can fill two parts of the page
            if ($votes[$s][$o] > 1 && ! in_array($o, $out['sections'][$s]['engine'], true)) {
                $out['sections'][$s]['engine'][] = $o;
            }
        }
        $at = []; // "from-to" => its place in $cuts, so that a very long page is not searched again for every text
        foreach ($cuts as $c => [$from, $to]) {
            $at["$from-$to"] = $c;
        }
        foreach ($items as $i => $it) {
            $sec  = &$out['sections'][$it['sec']];
            $now  = is_array($it['now']) ? $it['now']['title'] : $it['now'];
            $tag  = $doc->el[$it['el']]['tag'];
            $is_w = $it['kind'] === 'text' || $it['kind'] === 'link';
            if ($is_w && $sec['label'] === '' && preg_match('/^h[1-3]$/', self::heading($doc, $it['el']))) {
                $sec['label'] = wp_trim_words(self::heading_words($doc, $it['el']), 7, '...');
            }
            if ($is_live($it) && ! isset($path[$i]) && ! isset($it['new'])) {
                continue;
            }
            if ($cards && ! isset($path[$i]) && ! isset($it['new']) && ($card = $card_of($it))) { // a price typed here would not be the price of the trip
                if ($is_w) {
                    $cuts[] = [$it['text'][0], $it['text'][1], '<bp-t data-bp-c="' . esc_url($card[2]) . '">' . substr($doc->html, $it['text'][0], $it['text'][1] - $it['text'][0]) . '</bp-t>'];
                }
                continue;
            }
            if ($is_w && ! isset($path[$i]) && ! isset($it['new']) && self::setting($now, $numbers)) {
                $cuts[] = [$it['text'][0], $it['text'][1], '<bp-t data-bp-n="1">' . substr($doc->html, $it['text'][0], $it['text'][1] - $it['text'][0]) . '</bp-t>'];
                continue;
            }
            $p = $path[$i] ?? 'x:' . $it['key'];
            if (str_starts_with($p, 'x:')) {
                $value = $it['now'];
                $type  = ['text' => mb_strlen($now) > 70 ? 'textarea' : 'text', 'link' => 'link'][$it['kind']] ?? 'image';
                if ($type === 'image') {
                    $value = self::photo_id($it['now']);
                    $out['media'][$it['key']] = $it['now'];
                }
                $out['x'][$it['key']] = $value;
                $h = self::heading($doc, $it['el']);
                $sec['fields'][] = ['name' => $it['key'], 'type' => $type, 'label' => $type === 'image' ? ($it['kind'] === 'back' ? 'Photo behind' : 'Photo') : ($it['kind'] === 'link' ? 'Link or button' : ($names[$h] ?? $names[$tag] ?? 'Text'))];
                if ($is_w && isset($shared[$now])) {
                    $out['shared'][] = $it['key'];
                }
                if ($it['kind'] === 'text' && $times[$now] === 1) {
                    $out['own'][] = $it['key'];
                }
                if ($it['kind'] === 'text' && $h === 'h1' && $out['name'] === '' && in_array($now, $called, true)) {
                    $out['name'] = $it['key'];
                }
            }
            if ($is_w) {
                $show = isset($it['new']) ? (is_array($it['new']) ? $it['new']['title'] : $it['new']) : null;
                $html = $show !== null ? esc_html((string) $show) : substr($doc->html, $it['text'][0], $it['text'][1] - $it['text'][0]);
                $c    = $at[$it['text'][0] . '-' . $it['text'][1]] ?? count($cuts);
                $at[$it['text'][0] . '-' . $it['text'][1]] = $c;
                $cuts[$c] = [$it['text'][0], $it['text'][1], self::wrap($p . ($it['kind'] === 'link' && $p[0] === 'x' ? '.title' : ''), $html)];
            } elseif ($it['kind'] === 'photo') {
                $mine = $at[$it['at'] . '-' . $it['end']] ?? null;
                $open = $mine !== null ? $cuts[$mine][2] : substr($doc->html, $it['at'], $it['end'] - $it['at']);
                $open = self::tag($open, ['data-bp-photo' => $p]);
                if ($mine !== null) {
                    $cuts[$mine][2] = $open;
                } else {
                    $at[$it['at'] . '-' . $it['end']] = count($cuts);
                    $cuts[] = [$it['at'], $it['end'], $open];
                }
            }
        }
        unset($sec);
        foreach ($out['sections'] as $i => &$sec) {
            $sec['label'] = $i === 0 && $doc->el[$secs[0]]['tag'] !== 'h1' ? 'Top of the page' : ($sec['label'] ?: Beaver_Pages_Html::plain($doc->attr($secs[$i], 'aria-label')) ?: ucfirst(trim((string) preg_replace('/[-_]+/', ' ', (string) preg_replace('/-\d+$|^[a-z]{2,3}-/', '', $sec['key'])))));
        }
        unset($sec);
        $out['x']     = (object) $out['x'];
        $out['media'] = (object) $out['media'];
        return $out;
    }

    /** Price and length of a tour: settings that cards, lists and search engines also use. */
    private static function numbers(int $post_id): array
    {
        $out = [];
        foreach (get_post_type($post_id) === 'page' ? [] : (array) get_post_meta($post_id) as $k => $v) {
            if ((string) $k !== '' && ((string) $k)[0] !== '_' && preg_match('/price|days|nights|duration/i', (string) $k) && is_numeric($v[0] ?? null) && (float) $v[0] > 1) {
                $out[(string) (int) $v[0]] = true;
            }
        }
        return $out;
    }

    /** Whether a short text is little more than one of those numbers ("From $925", "4 Days"). */
    private static function setting(string $text, array $numbers): bool
    {
        return $numbers && preg_match('/^\D*(\d[\d,]*)/', $text, $m) && isset($numbers[str_replace(',', '', $m[1])]) && preg_match_all('/\p{L}/u', $text) <= 14;
    }

    /** The heading a text stands in ('' = none). */
    private static function heading(Beaver_Pages_Html $doc, int $n): string
    {
        for ($i = 0; $n >= 0 && $i < 4; $i++, $n = $doc->el[$n]['up']) {
            if (preg_match('/^(h[1-6]|button|summary|li|dt|label|figcaption|th|td)$/', $doc->el[$n]['tag'])) {
                return $doc->el[$n]['tag'];
            }
        }
        return '';
    }

    private static function heading_words(Beaver_Pages_Html $doc, int $n): string
    {
        while ($n >= 0 && ! preg_match('/^h[1-6]$/', $doc->el[$n]['tag'])) {
            $n = $doc->el[$n]['up'];
        }
        return $n < 0 ? '' : Beaver_Pages_Html::plain((string) preg_replace('/<(style|script|svg)\b.*?<\/\1>|<[^>]+>/s', ' ', substr($doc->html, $doc->el[$n]['in'], $doc->el[$n]['out'] - $doc->el[$n]['in'])));
    }

    public static function wrap(string $path, string $html): string
    {
        return '<bp-t data-bp-t="' . esc_attr($path) . '" contenteditable="plaintext-only" spellcheck="false">' . $html . '</bp-t>';
    }

    /** Widgets that show reviews of guests (Trustindex, Tripadvisor, Google...): their words are never changed. */
    private const REVIEWS = '~(?:^|\s)(?:ti-widget|ti-review-item|trustindex|tripadvisor-widget|ta_[a-z]+|grw-|rplg|wprev|wp-?review-slider|brb-|sbr[-_]|sb[-_]reviews?|elfsight|eapps-|taggbox|cr-reviews?|jdgm-|stamped-)|schema\.org/Review\b~i';

    /**
     * The whole card of another post, when a plugin or page builder prints it in plain boxes: [from, to, address of the post].
     * A card is one of several boxes of the same kind (or marked as a list item), and it holds the name of, and a link to,
     * one post only.
     */
    private static function card(Beaver_Pages_Html $doc, array $it, array $ids, array $titles, array $items, array $secs): ?array
    {
        $path = static fn(string $u): string => untrailingslashit((string) wp_parse_url($u, PHP_URL_PATH));
        $to   = [];
        foreach ($ids as $id) {
            $url = (string) get_permalink($id);
            $to[$path($url)] = $url;
        }
        $first = fn(int $n): string => (string) strtok($doc->attr($n, 'class'), " \t\n");
        $found = null;
        for ($n = $it['el']; $n >= 0 && ! in_array($n, $secs, true); $n = $doc->el[$n]['up']) {
            $e = $doc->el[$n];
            if ($e['tag'] !== 'div' && $e['tag'] !== 'section') {
                continue;
            }
            if (strlen(Beaver_Pages_Html::plain(wp_strip_all_tags(substr($doc->html, $e['in'], $e['out'] - $e['in'])))) > 1200) {
                break;
            }
            foreach ($items as $o) { // another post's name in it: this box is the list, not the card
                $name = $o['kind'] === 'text' || $o['kind'] === 'link' ? mb_strtolower(self::says($o)) : '';
                if ($name !== '' && $o['at'] >= $e['at'] && $o['end'] <= $e['end'] && isset($titles[$name]) && ! array_intersect($titles[$name], $ids)) {
                    break 2;
                }
            }
            $kind  = $first($n);
            $twins = $kind === '' || $e['up'] < 0 ? 0 : count(array_filter($doc->el[$e['up']]['kids'], static fn($k) => $first($k) === $kind));
            if ($twins < 2 && ! preg_match('~schema\.org/(?:ListItem|Product|Trip|TouristTrip|Article|BlogPosting)\b~i', $doc->attr($n, 'itemtype'))) {
                continue;
            }
            foreach ($doc->el as $k => $a) {
                if ($a['tag'] === 'a' && $a['at'] >= $e['at'] && $a['end'] <= $e['end'] && isset($to[$path($doc->attr($k, 'href'))])) {
                    $found = [$e['at'], $e['end'], $to[$path($doc->attr($k, 'href'))]];
                    break;
                }
            }
        }
        return $found;
    }

    /** Everything that is stored with this page itself, as it is in the database. */
    private static function own_words(int $post_id): string
    {
        $out = (string) get_post_field('post_content', $post_id, 'raw');
        foreach ((array) get_post_meta($post_id) as $k => $v) {
            if (! in_array((string) $k, [self::META, Beaver_Pages_Store::DRAFT, Beaver_Pages_Store::HISTORY], true) && is_string($v[0] ?? null)) {
                $out .= "\n\"" . $v[0] . '"';
            }
        }
        return $out;
    }

    /** Whether the words of a card were typed on this page (a card made by hand), so they are this page's to change. */
    private static function written_here(array $it, string $own): bool
    {
        if ($it['kind'] === 'photo' || $it['kind'] === 'back') {
            $f = self::file($it['now']);
            return strlen($f) > 3 && str_contains($own, $f . '.');
        }
        $t = self::says($it);
        foreach (array_unique([$t, esc_html($t), substr((string) wp_json_encode($t), 1, -1), substr((string) wp_json_encode($t, JSON_UNESCAPED_UNICODE), 1, -1)]) as $form) {
            if (mb_strlen($t) >= 20 ? str_contains($own, $form) : (str_contains($own, '"' . $form . '"') || str_contains($own, '>' . $form . '<'))) {
                return true;
            }
        }
        return false;
    }

    /** Titles of the site's other content (not pages: their cards are usually written by hand): title => numbers of the posts. */
    private static function titles(int $post_id): array
    {
        global $wpdb;
        $types = array_diff(get_post_types(['public' => true]), ['page', 'attachment']);
        if (! $types) {
            return [];
        }
        $in  = implode(',', array_fill(0, count($types), '%s'));
        $out = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT ID, post_title FROM {$wpdb->posts} WHERE post_status='publish' AND ID<>%d AND post_type IN ($in)", $post_id, ...array_values($types))) as $p) { // phpcs:ignore WordPress.DB -- placeholders above
            $t = mb_strtolower(Beaver_Pages_Html::plain((string) $p->post_title));
            $out[$t][] = (int) $p->ID;
            $short = trim((string) preg_replace('/^\d+[- ]days?\s*/i', '', $t)); // "6 Days Great Migration Safari" is often shown without its days
            if (mb_strlen($short) > 10) {
                $out[$short][] = (int) $p->ID;
            }
        }
        unset($out['']);
        return $out;
    }

    /** Words kept in the site's settings, shown on many pages. */
    private static function shared(): array
    {
        $out = [];
        foreach (wp_load_alloptions() as $k => $v) {
            if (str_starts_with((string) $k, 'options_') && is_string($v) && strlen($v) > 2 && strlen($v) < 2000 && ! is_numeric($v) && ! is_serialized($v)) {
                $out[Beaver_Pages_Html::plain($v)] = true;
            }
        }
        return $out;
    }

    /** address of a photo => its number in the library (0 = not from there) */
    private static array $photo = [];

    private static function photo_id(string $url): int
    {
        self::find_photos([$url]);
        return self::$photo[$url];
    }

    /** All photos of a page with one question: each one alone reads the whole list of files, slow in a library of thousands. */
    private static function find_photos(array $urls): void
    {
        global $wpdb;
        $base = (string) preg_replace('~^https?:~', '', (string) wp_get_upload_dir()['baseurl']) . '/';
        $path = (string) wp_parse_url($base, PHP_URL_PATH);
        $want = [];
        foreach (array_unique($urls) as $url) {
            if (isset(self::$photo[$url])) {
                continue;
            }
            $u = (string) preg_replace('~^https?:~', '', (string) strtok($url, '?'));
            $f = str_starts_with($u, $base) ? substr($u, strlen($base)) : ($path !== '' && str_starts_with($u, $path) ? substr($u, strlen($path)) : '');
            if ($f === '') {
                self::$photo[$url] = (int) apply_filters('attachment_url_to_postid', 0, $url); // photos kept on another server
                continue;
            }
            $f = rawurldecode($f);
            $full = (string) preg_replace('/-\d+x\d+(?=\.\w+$)/', '', $f);
            $want[$url] = array_unique([$f, $full, (string) preg_replace('/(?=\.\w+$)/', '-scaled', $full)]);
        }
        $have = [];
        foreach (array_chunk(array_values(array_unique(array_merge(...array_values($want)))), 300) as $some) {
            $in = implode(',', array_fill(0, count($some), '%s'));
            foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ($in) ORDER BY post_id DESC", ...$some)) as $r) { // phpcs:ignore WordPress.DB -- placeholders above
                $have[$r->meta_value] = (int) $r->post_id;
            }
        }
        foreach ($want as $url => $files) {
            self::$photo[$url] = 0;
            foreach ($files as $f) {
                if (isset($have[$f])) {
                    self::$photo[$url] = $have[$f];
                    break;
                }
            }
        }
    }

    /* ---------------------------------------------------------------- *
     * Cleaning (what the browser sends)
     * ---------------------------------------------------------------- */

    /** $kept: gives the stored sections, see Beaver_Pages_Blocks::clean(). */
    public static function clean(array $s, ?callable $kept = null): array
    {
        $out = ['x' => [], 'layout' => null, 'blocks' => null, 'secs' => self::clean_secs($s['secs'] ?? null)];
        if (count(is_array($s['x'] ?? null) ? $s['x'] : []) > self::MAX_WORDS || count(is_array($s['layout'] ?? null) ? $s['layout'] : []) > self::MAX_ROWS) {
            Beaver_Pages_Store::$cut = 'This page has more changes than can be saved at once. Publish what you have, then go on.';
        }
        $key = static fn($k): string => (string) preg_replace('/[^A-Za-z0-9_~:-]/', '', is_scalar($k) ? (string) $k : '');
        foreach (is_array($s['x'] ?? null) ? array_slice($s['x'], 0, self::MAX_WORDS, true) : [] as $k => $x) {
            $v = is_array($x) ? ($x['v'] ?? null) : null;
            if ($key($k) === '' || ! str_contains((string) $k, '~')) {
                continue;
            }
            $o = wp_check_invalid_utf8(is_scalar($x['o'] ?? '') ? (string) ($x['o'] ?? '') : '');
            if ($k === Beaver_Pages_Head::TITLE || $k === Beaver_Pages_Head::DESC) {
                $out['x'][$k] = ['o' => Beaver_Pages_Head::clean($o), 'v' => Beaver_Pages_Head::clean($v)];
                continue;
            }
            if (is_array($v)) {
                $v = Beaver_Pages_Engine::clean_value(['type' => 'link'], $v);
                $v['title'] = wp_strip_all_tags($v['title']);
            } elseif (is_int($v)) {
                $v = Beaver_Pages_Engine::clean_value(['type' => 'image'], $v);
            } else {
                $v = trim(wp_check_invalid_utf8(is_scalar($v) ? (string) $v : ''));
            }
            $out['x'][$key($k)] = ['o' => $o, 'v' => $v] + (is_string($x['c'] ?? null) && preg_match('/^[0-9a-f]{0,6}\.[0-9a-f]{0,6}\.\d{1,5}$/D', $x['c']) ? ['c' => $x['c']] : []);
        }
        if (is_array($s['blocks'] ?? null)) {
            $out['blocks'] = Beaver_Pages_Blocks::clean($s['blocks'], $kept);
        }
        if (is_array($s['layout'] ?? null)) {
            $out['layout'] = [];
            foreach (array_slice($s['layout'], 0, self::MAX_ROWS) as $r) {
                if (is_array($r) && $key($r[0] ?? '') !== '') {
                    $out['layout'][] = [$key($r[0]), ! empty($r[1])];
                }
            }
        }
        return $out;
    }

    /** prints() as it was stored, or as the editor sent it back. */
    private static function clean_secs($v): array
    {
        return array_filter(is_array($v) ? array_slice($v, 0, self::MAX_ROWS, true) : [], static fn($p, $k) => is_string($p) && strlen($p) < 400 && preg_match('/^[a-z0-9_-]+\|[0-9a-f.]*$/D', $p) && preg_match('/^[a-z0-9_-]+$/D', (string) $k), ARRAY_FILTER_USE_BOTH);
    }

    /** Saved page with a draft over it. */
    public static function merge(array $saved, array $draft): array
    {
        return [
            'x'      => array_merge($saved['x'], $draft['x'] ?? []),
            'layout' => $draft['layout'] ?? $saved['layout'],
            'blocks' => $draft['blocks'] ?? $saved['blocks'],
            'secs'   => ($draft['secs'] ?? []) + ($saved['secs'] ?? []),
        ];
    }
}
