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
        $ip    = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $same  = 'bp_ask_' . md5(wp_json_encode($a) . $page->ID . $ip);
        $count = 'bp_asks_' . md5($ip . wp_salt('nonce'));
        // One after another, so that many at the same moment are counted too.
        $may = Beaver_Pages_Store::alone('ask' . substr(md5($ip), 0, 8), static function () use ($same, $count): string {
            if (get_transient($same)) {
                return 'twice';
            }
            $n = (int) get_transient($count);
            if ($n >= 20) {
                return 'many';
            }
            set_transient($count, $n + 1, 10 * MINUTE_IN_SECONDS);
            set_transient($same, 1, 10 * MINUTE_IN_SECONDS); // before the emails, which can take seconds
            return 'yes';
        });
        if ($may === 'twice') {
            $done();
        }
        if ($may !== 'yes') {
            self::stop('Too many messages came from your connection. Please try again in ten minutes.', 429);
        }
        if (! self::keep($a, $page, is_string($form['to'] ?? null) ? sanitize_email($form['to']) : '')) {
            delete_transient($same);
            self::stop('Your message could not be sent just now. Please go back and try again, or write to us in another way. What you typed is still there.', 500);
        }
        $done();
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

    /** Stored and mailed. False only when both failed: an enquiry is never lost quietly. */
    private static function keep(array $a, WP_Post $page, string $to): bool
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
            $sent = att_core_send_inquiry_email((int) $id, $one);
            if ($id && function_exists('att_core_send_visitor_confirmation')) {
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
        $sent = wp_mail(is_email($to) ? $to : (string) get_option('admin_email'), 'New enquiry from ' . $a['who'] . ': ' . $title, $text, ['Reply-To: ' . str_replace(['<', '>', '"', ',', ';'], '', $a['who']) . ' <' . $a['email'] . '>']);
        return $id || $sent;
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
