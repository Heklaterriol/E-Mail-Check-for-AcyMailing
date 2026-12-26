<?php
/**
 * Plugin Name: E-Mail Check for AcyMailing
 * Description: Rates AcyMailing subscribers for suspicious e-mail addresses. Delete, deactivate or mark them as safe.
 * Text Domain: email-check-for-acymailing
 * Domain Path: /languages
 * Version: 1.0.0
 * Author: Hekla Terriol
 * Author URI: https://profiles.wordpress.org/heklaterriol/
 * Requires at least: 6.2
 * Requires Plugins: acymailing
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */

if (!defined('ABSPATH')) {
    exit;
}

/*
 * Database note: the plugin works on its own tables and on AcyMailing's tables, for which
 * WordPress has no API. Results must be current, so they are not cached.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery
 */

final class Echfam_Plugin
{
    const SLUG = 'email-check-for-acymailing';
    const PER_PAGE = 100;
    const VERSION = '1.0.0';
    const BATCH = 100;
    const TYPOS = [
        'gmial.com' => 'gmail.com', 'gmai.com' => 'gmail.com', 'gamil.com' => 'gmail.com', 'gnail.com' => 'gmail.com',
        'gmail.con' => 'gmail.com', 'gmail.co' => 'gmail.com', 'hotmial.com' => 'hotmail.com', 'hotmai.com' => 'hotmail.com',
        'hotmail.con' => 'hotmail.com', 'outlok.com' => 'outlook.com', 'yaho.com' => 'yahoo.com', 'gmx.ed' => 'gmx.de',
        'gmx.d' => 'gmx.de', 'web.ed' => 'web.de', 'bluewin.c' => 'bluewin.ch', 't-onlin.de' => 't-online.de',
    ];
    private static function messages()
    {
        return [
            'none' => __('Nothing selected.', 'email-check-for-acymailing'),
            /* translators: %d: a number */
            'unmarked' => __('Mark removed from %d entries.', 'email-check-for-acymailing'),
            /* translators: %d: a number */
            'safe' => __('%d entries marked as safe.', 'email-check-for-acymailing'),
            /* translators: %d: a number */
            'deactivated' => __('%d subscribers deactivated.', 'email-check-for-acymailing'),
            /* translators: %d: a number */
            'deleted' => __('%d subscribers deleted.', 'email-check-for-acymailing'),
            /* translators: %d: a number */
            'partial' => __('%d subscribers could not be deleted, the others were removed.', 'email-check-for-acymailing'),
            /* translators: %d: a number */
            'changed' => __('%d entries have changed since the scan and were not processed. Please scan again.', 'email-check-for-acymailing'),
            'noacym' => __('AcyMailing could not be loaded, nothing was changed.', 'email-check-for-acymailing'),
            /* translators: %d: a number */
            'skipped' => __('%d suspicious entries could not be saved and are missing from the list.', 'email-check-for-acymailing'),
            'saved' => __('Settings saved. Please scan again.', 'email-check-for-acymailing'),
        ];
    }

    private static function format_reasons($stored)
    {
        $list = json_decode($stored, true);
        if (!is_array($list)) {
            return $stored;
        }
        $labels = [
            'syntax' => __('Invalid syntax', 'email-check-for-acymailing'),
            'nomail' => __('Domain does not accept e-mail', 'email-check-for-acymailing'),
            'link' => __('Link in name', 'email-check-for-acymailing'),
            'disposable' => __('Disposable domain', 'email-check-for-acymailing'),
            /* translators: %s: name of a domain or word */
            'typo' => __('Typo? Meant %s', 'email-check-for-acymailing'),
            'blocked' => __('Blocked by your list', 'email-check-for-acymailing'),
            /* translators: %s: name of a domain or word */
            'nameword' => __('Forbidden word in name: %s', 'email-check-for-acymailing'),
            'namelen' => __('Name too long', 'email-check-for-acymailing'),
            'bounce' => __('Bounce recorded', 'email-check-for-acymailing'),
            'dots' => __('Unusually many dots', 'email-check-for-acymailing'),
            'consonants' => __('Long consonant sequence', 'email-check-for-acymailing'),
            'vowels' => __('Hardly any vowels', 'email-check-for-acymailing'),
            'digits' => __('Many digits', 'email-check-for-acymailing'),
            'role' => __('Role address', 'email-check-for-acymailing'),
            'random' => __('Name looks random', 'email-check-for-acymailing'),
            'unconfirmed' => __('Not confirmed', 'email-check-for-acymailing'),
        ];
        $out = [];
        foreach ($list as $r) {
            list($code, $points, $arg) = $r;
            $label = $labels[$code] ?? $code;
            $out[] = ($arg !== '' ? sprintf($label, $arg) : $label) . ($points ? ' (+' . $points . ')' : '');
        }
        return implode(', ', $out);
    }

    public static function load_language()
    {
        // Eine Datei für alle deutschen Varianten (de_DE, de_CH, de_AT, formal/informal).
        if (strpos(determine_locale(), 'de') === 0) {
            load_textdomain('email-check-for-acymailing', __DIR__ . '/languages/email-check-for-acymailing-de_DE.mo');
        }
    }

    public static function init()
    {
        register_activation_hook(__FILE__, [__CLASS__, 'install']);
        register_deactivation_hook(__FILE__, function () {
            foreach (['echfam_cleanup', 'echfam_scheduled_scan', 'echfam_scheduled_step'] as $hook) {
                wp_unschedule_hook($hook);
            }
        });
        add_action('admin_init', function () {
            if (get_option('echfam_version') !== self::VERSION) {
                self::install();
            }
        });
        add_action('echfam_cleanup', [__CLASS__, 'cleanup']);
        add_action('init', [__CLASS__, 'load_language']);
        add_filter('cron_schedules', function ($schedules) {
            $schedules['echfam_weekly'] = ['interval' => WEEK_IN_SECONDS, 'display' => 'echfam weekly'];
            $schedules['echfam_monthly'] = ['interval' => 30 * DAY_IN_SECONDS, 'display' => 'echfam monthly'];
            return $schedules;
        });
        add_action('echfam_scheduled_scan', [__CLASS__, 'scheduled_step']);
        add_action('echfam_scheduled_step', [__CLASS__, 'scheduled_step']);
        add_action('acym_load_installed_integrations', function (&$integrations) {
            if (self::settings()['check_acym']) {
                $integrations[] = ['className' => 'plgAcymEchfam', 'path' => __DIR__ . '/integration'];
            }
        }, 10, 1);
        add_filter('registration_errors', [__CLASS__, 'check_wp_registration'], 10, 3);
        add_filter('woocommerce_registration_errors', [__CLASS__, 'check_wp_registration'], 10, 3);
        add_action('admin_menu', function () {
            add_management_page(__('E-mail check', 'email-check-for-acymailing'), __('E-Mail Check for AcyMailing', 'email-check-for-acymailing'), 'manage_options', self::SLUG, [__CLASS__, 'page']);
        });
        add_action('wp_ajax_echfam_scan', [__CLASS__, 'ajax_scan']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('admin_post_echfam_action', [__CLASS__, 'handle_action']);
        add_action('admin_post_echfam_settings', [__CLASS__, 'save_settings']);
    }

    private static function table($name)
    {
        global $wpdb;
        return $wpdb->prefix . $name;
    }

    public static function install()
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta('CREATE TABLE ' . self::table('echfam_results') . " (
            user_id bigint(20) unsigned NOT NULL,
            email varchar(255) NOT NULL,
            name varchar(255) NOT NULL DEFAULT '',
            score int NOT NULL,
            reasons text NOT NULL,
            PRIMARY KEY  (user_id)
        ) $charset;");
        dbDelta('CREATE TABLE ' . self::table('echfam_whitelist') . " (
            user_id bigint(20) unsigned NOT NULL,
            email varchar(255) NOT NULL,
            marked_by bigint(20) unsigned NOT NULL,
            marked_at datetime NOT NULL,
            PRIMARY KEY  (user_id)
        ) $charset;");
        dbDelta('CREATE TABLE ' . self::table('echfam_log') . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            created datetime NOT NULL,
            action varchar(20) NOT NULL,
            email varchar(255) NOT NULL,
            reasons text NOT NULL,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY created (created)
        ) $charset;");
        if (!wp_next_scheduled('echfam_cleanup')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'echfam_cleanup');
        }
        update_option('echfam_version', self::VERSION, false);
    }

    /** Entfernt Einträge zu gelöschten oder geänderten Abonnenten. */
    public static function cleanup()
    {
        global $wpdb;
        $limit = gmdate('Y-m-d H:i:s', time() - (int) self::settings()['logdays'] * DAY_IN_SECONDS);
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE created < %s', self::table('echfam_log'), $limit));
        $users = self::table('acym_user');
        if (!self::column_exists($users, 'email')) {
            return;
        }
        foreach (['echfam_results', 'echfam_whitelist'] as $name) {
            $t = self::table($name);
            $wpdb->query($wpdb->prepare('DELETE t FROM %i t LEFT JOIN %i u ON u.id = t.user_id WHERE u.id IS NULL OR BINARY u.email <> BINARY t.email', $t, $users));
        }
    }

    private static function settings()
    {
        return wp_parse_args(get_option('echfam_settings', []), [
            'threshold' => 40, 'disposable' => '', 'safe' => '', 'blocked' => '', 'namewords' => '', 'namemax' => 0,
            'check_acym' => 0, 'check_wp' => 0, 'schedule' => '', 'notify' => 0, 'logdays' => 90,
        ]);
    }

    private static function words($text)
    {
        return array_filter(preg_split('/[\s,;]+/', strtolower($text)));
    }

    /* ---------- Prüfung ---------- */

    /** Punycode über intl oder die in WordPress enthaltene Requests-Bibliothek; null, wenn unmöglich. */
    private static function ascii_domain($domain)
    {
        $domain = strtolower(trim($domain, " \t."));
        if (!preg_match('/[^\x00-\x7F]/', $domain)) {
            return $domain;
        }
        if (function_exists('idn_to_ascii')) {
            return idn_to_ascii($domain) ?: $domain;
        }
        if (class_exists('WpOrg\Requests\IdnaEncoder')) {
            try {
                return \WpOrg\Requests\IdnaEncoder::encode($domain);
            } catch (\Exception $e) {
                return null;
            }
        }
        return null;
    }

    /** Vereinheitlicht Adressen, Domains und "@domain" für Vergleiche. */
    private static function canonical($entry)
    {
        $entry = trim($entry);
        $entry = function_exists('mb_strtolower') ? mb_strtolower($entry, 'UTF-8') : strtolower($entry);
        $at = strrpos($entry, '@');
        $local = $at === false ? '' : substr($entry, 0, $at);
        $domain = $at === false ? $entry : substr($entry, $at + 1);
        $ascii = self::ascii_domain($domain);
        $domain = $ascii === null ? $domain : $ascii;
        return $local === '' ? $domain : $local . '@' . $domain;
    }

    /** false = nimmt sicher keine Mail an; bei DNS-Fehlern true (keine Strafpunkte). */
    private static function accepts_mail($domain)
    {
        // Gegenprobe: Liefert der Resolver nicht einmal gmail.com, sind leere Antworten wertlos.
        static $dns_works = null;
        if ($dns_works === null) {
            // DNS-Warnungen würden die AJAX-Antwort zerstören.
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            $dns_works = (bool) @dns_get_record('gmail.com.', DNS_MX);
        }
        if (!$dns_works) {
            return true;
        }
        $key = 'echfam_dns_' . md5($domain);
        $cached = get_transient($key);
        if ($cached !== false) {
            return $cached === 'yes';
        }
        // DNS-Warnungen würden die AJAX-Antwort zerstören.
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        $mx = @dns_get_record($domain . '.', DNS_MX);
        if ($mx === false) {
            return true;
        }
        if ($mx) {
            $ok = !(count($mx) === 1 && in_array($mx[0]['target'], ['', '.'], true));
        } else {
            // DNS-Warnungen würden die AJAX-Antwort zerstören.
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            $a = @dns_get_record($domain . '.', DNS_A);
            // DNS-Warnungen würden die AJAX-Antwort zerstören.
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            $aaaa = @dns_get_record($domain . '.', DNS_AAAA);
            if ($a === false || $aaaa === false) {
                return true;
            }
            $ok = $a || $aaaa;
        }
        set_transient($key, $ok ? 'yes' : 'no', DAY_IN_SECONDS);
        return $ok;
    }

    /** Trifft die Domain selbst oder eine übergeordnete Domain einen Eintrag der Liste? */
    private static function in_domain_list($domain, array $list)
    {
        $parts = explode('.', $domain);
        while (count($parts) > 1) {
            if (isset($list[implode('.', $parts)])) {
                return true;
            }
            array_shift($parts);
        }
        return false;
    }

    private static function disposable_list()
    {
        static $list = null;
        if ($list === null) {
            $lines = file(__DIR__ . '/data/disposable.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $list = array_flip($lines ? $lines : []);
        }
        $own = array_map([__CLASS__, 'canonical'], self::words(self::settings()['disposable']));
        return $list + array_flip($own);
    }

    /** Erkennt URLs und auch nackte Domains wie "xxx.com" im Namen. */
    private static function has_link($name, $email)
    {
        // Manche tragen ihre eigene Adresse als Namen ein, das ist kein Link.
        if ($email !== '') {
            $name = str_ireplace($email, ' ', $name);
        }
        if (preg_match('~https?://|www\.|\[url~i', $name)) {
            return true;
        }
        $endings = 'com|net|org|info|biz|ru|cn|su|de|ch|at|uk|fr|it|nl|pl|ua|in|br|us|eu|io|co|me|cc|tv|ly|to|ws|tk|xyz|top|shop|site|online|store|club|live|link|click|icu|pro|vip|app|fun|buzz';
        return (bool) preg_match('~(?<![\p{L}\p{N}-])(?:[\p{L}\p{N}-]{2,}\.)+(?:' . $endings . ')(?![\p{L}\p{N}-])|(?<![\p{L}\p{N}])t\.me/~iu', $name);
    }

    public static function evaluate($user, $clicked, $bounces)
    {
        $s = self::settings();
        $email = self::canonical($user->email);
        $at = strrpos($email, '@');
        $local = $at === false ? '' : substr($email, 0, $at);
        $domain = $at === false ? '' : substr($email, $at + 1);

        $safe = array_map([__CLASS__, 'canonical'], self::words($s['safe']));
        if (in_array($email, $safe, true) || in_array($domain, $safe, true)) {
            return [0, []];
        }
        // Lässt sich eine Umlaut-Domain nicht umwandeln, wird sie nicht bemängelt.
        $unconvertible = (bool) preg_match('/[^\x00-\x7F]/', $domain);
        $check = $unconvertible ? preg_replace('/[^\x00-\x7F]+/', 'x', $domain) : $domain;
        if (!filter_var($local . '@' . $check, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE)) {
            return [100, [['syntax', 0, '']]];
        }
        if (!$unconvertible && !self::accepts_mail($domain)) {
            return [100, [['nomail', 0, '']]];
        }

        $score = 0;
        $reasons = [];
        $add = function ($points, $code, $arg = '') use (&$score, &$reasons) {
            $score += $points;
            $reasons[] = [$code, $points, $arg];
        };

        foreach (self::words($s['blocked']) as $entry) {
            $entry = self::canonical(ltrim($entry, '@'));
            $suffix = '.' . ltrim($entry, '.');
            if ($email === $entry || $domain === $entry || substr($domain, -strlen($suffix)) === $suffix) {
                $add(100, 'blocked');
                break;
            }
        }
        foreach (array_filter(array_map('trim', preg_split('/[,\r\n]+/', $s['namewords']))) as $word) {
            if (self::contains((string) $user->name, $word)) {
                $add(100, 'nameword', $word);
                break;
            }
        }
        $length = function_exists('mb_strlen') ? mb_strlen((string) $user->name, 'UTF-8') : strlen((string) $user->name);
        if ((int) $s['namemax'] > 0 && $length > (int) $s['namemax']) {
            $add(100, 'namelen');
        }
        if (self::in_domain_list($domain, self::disposable_list())) {
            $add(60, 'disposable');
        }
        if (isset(self::TYPOS[$domain])) {
            $add(50, 'typo', self::TYPOS[$domain]);
        }
        if ($bounces > 0) {
            $add(min(60, 30 * $bounces), 'bounce');
        }
        $name = trim((string) $user->name);
        $link = self::has_link($name, (string) $user->email);
        if ($link) {
            $add(60, 'link');
        }
        // Ein Klick entkräftet nur die Muster-Indizien, nicht Wegwerf-Domain oder Bounce.
        if ($clicked) {
            return [min(100, $score), $reasons];
        }
        $base = explode('+', $local)[0];
        $dots = substr_count($base, '.');
        $gmail = $domain === 'gmail.com' || $domain === 'googlemail.com';
        if ($dots >= 4 || ($gmail && $dots >= 3)) {
            $add(40, 'dots');
        }
        $letters = preg_replace('/[^a-z]/', '', $base);
        $sounds = str_replace(['tsch', 'sch', 'ch', 'ck', 'ph', 'th'], 'X', $base);
        if (preg_match('/[bcdfghjklmnpqrstvwxzX]{6,}/', $sounds)) {
            $add(25, 'consonants');
        }
        if (strlen($letters) >= 8 && preg_match_all('/[aeiouy]/', $letters) / strlen($letters) < 0.15) {
            $add(20, 'vowels');
        }
        if (preg_match_all('/\d/', $base) >= 6) {
            $add(15, 'digits');
        }
        if (in_array($base, ['info', 'admin', 'office', 'kontakt', 'contact', 'sales', 'webmaster', 'noreply', 'no-reply'], true)) {
            $add(10, 'role');
        }

        if (!$link && preg_match_all('/[a-z][A-Z]/', $name) >= 3) {
            $add(30, 'random');
        }
        if (!(int) $user->confirmed) {
            $add(15, 'unconfirmed');
        }

        return [min(100, $score), $reasons];
    }

    private static function contains($text, $word)
    {
        return function_exists('mb_stripos') ? mb_stripos($text, $word, 0, 'UTF-8') !== false : stripos($text, $word) !== false;
    }

    /* ---------- Schutz bei der Anmeldung ---------- */

    /** Leerer Text = erlaubt. Blockiert nur klare Fälle, keine Muster-Vermutungen. */
    public static function check_registration($email, $name)
    {
        $user = (object) ['email' => $email, 'name' => $name, 'confirmed' => 1];
        list(, $reasons) = self::evaluate($user, true, 0);
        $hard = ['syntax', 'nomail', 'link', 'disposable', 'blocked', 'nameword', 'namelen'];
        $hits = array_values(array_filter($reasons, function ($r) use ($hard) {
            return in_array($r[0], $hard, true);
        }));
        if (!$hits) {
            return '';
        }
        self::log('blocked', $email, wp_json_encode($hits));
        return in_array($hits[0][0], ['link', 'nameword', 'namelen'], true)
            ? __('Please enter a valid name.', 'email-check-for-acymailing')
            : __('Please enter a valid e-mail address.', 'email-check-for-acymailing');
    }

    public static function check_wp_registration($errors, $login, $email)
    {
        if (self::settings()['check_wp'] && $email !== '') {
            $message = self::check_registration($email, $login);
            if ($message !== '') {
                $errors->add('echfam_blocked', esc_html($message));
            }
        }
        return $errors;
    }

    private static function log($action, $email, $reasons = '')
    {
        global $wpdb;
        $wpdb->insert(self::table('echfam_log'), [
            'created' => gmdate('Y-m-d H:i:s'),
            'action'  => $action,
            'email'   => (string) $email,
            'reasons' => $reasons,
            'user_id' => get_current_user_id(),
        ]);
    }

    private static function column_exists($table, $column)
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table
            && $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, $column)) !== null;
    }

    private static function db_check()
    {
        global $wpdb;
        if ($wpdb->last_error !== '') {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped on output
            throw new RuntimeException(__('Database error:', 'email-check-for-acymailing') . ' ' . $wpdb->last_error);
        }
    }

    public static function ajax_scan()
    {
        check_ajax_referer('echfam_scan');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'email-check-for-acymailing'), 403);
        }
        try {
            wp_send_json_success(self::scan_step(isset($_POST['last']) ? absint($_POST['last']) : 0));
        } catch (RuntimeException $e) {
            wp_send_json_error($e->getMessage());
        }
    }

    public static function scheduled_step($last = 0)
    {
        try {
            $step = self::scan_step((int) $last);
        } catch (RuntimeException $e) {
            set_transient('echfam_error', $e->getMessage(), WEEK_IN_SECONDS);
            return;
        }
        if (!$step['finished']) {
            wp_schedule_single_event(time() + 30, 'echfam_scheduled_step', [$step['last']]);
            return;
        }
        global $wpdb;
        $total = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', self::table('echfam_results')));
        if ($total && self::settings()['notify']) {
            wp_mail(
                get_option('admin_email'),
                __('E-Mail Check for AcyMailing', 'email-check-for-acymailing'),
                /* translators: %d: a number */
                sprintf(__('The scheduled scan found %d suspicious subscribers.', 'email-check-for-acymailing'), $total)
                    . "\n\n" . admin_url('tools.php?page=' . self::SLUG)
            );
        }
    }

    private static function scan_step($last)
    {
        global $wpdb;
        $users = self::table('acym_user');
        if (!self::column_exists($users, 'email')) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped on output
            throw new RuntimeException(__('AcyMailing table not found.', 'email-check-for-acymailing'));
        }
        $results = self::table('echfam_results');

        if ($last === 0) {
            $wpdb->query($wpdb->prepare('DELETE FROM %i', $results));
            self::db_check();
            self::cleanup();
            self::db_check();
        }

        $batch = $wpdb->get_results($wpdb->prepare('SELECT id, email, name, confirmed FROM %i WHERE id > %d ORDER BY id LIMIT %d', $users, $last, self::BATCH));
        self::db_check();
        $stats = self::table('acym_user_stat');
        $clicks = self::table('acym_url_click');
        $has_bounce = self::column_exists($stats, 'bounce');
        $has_click = self::column_exists($clicks, 'user_id');
        $threshold = (int) self::settings()['threshold'];
        $start = time();
        $done = 0;
        $skipped = 0;

        foreach ($batch as $user) {
            $last = (int) $user->id;
            $done++;
            $safe = $wpdb->get_var($wpdb->prepare('SELECT email FROM %i WHERE user_id = %d', self::table('echfam_whitelist'), $user->id));
            self::db_check();
            if ($safe === null || strcasecmp($safe, $user->email) !== 0) {
                $clicked = $has_click && $wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i WHERE user_id = %d LIMIT 1', $clicks, $user->id));
                self::db_check();
                $bounces = $has_bounce ? (int) $wpdb->get_var($wpdb->prepare('SELECT SUM(bounce) FROM %i WHERE user_id = %d', $stats, $user->id)) : 0;
                self::db_check();
                list($score, $reasons) = self::evaluate($user, $clicked, $bounces);
                if ($score >= $threshold) {
                    $row = [
                        'user_id' => $user->id,
                        'email'   => $user->email,
                        'name'    => (string) $user->name,
                        'score'   => $score,
                        'reasons' => wp_json_encode($reasons),
                    ];
                    if ($wpdb->replace($results, $row) === false) {
                        // Alte utf8-Tabellen können z. B. keine Emojis speichern.
                        $row['name'] = (string) preg_replace('/[^\x{0000}-\x{FFFF}]/u', '?', $row['name']);
                        if ($wpdb->replace($results, $row) === false) {
                            $skipped++;
                        }
                    }
                }
            }
            if (time() - $start > 15) {
                break;
            }
        }

        return (['last' => $last, 'done' => $done, 'skipped' => $skipped, 'finished' => !$batch || (count($batch) < self::BATCH && $done === count($batch))]);
    }

    /* ---------- Aktionen ---------- */

    private static function back($code, $count = 0, $tab = 'results', $changed = 0)
    {
        wp_safe_redirect(add_query_arg(['page' => self::SLUG, 'tab' => $tab, 'msg' => $code, 'n' => (int) $count, 'c' => (int) $changed], admin_url('tools.php')));
        exit;
    }


    private static function load_acym()
    {
        $init = WP_PLUGIN_DIR . '/acymailing/back/Core/init.php';
        if (!file_exists($init)) {
            return false;
        }
        include_once $init;
        return class_exists('AcyMailing\Classes\UserClass');
    }

    public static function handle_action()
    {
        global $wpdb;
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied', 'email-check-for-acymailing'), 403);
        }
        check_admin_referer('echfam_action');
        $ids = isset($_POST['ids']) ? array_values(array_filter(array_map('absint', (array) $_POST['ids']))) : [];
        $do = isset($_POST['do']) ? sanitize_key($_POST['do']) : '';
        if (!$ids || !in_array($do, ['unmark', 'safe', 'deactivate', 'delete'], true)) {
            self::back('none');
        }
        // Nur Platzhalter (%d), die Werte gehen durch prepare().
        $in = implode(',', array_fill(0, count($ids), '%d'));
        $results = self::table('echfam_results');
        $white = self::table('echfam_whitelist');
        $users = self::table('acym_user');

        if ($do === 'unmark') {
            // $in enthält ausschliesslich %d-Platzhalter.
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
            foreach ($wpdb->get_col($wpdb->prepare("SELECT email FROM %i WHERE user_id IN ($in)", array_merge([$white], $ids))) as $email) {
                self::log('unmarked', $email);
            }
            // $in enthält ausschliesslich %d-Platzhalter.
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
            $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE user_id IN ($in)", array_merge([$white], $ids)));
            self::back('unmarked', count($ids), 'safe');
        }

        // Nur Einträge bearbeiten, deren Adresse noch der geprüften entspricht.
        // $in enthält ausschliesslich %d-Platzhalter.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
        $rows = $wpdb->get_results($wpdb->prepare("SELECT r.user_id, r.email, r.reasons FROM %i r INNER JOIN %i u ON u.id = r.user_id AND BINARY u.email = BINARY r.email WHERE r.user_id IN ($in)", array_merge([$results, $users], $ids)));
        $valid = array_map('intval', wp_list_pluck($rows, 'user_id'));
        $changed = count($ids) - count($valid);
        if (!$valid) {
            self::cleanup();
            self::back('changed', $changed);
        }
        $ids = $valid;
        $in = implode(',', array_fill(0, count($ids), '%d'));

        if ($do === 'safe') {
            foreach ($rows as $row) {
                $wpdb->replace($white, ['user_id' => $row->user_id, 'email' => $row->email, 'marked_by' => get_current_user_id(), 'marked_at' => current_time('mysql')]);
            }
            $code = 'safe';
        } else {
            if (!self::load_acym()) {
                self::back('noacym');
            }
            $class = new \AcyMailing\Classes\UserClass();
            if ($do === 'deactivate') {
                $class->deactivate($valid);
                $code = 'deactivated';
            } else {
                // Zweiter Parameter = forceDelete: sonst filtert AcyMailing die IDs nach seinen eigenen
                // Rechten und löscht unter Umständen nichts. Die Berechtigung ist oben bereits geprüft.
                try {
                    $class->delete($ids, true);
                } catch (\Throwable $e) {
                    set_transient('echfam_error', $e->getMessage(), MINUTE_IN_SECONDS * 5);
                }
                if ($wpdb->last_error !== '') {
                    set_transient('echfam_error', $wpdb->last_error, MINUTE_IN_SECONDS * 5);
                }
                // $in enthält ausschliesslich %d-Platzhalter.
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
                $left = array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT id FROM %i WHERE id IN ($in)", array_merge([$users], $ids))));
                foreach ($rows as $row) {
                    if (!in_array((int) $row->user_id, $left, true)) {
                        self::log('deleted', $row->email, $row->reasons);
                    }
                }
                self::cleanup();
                if ($left) {
                    self::back('partial', count($left), 'results', $changed);
                }
                $code = 'deleted';
            }
        }
        if ($code !== 'deleted') {
            foreach ($rows as $row) {
                self::log($code, $row->email, $row->reasons);
            }
        }
        // $in enthält ausschliesslich %d-Platzhalter.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
        $wpdb->query($wpdb->prepare("DELETE FROM %i WHERE user_id IN ($in)", array_merge([$results], $ids)));
        self::back($code, count($valid), 'results', $changed);
    }

    public static function save_settings()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied', 'email-check-for-acymailing'), 403);
        }
        check_admin_referer('echfam_settings');
        // Nonce is checked above; the sniff does not see this inside the closure.
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $text = function ($key) {
            return sanitize_textarea_field(wp_unslash($_POST[$key] ?? ''));
        };
        $schedule = sanitize_key($_POST['schedule'] ?? '');
        $schedule = in_array($schedule, ['echfam_weekly', 'echfam_monthly'], true) ? $schedule : '';
        $old = self::settings()['schedule'];
        update_option('echfam_settings', [
            'threshold'  => max(1, min(100, absint($_POST['threshold'] ?? 40))),
            'disposable' => $text('disposable'),
            'safe'       => $text('safe'),
            'blocked'    => $text('blocked'),
            'namewords'  => $text('namewords'),
            'namemax'    => absint($_POST['namemax'] ?? 0),
            'check_acym' => empty($_POST['check_acym']) ? 0 : 1,
            'check_wp'   => empty($_POST['check_wp']) ? 0 : 1,
            'schedule'   => $schedule,
            'notify'     => empty($_POST['notify']) ? 0 : 1,
            'logdays'    => max(1, absint($_POST['logdays'] ?? 90)),
        ]);
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ($schedule !== $old) {
            wp_unschedule_hook('echfam_scheduled_scan');
            wp_unschedule_hook('echfam_scheduled_step');
            if ($schedule) {
                wp_schedule_event(time() + HOUR_IN_SECONDS, $schedule, 'echfam_scheduled_scan');
            }
        }
        self::back('saved', 0, 'settings');
    }

    /* ---------- Oberfläche ---------- */

    public static function page()
    {
        if (!current_user_can('manage_options')) {
            return;
        }
        // Read-only display parameters, nothing is changed based on them.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $changed = absint($_GET['c'] ?? 0);
        $error = get_transient('echfam_error');
        if ($error) {
            delete_transient('echfam_error');
            echo '<div class="notice notice-error"><p>' . esc_html($error) . '</p></div>';
        }
        $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'results';
        echo '<div class="wrap"><h1>' . esc_html__('E-Mail Check for AcyMailing', 'email-check-for-acymailing') . '</h1>';
        $code = isset($_GET['msg']) ? sanitize_key($_GET['msg']) : '';
        if (isset(self::messages()[$code])) {
            echo '<div class="notice notice-info"><p>' . esc_html(sprintf(self::messages()[$code], absint($_GET['n'] ?? 0))) . '</p></div>';
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ($changed) {
            echo '<div class="notice notice-warning"><p>' . esc_html(sprintf(self::messages()['changed'], $changed)) . '</p></div>';
        }
        echo '<h2 class="nav-tab-wrapper">';
        foreach (['results' => __('Suspicious', 'email-check-for-acymailing'), 'safe' => __('Safe', 'email-check-for-acymailing'), 'test' => __('Single test', 'email-check-for-acymailing'), 'log' => __('Log', 'email-check-for-acymailing'), 'settings' => __('Settings', 'email-check-for-acymailing')] as $key => $label) {
            printf('<a class="nav-tab %s" href="%s">%s</a>', $tab === $key ? 'nav-tab-active' : '', esc_url(admin_url('tools.php?page=' . self::SLUG . '&tab=' . $key)), esc_html($label));
        }
        echo '</h2>';
        if ($tab === 'settings') {
            self::settings_form();
        } elseif ($tab === 'test') {
            self::single_test();
        } elseif ($tab === 'log') {
            self::log_list();
        } else {
            self::listing($tab === 'safe');
        }
        echo '</div>';
    }

    private static function settings_form()
    {
        $s = self::settings();
        $area = function ($key, $label) use ($s) {
            echo '<p><label>' . esc_html($label) . '<br><textarea name="' . esc_attr($key) . '" rows="4" cols="60">' . esc_textarea($s[$key]) . '</textarea></label></p>';
        };
        $number = function ($key, $label) use ($s) {
            echo '<p><label>' . esc_html($label) . '<br><input type="number" min="0" name="' . esc_attr($key) . '" value="' . (int) $s[$key] . '"></label></p>';
        };
        $box = function ($key, $label) use ($s) {
            echo '<p><label><input type="checkbox" name="' . esc_attr($key) . '" value="1" ' . checked($s[$key], 1, false) . '> ' . esc_html($label) . '</label></p>';
        };
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="echfam_settings">';
        wp_nonce_field('echfam_settings');
        echo '<h2>' . esc_html(__('Rules', 'email-check-for-acymailing')) . '</h2>';
        $number('threshold', __('Threshold (1–100)', 'email-check-for-acymailing'));
        $area('safe', __('Exceptions (addresses or domains)', 'email-check-for-acymailing'));
        $area('blocked', __('Blocked addresses, domains or endings such as .ru', 'email-check-for-acymailing'));
        $area('disposable', __('Additional disposable domains', 'email-check-for-acymailing'));
        $area('namewords', __('Forbidden words in names (comma separated)', 'email-check-for-acymailing'));
        $number('namemax', __('Maximum name length (0 = no limit)', 'email-check-for-acymailing'));
        echo '<h2>' . esc_html(__('Protection at signup', 'email-check-for-acymailing')) . '</h2>';
        $box('check_acym', __('Check new AcyMailing subscribers', 'email-check-for-acymailing'));
        $box('check_wp', __('Check WordPress and WooCommerce registrations', 'email-check-for-acymailing'));
        echo '<h2>' . esc_html(__('Scheduled scan and log', 'email-check-for-acymailing')) . '</h2>';
        echo '<p><label>' . esc_html(__('Scan automatically', 'email-check-for-acymailing')) . '<br><select name="schedule">';
        foreach (['' => __('Off', 'email-check-for-acymailing'), 'echfam_weekly' => __('Weekly', 'email-check-for-acymailing'), 'echfam_monthly' => __('Monthly', 'email-check-for-acymailing')] as $value => $label) {
            echo '<option value="' . esc_attr($value) . '" ' . selected($s['schedule'], $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select></label></p>';
        $box('notify', __('Send an e-mail to the administrator when something is found', 'email-check-for-acymailing'));
        $number('logdays', __('Keep log entries for this many days', 'email-check-for-acymailing'));
        submit_button(__('Save', 'email-check-for-acymailing'));
        echo '</form>';
    }

    private static function single_test()
    {
        $email = '';
        $name = '';
        if (isset($_POST['echfam_email'])) {
            check_admin_referer('echfam_test');
            $email = sanitize_text_field(wp_unslash($_POST['echfam_email']));
            $name = sanitize_text_field(wp_unslash($_POST['echfam_name'] ?? ''));
        }
        echo '<form method="post">';
        wp_nonce_field('echfam_test');
        echo '<p><label>' . esc_html(__('E-mail', 'email-check-for-acymailing')) . '<br><input type="text" class="regular-text" name="echfam_email" value="' . esc_attr($email) . '" required></label></p>';
        echo '<p><label>' . esc_html(__('Name', 'email-check-for-acymailing')) . '<br><input type="text" class="regular-text" name="echfam_name" value="' . esc_attr($name) . '"></label></p>';
        submit_button(__('Test', 'email-check-for-acymailing'));
        echo '</form>';
        if ($email === '') {
            return;
        }
        // Wie ein unbestätigter Abonnent ohne Klicks und Bounces.
        list($score, $reasons) = self::evaluate((object) ['email' => $email, 'name' => $name, 'confirmed' => 0], false, 0);
        $listed = $score >= (int) self::settings()['threshold'];
        /* translators: %d: a number */
        echo '<p><strong>' . esc_html(sprintf(__('Score: %d', 'email-check-for-acymailing'), $score)) . '</strong> – ';
        echo esc_html($listed ? __('would be listed as suspicious', 'email-check-for-acymailing') : __('would not be listed', 'email-check-for-acymailing')) . '</p>';
        echo '<p>' . esc_html(self::format_reasons(wp_json_encode($reasons))) . '</p>';
    }

    private static function log_list()
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT 500', self::table('echfam_log')));
        $actions = [
            'blocked' => __('Signup blocked', 'email-check-for-acymailing'), 'deleted' => __('Deleted', 'email-check-for-acymailing'), 'deactivated' => __('Deactivated', 'email-check-for-acymailing'),
            'safe' => __('Marked as safe', 'email-check-for-acymailing'), 'unmarked' => __('Mark removed', 'email-check-for-acymailing'),
        ];
        echo '<p>' . esc_html(__('The latest 500 entries', 'email-check-for-acymailing')) . '</p><table class="widefat striped"><thead><tr><th>'
            . esc_html(__('Date', 'email-check-for-acymailing')) . '</th><th>' . esc_html(__('Action', 'email-check-for-acymailing')) . '</th><th>' . esc_html(__('E-mail', 'email-check-for-acymailing')) . '</th><th>'
            . esc_html(__('Reasons', 'email-check-for-acymailing')) . '</th></tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr><td>' . esc_html(get_date_from_gmt($row->created)) . '</td><td>' . esc_html($actions[$row->action] ?? $row->action)
                . '</td><td>' . esc_html($row->email) . '</td><td>' . esc_html(self::format_reasons($row->reasons)) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    private static function status_icon($on)
    {
        $label = $on ? esc_attr__('Yes', 'email-check-for-acymailing') : esc_attr__('No', 'email-check-for-acymailing');
        $class = $on ? 'acymicon-check-circle acym__color__green' : 'acymicon-times-circle acym__color__red';
        return '<i class="' . $class . '" title="' . $label . '" aria-label="' . $label . '" role="img"></i>';
    }

    /** Bindet die Icon-Schrift von AcyMailing ein; ohne Schrift werden normale Zeichen angezeigt. */
    public static function assets($hook)
    {
        if ($hook !== 'tools_page_' . self::SLUG) {
            return;
        }
        wp_enqueue_script('echfam-admin', plugins_url('assets/admin.js', __FILE__), [], self::VERSION, true);
        wp_localize_script('echfam-admin', 'echfamData', [
            'nonce'   => wp_create_nonce('echfam_scan'),
            /* translators: %d: number of subscribers checked so far */
            'checked' => __('%d checked …', 'email-check-for-acymailing'),
            'error'   => __('Error:', 'email-check-for-acymailing'),
        ]);
        wp_register_style('echfam-admin', false, [], self::VERSION);
        wp_enqueue_style('echfam-admin');
        wp_add_inline_style('echfam-admin', self::icon_css());
    }

    private static function icon_css()
    {
        $base = WP_PLUGIN_DIR . '/acymailing/media';
        $font = '';
        foreach (['', '/*', '/*/*'] as $depth) {
            $found = glob($base . $depth . '/fonts/acymicon.woff2');
            if ($found) {
                $font = plugins_url(substr($found[0], strlen(WP_PLUGIN_DIR) + 1));
                break;
            }
        }
        $check = $font ? '\\e206' : '\\2714';
        $times = $font ? '\\ef08' : '\\2716';
        $css = '';
        if ($font) {
            $css .= '@font-face{font-family:"acymicon";src:url("' . esc_url_raw($font) . '") format("woff2")}';
        }
        $css .= '#echfam-list i[class^="acymicon-"]{font-family:' . ($font ? '"acymicon"' : 'inherit') . ';font-style:normal;font-size:18px}'
            . '#echfam-list .acymicon-check-circle::before{content:"' . $check . '"}'
            . '#echfam-list .acymicon-times-circle::before{content:"' . $times . '"}'
            . '#echfam-list .acym__color__green{color:#00a32a}#echfam-list .acym__color__red{color:#d63638}';
        return $css;
    }

    private static function listing($safe)
    {
        global $wpdb;
        self::cleanup();
        $table = self::table($safe ? 'echfam_whitelist' : 'echfam_results');
        $order = $safe ? 't.marked_at DESC' : 't.score DESC, t.user_id';
        $total = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $table));
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination
        $paged = min($pages, max(1, absint($_GET['paged'] ?? 1)));
        $users = self::table('acym_user');
        // $order ist eine von zwei festen Zeichenketten.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $rows = $wpdb->get_results($wpdb->prepare("SELECT t.*, u.name AS acy_name, u.active, u.confirmed, u.creation_date FROM %i t LEFT JOIN %i u ON u.id = t.user_id ORDER BY $order LIMIT %d OFFSET %d", $table, $users, self::PER_PAGE, ($paged - 1) * self::PER_PAGE));

        if (!$safe) {
            echo '<p><button class="button button-primary" id="echfam-scan">' . esc_html__('Start scan', 'email-check-for-acymailing') . '</button> <span id="echfam-status"></span></p>';
        }
        /* translators: %d: a number */
        echo '<p>' . esc_html(sprintf(__('Entries: %d', 'email-check-for-acymailing'), $total)) . '</p>';
        echo '<form id="echfam-list" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="echfam_action">';
        wp_nonce_field('echfam_action');
        echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox"></td><th>' . esc_html__('E-mail', 'email-check-for-acymailing') . '</th>';
        echo '<th>' . esc_html__('Name', 'email-check-for-acymailing') . '</th><th>' . esc_html__('Active', 'email-check-for-acymailing') . '</th><th>'
            . esc_html__('Confirmed', 'email-check-for-acymailing') . '</th><th>' . esc_html__('Registered on', 'email-check-for-acymailing') . '</th>';
        echo $safe
            ? '<th>' . esc_html__('Marked on', 'email-check-for-acymailing') . '</th>'
            : '<th>' . esc_html__('Score', 'email-check-for-acymailing') . '</th><th>' . esc_html__('Reasons', 'email-check-for-acymailing') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            $url = admin_url('admin.php?page=acymailing_users&ctrl=users&task=edit&userId=' . (int) $row->user_id);
            // Gespeicherte Daten sind in UTC; Anzeige in der Zeitzone der Website.
            $registered = $row->creation_date ? get_date_from_gmt($row->creation_date, get_option('date_format') . ' H:i') : '';
            echo '<tr><th class="check-column"><input type="checkbox" name="ids[]" value="' . (int) $row->user_id . '"></th>';
            echo '<td><a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . esc_html($row->email) . '</a></td>';
            echo '<td>' . esc_html((string) $row->acy_name) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- status_icon() escapes its output
            echo '<td>' . self::status_icon($row->active) . '</td><td>' . self::status_icon($row->confirmed) . '</td>';
            echo '<td>' . esc_html($registered) . '</td>';
            if ($safe) {
                echo '<td>' . esc_html($row->marked_at) . '</td>';
            } else {
                echo '<td>' . (int) $row->score . '</td><td>' . esc_html(self::format_reasons($row->reasons)) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table><p>';
        if ($safe) {
            echo '<button class="button" name="do" value="unmark">' . esc_html__('Remove mark', 'email-check-for-acymailing') . '</button>';
        } else {
            echo '<button class="button" name="do" value="safe">' . esc_html__('Mark as safe', 'email-check-for-acymailing') . '</button> ';
            echo '<button class="button" name="do" value="deactivate" data-echfam-confirm="' . esc_attr(__('Deactivate selected?', 'email-check-for-acymailing')) . '">' . esc_html__('Deactivate', 'email-check-for-acymailing') . '</button> ';
            echo '<button class="button button-link-delete" name="do" value="delete" data-echfam-confirm="' . esc_attr(__('Permanently delete selected?', 'email-check-for-acymailing')) . '">' . esc_html__('Delete', 'email-check-for-acymailing') . '</button>';
        }
        echo '</p></form>';
        echo wp_kses_post((string) paginate_links(['base' => add_query_arg('paged', '%#%', remove_query_arg(['msg', 'n', 'c'])), 'format' => '', 'current' => $paged, 'total' => $pages]));
    }
}

Echfam_Plugin::init();
