<?php
/**
 * Reads the printed page without changing a byte of it: where every element and text of <main> starts and ends.
 * (PHP's own DOM rewrites HTML5 markup; here only the pieces that change are cut out and replaced.)
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Html
{
    private const VOID  = ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'param', 'source', 'track', 'wbr'];
    private const RAW   = ['script', 'style', 'textarea', 'title'];
    public const ASIDE  = ['script', 'style', 'link', 'noscript', 'template', 'br', 'meta'];

    public string $html;
    /** Elements: ['tag', 'at' => start, 'in' => end of the opening tag, 'out' => start of the closing tag, 'end', 'up' => parent no., 'attr' => raw attributes, 'kids' => numbers] */
    public array $el = [];
    /** Texts: [start, end, parent no.] */
    public array $text = [];
    /** The element that holds the sections. */
    public int $box = 0;

    public function __construct(string $html)
    {
        $this->html = $html;
        $at = self::start($html);
        if ($at >= 0) {
            $this->read($at);
        }
    }

    /** Where the real <main> (or else <body>) starts: not one that is only written in a script, a comment or a template. */
    private static function start(string $h): int
    {
        $body = -1;
        $pos  = 0;
        while (preg_match('~<!--|<(script|style|template|noscript|textarea|title|main|body)\b~i', $h, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $at  = (int) $m[0][1];
            $tag = strtolower($m[1][0] ?? '');
            if ($tag === 'main') {
                return $at;
            }
            if ($tag === 'body') {
                $body = $body < 0 ? $at : $body;
                $pos  = $at + 5;
                continue;
            }
            $end = $tag === '' ? strpos($h, '-->', $at) : stripos($h, '</' . $tag, $at);
            if ($end === false) {
                break;
            }
            $pos = $end + 3;
        }
        return $body;
    }

    private function read(int $pos): void
    {
        $h     = $this->html;
        $stack = [];
        $re    = '~<!--.*?-->|<(/?)([a-zA-Z][a-zA-Z0-9:-]*+)((?:[^>"\']++|"[^"]*+"|\'[^\']*+\')*+)>~s';
        while (preg_match($re, $h, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $at  = (int) $m[0][1];
            $end = $at + strlen($m[0][0]);
            if ($stack && $at > $pos) {
                $this->text[] = [$pos, $at, end($stack)];
            }
            $pos = $end;
            if (! isset($m[2])) {
                continue; // a comment
            }
            $tag = strtolower($m[2][0]);
            if ($m[1][0] === '/') {
                for ($i = count($stack) - 1; $i >= 0; $i--) {
                    if ($this->el[$stack[$i]]['tag'] !== $tag) {
                        continue;
                    }
                    while (count($stack) > $i) { // elements left open inside end here too
                        $n   = array_pop($stack);
                        $own = count($stack) === $i;
                        $this->el[$n]['out'] = $at;
                        $this->el[$n]['end'] = $own ? $end : $at;
                    }
                    break;
                }
                if (! $stack) {
                    return; // </main>
                }
                continue;
            }
            $n = count($this->el);
            $this->el[] = ['tag' => $tag, 'at' => $at, 'in' => $end, 'out' => $end, 'end' => $end, 'up' => $stack ? end($stack) : -1, 'attr' => $m[3][0], 'kids' => []];
            if ($stack) {
                $this->el[end($stack)]['kids'][] = $n;
            }
            if (in_array($tag, self::VOID, true) || (str_ends_with(rtrim($m[3][0]), '/') && $this->inside($n, ['svg']))) {
                continue;
            }
            if (in_array($tag, self::RAW, true)) {
                $close = stripos($h, '</' . $tag, $end);
                $close = $close === false ? strlen($h) : $close;
                $gt    = strpos($h, '>', $close);
                $this->el[$n]['out'] = $close;
                $pos = $this->el[$n]['end'] = $gt === false ? strlen($h) : $gt + 1;
                continue;
            }
            $stack[] = $n;
        }
        $this->el = []; // <main> never ends: leave this page alone
    }

    public function ok(): bool
    {
        return (bool) $this->el;
    }

    public function attr(int $n, string $name): string
    {
        if (stripos($this->el[$n]['attr'], $name) === false) {
            return '';
        }
        foreach (self::attrs($this->el[$n]['attr']) as [$k, $v]) {
            if ($k === $name) {
                return html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        return '';
    }

    /** The attributes of an opening tag, one by one: [name, raw value, start, length]. Never looks inside a value. */
    public static function attrs(string $raw): array
    {
        $out = [];
        preg_match_all('~([^\s"\'>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~', $raw, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($all as $m) {
            $out[] = [strtolower($m[1][0]), $m[4][0] ?? (($m[3][0] ?? '') !== '' ? $m[3][0] : ($m[2][0] ?? '')), (int) $m[0][1], strlen($m[0][0])];
        }
        return $out;
    }

    /** Whether an element is, or is inside, one of some tags. */
    public function inside(int $n, array $tags): bool
    {
        for (; $n >= 0; $n = $this->el[$n]['up']) {
            if (in_array($this->el[$n]['tag'], $tags, true)) {
                return true;
            }
        }
        return false;
    }

    private function blocks(int $n): array
    {
        return array_values(array_filter($this->el[$n]['kids'], fn($k) => ! in_array($this->el[$k]['tag'], self::ASIDE, true)));
    }

    /** A template without <main>: what stands between the header (with its menus) and the footer. */
    private function between(): array
    {
        $tags = fn(int $n): array => array_map(fn($k) => $this->el[$k]['tag'], $this->el[$n]['kids']);
        for ($n = 0, $i = 0; $i < 5 && ! in_array('footer', $tags($n), true); $i++) {
            foreach ($this->el[$n]['kids'] as $k) {
                if (array_intersect(['header', 'footer'], $tags($k))) {
                    $n = $k;
                    continue 2;
                }
            }
            break;
        }
        $this->box = $n;
        $out = [];
        foreach ($this->blocks($n) as $k) {
            $tag = $this->el[$k]['tag'];
            if ($tag === 'footer') {
                return $out;
            }
            $out[] = $k;
            if (in_array($tag, ['header', 'nav', 'dialog', 'aside'], true) || preg_match('/(^|[\s_-])(menu|offcanvas|drawer|cookie|skip-link|topbar)([\s_-]|$)/i', $this->attr($k, 'class') . ' ' . $this->attr($k, 'id'))) {
                $out = [];
            }
        }
        return []; // no footer either: leave this page alone
    }

    /** The sections of the page: children of <main>, or of the one box that holds them all. */
    public function sections(): array
    {
        if (! $this->el) {
            return [];
        }
        if ($this->el[0]['tag'] === 'body') {
            return $this->between();
        }
        $n = 0;
        for ($i = 0; $i < 6; $i++) {
            $k = $this->blocks($n);
            if (count($k) === 1 && preg_match('/(^|\s)bp-page(\s|$)/', $this->attr($k[0], 'class'))) { // templates/page.php
                $this->box = $k[0];
                return $this->blocks($k[0]);
            }
            if (count($k) !== 1 || count($this->blocks($k[0])) < 2) {
                break;
            }
            $tag = $this->el[$k[0]]['tag'];
            $has = $tag === 'section' && array_filter($this->blocks($k[0]), fn($c) => $this->el[$c]['tag'] === 'section');
            if (! $has && ! in_array($tag, ['div', 'article'], true)) {
                break;
            }
            $n = $k[0];
        }
        $this->box = $n;
        return $this->blocks($n);
    }

    /** One form for comparing: decoded, single spaces. */
    public static function plain(string $s): string
    {
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $s));
    }
}
