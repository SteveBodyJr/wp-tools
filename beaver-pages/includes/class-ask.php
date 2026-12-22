<?php
/**
 * The enquiry form (section "ask"): name, email, some optional questions and a WhatsApp button. No JavaScript, and it works
 * on cached pages: there is no key that gets old, and the thank-you text is in the page and shown by the address (#...).
 *
 * Sites with att-core: the enquiry goes into the site's own Enquiries list, and its emails are sent as for every other
 * form there. Other sites: a private list under Beaver Pages > Enquiries, and an email.
 */

if (! defined('ABSPATH')) {
    exit;
}

final class Beaver_Pages_Ask
{
    public const TYPE = 'bp_enquiry';
    /** Messages of one visitor in ten minutes. Emails, and messages, of the whole site in one hour. */
    private const MINE  = 20;
    private const MAILS = 60;
    private const ALL   = 600;
    /** "We have your message" emails to one address in a day: anybody can type the address of somebody else. */
    private const THANKS = 2;
    /** Messages whose email did not go out: [[number, type, time], ...], shown in wp-admin until somebody opens the list. */
    private const UNSENT = 'beaver_pages_unsent';
    /** Servers of Cloudflare (cloudflare.com/ips, read 17 Dec 2026): behind them every visitor has the address of one of these. */
    private const CLOUDFLARE = ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32'];

    /** The questions that can be added: name => [label, input attributes]. */
    public static function extra(): array
    {
        $q = ['phone' => ['Phone or WhatsApp (optional)', 'type="tel" autocomplete="tel" maxlength="40"']];
        if (post_type_exists('safari_package')) {
            $q['date']   = ['Travel date (optional)', 'type="date"'];
            $q['people'] = ['How many people? (optional)', 'type="number" min="1" max="99" inputmode="numeric"'];
        }
        return $q;
    }

    /** The site's own enquiry list and emails. */
    public static function engine(): bool
    {
        return function_exists('att_core_save_inquiry') && function_exists('att_core_send_inquiry_email');
    }

    public static function whatsapp(): string
    {
        $n = function_exists('att_theme_option_text') ? (string) att_theme_option_text('company_whatsapp') : '';
        return (string) apply_filters('beaver_pages_whatsapp', $n);
    }

    /** Address of a WhatsApp chat ('' = the number cannot work: no country code, or too short). */
    public static function chat(string $number, string $words): string
    {
        $n = (string) preg_replace(['/\D+/', '/^00/'], '', $number);
        return strlen($n) < 9 || strlen($n) > 15 || $n[0] === '0' ? '' : 'https://wa.me/' . $n . '?text=' . rawurlencode($words);
    }

    /** The form itself. $send, $small = ready markup. */
    public static function form(string $uid, array $d, string $send, string $small): string
    {
        $id    = 'bp-ask-' . $uid;
        $field = static fn(string $k, string $label, string $at): string => '<p class="bpx-f"><label for="' . esc_attr("$id-$k") . '">' . esc_html($label) . '</label><input id="' . esc_attr("$id-$k") . '" name="bp[' . $k . ']" ' . $at . '></p>';
        $more  = '';
        $n     = 0;
        foreach (array_intersect_key(self::extra(), array_flip(array_filter((array) ($d['ask'] ?? []), 'is_string'))) as $k => [$label, $at]) {
            $more .= $field($k, $label, $at);
            $n++;
        }
        $thanks = trim((string) ($d['thanks'] ?? ''));
        return '<form class="bpx-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">'
            . '<p class="bpx-sent" id="' . esc_attr('bp-sent-' . $uid) . '" role="status">' . esc_html($thanks !== '' ? $thanks : 'Thank you. We have your message.') . '</p>'
            . '<div class="bpx-fields' . ($n % 2 ? ' bpx-fields--odd' : '') . '"><input type="hidden" name="action" value="beaver_pages_ask"><input type="hidden" name="bp_page" value="' . (int) Beaver_Pages_Page::current() . '"><input type="hidden" name="bp_form" value="' . esc_attr($uid) . '">'
            . $field('who', 'Your name', 'type="text" autocomplete="name" maxlength="120" required') . $field('email', 'Email', 'type="email" autocomplete="email" maxlength="190" required') . $more
            . '<p class="bpx-f bpx-f--trap" aria-hidden="true"><label for="' . esc_attr("$id-x") . '">Leave this empty</label><input id="' . esc_attr("$id-x") . '" name="bp[x2]" type="text" tabindex="-1" autocomplete="off"></p>'
            . '<p class="bpx-f bpx-f--all"><label for="' . esc_attr("$id-m") . '">Your message</label><textarea id="' . esc_attr("$id-m") . '" name="bp[message]" rows="4" maxlength="5000" required></textarea></p>'
            . '<p class="bpx-f bpx-f--all"><button class="bpx-btn">' . $send . '</button></p>' . ($small !== '' ? '<p class="bpx-f bpx-f--all bpx-small">' . $small . '</p>' : '') . '</div></form>';
    }

    /* ---------------------------------------------------------------- *
     * Receiving
     * ---------------------------------------------------------------- */

    private static function stop(string $why, int $code = 400): void
    {
        wp_die(esc_html($why), esc_html(get_bloginfo('name')), ['response' => $code, 'back_link' => true]);
    }

    private static function in(string $ip, string $range): bool
    {
        [$net, $bits] = explode('/', $range);
        $a = (string) @inet_pton($ip); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- not an address: no match
        $b = (string) inet_pton($net);
        $n = intdiv((int) $bits, 8);
        $r = (int) $bits % 8;
        return $a !== '' && strlen($a) === strlen($b) && substr($a, 0, $n) === substr($b, 0, $n) && (! $r || (ord($a[$n]) >> (8 - $r)) === (ord($b[$n]) >> (8 - $r)));
    }

    /**
     * Who sends, for counting only. What a visitor can write himself (the headers) counts only when it was put there by the
     * server's own front (an address inside) or by Cloudflare. A home line with IPv6 has billions of addresses: its first half counts.
     */
    private static function sender(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (filter_var($ip, FILTER_VALIDATE_IP) && ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $l    = explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
            $last = trim((string) end($l));
            $ip   = filter_var($last, FILTER_VALIDATE_IP) ? $last : $ip;
        }
        $cf = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if (filter_var($cf, FILTER_VALIDATE_IP) && array_filter(self::CLOUDFLARE, static fn($r) => self::in($ip, $r))) {
            $ip = $cf;
        }
        $ip  = (string) apply_filters('beaver_pages_visitor_ip', $ip);
        $bin = (string) @inet_pton($ip); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a strange address counts as it is
        return strlen($bin) === 16 && ! str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff") ? bin2hex(substr($bin, 0, 8)) : $ip;
    }

    public static function receive(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_safe_redirect(home_url('/'));
            exit;
        }
        // phpcs:disable WordPress.Security.NonceVerification -- a public form on cached pages: nothing here depends on who sends it
        $in   = is_array($_POST['bp'] ?? null) ? wp_unslash($_POST['bp']) : [];
        $get  = static fn(string $k, int $max): string => mb_substr(sanitize_text_field(is_scalar($in[$k] ?? null) ? (string) $in[$k] : ''), 0, $max);
        $uid  = (string) preg_replace('/[^A-Za-z0-9_-]/', '', is_scalar($_POST['bp_form'] ?? null) ? (string) $_POST['bp_form'] : '');
        $num  = is_scalar($_POST['bp_page'] ?? null) ? (int) $_POST['bp_page'] : 0;
        $page = $num > 0 ? get_post($num) : null;
        // phpcs:enable
        if (! $page || ! is_post_type_viewable($page->post_type) || ($page->post_status !== 'publish' && ! current_user_can('read_post', $page->ID)) || post_password_required($page)) {
            self::stop('This form is not on the site any more. Please go back and use the contact page.', 404);
        }
        $form = self::find($page, $uid);
        if ($form === null) { // only forms that are really on a page are answered
            self::stop('This form is not on the site any more. Please go back and use the contact page.', 404);
        }
        $back = (string) strtok((string) wp_validate_redirect((string) wp_get_raw_referer() ?: (string) get_permalink($page), (string) get_permalink($page)), '#');
        $done = static function () use ($back, $uid): void {
            wp_safe_redirect($back . '#bp-sent-' . $uid, 303);
            exit;
        };
        if ($get('x2', 200) !== '') {
            $done(); // a robot: it may think that it worked
        }
        $a = [
            'who'     => $get('who', 120),
            'email'   => sanitize_email($get('email', 190)),
            'phone'   => $get('phone', 40),
            'date'    => $get('date', 10),
            'people'  => min(99, max(0, (int) $get('people', 3))),
            'message' => trim(mb_substr(sanitize_textarea_field(is_scalar($in['message'] ?? null) ? (string) $in['message'] : ''), 0, 5000)),
        ];
        $a['date'] = preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $a['date'], $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $a['date'] : '';
        if ($a['who'] === '' || $a['message'] === '') {
            self::stop('Please go back and fill in your name and your message. What you typed is still there.');
        }
        if (! is_email($a['email'])) {
            self::stop('Please go back and check your email address. What you typed is still there.');
        }
        if (preg_match_all('~https?://|www\.~i', $a['message']) > 3) {
            self::stop('Please go back and take some of the links out of your message. What you typed is still there.');
        }
        $ip    = self::sender();
        $same  = 'bp_ask_' . md5(wp_json_encode($a) . $page->ID . $ip);
        $count = 'bp_asks_' . md5($ip . wp_salt('nonce'));
        // One after another, so that many at the same moment are counted too.
        $may = Beaver_Pages_Store::alone('ask', static function () use ($same, $count): string {
            if (get_transient($same)) {
                return 'twice';
            }
            $n = (int) get_transient($count);
            $hour = get_transient('bp_asks_hour'); // a flood from many addresses: kept, but it does not fill the mailbox
            $hour = is_array($hour) && $hour[0] > time() - HOUR_IN_SECONDS ? $hour : [time(), 0];
            if ($n >= self::MINE) {
                return 'many';
            }
            if ($hour[1] >= self::ALL) {
                return 'full'; // the site, not this visitor
            }
            $hour[1]++;
            set_transient('bp_asks_hour', $hour, HOUR_IN_SECONDS);
            set_transient($count, $n + 1, 10 * MINUTE_IN_SECONDS);
            set_transient($same, 1, 10 * MINUTE_IN_SECONDS); // before the emails, which can take seconds
            $most = max(1, (int) apply_filters('beaver_pages_mails_an_hour', self::MAILS));
            return $hour[1] <= $most ? 'yes' : ($hour[1] === $most + 1 ? 'last' : 'quiet');
        });
        if ($may === 'twice') {
            $done();
        }
        if ($may === 'many') {
            self::stop('Too many messages came from your connection. Please try again in ten minutes.', 429);
        }
        if (! in_array($may, ['yes', 'last', 'quiet'], true)) {
            self::stop('This form is very busy just now. Please try again later, or write to us in another way. What you typed is still there.', 503);
        }
        $to = is_string($form['to'] ?? null) && is_email($form['to']) ? sanitize_email($form['to']) : (string) get_option('admin_email');
        if ($may === 'last') {
            wp_mail($to, 'Very many enquiries: ' . html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8'), "More than a normal number of messages came through the enquiry form in one hour. This can be a robot.\n\nTo protect your mailbox, the next ones of this hour are not emailed. They are all kept in wp-admin, in the list of enquiries:\n" . admin_url());
        }
        if (! self::keep($a, $page, $to, $may !== 'yes')) {
            delete_transient($same);
            self::stop('Your message could not be sent just now. Please go back and try again, or write to us in another way. What you typed is still there.', 500);
        }
        $done();
    }

    /** Forms on the page that do not say where their messages go (sites without their own enquiry list). */
    public static function nowhere(array $page): array
    {
        if (self::engine()) {
            return [];
        }
        $hidden = array_column(array_filter($page['layout'] ?? [], static fn($r) => empty($r[1])), 0);
        return array_values(array_filter($page['blocks'], static fn($b) => $b['type'] === 'ask' && ! in_array('add:' . $b['uid'], $hidden, true) && ! is_email((string) ($b['data']['to'] ?? ''))));
    }

    /** Settings of this form on this page (null = it is not there, or hidden). People who edit the page may try it in a draft. */
    private static function find(WP_Post $page, string $uid): ?array
    {
        $saved = Beaver_Pages_Page::saved($page->ID);
        $tries = [$saved];
        if ($uid !== '' && current_user_can('edit_post', $page->ID)) {
            $draft   = Beaver_Pages_Store::draft($page->ID);
            $tries[] = $draft ? Beaver_Pages_Page::merge($saved, $draft['state']) : $saved;
        }
        foreach ($tries as $p) {
            $hidden = array_column(array_filter($p['layout'] ?? [], static fn($r) => empty($r[1])), 0);
            foreach ($p['blocks'] as $b) {
                if ((string) $b['uid'] === $uid && ($b['type'] === 'ask' || isset(Beaver_Pages_Blocks::types()[$b['type']]['render'])) && ! in_array('add:' . $uid, $hidden, true)) {
                    return $b['data'];
                }
            }
        }
        return null;
    }

    /** Stored and mailed ($quiet: only stored). False only when nothing worked: an enquiry is never lost quietly. */
    private static function keep(array $a, WP_Post $page, string $to, bool $quiet = false): bool
    {
        $title  = html_entity_decode(get_the_title($page), ENT_QUOTES, 'UTF-8');
        $fields = ['Page' => $title, 'Full name' => $a['who'], 'Email' => $a['email'], 'Phone / WhatsApp' => $a['phone'], 'Travel date' => $a['date'], 'Adults' => $a['people'] ? (string) $a['people'] : '', 'Message' => $a['message'], 'Page address' => (string) get_permalink($page)];
        if (self::engine()) {
            $meta = [
                'full_name' => $a['who'], '_att_full_name' => $a['who'], 'email' => $a['email'], '_att_email' => $a['email'], 'phone_whatsapp' => $a['phone'], '_att_phone_whatsapp' => $a['phone'],
                'travel_date' => $a['date'], '_att_travel_date' => $a['date'], 'message' => $a['message'], '_att_message' => $a['message'], 'source' => 'Page: ' . $title,
            ];
            if ($a['people']) {
                $meta += ['adults' => $a['people'], '_att_adults' => $a['people'], 'number_of_travelers' => $a['people'] . ($a['people'] === 1 ? ' person' : ' people')];
            }
            if ($page->post_type === 'safari_package') {
                $meta += ['_att_interested_tour' => $title, '_att_interested_tour_id' => $page->ID, '_att_interested_tour_slug' => $page->post_name];
            }
            $one = ['form_key' => 'tour_inquiry', 'form_type_label' => 'Custom Proposal Request', 'email_subject_prefix' => 'New enquiry', 'full_name' => $a['who'], 'email' => $a['email'], 'message' => $a['message'], 'meta' => $meta, 'fields' => $fields];
            // att-core hands this copy to WordPress as it is, and WordPress takes one level of slashes away.
            $id  = att_core_save_inquiry(['full_name' => wp_slash($a['who']), 'fields' => wp_slash($fields), 'meta' => wp_slash($meta)] + $one);
            if (is_wp_error($id)) {
                error_log('beaver-pages: enquiry not stored: ' . $id->get_error_message());
                $id = 0;
            }
            if ($quiet && $id) {
                return true;
            }
            $sent = att_core_send_inquiry_email((int) $id, $one);
            if ($id && ! $sent) {
                self::unsent((int) $id);
            }
            if ($id && function_exists('att_core_send_visitor_confirmation') && self::may_thank($a['email'])) {
                att_core_send_visitor_confirmation((int) $id, $one);
            }
            return $id || $sent;
        }
        $lines = [];
        foreach (array_filter($fields, 'strlen') as $k => $v) {
            $lines[] = $k . ': ' . $v;
        }
        $text = implode("\n", $lines);
        self::register();
        $id = wp_insert_post(wp_slash(['post_type' => self::TYPE, 'post_status' => 'private', 'post_title' => $a['who'] . ', ' . $title, 'post_content' => esc_html($text)]));
        if ($id) {
            update_post_meta($id, '_bp_email', wp_slash($a['email']));
        }
        if ($quiet && $id) {
            return true;
        }
        // Every form has its own address since 0.5 (nowhere()); one from before goes to the address of the site.
        $mail = [$to, 'New enquiry from ' . $a['who'] . ': ' . $title, $text, ['Reply-To: ' . str_replace(['<', '>', '"', ',', ';'], '', $a['who']) . ' <' . $a['email'] . '>']];
        $sent = wp_mail(...$mail);
        if ($id && ! $sent) { // tried again by itself, see again()
            update_post_meta($id, '_bp_mail', wp_slash($mail));
            wp_schedule_single_event(time() + 10 * MINUTE_IN_SECONDS, 'beaver_pages_mail_again', [$id, 1]);
            self::unsent($id);
        }
        return $id || $sent;
    }

    /** Whether this address may get one more confirmation today. The enquiry itself is kept and sent to the owner anyway. */
    private static function may_thank(string $email): bool
    {
        [$name, $host] = explode('@', strtolower($email), 2) + ['', ''];
        $name = (string) strtok($name, '+'); // a+1@, a+2@... is one mailbox
        if ($host === 'gmail.com' || $host === 'googlemail.com') {
            $name = str_replace('.', '', $name);
            $host = 'gmail.com';
        }
        $key = 'bp_asks_to_' . md5($name . '@' . $host . wp_salt('nonce'));
        return true === Beaver_Pages_Store::alone('thanks', static function () use ($key): bool {
            $d = get_transient($key);
            $d = is_array($d) && $d[0] > time() - DAY_IN_SECONDS ? $d : [time(), 0];
            if ($d[1] >= max(0, (int) apply_filters('beaver_pages_thanks_a_day', self::THANKS))) {
                return false;
            }
            $d[1]++;
            return set_transient($key, $d, DAY_IN_SECONDS);
        });
    }

    /** An email that did not go out: after ten minutes, one hour and six hours it is tried again. */
    public static function again(int $id, int $time): void
    {
        $mail = get_post_meta($id, '_bp_mail', true);
        if (! is_array($mail) || count($mail) !== 4 || get_post_type($id) !== self::TYPE) {
            return;
        }
        if (wp_mail(...array_values($mail))) {
            delete_post_meta($id, '_bp_mail');
            self::unsent($id, false);
        } elseif ($time < 3) {
            wp_schedule_single_event(time() + [1 => 1, 2 => 6][max(1, $time)] * HOUR_IN_SECONDS, 'beaver_pages_mail_again', [$id, $time + 1]);
        }
    }

    private static function unsent(int $id, bool $add = true): void
    {
        Beaver_Pages_Store::alone('unsent', static function () use ($id, $add): void {
            Beaver_Pages_Store::fresh(self::UNSENT);
            $l = array_values(array_filter((array) get_option(self::UNSENT, []), static fn($r) => is_array($r) && (int) $r[0] !== $id));
            if ($add) {
                $l[] = [$id, (string) get_post_field('post_type', $id), time()];
            }
            $l ? update_option(self::UNSENT, array_slice($l, -50), false) : delete_option(self::UNSENT);
        });
    }

    /** [text, address of the list], or null: every email went out. Opening the list is enough to take the notice away. */
    public static function notice(): ?array
    {
        $l = array_values(array_filter((array) get_option(self::UNSENT, []), 'is_array'));
        if (! $l) {
            return null;
        }
        $n    = count($l);
        $last = end($l);
        return [($n === 1 ? 'One message from your enquiry form' : $n . ' messages from your enquiry form') . ' could not be emailed to you (' . wp_date('j M, H:i', (int) $last[2]) . '). Nothing is lost: read it in the list of enquiries, and check the email settings of this site.', admin_url('edit.php?post_type=' . $last[1])];
    }

    /** In wp-admin, for the people who edit pages. */
    public static function watch(): void
    {
        add_action('load-edit.php', static function (): void {
            $l = (array) get_option(self::UNSENT, []);
            if ($l && in_array($GLOBALS['typenow'] ?? '', array_column(array_filter($l, 'is_array'), 1), true)) {
                delete_option(self::UNSENT);
            }
        });
        add_action('admin_notices', static function (): void {
            $n = self::notice();
            if ($n) {
                echo '<div class="notice notice-error"><p><b>' . esc_html(BEAVER_PAGES_NAME) . ':</b> ' . esc_html($n[0]) . ' <a href="' . esc_url($n[1]) . '">Open the enquiries</a></p></div>';
            }
        });
    }

    /* ---------------------------------------------------------------- *
     * The rights of the people who wrote: Tools > Export / Erase Personal Data
     * ---------------------------------------------------------------- */

    /** Enquiries of one email address, 50 at a time, those after the first $skip. */
    private static function of(string $email, int $skip = 0): array
    {
        global $wpdb;
        return array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_bp_email' WHERE p.post_type = %s AND (m.meta_value = %s OR (m.meta_value IS NULL AND p.post_content LIKE %s)) ORDER BY p.ID LIMIT 50 OFFSET %d", self::TYPE, $email, '%' . $wpdb->esc_like("\nEmail: " . $email . "\n") . '%', $skip)));
    }

    public static function export(string $email, int $page = 1): array
    {
        $out = [];
        $ids = self::of($email, 50 * (max(1, $page) - 1));
        foreach ($ids as $id) {
            $p     = get_post($id);
            $out[] = ['group_id' => 'beaver-pages-enquiries', 'group_label' => 'Enquiries', 'item_id' => 'enquiry-' . $id, 'data' => [['name' => 'Date', 'value' => $p->post_date], ['name' => 'Message', 'value' => nl2br($p->post_content)]]];
        }
        return ['data' => $out, 'done' => count($ids) < 50];
    }

    public static function erase(string $email): array
    {
        $ids = self::of($email);
        foreach ($ids as $id) {
            wp_delete_post($id, true);
        }
        return ['items_removed' => (bool) $ids, 'items_retained' => false, 'messages' => [], 'done' => count($ids) < 50];
    }

    /** The list for sites without one of their own. */
    public static function register(): void
    {
        register_post_type(self::TYPE, [
            'labels' => ['name' => 'Enquiries', 'singular_name' => 'Enquiry', 'edit_item' => 'Enquiry', 'not_found' => 'No enquiries yet.', 'search_items' => 'Search enquiries'], 'public' => false, 'show_ui' => true, 'show_in_menu' => 'beaver-pages',
            'supports' => ['title', 'editor'], 'capability_type' => 'page', 'map_meta_cap' => true, 'capabilities' => ['create_posts' => 'do_not_allow'], 'rewrite' => false, 'query_var' => false,
        ]);
    }
}
