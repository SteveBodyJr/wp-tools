<?php
/**
 * Saved copies of pages (LiteSpeed Cache, WP Rocket...). A page with cards of tours, lodges or articles shows their name, photo
 * and price. When one of those is saved, hidden or deleted, the cache plugin clears only that one: here the pages that
 * show its card follow, or visitors would see the old price for days.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Cache
{
    /** Posts changed in this request. */
    private static array $ids = [];

    /** Looked up once at the end of the request, when all fields of the post are saved too. */
    public static function changed(int $id): void
    {
        if (! is_post_type_viewable((string) get_post_type($id))) {
            return;
        }
        if (! self::$ids) {
            add_action('shutdown', [self::class, 'clear'], 5);
        }
        self::$ids[$id] = $id;
    }

    /** Pages made or changed here that show the card, or the days, of one of these posts. */
    private static function showing(array $ids): array
    {
        global $wpdb;
        $like = $args = [];
        foreach ($ids as $id) {
            foreach (['[' . $id . ',', '[' . $id . ']', ',' . $id . ',', ',' . $id . ']'] as $s) {
                $like[] = 'meta_value LIKE %s';
                $args[] = '%' . $wpdb->esc_like($s) . '%';
            }
        }
        $out = [];
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND (" . implode(' OR ', $like) . ')', Beaver_Pages_Page::META, ...$args)) as $r) { // phpcs:ignore WordPress.DB -- placeholders above
            if (preg_match('/"(?:ids|tour)":\\[(?:\\d+,)*(?:' . implode('|', $ids) . ')[,\\]]/', $r->meta_value)) {
                $out[] = (int) $r->post_id;
            }
        }
        return array_diff($out, $ids);
    }

    public static function clear(): void
    {
        $ids       = array_slice(self::$ids, 0, 200);
        self::$ids = [];
        foreach ($ids ? self::showing($ids) : [] as $id) {
            clean_post_cache($id);
            do_action('litespeed_purge_post', $id);
            foreach (['rocket_clean_post', 'w3tc_flush_post', 'wp_cache_post_change', 'wpfc_clear_post_cache_by_id'] as $fn) {
                if (function_exists($fn)) {
                    $fn($id);
                }
            }
            do_action('cache_enabler_clear_page_cache_by_post', $id);
            do_action('beaver_pages_clear_cache', $id);
        }
    }
}
