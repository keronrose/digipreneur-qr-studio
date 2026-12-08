<?php
/**
 * Plugin Name: Digipreneur QR Studio
 * Description: Private QR studio with local PNG/SVG generation and editable first-party shortlinks.
 * Version: 1.2.1
 * Author: Digipreneur Network
 * License: GPL-2.0-or-later
 * Requires at least: 6.4
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) { exit; }

// These are plugin-owned tables. Redirect counters and administrative reports must reflect current data.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
final class DPQR_Studio {
    const VERSION = '1.2.1';
    public static function table($name) { global $wpdb; return $wpdb->prefix . 'dpqr_' . $name; }
    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $codes = self::table('codes'); $stats = self::table('stats'); $visitors = self::table('visitors');
        dbDelta("CREATE TABLE $codes (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slug varchar(64) NOT NULL,
            title varchar(160) NOT NULL DEFAULT '',
            destination text NOT NULL,
            mode varchar(8) NOT NULL DEFAULT 'dynamic',
            caption varchar(100) NOT NULL DEFAULT '',
            enabled tinyint(1) NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug)
        ) $charset;");
        dbDelta("CREATE TABLE $stats (
            code_id bigint(20) unsigned NOT NULL,
            day date NOT NULL,
            visits bigint(20) unsigned NOT NULL DEFAULT 0,
            uniques bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (code_id,day)
        ) $charset;");
        dbDelta("CREATE TABLE $visitors (
            code_id bigint(20) unsigned NOT NULL,
            day date NOT NULL,
            token char(64) NOT NULL,
            visits int unsigned NOT NULL DEFAULT 1,
            PRIMARY KEY  (code_id,day,token)
        ) $charset;");
        if (!wp_next_scheduled('dpqr_cleanup')) { wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'dpqr_cleanup'); }
        self::install_activity_table();
        update_option('dpqr_version', self::VERSION, false);
    }
    private static function install_activity_table() {
        if (get_option('dpqr_activity_since')) { return; }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $activity = self::table('activity');
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $activity (
            code_id bigint(20) unsigned NOT NULL,
            day date NOT NULL,
            bucket varchar(16) NOT NULL,
            visits bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (code_id,day,bucket),
            KEY day (day)
        ) $charset;");
        $wpdb->get_var($wpdb->prepare('SELECT 1 FROM %i LIMIT 1', $activity));
        if (!$wpdb->last_error) {
            update_option('dpqr_activity_since', gmdate('Y-m-d'), true);
        }
    }
    public static function maybe_upgrade() {
        if (current_user_can('manage_options')) { self::install_activity_table(); }
    }
    public static function deactivate() { wp_clear_scheduled_hook('dpqr_cleanup'); }
    public static function cleanup() {
        global $wpdb;
        $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE day < %s', self::table('visitors'), gmdate('Y-m-d', time()-2*DAY_IN_SECONDS)));
    }
    public static function validate_url($raw) {
        if (!is_string($raw) || strlen($raw) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $raw) || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $raw)) {
            return new WP_Error('url', 'Enter a complete HTTP or HTTPS URL, without spaces or control characters (maximum 2,048 characters).');
        }
        $p = wp_parse_url($raw);
        if (!$p || empty($p['host']) || empty($p['scheme']) || !in_array(strtolower($p['scheme']), array('http','https'), true) || isset($p['user']) || isset($p['pass']) || (isset($p['port']) && !in_array($p['port'], array(80,443), true))) {
            return new WP_Error('url', 'Use a public HTTP or HTTPS address without login credentials or custom ports.');
        }
        $host = strtolower(rtrim($p['host'], '.'));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) { return new WP_Error('url', 'Private and reserved IP addresses are not supported.'); }
        } elseif (!preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $host) || preg_match('/\.(?:local|localhost|internal|test|invalid|example)$/i', $host)) {
            return new WP_Error('url', 'Use a public domain name. For international domains, use the punycode address.');
        }
        $home = wp_parse_url(home_url('/'));
        $base = rtrim(isset($home['path']) ? $home['path'] : '', '/');
        $path = isset($p['path']) ? rawurldecode($p['path']) : '/';
        $path = preg_replace('~/+~', '/', $path);
        $parts = array(); foreach (explode('/', $path) as $part) { if ($part === '..') { array_pop($parts); } elseif ($part !== '.' && $part !== '') { $parts[] = $part; } }
        $path = '/' . implode('/', $parts);
        if ($host === strtolower($home['host']) && ($path === $base.'/go' || strpos($path, $base.'/go/') === 0)) {
            return new WP_Error('loop', 'Choose the final destination, not another /go/ link on this site.');
        }
        $clean = esc_url_raw($raw, array('http','https'));
        return $clean === $raw ? $clean : new WP_Error('url', 'This URL contains unsupported characters. Encode them and try again.');
    }
    public static function short_url($slug) { return home_url('/go/' . $slug); }
    public static function record($row) {
        return array('id'=>(int)$row->id, 'title'=>$row->title, 'destination'=>$row->destination, 'mode'=>$row->mode, 'slug'=>$row->slug, 'caption'=>$row->caption, 'enabled'=>(bool)$row->enabled, 'encoded'=>$row->mode==='dynamic' ? self::short_url($row->slug) : $row->destination);
    }
    public static function guard() {
        if (!current_user_can('manage_options')) { wp_send_json_error(array('message'=>'Administrator access required.'), 403); }
        check_ajax_referer('dpqr_admin', 'nonce');
    }
    private static function input($key, $default = '') {
        // Each AJAX handler calls guard() first. Callers validate or sanitize the specific field.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : $default;
    }
    private static function server_value($key, $default = '') {
        return isset($_SERVER[$key]) && is_string($_SERVER[$key]) ? sanitize_text_field(wp_unslash($_SERVER[$key])) : $default;
    }
    public static function save() {
        self::guard(); global $wpdb;
        $id = absint(self::input('id', '0')); $existing = $id ? $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d', self::table('codes'), $id)) : null;
        if ($id && !$existing) { wp_send_json_error(array('message'=>'Code not found.'),404); }
        $url = self::validate_url(trim(self::input('destination')));
        if (is_wp_error($url)) { wp_send_json_error(array('message'=>$url->get_error_message()),400); }
        $mode = $existing ? $existing->mode : self::input('mode','dynamic');
        if (!in_array($mode,array('static','dynamic'),true)) { wp_send_json_error(array('message'=>'Invalid mode.'),400); }
        if ($mode === 'static' && strlen($url) > 1200) { wp_send_json_error(array('message'=>'For a reliable high-correction static QR, use a URL up to 1,200 bytes. Choose Dynamic for longer destinations.'),400); }
        $slug = $existing ? $existing->slug : strtolower(trim(self::input('slug')));
        if (!$slug) { $slug = strtolower(wp_generate_password(10,false,false)); }
        if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/D', $slug)) { wp_send_json_error(array('message'=>'Slug: 1–64 lowercase letters, numbers or hyphens; start and end with a letter or number.'),400); }
        if (!$existing && $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE slug=%s', self::table('codes'), $slug))) { wp_send_json_error(array('message'=>'That slug is already reserved. Choose another.'),409); }
        if ($existing && $mode === 'static' && $url !== $existing->destination) { wp_send_json_error(array('message'=>'A saved static destination cannot change. Create a new code.'),400); }
        $title = sanitize_text_field(self::input('title'));
        if ($title === '') { $title = wp_parse_url($url, PHP_URL_HOST) . (wp_parse_url($url, PHP_URL_PATH) ?: ''); }
        $data = array('destination'=>$url,'mode'=>$mode,'slug'=>$slug,'title'=>wp_html_excerpt($title,160,''),'caption'=>wp_html_excerpt(sanitize_text_field(self::input('caption')),100,''),'updated_at'=>current_time('mysql',true));
        if ($existing) { $ok = $wpdb->update(self::table('codes'),$data,array('id'=>$id)); }
        else { $data['created_at']=$data['updated_at']; $ok=$wpdb->insert(self::table('codes'),$data); $id=(int)$wpdb->insert_id; }
        if ($ok === false) { wp_send_json_error(array('message'=>'Unable to save. The slug may already exist or the database is unavailable.'),409); }
        wp_send_json_success(self::record($wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d', self::table('codes'),$id))));
    }
    public static function toggle() {
        self::guard(); global $wpdb; $id=absint(self::input('id','0'));
        $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d', self::table('codes'),$id));
        if (!$row || $row->mode!=='dynamic') { wp_send_json_error(array('message'=>'Dynamic code not found.'),404); }
        $ok=$wpdb->update(self::table('codes'),array('enabled'=>self::input('enabled')==='1' ? 1 : 0,'updated_at'=>current_time('mysql',true)),array('id'=>$id));
        if ($ok===false) { wp_send_json_error(array('message'=>'Status could not be saved.'),500); }
        wp_send_json_success();
    }
    public static function library() {
        self::guard(); global $wpdb;
        $page=max(1,absint(self::input('page','1'))); $offset=($page-1)*25;
        $search = sanitize_text_field(self::input('search'));
        $like = '%' . $wpdb->esc_like($search) . '%';
        $codes = self::table('codes');
        $stats = self::table('stats');
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i
            WHERE (%s='' OR title LIKE %s OR slug LIKE %s OR destination LIKE %s)
            ORDER BY id DESC LIMIT 25 OFFSET %d", $codes, $search, $like, $like, $like, $offset));
        $items=array(); $cutoff=gmdate('Y-m-d',time()-29*DAY_IN_SECONDS);
        foreach ($rows as $row) {
            $item=self::record($row);
            $sum=$wpdb->get_row($wpdb->prepare("SELECT COALESCE(SUM(visits),0) visits, COALESCE(SUM(uniques),0) uniques FROM %i WHERE code_id=%d AND day >= %s",$stats,$row->id,$cutoff));
            $item['visits']=(int)$sum->visits; $item['uniques']=(int)$sum->uniques; $items[]=$item;
        }
        $total = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i
            WHERE (%s='' OR title LIKE %s OR slug LIKE %s OR destination LIKE %s)", $codes, $search, $like, $like, $like));
        wp_send_json_success(array('items'=>$items,'total'=>(int)$total,'page'=>$page));
    }
    public static function analytics() {
        self::guard();
        global $wpdb;
        $id = absint(self::input('id', '0'));
        $range = self::input('range', '30');
        if (!in_array($range, array('7', '30', 'lifetime'), true)) {
            wp_send_json_error(array('message' => 'Choose 7 days, 30 days or lifetime.'), 400);
        }
        $codes = self::table('codes');
        $stats = self::table('stats');
        $activity = self::table('activity');
        $code = null;
        if ($id) {
            $code = $wpdb->get_row($wpdb->prepare("SELECT id, title, slug FROM %i WHERE id=%d AND mode='dynamic'", $codes, $id));
            if (!$code) { wp_send_json_error(array('message' => 'Dynamic code not found.'), 404); }
        }

        $now = time();
        $today = gmdate('Y-m-d', $now);
        $lifetime = $range === 'lifetime';
        $first = $lifetime ? null : gmdate('Y-m-d', $now - ((int)$range - 1) * DAY_IN_SECONDS);
        $range_start = $first ?? '1000-01-01';
        $rows = $wpdb->get_results($wpdb->prepare('SELECT CASE WHEN %d=1 THEN LEFT(day,7) ELSE day END AS period,
            MIN(day) AS first_day, SUM(visits) AS visits, SUM(uniques) AS uniques
            FROM %i WHERE (%d=0 OR code_id=%d) AND day BETWEEN %s AND %s GROUP BY period ORDER BY period',
            (int)$lifetime, $stats, $id, $id, $range_start, $today), ARRAY_A);
        if ($wpdb->last_error) { wp_send_json_error(array('message' => 'Analytics could not be loaded.'), 500); }
        if ($lifetime && $rows) { $first = $rows[0]['first_day']; }
        $by_period = array();
        $totals = array('visits' => 0, 'uniques' => 0);
        foreach ($rows as $row) {
            $visits = (int)$row['visits'];
            $uniques = (int)$row['uniques'];
            $by_period[$row['period']] = array('period' => $row['period'], 'visits' => $visits, 'uniques' => $uniques);
            $totals['visits'] += $visits;
            $totals['uniques'] += $uniques;
        }
        $previous = null;
        if ($lifetime && $first) {
            $month = new DateTimeImmutable(substr($first, 0, 7) . '-01', new DateTimeZone('UTC'));
            $current_month = substr($today, 0, 7);
            while (($key = $month->format('Y-m')) <= $current_month) {
                if (!isset($by_period[$key])) { $by_period[$key] = array('period' => $key, 'visits' => 0, 'uniques' => 0); }
                $month = $month->modify('+1 month');
            }
        } elseif (!$lifetime) {
            for ($ago = (int)$range - 1; $ago >= 0; $ago--) {
                $day = gmdate('Y-m-d', $now - $ago * DAY_IN_SECONDS);
                if (!isset($by_period[$day])) { $by_period[$day] = array('period' => $day, 'visits' => 0, 'uniques' => 0); }
            }
            $prior_start = gmdate('Y-m-d', $now - (2 * (int)$range - 1) * DAY_IN_SECONDS);
            $prior_end = gmdate('Y-m-d', $now - (int)$range * DAY_IN_SECONDS);
            // Avoid presenting incomplete historical totals as a comparable prior period.
            $first_retained = $wpdb->get_var($wpdb->prepare('SELECT MIN(day) FROM %i WHERE (%d=0 OR code_id=%d)', $stats, $id, $id));
            if ($first_retained && $first_retained <= $prior_start) {
                $previous = (int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(s.visits),0)
                    FROM %i s WHERE s.day BETWEEN %s AND %s AND (%d=0 OR s.code_id=%d)", $stats, $prior_start, $prior_end, $id, $id));
            }
        }
        ksort($by_period);
        $ranked = $id ? array() : $wpdb->get_results($wpdb->prepare("SELECT c.id, c.title, c.slug, SUM(s.visits) AS visits
            FROM %i s JOIN %i c ON c.id=s.code_id WHERE c.mode='dynamic' AND s.day BETWEEN %s AND %s
            GROUP BY c.id,c.title,c.slug ORDER BY visits DESC,c.id ASC LIMIT 10", $stats, $codes, $range_start, $today), ARRAY_A);
        $since = get_option('dpqr_activity_since');
        $breakdown = $since ? $wpdb->get_results($wpdb->prepare('SELECT bucket, SUM(visits) AS visits FROM %i
            WHERE (%d=0 OR code_id=%d) AND day BETWEEN %s AND %s GROUP BY bucket',
            $activity, $id, $id, $range_start, $today), ARRAY_A) : array();
        wp_send_json_success(array(
            'code' => $code, 'range' => $range, 'first' => $first, 'today' => $today,
            'totals' => $totals, 'previous' => $previous, 'series' => array_values($by_period),
            'ranked' => $ranked ?: array(), 'breakdown' => $breakdown ?: array(), 'since' => $since ?: null,
        ));
    }
    private static function platform($ua) {
        $patterns = array(
            'android' => '/Android/i',
            'ios' => '/iPhone|iPad|iPod|Macintosh.*Mobile\//i',
            'windows' => '/Windows/i',
            'chromeos' => '/CrOS/i',
            'macos' => '/Macintosh|Mac OS X/i',
            'linux' => '/Linux/i',
        );
        foreach ($patterns as $platform => $pattern) {
            if (preg_match($pattern, $ua)) { return $platform; }
        }
        return 'other';
    }
    public static function track($id) {
        if (self::server_value('REQUEST_METHOD')!=='GET' || current_user_can('manage_options') || self::server_value('HTTP_DNT')==='1' || self::server_value('HTTP_SEC_GPC')==='1') { return; }
        $ua=substr(self::server_value('HTTP_USER_AGENT'),0,512);
        if (!$ua || preg_match('/bot|crawl|spider|slurp|preview|facebook|whatsapp|telegram|slack|discord|curl|wget|python|headless|lighthouse|monitor|uptime|scanner|fetch/i',$ua) || !empty($_SERVER['HTTP_PURPOSE']) || !empty($_SERVER['HTTP_SEC_PURPOSE']) || !empty($_SERVER['HTTP_X_PURPOSE'])) { return; }
        $ip=self::server_value('REMOTE_ADDR');
        if (!filter_var($ip,FILTER_VALIDATE_IP)) { return; }
        // Never trust forwarded IP headers. Tokens rotate daily; raw IP and UA are never stored.
        $now=time(); $day=gmdate('Y-m-d',$now); $token=hash_hmac('sha256',$day.'|'.$id.'|'.$ip.'|'.$ua,wp_salt('auth'));
        global $wpdb; $v=self::table('visitors'); $s=self::table('stats');
        $insert=$wpdb->query($wpdb->prepare("INSERT IGNORE INTO %i (code_id,day,token,visits) VALUES (%d,%s,%s,1)",$v,$id,$day,$token));
        if ($insert===false) { return; }
        $unique=$insert===1 ? 1 : 0;
        if (!$unique) {
            $updated=$wpdb->query($wpdb->prepare("UPDATE %i SET visits=visits+1 WHERE code_id=%d AND day=%s AND token=%s AND visits<120",$v,$id,$day,$token));
            if (!$updated) { return; }
        }
        $recorded = $wpdb->query($wpdb->prepare("INSERT INTO %i (code_id,day,visits,uniques) VALUES (%d,%s,1,%d) ON DUPLICATE KEY UPDATE visits=visits+1, uniques=uniques+%d",$s,$id,$day,$unique,$unique));
        if ($recorded !== false && get_option('dpqr_activity_since')) {
            $activity = self::table('activity');
            $wpdb->query($wpdb->prepare("INSERT INTO %i (code_id,day,bucket,visits)
                VALUES (%d,%s,%s,1),(%d,%s,%s,1) ON DUPLICATE KEY UPDATE visits=visits+1",
                $activity, $id, $day, 'hour-' . gmdate('H', $now), $id, $day, self::platform($ua)));
        }
    }
    public static function route() {
        $home=wp_parse_url(home_url('/')); $base=rtrim($home['path'] ?? '', '/');
        $path=wp_parse_url(
            isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '', PHP_URL_PATH
        );
        if (!is_string($path) || !preg_match('~^'.preg_quote($base,'~').'/go/([a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?)/?$~D',$path,$m)) { return; }
        // Cache plugins look for this shared constant on redirect responses.
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
        if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE',true); }
        nocache_headers(); header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0'); header('X-Robots-Tag: noindex, nofollow, noarchive'); header('Referrer-Policy: no-referrer');
        $method=self::server_value('REQUEST_METHOD', 'GET');
        if (!in_array($method,array('GET','HEAD'),true)) { header('Allow: GET, HEAD'); wp_die('Method not allowed.','QR link',array('response'=>405)); }
        global $wpdb;
        $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE slug=%s AND mode='dynamic'",self::table('codes'),$m[1]));
        if (!$row) { wp_die('This QR link does not exist.','QR link',array('response'=>404)); }
        if (!$row->enabled) { wp_die('This QR link has been disabled.','QR link',array('response'=>410)); }
        $url=self::validate_url($row->destination);
        if (is_wp_error($url)) { wp_die('This QR link is unavailable.','QR link',array('response'=>410)); }
        self::track((int)$row->id);
        // Allow only the validated host of this administrator-saved destination for this response.
        $destination_host = wp_parse_url($url, PHP_URL_HOST);
        add_filter('allowed_redirect_hosts', static function ($hosts, $host) use ($destination_host) {
            if ($host === $destination_host) { $hosts[] = $destination_host; }
            return $hosts;
        }, 10, 2);
        wp_safe_redirect($url,302,'Digipreneur QR Studio');
        exit;
    }
    public static function menu() { add_menu_page('Digipreneur QR Studio','QR Studio','manage_options','dpqr-studio',array(__CLASS__,'screen'),'dashicons-smartphone',58); }
    public static function assets($hook) {
        if ($hook!=='toplevel_page_dpqr-studio' || !current_user_can('manage_options')) { return; }
        wp_enqueue_style('dpqr-admin',plugins_url('assets/admin.css',__FILE__),array(),self::VERSION);
        wp_enqueue_script('dpqr-encoder',plugins_url('assets/qrcodegen.js',__FILE__),array(),self::VERSION,true);
        wp_enqueue_script('dpqr-analytics',plugins_url('assets/analytics.js',__FILE__),array(),self::VERSION,true);
        wp_enqueue_script('dpqr-admin',plugins_url('assets/admin.js',__FILE__),array('dpqr-encoder','dpqr-analytics'),self::VERSION,true);
        wp_localize_script('dpqr-admin','DPQR',array('ajax'=>admin_url('admin-ajax.php'),'nonce'=>wp_create_nonce('dpqr_admin'),'home'=>home_url('/')));
    }
    public static function screen() {
        if (!current_user_can('manage_options')) { wp_die('Administrator access required.'); }
        ?>
        <div class="wrap dpqr"><div class="dpqr-heading"><div><p class="dpqr-eyebrow">DIGIPRENEUR NETWORK · PRIVATE STUDIO</p><h1>Paste a link. Make it scannable.</h1><p>Your QR codes. Your domain. Ready for print and screens.</p></div><button id="dpqr-new" class="button">+ New code</button></div>
        <?php if (!get_option('permalink_structure')) { echo '<div class="notice notice-warning inline"><p>Dynamic /go/ links require working pretty permalinks. Choose a permalink structure in Settings → Permalinks and test a shortlink before using it.</p></div>'; } ?>
        <div class="dpqr-grid"><section class="dpqr-card"><h2 id="dpqr-editor-title">Create a QR code</h2>
        <form id="dpqr-form"><label for="dpqr-url">Destination URL</label><input id="dpqr-url" type="url" required maxlength="2048" placeholder="https://digipreneur.network/your-page" autocomplete="off"><p id="dpqr-hint" class="description">Paste a complete URL to generate and save automatically.</p>
        <label for="dpqr-mode">Code type</label><select id="dpqr-mode"><option value="dynamic">Dynamic · editable destination</option><option value="static">Static · direct URL</option></select>
        <details><summary>More options · name, custom shortlink &amp; branding</summary>
        <label for="dpqr-title">Library name (optional)</label><input id="dpqr-title" maxlength="160" placeholder="e.g. Digital World flyer">
        <label for="dpqr-slug">Custom shortlink slug (optional)</label><input id="dpqr-slug" maxlength="64" pattern="[a-z0-9]+(?:[a-z0-9-]*[a-z0-9])?" placeholder="e.g. digital-world">
        <label for="dpqr-caption">Brand caption below QR (optional)</label><input id="dpqr-caption" maxlength="100" placeholder="Digipreneur Network">
        <label for="dpqr-logo">Logo (optional · PNG/JPEG)</label><input id="dpqr-logo" type="file" accept="image/png,image/jpeg">
        <label for="dpqr-logo-position">Logo placement</label><select id="dpqr-logo-position"><option value="center">Inside the QR code</option><option value="below">Below the QR code</option></select>
        <p class="description">Your logo stays in this browser. Select it again when reopening a saved code. Scan the final export before sharing.</p></details>
        <button class="button button-primary" id="dpqr-save" type="submit">Generate &amp; save</button><p id="dpqr-status" role="status" aria-live="polite"></p></form></section>
        <section class="dpqr-card dpqr-preview"><h2>Your QR code</h2><div id="dpqr-placeholder">Your code appears here</div><canvas id="dpqr-canvas" hidden></canvas><p id="dpqr-encoded"></p><div class="dpqr-downloads"><button class="button button-primary" id="dpqr-png" disabled>Download PNG</button><button class="button" id="dpqr-svg" disabled>Download SVG</button></div><label for="dpqr-size">Export size</label><select id="dpqr-size"><option value="1024">1024 px</option><option value="2048">2048 px</option><option value="512">512 px</option></select><p class="description">Solid black on white, high error correction and a four-module quiet zone. Test the exported image before printing.</p></section></div>
        <section class="dpqr-card dpqr-library"><div class="dpqr-heading"><h2>Private saved-code library</h2><label>Search <input id="dpqr-search" type="search" placeholder="Name, slug or URL"></label></div><p>Library totals cover the last 30 UTC calendar days. Select Stats to view more about a dynamic code.</p><div class="dpqr-scroll"><table class="widefat striped"><thead><tr><th>Name / destination</th><th>Type / shortlink</th><th>Filtered visits</th><th>Daily unique estimates</th><th>Actions</th></tr></thead><tbody id="dpqr-library"></tbody></table></div><div class="dpqr-pages"><button id="dpqr-prev" class="button">Previous</button><span id="dpqr-page"></span><button id="dpqr-next" class="button">Next</button></div></section>
        <section class="dpqr-card dpqr-analytics" aria-labelledby="dpqr-analytics-title">
            <div class="dpqr-heading"><div><h2 id="dpqr-analytics-title" tabindex="-1">QR analytics</h2><p id="dpqr-report-scope">All dynamic codes</p></div>
                <div class="dpqr-report-controls"><button id="dpqr-report-all" type="button" class="button" hidden>All dynamic codes</button>
                <label for="dpqr-report-range">Date range</label><select id="dpqr-report-range"><option value="7">Last 7 days</option><option value="30" selected>Last 30 days</option><option value="lifetime">Lifetime</option></select>
                <button id="dpqr-report-csv" type="button" class="button" disabled>Download trend CSV</button></div></div>
            <p id="dpqr-report-status" role="status" aria-live="polite"></p>
            <div id="dpqr-report-data" hidden><dl class="dpqr-kpis">
                <div><dt>Filtered visits</dt><dd id="dpqr-report-visits"></dd><small id="dpqr-report-compare"></small></div>
                <div><dt>Daily unique estimates</dt><dd id="dpqr-report-uniques"></dd></div>
            </dl>
            <h3 id="dpqr-report-trend-title">Visits over time</h3><div id="dpqr-report-chart" class="dpqr-chart" aria-hidden="true"></div>
            <details><summary>View trend data</summary><div id="dpqr-report-trend" class="dpqr-scroll"></div></details>
            <div class="dpqr-breakdowns"><div><h3>Visits by hour (UTC)</h3><div id="dpqr-report-hours"></div></div><div><h3>Visits by operating system</h3><div id="dpqr-report-platforms"></div></div></div>
            <p id="dpqr-report-coverage" class="description"></p>
            <div id="dpqr-report-ranking" hidden><h3>Top dynamic codes by visits</h3><div id="dpqr-report-top"></div></div></div>
            <details><summary>How analytics are measured</summary><p>Visits count eligible requests to dynamic shortlinks, including shared links. Static codes bypass these redirects. Daily unique estimates are summed across dates and codes. Known bots, previews, signed-in administrators and privacy opt-outs are excluded.</p><p>Lifetime uses all history still available. Versions before 1.2.1 removed history older than 90 days. Hour and operating system breakdowns begin with this upgrade.</p></details>
        </section></div>
        <?php
    }
}
register_activation_hook(__FILE__,array('DPQR_Studio','activate'));
register_deactivation_hook(__FILE__,array('DPQR_Studio','deactivate'));
add_action('init',array('DPQR_Studio','route'),0);
add_action('admin_menu',array('DPQR_Studio','menu'));
add_action('admin_init',array('DPQR_Studio','maybe_upgrade'));
add_action('admin_enqueue_scripts',array('DPQR_Studio','assets'));
add_action('dpqr_cleanup',array('DPQR_Studio','cleanup'));
add_action('wp_ajax_dpqr_save',array('DPQR_Studio','save'));
add_action('wp_ajax_dpqr_library',array('DPQR_Studio','library'));
add_action('wp_ajax_dpqr_toggle',array('DPQR_Studio','toggle'));
add_action('wp_ajax_dpqr_analytics',array('DPQR_Studio','analytics'));
