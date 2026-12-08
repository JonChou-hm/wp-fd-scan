<?php
if (!defined('ABSPATH')) exit;

/**
 * RankStorm — Conexión con Google (Search Console + GA4), 2.3.0.
 * OAuth con el cliente propio del administrador (su proyecto de Google Cloud):
 * RankStorm no usa credenciales de la casa ni servidores intermedios.
 */
class RankStorm_Google {

    const SCOPES = 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly';

    public static function redirect_uri(){
        return admin_url('admin-post.php?action=rankstorm_google_callback');
    }
    public static function creds(){
        $o = rankstorm_options();
        return [
            'id' => trim((string) ($o['google_client_id'] ?? '')),
            'secret' => trim((string) ($o['google_client_secret'] ?? '')),
        ];
    }
    public static function connected(){
        $t = get_option('rankstorm_google_auth', []);
        return is_array($t) && !empty($t['refresh_token']);
    }

    public static function connect(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_google_connect');
        // 2.5.0: la conexión con Google es un módulo de la licencia Pro.
        $c = self::creds();
        if ($c['id'] === '' || $c['secret'] === '') wp_die(esc_html__('Guarda primero el Client ID y el Client Secret de Google.', 'rankstorm'));
        // 2.7.4: parámetro «state» de OAuth contra CSRF. Se genera un valor
        // aleatorio por intento de conexión, se guarda ligado al usuario
        // actual y Google lo devuelve intacto al callback, que lo verifica
        // ANTES de intercambiar el código o guardar cualquier token.
        $state = wp_generate_password(32, false);
        set_transient('rankstorm_google_state_' . get_current_user_id(), $state, 10 * MINUTE_IN_SECONDS);
        $url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => $c['id'],
            'redirect_uri' => self::redirect_uri(),
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
        wp_redirect($url);
        exit;
    }

    public static function callback(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        $back = admin_url('admin.php?page=rankstorm-gsc');
        // 2.7.4: verificación del «state» de OAuth ANTES de usar el código.
        // Sin state válido (ausente, caducado o distinto del guardado para
        // este usuario) el callback se detiene y no se guarda ningún token:
        // un callback forjado no puede conectar una cuenta no deseada.
        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        $state_key = 'rankstorm_google_state_' . get_current_user_id();
        $expected = get_transient($state_key);
        delete_transient($state_key); // Un solo uso, coincida o no.
        if ($state === '' || !is_string($expected) || $expected === '' || !hash_equals($expected, $state)){
            wp_safe_redirect(add_query_arg('rankstorm_notice', 'google_fail', $back)); exit;
        }
        $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
        if ($code === ''){ wp_safe_redirect(add_query_arg('rankstorm_notice', 'google_fail', $back)); exit; }
        $c = self::creds();
        $r = wp_remote_post('https://oauth2.googleapis.com/token', ['timeout' => 20, 'body' => [
            'code' => $code, 'client_id' => $c['id'], 'client_secret' => $c['secret'],
            'redirect_uri' => self::redirect_uri(), 'grant_type' => 'authorization_code',
        ]]);
        $j = is_wp_error($r) ? null : json_decode(wp_remote_retrieve_body($r), true);
        if (!is_array($j) || empty($j['access_token'])){
            wp_safe_redirect(add_query_arg('rankstorm_notice', 'google_fail', $back)); exit;
        }
        update_option('rankstorm_google_auth', [
            'access_token' => $j['access_token'],
            'refresh_token' => $j['refresh_token'] ?? '',
            'expires' => time() + intval($j['expires_in'] ?? 3600),
        ], false);
        delete_transient('rankstorm_google_data');
        delete_transient('rankstorm_panel_ga4');
        delete_transient('rankstorm_realtime_users');
        delete_option('rankstorm_realtime_users_last');
        wp_safe_redirect(add_query_arg('rankstorm_notice', 'google_ok', $back));
        exit;
    }

    public static function disconnect(){
        if (!current_user_can(rankstorm_cap_manage())) wp_die(esc_html__('Forbidden', 'rankstorm'));
        check_admin_referer('rankstorm_google_disconnect');
        delete_option('rankstorm_google_auth');
        delete_option('rankstorm_gsc_site');
        delete_transient('rankstorm_google_data');
        delete_transient('rankstorm_panel_ga4');
        delete_transient('rankstorm_realtime_users');
        delete_option('rankstorm_realtime_users_last');
        wp_safe_redirect(add_query_arg('rankstorm_notice', 'google_out', admin_url('admin.php?page=rankstorm-gsc')));
        exit;
    }

    public static function access_token(){
        $t = get_option('rankstorm_google_auth', []);
        if (!is_array($t) || empty($t['refresh_token'])) return '';
        if (!empty($t['access_token']) && !empty($t['expires']) && intval($t['expires']) > time() + 60) return $t['access_token'];
        $c = self::creds();
        $r = wp_remote_post('https://oauth2.googleapis.com/token', ['timeout' => 20, 'body' => [
            'client_id' => $c['id'], 'client_secret' => $c['secret'],
            'refresh_token' => $t['refresh_token'], 'grant_type' => 'refresh_token',
        ]]);
        if (is_wp_error($r)) return '';
        $j = json_decode(wp_remote_retrieve_body($r), true);
        if (!is_array($j) || empty($j['access_token'])) return '';
        $t['access_token'] = $j['access_token'];
        $t['expires'] = time() + intval($j['expires_in'] ?? 3600);
        update_option('rankstorm_google_auth', $t, false);
        return $t['access_token'];
    }

    private static function api($method, $url, $token, $body = null){
        $args = ['timeout' => 25, 'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json']];
        if ($method === 'POST'){ $args['body'] = wp_json_encode($body); $r = wp_remote_post($url, $args); }
        else $r = wp_remote_get($url, $args);
        if (is_wp_error($r)) return null;
        if (wp_remote_retrieve_response_code($r) < 200 || wp_remote_retrieve_response_code($r) >= 300) return null;
        $j = json_decode(wp_remote_retrieve_body($r), true);
        return is_array($j) ? $j : null;
    }

    public static function data(){
        $cached = get_transient('rankstorm_google_data');
        if (is_array($cached)) return $cached;
        $out = ['gsc' => null, 'ga4' => null];
        $token = self::access_token();
        if ($token === '') return $out;
        $end = current_time('Y-m-d');
        $start = gmdate('Y-m-d', current_time('timestamp') - 28 * DAY_IN_SECONDS);

        // --- Search Console: localizar la propiedad de este sitio
        $site = get_option('rankstorm_gsc_site', '');
        if (!$site){
            $sites = self::api('GET', 'https://www.googleapis.com/webmasters/v3/sites', $token);
            $host = wp_parse_url(home_url(), PHP_URL_HOST);
            if (isset($sites['siteEntry']) && is_array($sites['siteEntry'])){
                foreach ($sites['siteEntry'] as $e){
                    if (isset($e['siteUrl']) && strpos($e['siteUrl'], $host) !== false){ $site = $e['siteUrl']; break; }
                }
                if (!$site && !empty($sites['siteEntry'][0]['siteUrl'])) $site = $sites['siteEntry'][0]['siteUrl'];
                if ($site) update_option('rankstorm_gsc_site', $site, false);
            }
        }
        if ($site){
            $base = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($site) . '/searchAnalytics/query';
            $tot = self::api('POST', $base, $token, ['startDate' => $start, 'endDate' => $end]);
            $pages = self::api('POST', $base, $token, ['startDate' => $start, 'endDate' => $end, 'dimensions' => ['page'], 'rowLimit' => 10]);
            if ($tot !== null || $pages !== null){
                $out['gsc'] = [
                    'site' => $site,
                    'totals' => $tot['rows'][0] ?? null,
                    'pages' => $pages['rows'] ?? [],
                ];
            }
        }

        // --- GA4
        $o = rankstorm_options();
        $prop = preg_replace('/[^0-9]/', '', (string) ($o['ga4_property_id'] ?? ''));
        if ($prop !== ''){
            $rep = self::api('POST', 'https://analyticsdata.googleapis.com/v1beta/properties/' . $prop . ':runReport', $token, [
                'dateRanges' => [['startDate' => '28daysAgo', 'endDate' => 'today']],
                'dimensions' => [['name' => 'pagePath']],
                'metrics' => [['name' => 'sessions'], ['name' => 'screenPageViews']],
                'limit' => 10,
            ]);
            if ($rep !== null){
                $out['ga4'] = ['property' => $prop, 'rows' => $rep['rows'] ?? []];
            }
        }
        set_transient('rankstorm_google_data', $out, 6 * HOUR_IN_SECONDS);
        return $out;
    }

    /**
     * 2.6.0 — Datos del «Panel de resultados»: totales reales de GA4 (sesiones,
     * usuarios y páginas vistas, sin dimensión) y las 5 páginas más vistas de
     * los últimos 28 días. data() no trae usuarios ni totales sin dimensión,
     * por eso vive aquí. Caché propia de 6 h; devuelve null si no hay conexión,
     * falta la propiedad o la API falla (los fallos no se cachean).
     */
    public static function panel_ga4($force = false){
        if (!self::connected()) return null;
        $o = rankstorm_options();
        $prop = preg_replace('/[^0-9]/', '', (string) ($o['ga4_property_id'] ?? ''));
        if ($prop === '') return null;
        if (!$force){
            $cached = get_transient('rankstorm_panel_ga4');
            if (is_array($cached) && ($cached['property'] ?? '') === $prop) return $cached;
        }
        $token = self::access_token();
        if ($token === '') return null;
        $base = 'https://analyticsdata.googleapis.com/v1beta/properties/' . $prop . ':runReport';
        $tot = self::api('POST', $base, $token, [
            'dateRanges' => [['startDate' => '28daysAgo', 'endDate' => 'today']],
            'metrics' => [['name' => 'sessions'], ['name' => 'totalUsers'], ['name' => 'screenPageViews']],
        ]);
        if ($tot === null) return null;
        $mv = $tot['rows'][0]['metricValues'] ?? [];
        $pages = self::api('POST', $base, $token, [
            'dateRanges' => [['startDate' => '28daysAgo', 'endDate' => 'today']],
            'dimensions' => [['name' => 'pagePath']],
            'metrics' => [['name' => 'sessions'], ['name' => 'screenPageViews']],
            'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
            'limit' => 5,
        ]);
        $rows = [];
        if (is_array($pages)){
            foreach (($pages['rows'] ?? []) as $r){
                $rows[] = [
                    'path' => (string) ($r['dimensionValues'][0]['value'] ?? ''),
                    'sessions' => intval($r['metricValues'][0]['value'] ?? 0),
                    'views' => intval($r['metricValues'][1]['value'] ?? 0),
                ];
            }
        }
        $out = [
            'property' => $prop,
            'ts' => time(),
            'totals' => [
                'sessions' => intval($mv[0]['value'] ?? 0),
                'users' => intval($mv[1]['value'] ?? 0),
                'views' => intval($mv[2]['value'] ?? 0),
            ],
            'pages' => $rows,
        ];
        set_transient('rankstorm_panel_ga4', $out, 6 * HOUR_IN_SECONDS);
        // 2.6.5: el Panel ya está esperando a la API en esta ruta (la caché de
        // 6 h estaba vencida), así que se aprovecha para renovar también la
        // caché de «En línea ahora» sin costo extra para el Escritorio.
        self::realtime_refresh();
        return $out;
    }

    /** Propiedad GA4 configurada en las opciones (solo dígitos) o ''. */
    public static function ga4_property(){
        $o = rankstorm_options();
        return preg_replace('/[^0-9]/', '', (string) ($o['ga4_property_id'] ?? ''));
    }

    /**
     * 2.6.5 — «En línea ahora»: usuarios activos en los últimos 30 minutos
     * según la API en tiempo real de GA4 (runRealtimeReport, métrica
     * activeUsers), con las 3 pantallas con más usuarios y el reparto por
     * dispositivo. RENDIMIENTO: el Escritorio NUNCA espera a esta API.
     * realtime_cached() solo lee la caché (transient de 5 min y, si venció,
     * el último valor guardado en una opción sin caducidad) y la renovación
     * ocurre por AJAX asíncrono desde el propio widget o al abrir el Panel
     * de resultados (ver panel_ga4()).
     */
    public static function realtime_cached(){
        $prop = self::ga4_property();
        if ($prop === '') return null;
        $t = get_transient('rankstorm_realtime_users');
        if (is_array($t) && ($t['property'] ?? '') === $prop) return array_merge($t, ['fresh' => true]);
        $last = get_option('rankstorm_realtime_users_last', null);
        if (is_array($last) && ($last['property'] ?? '') === $prop) return array_merge($last, ['fresh' => false]);
        return null;
    }

    public static function realtime_refresh(){
        if (!self::connected()) return null;
        $prop = self::ga4_property();
        if ($prop === '') return null;
        $token = self::access_token();
        if ($token === '') return null;
        $base = 'https://analyticsdata.googleapis.com/v1beta/properties/' . $prop . ':runRealtimeReport';
        $tot = self::api('POST', $base, $token, ['metrics' => [['name' => 'activeUsers']]]);
        if ($tot === null) return null;
        $users = intval($tot['rows'][0]['metricValues'][0]['value'] ?? 0);
        $pages = [];
        $rep = self::api('POST', $base, $token, [
            'dimensions' => [['name' => 'unifiedScreenName']],
            'metrics' => [['name' => 'activeUsers']],
            'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]],
            'limit' => 3,
        ]);
        if (is_array($rep)){
            foreach (($rep['rows'] ?? []) as $r){
                $name = (string) ($r['dimensionValues'][0]['value'] ?? '');
                if ($name !== '') $pages[] = ['name' => $name, 'users' => intval($r['metricValues'][0]['value'] ?? 0)];
            }
        }
        $devices = [];
        $dev = self::api('POST', $base, $token, [
            'dimensions' => [['name' => 'deviceCategory']],
            'metrics' => [['name' => 'activeUsers']],
            'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]],
            'limit' => 3,
        ]);
        if (is_array($dev)){
            foreach (($dev['rows'] ?? []) as $r){
                $name = (string) ($r['dimensionValues'][0]['value'] ?? '');
                if ($name !== '') $devices[] = ['name' => $name, 'users' => intval($r['metricValues'][0]['value'] ?? 0)];
            }
        }
        $out = ['property' => $prop, 'ts' => time(), 'users' => $users, 'pages' => $pages, 'devices' => $devices];
        set_transient('rankstorm_realtime_users', $out, 5 * MINUTE_IN_SECONDS);
        update_option('rankstorm_realtime_users_last', $out, false);
        return $out;
    }

    private static function device_label($name){
        $map = [
            'mobile' => __('Móvil', 'rankstorm'),
            'desktop' => __('Escritorio', 'rankstorm'),
            'tablet' => __('Tableta', 'rankstorm'),
            'tv' => __('Televisión', 'rankstorm'),
        ];
        $k = strtolower((string) $name);
        return $map[$k] ?? ucfirst((string) $name);
    }

    /** Forma lista para pintar (widget) o para JSON (AJAX) del dato en línea. */
    public static function realtime_payload($d){
        $pages = [];
        foreach (($d['pages'] ?? []) as $p){
            $pages[] = ['name' => (string) $p['name'], 'users' => intval($p['users']), 'users_fmt' => number_format_i18n(intval($p['users']))];
        }
        $devs = [];
        foreach (($d['devices'] ?? []) as $dv){
            $devs[] = self::device_label($dv['name']) . ' ' . number_format_i18n(intval($dv['users']));
        }
        return [
            'users' => intval($d['users'] ?? 0),
            'users_fmt' => number_format_i18n(intval($d['users'] ?? 0)),
            'pages' => $pages,
            'devices_text' => implode(' · ', $devs),
            /* translators: %s: human-readable time elapsed since the data was last updated (e.g. "2 hours"). */
            'ago' => !empty($d['ts']) ? sprintf(__('actualizado hace %s', 'rankstorm'), human_time_diff(intval($d['ts']))) : '',
        ];
    }

    /** Renovación asíncrona del dato en línea, pedida por el widget del Escritorio. */
    public static function ajax_realtime(){
        if (!current_user_can('edit_posts')) wp_send_json_error(['msg' => 'forbidden'], 403);
        check_ajax_referer('rankstorm_realtime');
        $data = self::realtime_refresh();
        if ($data === null) wp_send_json_error(['msg' => 'unavailable']);
        wp_send_json_success(self::realtime_payload($data));
    }

    /**
     * 2.7.0 — Clics de Search Console por página, periodo actual (28 días)
     * contra el anterior (los 28 días previos). Devuelve
     * [url => ['cur' => clics, 'prev' => clics]] o null si no hay datos.
     * Caché de 6 h, como data().
     */
    public static function pages_compare(){
        $cached = get_transient('rankstorm_gsc_compare');
        if (is_array($cached)) return $cached;
        if (!self::connected()) return null;
        $token = self::access_token();
        if ($token === '') return null;
        $site = get_option('rankstorm_gsc_site', '');
        if (!$site){ self::data(); $site = get_option('rankstorm_gsc_site', ''); }
        if (!$site) return null;
        $base = 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($site) . '/searchAnalytics/query';
        $now = current_time('timestamp');
        $cur = self::api('POST', $base, $token, ['startDate' => gmdate('Y-m-d', $now - 28 * DAY_IN_SECONDS), 'endDate' => gmdate('Y-m-d', $now), 'dimensions' => ['page'], 'rowLimit' => 250]);
        $prev = self::api('POST', $base, $token, ['startDate' => gmdate('Y-m-d', $now - 56 * DAY_IN_SECONDS), 'endDate' => gmdate('Y-m-d', $now - 29 * DAY_IN_SECONDS), 'dimensions' => ['page'], 'rowLimit' => 250]);
        if ($cur === null && $prev === null) return null;
        $out = [];
        foreach ((array) ($prev['rows'] ?? []) as $row){ if (!empty($row['keys'][0])) $out[$row['keys'][0]] = ['cur' => 0, 'prev' => intval($row['clicks'] ?? 0)]; }
        foreach ((array) ($cur['rows'] ?? []) as $row){
            if (empty($row['keys'][0])) continue;
            if (!isset($out[$row['keys'][0]])) $out[$row['keys'][0]] = ['cur' => 0, 'prev' => 0];
            $out[$row['keys'][0]]['cur'] = intval($row['clicks'] ?? 0);
        }
        set_transient('rankstorm_gsc_compare', $out, 6 * HOUR_IN_SECONDS);
        return $out;
    }
}
add_action('wp_ajax_rankstorm_realtime', ['RankStorm_Google', 'ajax_realtime']);
add_action('admin_post_rankstorm_google_connect', ['RankStorm_Google', 'connect']);
add_action('admin_post_rankstorm_google_callback', ['RankStorm_Google', 'callback']);
add_action('admin_post_rankstorm_google_disconnect', ['RankStorm_Google', 'disconnect']);
