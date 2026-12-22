<?php
/**
 * Videos and maps in a text: YouTube, Vimeo, Google Maps, OpenStreetMap. People paste the address of the page, or the code
 * that these sites give ("Embed a map"); the editor stores pasted code as plain words, so both forms are read here.
 *
 * Nothing of the pasted code is printed: the address is read out of it, checked, and a new <iframe> is written. So everybody
 * who may edit the page can use it, and other iframes are still left out (as wp_kses_post does).
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Embed
{
    private const RAW   = '~<iframe\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(?:(?:(?!<iframe\b).)*?</iframe\s*>)?~is';
    private const TYPED = '~&lt;iframe\b(?:(?!&lt;).)*?&gt;(?:\s*&lt;/iframe\s*&gt;)?~is';
    private const SHORT = '~\[embed\b[^\]]*\]\s*(?:<a\b[^>]*>)?\s*(https?://[^\s<\[]+)\s*(?:</a>)?\s*\[/embed\]~i';
    /** An address that is alone in its line or paragraph. */
    private const ALONE = '~(?:^|<(?:p|div)\b[^>]*>|<br\s*/?>|\n)(?:\s|&nbsp;|\xC2\xA0)*\K(?:<a\b[^>]*>)?(https?://(?:(?!&nbsp;|\xC2\xA0)[^\s<])+)(?:</a>)?(?=(?:\s|&nbsp;|\xC2\xA0)*(?:$|</?(?:p|div)\b|<br\b|\n))~i';

    /** ['src' => address for the iframe, 'kind' => video | map, 'link' => address for people] or null: not one that is shown. */
    public static function read(string $url): ?array
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $url = str_starts_with($url, '//') ? 'https:' . $url : $url;
        $p   = wp_parse_url($url);
        $out = null;
        if (is_array($p) && in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) && ! isset($p['user']) && ! isset($p['port'])) {
            $host = (string) preg_replace('/^(?:www|m)\./', '', strtolower($p['host'] ?? ''));
            $path = $p['path'] ?? '/';
            parse_str($p['query'] ?? '', $q);
            $q    = array_filter($q, 'is_string');
            if (in_array($host, ['youtube.com', 'youtu.be', 'youtube-nocookie.com'], true)) {
                $out = self::youtube($host, $path, $q);
            } elseif ($host === 'vimeo.com' || $host === 'player.vimeo.com') {
                $out = preg_match('~^/(?:video/|channels/[\w-]+/)?(\d{5,12})(?:/([0-9a-f]{6,20}))?/?$~D', $path, $m) ? self::vimeo($m[1], $m[2] ?? $q['h'] ?? '') : null;
            } elseif (preg_match('/^(?:maps\.)?google\.(?:com?\.)?[a-z]{2,3}$/D', $host)) {
                $out = self::google($host, $path, $q);
            } elseif ($host === 'openstreetmap.org' && $path === '/export/embed.html' && preg_match('/^[\d.,-]{7,120}$/D', $q['bbox'] ?? '')) {
                $src = 'https://www.openstreetmap.org/export/embed.html?' . http_build_query(array_intersect_key($q, ['bbox' => 1, 'layer' => 1, 'marker' => 1]));
                $out = ['src' => $src, 'kind' => 'map', 'link' => $src];
            }
        }
        /** Another service: return ['src', 'kind' => 'video' or 'map', 'link']. Only addresses you trust: they run in the page of the visitor. */
        $out = apply_filters('beaver_pages_embed', $out, $url);
        return is_array($out) && is_string($out['src'] ?? null) && str_starts_with($out['src'], 'https://') ? $out + ['kind' => 'video', 'link' => $out['src']] : null;
    }

    private static function youtube(string $host, string $path, array $q): ?array
    {
        $list = preg_match('/^[\w-]{10,60}$/D', $q['list'] ?? '') ? $q['list'] : '';
        $id   = $host === 'youtu.be' ? trim($path, '/') : ($path === '/watch' ? ($q['v'] ?? '') : (preg_match('~^/(?:embed|shorts|live|v)/([\w-]+)/?$~D', $path, $m) ? $m[1] : ''));
        if ($list !== '' && ($path === '/playlist' || $id === 'videoseries')) {
            return ['src' => 'https://www.youtube-nocookie.com/embed/videoseries?list=' . $list, 'kind' => 'video', 'link' => 'https://www.youtube.com/playlist?list=' . $list];
        }
        if (! preg_match('/^[\w-]{11}$/D', $id)) {
            return null;
        }
        $at = 0; // 90, 90s or 1m30s
        if (preg_match('/^(?:(\d{1,2})h)?(?:(\d{1,3})m)?(?:(\d{1,6})s?)?$/D', $q['t'] ?? $q['start'] ?? '', $m)) {
            $at = 3600 * (int) ($m[1] ?? 0) + 60 * (int) ($m[2] ?? 0) + (int) ($m[3] ?? 0);
        }
        return ['src' => 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0' . ($at ? '&start=' . $at : ''), 'kind' => 'video', 'link' => 'https://www.youtube.com/watch?v=' . $id];
    }

    private static function vimeo(string $id, string $key): array
    {
        $key = preg_match('/^[0-9a-f]{6,20}$/D', $key) ? $key : ''; // of a video that only people with the link may see
        return ['src' => 'https://player.vimeo.com/video/' . $id . '?dnt=1' . ($key !== '' ? '&h=' . $key : ''), 'kind' => 'video', 'link' => 'https://vimeo.com/' . $id . ($key !== '' ? '/' . $key : '')];
    }

    private static function google(string $host, string $path, array $q): ?array
    {
        if (! str_starts_with($path, '/maps') && ! ($path === '/' && str_starts_with($host, 'maps.'))) {
            return null;
        }
        $map = static fn(string $src, string $link = ''): array => ['src' => $src, 'kind' => 'map', 'link' => $link ?: $src];
        if ($path === '/maps/embed') { // the code of "Embed a map"
            return isset($q['pb']) ? $map('https://www.google.com/maps/embed?pb=' . rawurlencode($q['pb'])) : null;
        }
        if (preg_match('~^/maps/d/(?:u/\d/)?(?:embed|viewer|edit)$~D', $path)) { // a map of My Maps, for example a route
            return preg_match('/^[\w-]{10,80}$/D', $q['mid'] ?? '') ? $map('https://www.google.com/maps/d/embed?mid=' . $q['mid'], 'https://www.google.com/maps/d/viewer?mid=' . $q['mid']) : null;
        }
        $what = $q['q'] ?? $q['query'] ?? '';
        if ($what === '' && preg_match('~^/maps/(?:place|search)/([^/@][^/]*)~', $path, $m)) {
            $what = urldecode($m[1]);
        }
        if ($what === '' && preg_match('~/@(-?\d+\.\d+,-?\d+\.\d+)~', $path, $m)) {
            $what = $m[1];
        }
        $what = mb_substr(trim($what), 0, 200);
        return $what === '' ? null : $map('https://www.google.com/maps?q=' . rawurlencode($what) . '&output=embed', 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($what));
    }

    private static function src(string $code): string
    {
        return preg_match('~\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))~i', $code, $m) ? (string) end($m) : '';
    }

    /**
     * Before a text is cleaned for saving: known maps and videos become the short code as plain words, which every way of
     * cleaning keeps. Without it, a colleague with fewer rights would remove the map of an administrator by saving.
     */
    public static function store($data)
    {
        if (is_array($data)) {
            return array_map([self::class, 'store'], $data);
        }
        if (! is_string($data) || stripos($data, '<iframe') === false) {
            return $data;
        }
        return (string) (preg_replace_callback(self::RAW, static function (array $m): string {
            $url = self::src($m[1]);
            return self::read($url) ? '&lt;iframe src=&quot;' . esc_attr(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '&quot;&gt;&lt;/iframe&gt;' : $m[0];
        }, $data) ?? $data);
    }

    /**
     * Take the maps and videos out of a text: [text with marks, mark => markup]. $plain: a link instead. $edit: also a note
     * where something is left out. The marks cannot be guessed, and put() uses them only between tags.
     */
    public static function hold(string $v, bool $plain, bool $edit): array
    {
        if (! preg_match('~https?://|iframe~i', $v)) {
            return [$v, []];
        }
        $held = [];
        $key  = 'bpembed' . bin2hex(random_bytes(8)) . 'n';
        $mark = static function (string $html) use (&$held, $key): string {
            $k = $key . count($held) . 'z';
            $held[$k] = $html;
            return $k;
        };
        $show = static function (string $url) use ($mark, $plain, $edit): ?string {
            $e = self::read($url);
            if ($e) {
                return $mark($plain ? '<a href="' . esc_url($e['link']) . '">' . ($e['kind'] === 'map' ? 'Map' : 'Video') . '</a>' : self::frame($e));
            }
            return null;
        };
        $code = static function (string $url) use ($show, $mark, $edit): string { // code of a site that is not known
            $host = (string) wp_parse_url(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'), PHP_URL_HOST);
            return $show($url) ?? ($edit ? $mark('<span class="bpx-embed-no">This embed' . ($host !== '' ? ' from ' . esc_html($host) : '') . ' is not shown to visitors. Videos of YouTube and Vimeo and maps of Google work here.</span>') : '');
        };
        $steps = [
            [self::RAW, static fn(array $m): string => $code(self::src($m[1]))],
            [self::TYPED, static fn(array $m): string => $code(self::src(html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8')))],
            // WordPress prints nothing at all for [embed] here: another address stays as a link.
            [self::SHORT, static fn(array $m): string => $show($m[1]) ?? '<a href="' . esc_url(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '">' . $m[1] . '</a>'],
            [self::ALONE, static fn(array $m): string => $show($m[1]) ?? $m[0]],
        ];
        foreach ($steps as [$re, $do]) {
            $v = preg_replace_callback($re, $do, $v) ?? $v;
        }
        return [$v, $held];
    }

    /** The markup back in its place, only where words stand: never inside a tag. */
    public static function put(string $html, array $held): string
    {
        if (! $held) {
            return $html;
        }
        $out = '';
        foreach (wp_html_split($html) as $part) {
            $out .= str_starts_with($part, '<') ? strtr($part, array_fill_keys(array_keys($held), '')) : strtr($part, $held);
        }
        return $out;
    }

    private static function frame(array $e): string
    {
        $map = $e['kind'] === 'map';
        return '<span class="bpx-embed bpx-embed--' . ($map ? 'map' : 'video') . '"><iframe src="' . esc_url($e['src'], ['https']) . '" title="' . ($map ? 'Map' : 'Video') . '" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"'
            . ($map ? '' : ' allow="encrypted-media; picture-in-picture; fullscreen"') . ' allowfullscreen></iframe></span>';
    }
}
