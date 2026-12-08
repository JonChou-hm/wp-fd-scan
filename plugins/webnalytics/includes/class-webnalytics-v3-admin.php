<?php
if (!defined('ABSPATH')) exit;

// PHPCS notes: This plugin uses plugin-owned tables built from $wpdb->prefix and fixed table names.
// Values are always prepared/escaped; table identifiers are not user-controlled.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter


class Webnalytics_V3_Admin {

  // ------------------ REFERRER CLASSIFICATION ------------------
  private function referrer_bucket($domain) {
    $d = strtolower(trim((string)$domain));
    if ($d === '') return 'other';
    // Remove common prefixes
    $d = preg_replace('/^www\./', '', $d);

    // Search engines
    $search_tokens = [
      'google.', 'bing.com', 'duckduckgo.com', 'yahoo.', 'baidu.com', 'yandex.',
      'ecosia.org', 'startpage.com', 'brave.com', 'search.brave.com', 'qwant.com',
      'seznam.cz', 'naver.com', 'daum.net', 'aol.',
    ];
    foreach ($search_tokens as $t) {
      if (strpos($d, $t) !== false) return 'search';
    }

    // Social networks
    $social_tokens = [
      'facebook.com', 'fb.com', 'm.facebook.com', 'l.facebook.com',
      'instagram.com', 'l.instagram.com',
      't.co', 'twitter.com', 'x.com',
      'linkedin.com',
      'pinterest.com', 'pin.it',
      'reddit.com',
      'tiktok.com',
      'youtube.com', 'youtu.be',
      'snapchat.com',
      'threads.net',
      'discord.com',
      'whatsapp.com',
      'telegram.me', 't.me',
      'wechat.com',
    ];
    foreach ($social_tokens as $t) {
      if (strpos($d, $t) !== false) return 'social';
    }

    return 'other';
  }

  private function referrer_bucket_label($bucket) {
    switch ($bucket) {
      case 'search': return 'Search';
      case 'social': return 'Social';
      default: return 'Other';
    }
  }

  public function __construct() {
    add_action('admin_menu', [$this,'menu']);
    add_action('admin_menu', [$this,'remove_legacy_submenus'], 999);
    // Safety: redirect removed/legacy admin pages to keep UX clean.
    add_action('admin_init', [$this,'maybe_redirect_removed_pages']);
    add_action('admin_enqueue_scripts', [$this,'assets']);
    add_action('admin_post_webnalytics_v3_save', [$this,'save_settings']);
    add_action('admin_footer', [$this,'render_columns_modal']);
  }

  /**
   * Redirect legacy report slugs that are no longer part of the core UI.
   */
  public function maybe_redirect_removed_pages() {
    if (!is_admin()) return;
    $page = isset($_GET['page']) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

    $legacy_map = [
      'webnalytics-v3-pages' => 'webnalytics-pages',
      'webnalytics-v3-landing' => 'webnalytics-landing',
      'webnalytics-v3-traffic-quality' => 'webnalytics-traffic-quality',
      'webnalytics-v3-referrers' => 'webnalytics-referrers',
      'webnalytics-v3-devices' => 'webnalytics-devices',
      'webnalytics-v3-geo' => 'webnalytics-geo',
      'webnalytics-v3-search' => 'webnalytics-search',
      'webnalytics-v3-heatmap' => 'webnalytics-heatmap',
      'webnalytics-v3-funnels' => 'webnalytics-funnels',
      'webnalytics-v3-settings' => 'webnalytics-settings',
      'webnalytics-v3-flow' => 'webnalytics-flow',
      'webnalytics-v3-growth' => 'webnalytics-pages',
      'webnalytics-v3-realtime' => 'webnalytics-pages',
    ];

    if (isset($legacy_map[$page])) {
      wp_safe_redirect(admin_url('admin.php?page=' . $legacy_map[$page]));
      exit;
    }

    if (in_array($page, ['webnalytics-growth', 'webnalytics-realtime'], true)) {
      wp_safe_redirect(admin_url('admin.php?page=webnalytics-pages'));
      exit;
    }
  }
  public function remove_legacy_submenus() {
    remove_submenu_page('webnalytics-pages', 'webnalytics-realtime');
    remove_submenu_page('webnalytics-pages', 'webnalytics-growth');
  }



  public function menu() {
    $cap = 'manage_options';

    add_menu_page('Web Analytics (Webnalytics)','Webnalytics',$cap,'webnalytics-pages',[$this,'pages'],'dashicons-chart-line',56);

    add_submenu_page('webnalytics-pages','Pages','Pages',$cap,'webnalytics-pages',[$this,'pages']);
    add_submenu_page('webnalytics-pages','Top Landing Pages','Top Landing Pages',$cap,'webnalytics-landing',[$this,'landing']);
    add_submenu_page('webnalytics-pages','Traffic Quality','Traffic Quality',$cap,'webnalytics-traffic-quality',[$this,'traffic_quality']);

    add_submenu_page('webnalytics-pages','Referrers','Referrers',$cap,'webnalytics-referrers',[$this,'referrers']);
    add_submenu_page('webnalytics-pages','Devices','Devices',$cap,'webnalytics-devices',[$this,'devices']);
    add_submenu_page('webnalytics-pages','Geographic','Geographic',$cap,'webnalytics-geo',[$this,'geo']);
    add_submenu_page('webnalytics-pages','Search Terms','Search Terms',$cap,'webnalytics-search',[$this,'search']);
    add_submenu_page('webnalytics-pages','Heatmap','Heatmap',$cap,'webnalytics-heatmap',[$this,'heatmap']);
    add_submenu_page('webnalytics-pages','Funnels','Funnels',$cap,'webnalytics-funnels',[$this,'funnels']);

    $show_flow = (defined('WP_DEBUG') && WP_DEBUG) || apply_filters('webnalytics_v3_show_flow_debug', false);
    if ($show_flow) {
      if ( defined( 'WEBNALYTICS_PRO' ) && WEBNALYTICS_PRO ) {
      add_submenu_page( 'webnalytics-pages', 'Flow Data', 'Flow Data', $cap, 'webnalytics-flow', [ $this, 'flow_data' ] );
    }
    }
add_submenu_page('webnalytics-pages','Settings','Settings',$cap,'webnalytics-settings',[$this,'settings']);
  }


public function flow_data() {
	  if ( ! current_user_can( 'manage_options' ) ) {
	    wp_die( esc_html__( 'Access denied', 'webnalytics' ) );
	  }
	  if ( ! ( defined( 'WEBNALYTICS_PRO' ) && WEBNALYTICS_PRO ) ) {
	    wp_die( esc_html__( 'Access denied', 'webnalytics' ) );
	  }

  global $wpdb;
  $edges = $wpdb->prefix . Webnalytics_V3_DB::TABLE_FLOW_EDGES;
  $pages = $wpdb->prefix . Webnalytics_V3_DB::TABLE_PAGES_DIM;

  /* phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared */
  $edges_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$edges}" );
  /* phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared */
  $days_count  = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT date_ymd) FROM {$edges}" );
  $last_run_ts = (int) get_option('webnalytics_v3_flow_last_run', 0);
  $last_run    = $last_run_ts ? date_i18n('Y-m-d H:i:s', $last_run_ts) : '—';
  $last_error  = (string) get_option('webnalytics_v3_flow_last_error', '');

  $cron = wp_next_scheduled(Webnalytics_V3_Flow::CRON_HOOK);
  $cron_human = $cron ? date_i18n('Y-m-d H:i:s', $cron) : '—';

  echo '<div class="wrap"><h1>Flow Data (Sankey Prep)</h1>';
  echo '<p>This is the database + aggregation foundation for the Premium Sankey / Flow feature. No UI chart is included in the free/core build.</p>';

  echo '<table class="widefat striped" style="max-width:900px">';
  echo '<tbody>';
  echo '<tr><th style="width:280px">Flow Edges Rows</th><td>' . esc_html($edges_count) . '</td></tr>';
  echo '<tr><th>Days with Flow Data</th><td>' . esc_html($days_count) . '</td></tr>';
  echo '<tr><th>Last Aggregation Run</th><td>' . esc_html($last_run) . '</td></tr>';
  echo '<tr><th>Next Scheduled Run</th><td>' . esc_html($cron_human) . '</td></tr>';
  echo '<tr><th>Last Error</th><td>' . ($last_error ? '<code>' . esc_html($last_error) . '</code>' : '—') . '</td></tr>';
  echo '</tbody></table>';

  echo '<p style="margin-top:14px"><em>Tip:</em> Flow edges are built from existing <code>page_view</code> events and stored as aggregated transitions for fast Sankey rendering in Premium.</p>';
  echo '</div>';
}

  public function assets() {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || strpos($screen->id, 'webnalytics') === false) return;

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing param.
    $page = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) );

    // UI styles
    wp_enqueue_style('webnalytics-v3-admin', WEBNALYTICS_V3_URL.'assets/css/admin.css', [], WEBNALYTICS_V3_VER);

    wp_enqueue_script('webnalytics-v3-admin', WEBNALYTICS_V3_URL.'assets/js/admin.js', [], WEBNALYTICS_V3_VER, true);

    wp_localize_script('webnalytics-v3-admin', 'WEBNALYTICS_V3_ADMIN', [
      'nonce' => wp_create_nonce('wp_rest'),
      'realtimeUrl' => rest_url('webnalytics/v3/admin/realtime'),
      'pageKey' => $page,
    ]);
  }

  public function render_columns_modal() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing param.
    $page = sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) );
    if (!$page || strpos($page, 'webnalytics') !== 0) return;
    static $done = false;
    if ($done) return;
    $done = true;
    ?>
    <div id="wv3ColumnsModal" class="wv3-modal" aria-hidden="true" style="display:none">
      <div class="wv3-modal-backdrop" data-wv3-close="1"></div>
      <div class="wv3-modal-card" role="dialog" aria-modal="true" aria-labelledby="wv3ColumnsTitle">
        <div class="wv3-modal-head">
          <h3 id="wv3ColumnsTitle">Choose columns</h3>
          <button type="button" class="wv3-x" id="wv3ColumnsClose" aria-label="Close">×</button>
        </div>
        <div class="wv3-modal-body">
          <div id="wv3ColumnsList" class="wv3-cols-grid"></div>
          <p class="wv3-help">Columns are saved per report page for this browser.</p>
        </div>
        <div class="wv3-modal-actions">
          <button type="button" class="button button-primary" id="wv3ColumnsSave">Save</button>
          <button type="button" class="button" id="wv3ColumnsReset">Reset</button>
        </div>
      </div>
    </div>
    <?php
  }

  // ------------------ FILTER + COMPARE ------------------
  private function get_filter($base_page) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter param.
    $start = sanitize_text_field( wp_unslash( $_GET['start'] ?? '' ) );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter param.
    $end   = sanitize_text_field( wp_unslash( $_GET['end'] ?? '' ) );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only compare toggle.
    $compare = isset($_GET['compare']) ? absint( wp_unslash( $_GET['compare'] ) ) : 1;
    $compare = $compare ? 1 : 0;
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter param.
    $traffic = sanitize_key( wp_unslash( $_GET['traffic'] ?? 'clean' ) );
    if (!in_array($traffic, ['all','clean','human','bots','suspected','verified'], true)) {
      $traffic = 'clean';
    }

    if (!$start || !$end) {
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter param.
      $preset = sanitize_text_field( wp_unslash( $_GET['preset'] ?? 'last30' ) );
      $today = gmdate('Y-m-d');
      switch ($preset) {
        case 'today':      $start=$today; $end=$today; break;
        case 'yesterday':  $y=gmdate('Y-m-d', time()-DAY_IN_SECONDS); $start=$y; $end=$y; break;
        case 'last7':      $end=$today; $start=gmdate('Y-m-d', time()-7*DAY_IN_SECONDS); break;
        case 'last90':     $end=$today; $start=gmdate('Y-m-d', time()-90*DAY_IN_SECONDS); break;
        case 'thismonth':  $start=gmdate('Y-m-01'); $end=$today; break;
        case 'lastmonth':
          $start = gmdate('Y-m-01', strtotime('first day of last month'));
          $end   = gmdate('Y-m-t', strtotime('last day of last month'));
          break;
        case 'last30':
        default:           $end=$today; $start=gmdate('Y-m-d', time()-30*DAY_IN_SECONDS);
      }
    }

    $len_days = max(1, (int) round((strtotime($end) - strtotime($start))/DAY_IN_SECONDS) + 1);
    $prev_end = gmdate('Y-m-d', strtotime($start) - DAY_IN_SECONDS);
    $prev_start = gmdate('Y-m-d', strtotime($prev_end) - ($len_days-1)*DAY_IN_SECONDS);

    $base = admin_url('admin.php?page='.$base_page);

    return [
      'base'=>$base,
      'start'=>$start,'end'=>$end,
      'start_dt'=>$start.' 00:00:00',
      'end_dt'=>$end.' 23:59:59',
      'compare'=>$compare,
      'traffic'=>$traffic,
      'prev_start'=>$prev_start,'prev_end'=>$prev_end,
      'prev_start_dt'=>$prev_start.' 00:00:00',
      'prev_end_dt'=>$prev_end.' 23:59:59',
      'len_days'=>$len_days
    ];
  }


  private function traffic_sql($alias, $mode = 'clean') {
    $col = $alias ? $alias . '.traffic_type' : 'traffic_type';
    switch ($mode) {
      case 'all':
        return '1=1';
      case 'human':
        return $col . " = 'human'";
      case 'bots':
        return $col . " IN ('bot','suspected_bot','verified_bot')";
      case 'suspected':
        return $col . " = 'suspected_bot'";
      case 'verified':
        return $col . " = 'verified_bot'";
      case 'clean':
      default:
        return $col . " = 'human'";
    }
  }

  private function traffic_filter_options() {
    return [
      'clean' => 'Clean traffic',
      'all' => 'All traffic',
      'human' => 'Human only',
      'bots' => 'Bots + suspected',
      'suspected' => 'Suspected bots',
      'verified' => 'Verified bots',
    ];
  }

  private function topbar($title, $base_page) {
    $f = $this->get_filter($base_page);
    ?>
    <div class="wv3-topbar">
      <div class="wv3-topbar-main">
        <span class="wv3-logo-wrap" aria-hidden="true">
          <img
            class="wv3-logo"
            src="<?php echo esc_url(WEBNALYTICS_V3_URL . 'assets/img/webnalytics-logo.png'); ?>"
            alt=""
            width="28"
            height="28"
          />
        </span>
        <div class="wv3-topbar-copy">
          <div class="wv3-kicker">Analytics workspace</div>
          <div class="wv3-title-row">
            <div class="wv3-title">Webnalytics <span>/ <?php echo esc_html($title); ?></span></div>
            <span class="wv3-ver">v<?php echo esc_html(WEBNALYTICS_V3_VER); ?></span>
          </div>
          <div class="wv3-sub">Privacy-friendly analytics with a premium SaaS-style workspace for cleaner reporting, traffic quality visibility, and faster decision making.</div>
        </div>
      </div>

      <div class="wv3-filters">
        <div class="wv3-filter-row">
          <button class="button wv3-chip wv3-date-btn" data-wv3-open-range="1">
            📅 <?php echo esc_html($f['start']); ?> → <?php echo esc_html($f['end']); ?>
          </button>

          <button type="button" class="button wv3-chip wv3-columns-btn" data-table="<?php echo esc_attr($base_page); ?>">☰ Columns</button>

          <label class="wv3-compare">
            <input type="checkbox" id="wv3Compare" <?php checked($f['compare']===1); ?>>
            <span>Compare</span>
          </label>

          <select id="wv3TrafficFilter" class="wv3-traffic-filter" onchange="(function(el){const u=new URL(window.location.href);u.searchParams.set('traffic',el.value);window.location=u.toString();})(this)">
            <?php foreach ($this->traffic_filter_options() as $key => $label): ?>
              <option value="<?php echo esc_attr($key); ?>" <?php selected($f['traffic'], $key); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <div class="wv3-rangebar" id="wv3RangeBar" data-base="<?php echo esc_attr($f['base']); ?>" style="display:none;">
      <div class="wv3-range-inner">
        <div class="wv3-range-label">Date range</div>
        <div class="wv3-range-fields">
          <input type="date" id="wv3Start" value="<?php echo esc_attr($f['start']); ?>">
          <span class="wv3-range-sep">–</span>
          <input type="date" id="wv3End" value="<?php echo esc_attr($f['end']); ?>">
        </div>
        <div class="wv3-range-actions">
          <button class="button button-primary" id="wv3Apply">Apply</button>
          <button class="button" id="wv3Cancel">Cancel</button>
        </div>
        <div class="wv3-range-presets">
          <a href="<?php echo esc_url($f['base'].'&preset=today'); ?>">Today</a>
          <a href="<?php echo esc_url($f['base'].'&preset=yesterday'); ?>">Yesterday</a>
          <a href="<?php echo esc_url($f['base'].'&preset=last7'); ?>">Last 7 Days</a>
          <a href="<?php echo esc_url($f['base'].'&preset=last30'); ?>">Last 30 Days</a>
          <a href="<?php echo esc_url($f['base'].'&preset=last90'); ?>">Last 90 Days</a>
          <a href="<?php echo esc_url($f['base'].'&preset=thismonth'); ?>">This Month</a>
          <a href="<?php echo esc_url($f['base'].'&preset=lastmonth'); ?>">Last Month</a>
          <a href="<?php echo esc_url($f['base']); ?>">All Time</a>
        </div>
      </div>
    </div>
    <?php
  }

  private function dur($sec) {
    $sec = max(0,(int)$sec);
    $m = floor($sec/60); $s=$sec%60;
    if ($m>=60){ $h=floor($m/60); $m=$m%60; return sprintf('%d:%02d:%02d',$h,$m,$s); }
    return sprintf('%d:%02d',$m,$s);
  }

  private function flag_emoji($cc) {
    $cc = strtoupper(preg_replace('/[^A-Z]/','', (string)$cc));
    if (strlen($cc) !== 2) return '';
    $a = 0x1F1E6;
    $o1 = ord($cc[0]) - 65;
    $o2 = ord($cc[1]) - 65;
    if ($o1 < 0 || $o1 > 25 || $o2 < 0 || $o2 > 25) return '';
    // Convert codepoints to UTF-8
    return mb_convert_encoding('&#'.($a+$o1).';','UTF-8','HTML-ENTITIES') . mb_convert_encoding('&#'.($a+$o2).';','UTF-8','HTML-ENTITIES');
  }

  private function icon_wrap($svg, $label=''){
    $label = $label ? ' aria-label="'.esc_attr($label).'"' : '';
    return '<span class="wv3-ico"'.$label.'>'.$svg.'</span>';
  }

	/**
	 * KSES allowlist for small inline SVG icons used in admin tables.
	 *
	 * @param string $html Raw HTML (span + svg).
	 * @return string Safe HTML.
	 */
	private function kses_svg_html( $html ) {
	  $allowed = array(
	    'span' => array(
	      'class'      => true,
	      'aria-label' => true,
	    ),
	    'svg'  => array(
	      'class'           => true,
	      'viewbox'         => true,
	      'role'            => true,
	      'focusable'       => true,
	      'xmlns'           => true,
	      'width'           => true,
	      'height'          => true,
	      'fill'            => true,
	      'stroke'          => true,
	      'stroke-width'    => true,
	      'stroke-linecap'  => true,
	      'stroke-linejoin' => true,
	    ),
	    'path' => array(
	      'd'               => true,
	      'fill'            => true,
	      'stroke'          => true,
	      'stroke-width'    => true,
	      'stroke-linecap'  => true,
	      'stroke-linejoin' => true,
	    ),
	    'g'    => array(
	      'fill'   => true,
	      'stroke' => true,
	    ),
	    'rect' => array(
	      'x'      => true,
	      'y'      => true,
	      'width'  => true,
	      'height' => true,
	      'rx'     => true,
	      'ry'     => true,
	      'fill'   => true,
	      'stroke' => true,
	    ),
	    'circle' => array(
	      'cx'     => true,
	      'cy'     => true,
	      'r'      => true,
	      'fill'   => true,
	      'stroke' => true,
	    ),
	    'line' => array(
	      'x1'              => true,
	      'y1'              => true,
	      'x2'              => true,
	      'y2'              => true,
	      'stroke'          => true,
	      'stroke-width'    => true,
	      'stroke-linecap'  => true,
	      'stroke-linejoin' => true,
	    ),
	    'polygon' => array(
	      'points'          => true,
	      'fill'            => true,
	      'stroke'          => true,
	      'stroke-width'    => true,
	      'stroke-linecap'  => true,
	      'stroke-linejoin' => true,
	    ),
	  );
	  return wp_kses( (string) $html, $allowed );
	}

  private function icon_svg_device($device){
    $k = strtolower(trim((string)$device));
    if (in_array($k, ['mobile','phone'], true)) {
      return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M8 2h8a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm0 3v14h8V5H8zm4 16a1 1 0 1 0 0-2 1 1 0 0 0 0 2z"/></svg>';
    }
    if (in_array($k, ['tablet','ipad'], true)) {
      return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M7 2h10a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm0 3v14h10V5H7zm5 16a1 1 0 1 0 0-2 1 1 0 0 0 0 2z"/></svg>';
    }
    // desktop default
    return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-6v2h3v2H7v-2h3v-2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm0 2v9h16V6H4z"/></svg>';
  }

  private function icon_svg_os($os){
    $k = strtolower(trim((string)$os));
    if ($k === 'windows') {
      return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M3 5.2 11 4v7H3V5.2zm0 13.6V13h8v7l-8-1.2zM13 3.8 21 2v9h-8V3.8zm0 18.4V13h8v9l-8-1.2z"/></svg>';
    }
    if ($k === 'mac' || $k === 'macos' || $k === 'ios') {
      return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M16.6 13.2c0-2 1.7-3 1.8-3.1-1-1.5-2.6-1.7-3.1-1.7-1.3-.1-2.5.8-3.2.8-.7 0-1.7-.8-2.8-.8-1.4 0-2.8.8-3.5 2.1-1.5 2.6-.4 6.4 1 8.5.7 1 1.6 2.2 2.8 2.2 1.1 0 1.6-.7 3-0.7 1.4 0 1.8.7 3.1.7 1.3 0 2.1-1.2 2.8-2.2.8-1.2 1.1-2.4 1.1-2.4-.1 0-2-.8-2-3.4zM14.7 6.7c.6-.8 1-1.9.9-3-1 .1-2.2.7-2.9 1.5-.6.7-1.1 1.8-.9 2.9 1.1.1 2.2-.5 2.9-1.4z"/></svg>';
    }
    if ($k === 'android') {
      return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M7.2 8.2 5.6 6.6l.7-.7 1.8 1.8a6.9 6.9 0 0 1 7.8 0l1.8-1.8.7.7-1.6 1.6c1 .9 1.7 2.2 1.8 3.6H5.4c.1-1.4.8-2.7 1.8-3.6zM7 13h2v7H7v-7zm8 0h2v7h-2v-7zM9.5 20h5v-7h-5v7zM8.6 10.8a.7.7 0 1 0 0-1.4.7.7 0 0 0 0 1.4zm6.8 0a.7.7 0 1 0 0-1.4.7.7 0 0 0 0 1.4z"/></svg>';
    }
    return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M12 2 1 21h22L12 2zm0 6 6 11H6l6-11z"/></svg>';
  }

  private function icon_svg_browser($browser){
    $k = strtolower(trim((string)$browser));
    if ($k === 'chrome') {
      return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M12 2a10 10 0 0 1 8.66 5H12a5 5 0 0 0-4.33 2.5L4.2 3.5A10 10 0 0 1 12 2zm-3.8 8.4A5 5 0 0 0 12 17h6.5A10 10 0 0 1 6.2 20.5l3-5.2zM12 8a4 4 0 1 1 0 8 4 4 0 0 1 0-8zm9.3 1.5A10 10 0 0 1 18.7 19H12a5 5 0 0 0 4.33-7.5l5-2z"/></svg>';
    }
    if ($k === 'safari') {
      return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M12 2a10 10 0 1 0 .001 20.001A10 10 0 0 0 12 2zm0 2a8 8 0 1 1-.001 16.001A8 8 0 0 1 12 4zm3.7 4.3-4.3 2.1-2.1 4.3 4.3-2.1 2.1-4.3z"/></svg>';
    }
    if ($k === 'firefox') {
      return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M12 2c-2.7 0-5 1.3-6.5 3.3.8.1 1.7.3 2.3.8-.6.2-1.2.6-1.6 1.1-.8 1-1.2 2.3-1 3.6.5 3 3.1 5.2 6.2 5.2 3.4 0 6.1-2.5 6.5-5.8.2-1.7-.4-3.4-1.6-4.6-.1 1.1-.6 2-1.4 2.6-.2-1.6-1.3-3-3.3-3.6 0 0 .4.9.1 1.8-1.1-.3-2.3-.1-3.1.7.3-2.8 2.3-4.6 3.4-5.2-.9-.2-1.7-.2-2.9.1C9 2.5 10.4 2 12 2z"/></svg>';
    }
    if ($k === 'edge') {
      return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M12 2a10 10 0 0 0-9.6 7.3c1.2-1 2.8-1.6 4.5-1.6 3.4 0 6.1 2.7 6.1 6.1 0 2.2-1.1 4-2.9 5 3.9.4 7.5-2.1 8.5-6A10 10 0 0 0 12 2zm-6 11.9c0 2.2 1.8 4 4 4 2.7 0 4.8-2 5.2-4.6-1 .8-2.4 1.3-3.9 1.3-2.9 0-5.3-2-5.3-4.4 0-.6.1-1.1.3-1.6-1.8.6-3 2.2-3 3.3z"/></svg>';
    }
    return '<svg viewBox="0 0 24 24" class="wv3-ico-svg" role="img" focusable="false"><path d="M12 2a10 10 0 1 0 .001 20.001A10 10 0 0 0 12 2zm0 2a8 8 0 1 1-.001 16.001A8 8 0 0 1 12 4z"/></svg>';
  }

  private function card($label, $cur, $prev=null) {
    $delta_html = '';
    if ($prev !== null) {
      $d = $cur - $prev;
      $pct = ($prev > 0) ? round(($d/$prev)*100, 1) : 0;
      $up = $d >= 0;
      $cls = $up ? 'wv3-up' : 'wv3-down';
      $sign = $up ? '▲' : '▼';
      $delta_html = "<div class='wv3-delta $cls'>$sign ".esc_html(abs($pct))."% <span>vs previous period</span></div>";
    }
    return "<div class='wv3-card'>
      <div class='wv3-label'>".esc_html($label)."</div>
      <div class='wv3-value'>".esc_html($cur)."</div>
      $delta_html
    </div>";
  }

  private function wv3_delta_pct_html($cur, $prev, $empty = '—') {
    $cur = is_numeric($cur) ? (float)$cur : 0.0;
    $prev = is_numeric($prev) ? (float)$prev : 0.0;

    if ($prev <= 0) {
      if ($cur <= 0) return $empty;
      return "<span class='wv3-delta wv3-up'>New</span>";
    }

    $d = $cur - $prev;
    $pct = round(($d / $prev) * 100, 1);
    $up = $pct >= 0;
    $cls = $up ? 'wv3-up' : 'wv3-down';
    $sign = $up ? '▲' : '▼';
    return "<span class='wv3-delta $cls'>$sign ".esc_html(abs($pct))."%</span>";
  }

  private function wv3_engagement_score($avg_scroll_depth, $avg_engaged_seconds) {
    $scroll = is_numeric($avg_scroll_depth) ? (float)$avg_scroll_depth : 0.0;
    if ($scroll < 0) $scroll = 0; if ($scroll > 100) $scroll = 100;

    $sec = is_numeric($avg_engaged_seconds) ? (float)$avg_engaged_seconds : 0.0;
    if ($sec < 0) $sec = 0;

    // Normalize time-on-page to a 0-100 scale, capped at 3 minutes.
    $time_norm = min(100.0, ($sec / 180.0) * 100.0);

    $score = (0.6 * $scroll) + (0.4 * $time_norm);
    $score = round($score);
    if ($score < 0) $score = 0; if ($score > 100) $score = 100;
    return (int)$score;
  }



  private function cardText($label, $curText, $prevText=null) {
    $delta_html = '';
    if ($prevText !== null) {
      $delta_html = "<div class='wv3-delta wv3-up'>▲ <span>vs previous period</span></div>";
    }
    return "<div class='wv3-card'>
      <div class='wv3-label'>".esc_html($label)."</div>
      <div class='wv3-value'>".esc_html($curText)."</div>
      $delta_html
    </div>";
  }

  private function series_daily_views_visitors($start_dt, $end_dt, $traffic = 'clean') {
    global $wpdb;
    $events = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);
    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);
    $traffic_sql = $this->traffic_sql('s', $traffic);
    return $wpdb->get_results($wpdb->prepare("
      SELECT DATE(e.created_at) d,
        SUM(CASE WHEN e.event_name='page_view' THEN 1 ELSE 0 END) views,
        COUNT(DISTINCT CASE WHEN e.event_name='page_view' THEN e.session_id END) visitors
      FROM $events e
      INNER JOIN $sessions s ON s.session_id = e.session_id
      WHERE e.created_at BETWEEN %s AND %s
        AND {$traffic_sql}
      GROUP BY DATE(e.created_at)
      ORDER BY d ASC
    ", $start_dt,$end_dt), ARRAY_A);
  }

  // ------------------ PAGES ------------------
  public function pages() {
    global $wpdb;
    $f = $this->get_filter('webnalytics-pages');

    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);
    $visitors = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_VISITORS);
    $visitors = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_VISITORS);
    $events   = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);

    $traffic_sessions_sql = $this->traffic_sql('', $f['traffic']);
    $traffic_sessions_alias_sql = $this->traffic_sql('s', $f['traffic']);
    $cur_vis = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $sessions WHERE last_seen BETWEEN %s AND %s AND {$traffic_sessions_sql}", $f['start_dt'],$f['end_dt']));
    $cur_views = (int) $wpdb->get_var(
      $wpdb->prepare(
        "SELECT COUNT(*) FROM $events e INNER JOIN $sessions s ON s.session_id = e.session_id WHERE e.event_name='page_view' AND e.created_at BETWEEN %s AND %s AND {$traffic_sessions_alias_sql}",
        $f['start_dt'],
        $f['end_dt']
      )
    );
    $cur_avg = (int)$wpdb->get_var($wpdb->prepare("SELECT IFNULL(AVG(engaged_seconds),0) FROM $sessions WHERE last_seen BETWEEN %s AND %s AND {$traffic_sessions_sql}", $f['start_dt'],$f['end_dt']));
    $cur_bounce = (float)$wpdb->get_var($wpdb->prepare("SELECT IFNULL(AVG(is_bounce),0)*100 FROM $sessions WHERE last_seen BETWEEN %s AND %s AND {$traffic_sessions_sql}", $f['start_dt'],$f['end_dt']));
    $cur_vps = $cur_vis>0 ? round($cur_views/max(1,$cur_vis),2) : 0;

    $prev_vis = $prev_views = $prev_avg = $prev_bounce = $prev_vps = null;
    if ($f['compare']) {
      $prev_vis = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $sessions WHERE last_seen BETWEEN %s AND %s AND {$traffic_sessions_sql}", $f['prev_start_dt'],$f['prev_end_dt']));
      $prev_views = (int) $wpdb->get_var(
        $wpdb->prepare(
          "SELECT COUNT(*) FROM $events e INNER JOIN $sessions s ON s.session_id = e.session_id WHERE e.event_name='page_view' AND e.created_at BETWEEN %s AND %s AND {$traffic_sessions_alias_sql}",
          $f['prev_start_dt'],
          $f['prev_end_dt']
        )
      );
      $prev_avg = (int)$wpdb->get_var($wpdb->prepare("SELECT IFNULL(AVG(engaged_seconds),0) FROM $sessions WHERE last_seen BETWEEN %s AND %s AND {$traffic_sessions_sql}", $f['prev_start_dt'],$f['prev_end_dt']));
      $prev_bounce = (float)$wpdb->get_var($wpdb->prepare("SELECT IFNULL(AVG(is_bounce),0)*100 FROM $sessions WHERE last_seen BETWEEN %s AND %s AND {$traffic_sessions_sql}", $f['prev_start_dt'],$f['prev_end_dt']));
      $prev_vps = $prev_vis>0 ? round($prev_views/max(1,$prev_vis),2) : 0;
    }

    $daily = $this->series_daily_views_visitors($f['start_dt'],$f['end_dt'], $f['traffic']);

    $rows = $wpdb->get_results($wpdb->prepare("
      SELECT
        b.page_path,
        b.page_type,
        b.views,
        b.sessions as sessions,
        b.sessions as visitors,
        IFNULL(nr.new_users,0) as new_users,
        IFNULL(nr.returning_users,0) as returning_users,
        b.avg_dur as avg_engaged,
        IFNULL(sd.avg_scroll_depth,0) as avg_scroll_depth,
        IFNULL(ent.entrances,0) as entrances,
        IFNULL(ent.bounce_rate,0) as bounce_rate,
        IFNULL(ex.exits,0) as exits,
        (IFNULL(ex.exits,0) / NULLIF(b.sessions,0)) * 100 as exit_rate
      FROM (
        SELECT
          e.page_path,
          MAX(e.page_type) as page_type,
          SUM(CASE WHEN e.event_name='page_view' THEN 1 ELSE 0 END) as views,
          COUNT(DISTINCT e.session_id) as sessions,
          AVG(CASE WHEN e.event_name='page_engagement' THEN e.engaged_seconds ELSE NULL END) as avg_dur
        FROM $events e
        INNER JOIN $sessions s ON s.session_id = e.session_id
        WHERE e.created_at BETWEEN %s AND %s
          AND {$traffic_sessions_alias_sql}
          AND e.event_name IN ('page_view','page_engagement')
          AND e.page_path <> ''
        GROUP BY e.page_path
      ) b
      LEFT JOIN (
        SELECT
          landing_path as page_path,
          COUNT(*) as entrances,
          AVG(is_bounce) * 100 as bounce_rate
        FROM $sessions
        WHERE first_seen BETWEEN %s AND %s
          AND {$traffic_sessions_sql}
          AND landing_path <> ''
        GROUP BY landing_path
      ) ent ON ent.page_path = b.page_path

      LEFT JOIN (
        SELECT
          ev.page_path as page_path,
          SUM(CASE WHEN s.is_returning=0 THEN 1 ELSE 0 END) as new_users,
          SUM(CASE WHEN s.is_returning=1 THEN 1 ELSE 0 END) as returning_users
        FROM (
          SELECT DISTINCT e.page_path, e.session_id
          FROM $events e
          INNER JOIN $sessions s ON s.session_id = e.session_id
          WHERE e.created_at BETWEEN %s AND %s
            AND {$traffic_sessions_alias_sql}
            AND e.event_name='page_view'
            AND e.page_path <> ''
        ) ev
        LEFT JOIN $sessions s ON s.session_id = ev.session_id
        GROUP BY ev.page_path
      ) nr ON nr.page_path = b.page_path

      LEFT JOIN (
        SELECT
          lastpv.page_path as page_path,
          COUNT(*) as exits
        FROM (
          SELECT
            e.session_id,
            SUBSTRING_INDEX(GROUP_CONCAT(e.page_path ORDER BY e.created_at DESC SEPARATOR ','),',',1) as page_path
          FROM $events e
          INNER JOIN $sessions s ON s.session_id = e.session_id
          WHERE e.created_at BETWEEN %s AND %s
            AND {$traffic_sessions_alias_sql}
            AND e.event_name='page_view'
            AND e.page_path <> ''
          GROUP BY e.session_id
        ) lastpv
        GROUP BY lastpv.page_path
      ) ex ON ex.page_path = b.page_path
      
      LEFT JOIN (
        SELECT
          e.page_path as page_path,
          AVG(CAST(REPLACE(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(e.meta,'\"depth\":',-1),',',1),'}',''),'\"','') AS UNSIGNED)) as avg_scroll_depth
        FROM $events e
        INNER JOIN $sessions s ON s.session_id = e.session_id
        WHERE e.created_at BETWEEN %s AND %s
          AND {$traffic_sessions_alias_sql}
          AND e.event_name='scroll_depth'
          AND e.page_path <> ''
        GROUP BY e.page_path
      ) sd ON sd.page_path = b.page_path

      ORDER BY b.views DESC
      LIMIT 200
    ", $f['start_dt'],$f['end_dt'], $f['start_dt'],$f['end_dt'], $f['start_dt'],$f['end_dt'], $f['start_dt'],$f['end_dt'], $f['start_dt'],$f['end_dt']), ARRAY_A);

    $prev_map = [];
    if ($f['compare']) {
      $prev_rows = $wpdb->get_results($wpdb->prepare("
        SELECT
          e.page_path,
          SUM(CASE WHEN e.event_name='page_view' THEN 1 ELSE 0 END) as views,
          COUNT(DISTINCT IF(e.event_name='page_view', e.session_id, NULL)) as visitors,
          AVG(CASE WHEN e.event_name='scroll_depth' THEN CAST(REPLACE(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(e.meta,'\"depth\":',-1),',',1),'}',''),'\"','') AS UNSIGNED) ELSE NULL END) as avg_scroll_depth
        FROM $events e
        INNER JOIN $sessions s ON s.session_id = e.session_id
        WHERE e.created_at BETWEEN %s AND %s
          AND {$traffic_sessions_alias_sql}
          AND e.event_name IN ('page_view','scroll_depth','page_engagement')
          AND e.page_path <> ''
        GROUP BY e.page_path
      ", $f['prev_start_dt'], $f['prev_end_dt']), ARRAY_A);

      foreach ($prev_rows as $pr) {
        $prev_map[$pr['page_path']] = $pr;
      }
    }

?>
    <div class="wrap webnalytics-v3">
      <?php $this->topbar('Pages', 'webnalytics-pages'); ?>

      <div class="wv3-cards">
        <?php echo wp_kses_post($this->card('Visitors', $cur_vis, $prev_vis)); ?>
        <?php echo wp_kses_post($this->card('Views', $cur_views, $prev_views)); ?>
        <?php echo wp_kses_post($this->card('Sessions', $cur_vis, $prev_vis)); ?>
        <?php echo wp_kses_post($this->cardText('Average Session Duration', $this->dur($cur_avg), $f['compare'] ? $this->dur((int)$prev_avg) : null)); ?>
        <?php echo wp_kses_post($this->cardText('Bounce Rate', round($cur_bounce).'%',$f['compare'] ? round((float)$prev_bounce).'%' : null)); ?>
        <?php echo wp_kses_post($this->card('Views Per Session', $cur_vps, $prev_vps)); ?>
      </div>

      <div class="wv3-panel">
        <div class="wv3-panel-head">
          <div class="wv3-panel-title">Visitors & Views</div>
          <div class="wv3-panel-note">Daily</div>
        </div>
        <div class="wv3-chart">
          <canvas id="wv3Series" data-series="<?php echo esc_attr(wp_json_encode($daily)); ?>"></canvas>
        </div>
      </div>

      <div class="wv3-panel">
        <div class="wv3-panel-head">
          <div class="wv3-panel-title">Pages</div>
          <div class="wv3-panel-note">Top 200</div>
        </div>
        <table class="widefat striped" data-wv3-table="webnalytics-pages">
          <thead>
            <tr>
              <th style="width:44px">#</th>
              <th>Page Title</th>
              <th style="width:90px">Visitors</th>
              <th style="width:90px">New</th>
              <th style="width:90px">Returning</th>
              <th style="width:90px">Views</th>
              <th style="width:110px">View Duration</th>
              <th style="width:120px">Scroll Depth (%)</th>
              <th style="width:120px">Engagement (%)</th>
              <th style="width:95px">Bounce</th>
              <th>URL</th>
              <th style="width:90px">Sessions</th>
              <th style="width:90px">Entrances</th>
              <th style="width:90px">Exits</th>
              <th style="width:95px">Exit Rate</th>
              <th style="width:110px">Page Type</th>
            </tr>
          </thead>
          <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="16">No data yet. Test in Incognito or disable “Exclude admins” in Settings.</td></tr>
          <?php else: $i=1; foreach($rows as $r):
            $url = home_url($r['page_path']);
            $title = $this->truncate($this->page_title($r['page_path']), 30);
            $pr = $prev_map[$r['page_path']] ?? ['visitors'=>0,'views'=>0,'avg_scroll_depth'=>0];
          ?>
            <tr>
              <td><?php echo esc_html($i++); ?></td>
              <td><?php echo esc_html($title); ?></td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html((int)$r['visitors']); ?></div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)($r['visitors'] ?? 0), (float)($pr['visitors'] ?? 0)) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td><?php echo esc_html((int)($r['new_users'] ?? 0)); ?></td>
              <td><?php echo esc_html((int)($r['returning_users'] ?? 0)); ?></td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html((int)$r['views']); ?></div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)($r['views'] ?? 0), (float)($pr['views'] ?? 0)) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html($this->dur((int)($r['avg_engaged'] ?? 0))); ?></div>
                </div>
              </td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html(round((float)($r['avg_scroll_depth'] ?? 0),1)); ?>%</div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)($r['avg_scroll_depth'] ?? 0), (float)($pr['avg_scroll_depth'] ?? 0)) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td>
                <?php $wv3_score = $this->wv3_engagement_score((float)($r['avg_scroll_depth'] ?? 0), (int)($r['avg_engaged'] ?? 0));
                      $wv3_prev_score = $f['compare'] ? $this->wv3_engagement_score((float)($pr['avg_scroll_depth'] ?? 0), (int)($pr['avg_engaged'] ?? 0)) : 0; ?>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html((int)$wv3_score); ?>%</div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)$wv3_score, (float)$wv3_prev_score) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td><?php echo esc_html(round((float)($r['bounce_rate'] ?? 0),1)); ?>%</td>
              <td><a target="_blank" rel="noopener" href="<?php echo esc_url($url); ?>"><?php echo esc_html($r['page_path']); ?></a></td>
              <td><?php echo esc_html((int)$r['sessions']); ?></td>
              <td><?php echo esc_html((int)$r['entrances']); ?></td>
              <td><?php echo esc_html((int)$r['exits']); ?></td>
              <td><?php echo esc_html(round((float)($r['exit_rate'] ?? 0),1)); ?>%</td>
              <td><span class="wv3-pill"><?php echo esc_html($r['page_type'] ?: 'other'); ?></span></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>

        <p class="wv3-muted">Tip: Pair this with the <b>Funnels</b> view, and unlock AI insights in <b>Upgrade for Intelligence / AI</b>.</p>
      </div>
    </div>
    <?php
  }

  // ------------------ TOP LANDING PAGES ------------------
  public function landing() {
    global $wpdb;
    $f = $this->get_filter('webnalytics-landing');
    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);
    $events = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);

    $rows = $wpdb->get_results($wpdb->prepare("
      SELECT
        b.page_path,
        b.page_type,
        b.views,
        b.sessions as sessions,
        b.sessions as visitors,
        IFNULL(nr.new_users,0) as new_users,
        IFNULL(nr.returning_users,0) as returning_users,
        b.avg_dur as avg_engaged,
        IFNULL(sd.avg_scroll_depth,0) as avg_scroll_depth,
        ent.entrances as entrances,
        ent.bounce_rate as bounce_rate,
        IFNULL(ex.exits,0) as exits,
        (IFNULL(ex.exits,0) / NULLIF(b.sessions,0)) * 100 as exit_rate
      FROM (
        SELECT
          page_path,
          MAX(page_type) as page_type,
          SUM(CASE WHEN event_name='page_view' THEN 1 ELSE 0 END) as views,
          COUNT(DISTINCT session_id) as sessions,
          AVG(CASE WHEN event_name='page_engagement' THEN engaged_seconds ELSE NULL END) as avg_dur
        FROM $events
        WHERE created_at BETWEEN %s AND %s
          AND event_name IN ('page_view','page_engagement')
          AND page_path <> ''
        GROUP BY page_path
      ) b
      INNER JOIN (
        SELECT
          landing_path as page_path,
          COUNT(*) as entrances,
          AVG(is_bounce) * 100 as bounce_rate
        FROM $sessions
        WHERE first_seen BETWEEN %s AND %s
          AND landing_path <> ''
        GROUP BY landing_path
      ) ent ON ent.page_path = b.page_path

      LEFT JOIN (
        SELECT
          ev.page_path as page_path,
          SUM(CASE WHEN s.is_returning=0 THEN 1 ELSE 0 END) as new_users,
          SUM(CASE WHEN s.is_returning=1 THEN 1 ELSE 0 END) as returning_users
        FROM (
          SELECT DISTINCT page_path, session_id
          FROM $events
          WHERE created_at BETWEEN %s AND %s
            AND event_name='page_view'
            AND page_path <> ''
        ) ev
        LEFT JOIN $sessions s ON s.session_id = ev.session_id
        GROUP BY ev.page_path
      ) nr ON nr.page_path = b.page_path

      LEFT JOIN (
        SELECT
          lastpv.page_path as page_path,
          COUNT(*) as exits
        FROM (
          SELECT
            session_id,
            SUBSTRING_INDEX(GROUP_CONCAT(page_path ORDER BY created_at DESC SEPARATOR ','),',',1) as page_path
          FROM $events
          WHERE created_at BETWEEN %s AND %s
            AND event_name='page_view'
            AND page_path <> ''
          GROUP BY session_id
        ) lastpv
        GROUP BY lastpv.page_path
      ) ex ON ex.page_path = b.page_path
      
      LEFT JOIN (
        SELECT
          page_path as page_path,
          AVG(CAST(REPLACE(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(meta,'\"depth\":',-1),',',1),'}',''),'\"','') AS UNSIGNED)) as avg_scroll_depth
        FROM $events
        WHERE created_at BETWEEN %s AND %s
          AND event_name='scroll_depth'
          AND page_path <> ''
        GROUP BY page_path
      ) sd ON sd.page_path = b.page_path

      ORDER BY ent.entrances DESC
      LIMIT 200
    ", $f['start_dt'],$f['end_dt'], $f['start_dt'],$f['end_dt'], $f['start_dt'],$f['end_dt'], $f['start_dt'],$f['end_dt'], $f['start_dt'],$f['end_dt']), ARRAY_A);

    $prev_map = [];
    if ($f['compare']) {
      $prev_rows = $wpdb->get_results($wpdb->prepare("
        SELECT
          e.page_path,
          SUM(CASE WHEN e.event_name='page_view' THEN 1 ELSE 0 END) as views,
          COUNT(DISTINCT IF(e.event_name='page_view', e.session_id, NULL)) as visitors,
          AVG(CASE WHEN e.event_name='scroll_depth' THEN CAST(REPLACE(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(e.meta,'\"depth\":',-1),',',1),'}',''),'\"','') AS UNSIGNED) ELSE NULL END) as avg_scroll_depth
        FROM $events e
        INNER JOIN $sessions s ON s.session_id = e.session_id
        WHERE e.created_at BETWEEN %s AND %s
          AND {$traffic_sessions_alias_sql}
          AND e.event_name IN ('page_view','scroll_depth','page_engagement')
          AND e.page_path <> ''
        GROUP BY e.page_path
      ", $f['prev_start_dt'], $f['prev_end_dt']), ARRAY_A);

      foreach ($prev_rows as $pr) {
        $prev_map[$pr['page_path']] = $pr;
      }
    }

?>
    <div class="wrap webnalytics-v3">
      <?php $this->topbar('Top Landing Pages', 'webnalytics-landing'); ?>
      <div class="wv3-panel">
        <div class="wv3-panel-head">
          <div class="wv3-panel-title">Top Landing Pages</div>
          <div class="wv3-panel-note">Top 200</div>
        </div>

        <table class="widefat striped" data-wv3-table="webnalytics-landing">
          <thead>
            <tr>
              <th style="width:44px">#</th>
              <th>Page Title</th>
              <th style="width:90px">Visitors</th>
              <th style="width:90px">New</th>
              <th style="width:90px">Returning</th>
              <th style="width:90px">Views</th>
              <th style="width:120px">View Duration</th>
              <th style="width:120px">Scroll Depth (%)</th>
              <th style="width:120px">Engagement (%)</th>
              <th style="width:95px">Bounce</th>
              <th>URL</th>
              <th style="width:90px">Sessions</th>
              <th style="width:90px">Entrances</th>
              <th style="width:90px">Exits</th>
              <th style="width:95px">Exit Rate</th>
              <th style="width:110px">Page Type</th>
            </tr>
          </thead>
          <tbody>
          <?php if (empty($rows)): ?>
            <tr><td colspan="16">No data yet.</td></tr>
          <?php else: $i=1; foreach($rows as $r):
            $url = home_url($r['page_path']);
            $title = $this->truncate($this->page_title($r['page_path']), 30);
            $pr = $prev_map[$r['page_path']] ?? ['visitors'=>0,'views'=>0,'avg_scroll_depth'=>0];
          ?>
            <tr>
              <td><?php echo esc_html($i++); ?></td>
              <td><?php echo esc_html($title); ?></td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html((int)$r['visitors']); ?></div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)($r['visitors'] ?? 0), (float)($pr['visitors'] ?? 0)) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td><?php echo esc_html((int)($r['new_users'] ?? 0)); ?></td>
              <td><?php echo esc_html((int)($r['returning_users'] ?? 0)); ?></td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html((int)$r['views']); ?></div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)($r['views'] ?? 0), (float)($pr['views'] ?? 0)) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html($this->dur((int)($r['avg_engaged'] ?? 0))); ?></div>
                </div>
              </td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html(round((float)($r['avg_scroll_depth'] ?? 0),1)); ?>%</div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)($r['avg_scroll_depth'] ?? 0), (float)($pr['avg_scroll_depth'] ?? 0)) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td>
                <?php $wv3_score = $this->wv3_engagement_score((float)($r['avg_scroll_depth'] ?? 0), (int)($r['avg_engaged'] ?? 0));
                      $wv3_prev_score = $f['compare'] ? $this->wv3_engagement_score((float)($pr['avg_scroll_depth'] ?? 0), (int)($pr['avg_engaged'] ?? 0)) : 0; ?>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html((int)$wv3_score); ?>%</div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)$wv3_score, (float)$wv3_prev_score) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td><?php echo esc_html(round((float)($r['bounce_rate'] ?? 0),1)); ?>%</td>
              <td><a target="_blank" rel="noopener" href="<?php echo esc_url($url); ?>"><?php echo esc_html($r['page_path']); ?></a></td>
              <td><?php echo esc_html((int)$r['sessions']); ?></td>
              <td><?php echo esc_html((int)$r['entrances']); ?></td>
              <td><?php echo esc_html((int)$r['exits']); ?></td>
              <td><?php echo esc_html(round((float)($r['exit_rate'] ?? 0),1)); ?>%</td>
              <td><span class="wv3-pill"><?php echo esc_html($r['page_type'] ?: 'other'); ?></span></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
  }

  // ------------------ FASTEST GROWING PAGES ------------------
  public function growth() {
    global $wpdb;
    $f = $this->get_filter('webnalytics-growth');
    $events = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);
    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);

    // Current + previous views per page
    $cur = $wpdb->get_results($wpdb->prepare("
      SELECT page_path, COUNT(*) views
      FROM $events
      WHERE created_at BETWEEN %s AND %s AND event_name='page_view' AND page_path <> ''
      GROUP BY page_path
    ", $f['start_dt'],$f['end_dt']), OBJECT_K);

    $prev = $wpdb->get_results($wpdb->prepare("
      SELECT page_path, COUNT(*) views
      FROM $events
      WHERE created_at BETWEEN %s AND %s AND event_name='page_view' AND page_path <> ''
      GROUP BY page_path
    ", $f['prev_start_dt'],$f['prev_end_dt']), OBJECT_K);

    $rows = [];
    foreach ($cur as $path => $obj) {
      $c = (int)$obj->views;
      $p = isset($prev[$path]) ? (int)$prev[$path]->views : 0;
      $growth = $p > 0 ? ($c - $p) / $p : ($c > 0 ? 1 : 0);
      $rows[] = ['page_path'=>$path, 'current'=>$c, 'previous'=>$p, 'growth'=>$growth];
    }
    usort($rows, function($a,$b){ return $b['growth'] <=> $a['growth']; });
    $rows = array_slice($rows, 0, 200);

    // Fetch current-period metrics for these growth paths (for table columns)
    $paths = array_map(function($x){ return $x['page_path']; }, $rows);
    $metrics = [];
    if (!empty($paths)) {
      $placeholders = implode(',', array_fill(0, count($paths), '%s'));
      $sql = "SELECT
          b.page_path,
          b.page_type,
          b.views,
          b.sessions as sessions,
          b.sessions as visitors,
        IFNULL(nr.new_users,0) as new_users,
        IFNULL(nr.returning_users,0) as returning_users,
          b.avg_dur as avg_engaged,
          IFNULL(sd.avg_scroll_depth,0) as avg_scroll_depth,
          IFNULL(ent.entrances,0) as entrances,
          IFNULL(ent.bounce_rate,0) as bounce_rate,
          IFNULL(ex.exits,0) as exits,
          (IFNULL(ex.exits,0) / NULLIF(b.sessions,0)) * 100 as exit_rate
        FROM (
          SELECT
            page_path,
            MAX(page_type) as page_type,
            SUM(CASE WHEN event_name='page_view' THEN 1 ELSE 0 END) as views,
            COUNT(DISTINCT session_id) as sessions,
            AVG(CASE WHEN event_name='page_engagement' THEN engaged_seconds ELSE NULL END) as avg_dur
          FROM $events
          WHERE created_at BETWEEN %s AND %s
            AND event_name IN ('page_view','page_engagement')
            AND page_path IN ($placeholders)
          GROUP BY page_path
        ) b
        LEFT JOIN (
          SELECT landing_path as page_path, COUNT(*) as entrances, AVG(is_bounce)*100 as bounce_rate
          FROM $sessions
          WHERE first_seen BETWEEN %s AND %s
            AND landing_path IN ($placeholders)
          GROUP BY landing_path
        ) ent ON ent.page_path = b.page_path
        LEFT JOIN (
          SELECT lastpv.page_path as page_path, COUNT(*) as exits
          FROM (
            SELECT session_id, SUBSTRING_INDEX(GROUP_CONCAT(page_path ORDER BY created_at DESC SEPARATOR ','),',',1) as page_path
            FROM $events
            WHERE created_at BETWEEN %s AND %s
              AND event_name='page_view'
              AND page_path IN ($placeholders)
            GROUP BY session_id
          ) lastpv
          GROUP BY lastpv.page_path
        ) ex ON ex.page_path = b.page_path

        LEFT JOIN (
          SELECT
            page_path as page_path,
            AVG(CAST(REPLACE(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(meta,'\"depth\":',-1),',',1),'}',''),'\"','') AS UNSIGNED)) as avg_scroll_depth
          FROM $events
          WHERE created_at BETWEEN %s AND %s
            AND event_name='scroll_depth'
            AND page_path IN ($placeholders)
          GROUP BY page_path
        ) sd ON sd.page_path = b.page_path";

      $args = array_merge([$f['start_dt'],$f['end_dt']], $paths, [$f['start_dt'],$f['end_dt']], $paths, [$f['start_dt'],$f['end_dt']], $paths, [$f['start_dt'],$f['end_dt']], $paths);
      $prepared_sql = $wpdb->prepare( $sql, ...$args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN() placeholder list; prepared with spread args.
      $rows_m = $wpdb->get_results( $prepared_sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $prepared_sql is prepared above.
      foreach ($rows_m as $mr) {
        $metrics[$mr['page_path']] = $mr;
      }
    }
    
$wv3_growth_metrics = $metrics;

    $prev_map = [];
    if ($f['compare']) {
      $prev_rows = $wpdb->get_results($wpdb->prepare("
        SELECT
          e.page_path,
          SUM(CASE WHEN e.event_name='page_view' THEN 1 ELSE 0 END) as views,
          COUNT(DISTINCT IF(e.event_name='page_view', e.session_id, NULL)) as visitors,
          AVG(CASE WHEN e.event_name='scroll_depth' THEN CAST(REPLACE(REPLACE(SUBSTRING_INDEX(SUBSTRING_INDEX(e.meta,'\"depth\":',-1),',',1),'}',''),'\"','') AS UNSIGNED) ELSE NULL END) as avg_scroll_depth
        FROM $events e
        INNER JOIN $sessions s ON s.session_id = e.session_id
        WHERE e.created_at BETWEEN %s AND %s
          AND {$traffic_sessions_alias_sql}
          AND e.event_name IN ('page_view','scroll_depth','page_engagement')
          AND e.page_path <> ''
        GROUP BY e.page_path
      ", $f['prev_start_dt'], $f['prev_end_dt']), ARRAY_A);

      foreach ($prev_rows as $pr) {
        $prev_map[$pr['page_path']] = $pr;
      }
    }



    ?>
    <div class="wrap webnalytics-v3">
      <?php $this->topbar('Fastest-growing Pages', 'webnalytics-growth'); ?>
      <div class="wv3-panel">
        <div class="wv3-panel-head">
          <div class="wv3-panel-title">Fastest-growing Pages</div>
          <div class="wv3-panel-note">Top 200</div>
        </div>

        <table class="widefat striped" data-wv3-table="webnalytics-growth">
          <thead><tr>
            <th style="width:44px">#</th>
            <th style="width:220px">Page Title</th>
            <th style="width:90px">Visitors</th>
              <th style="width:90px">New</th>
              <th style="width:90px">Returning</th>
              <th style="width:90px">Views</th>
            <th style="width:120px">View Duration</th>
            <th style="width:120px">Scroll Depth (%)</th>
            <th style="width:120px">Engagement (%)</th>
            <th style="width:110px">Bounce Rate</th>
            <th>URL</th>
            <th style="width:90px">Sessions</th>
            <th style="width:90px">Entrances</th>
            <th style="width:90px">Exits</th>
            <th style="width:100px">Exit Rate</th>
            <th style="width:120px">Page Type</th>
            <th style="width:110px">Growth</th>
          </tr></thead>
          <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="17">No data yet.</td></tr>
          <?php else: $i=1; foreach($rows as $r): ?>
            <?php $m = $wv3_growth_metrics[$r['page_path']] ?? null; ?>
            <?php $pr = $prev_map[$r['page_path']] ?? ['visitors'=>0,'views'=>0,'avg_scroll_depth'=>0]; ?>
            <tr>
              <td><?php echo esc_html($i++); ?></td>
              <td><?php echo esc_html($this->truncate($this->page_title($r['page_path']), 30)); ?></td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html((int)($m['visitors'] ?? 0)); ?></div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)($m['visitors'] ?? 0), (float)($pr['visitors'] ?? 0)) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td><?php echo esc_html((int)($m['new_users'] ?? 0)); ?></td>
              <td><?php echo esc_html((int)($m['returning_users'] ?? 0)); ?></td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html((int)($m['views'] ?? 0)); ?></div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)($m['views'] ?? 0), (float)($pr['views'] ?? 0)) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html($this->dur((int)($m['avg_engaged'] ?? 0))); ?></div>
                </div>
              </td>
              <td>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html(round((float)($m['avg_scroll_depth'] ?? 0),1)); ?>%</div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)($m['avg_scroll_depth'] ?? 0), (float)($pr['avg_scroll_depth'] ?? 0)) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td>
                <?php $wv3_score = $this->wv3_engagement_score((float)($m['avg_scroll_depth'] ?? 0), (int)($m['avg_engaged'] ?? 0));
                      $wv3_prev_score = $f['compare'] ? $this->wv3_engagement_score((float)($pr['avg_scroll_depth'] ?? 0), (int)($pr['avg_engaged'] ?? 0)) : 0; ?>
                <div class="wv3-cell-stack">
                  <div><?php echo esc_html((int)$wv3_score); ?>%</div>
					  <div class="wv3-sub"><?php echo $f['compare'] ? wp_kses_post( $this->wv3_delta_pct_html((float)$wv3_score, (float)$wv3_prev_score) ) : esc_html('—'); ?></div>
                </div>
              </td>
              <td><?php echo esc_html(round((float)($m['bounce_rate'] ?? 0),1)); ?>%</td>
              <td><a target="_blank" rel="noopener" href="<?php echo esc_url(home_url($r['page_path'])); ?>"><?php echo esc_html(home_url($r['page_path'])); ?></a></td>
              <td><?php echo esc_html((int)($m['sessions'] ?? 0)); ?></td>
              <td><?php echo esc_html((int)($m['entrances'] ?? 0)); ?></td>
              <td><?php echo esc_html((int)($m['exits'] ?? 0)); ?></td>
              <td><?php echo esc_html(round((float)($m['exit_rate'] ?? 0),1)); ?>%</td>
              <td><span class="wv3-pill"><?php echo esc_html(($m['page_type'] ?? '') ?: 'other'); ?></span></td>
              <td><?php echo esc_html(round($r['growth']*100,1)); ?>%</td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
  }

  // ------------------ REAL-TIME ------------------
  public function realtime() {
    ?>
    <div class="wrap webnalytics-v3">
      <?php $this->topbar('Real-Time', 'webnalytics-realtime'); ?>

      <div class="wv3-panel">
        <div class="wv3-panel-head">
          <div class="wv3-panel-title">Live (last 30 minutes)</div>
          <div class="wv3-panel-note">Auto refresh: every 10 seconds</div>
        </div>

        <div class="wv3-cards wv3-cards-rt">
          <div class="wv3-card"><div class="wv3-label">Active Sessions</div><div class="wv3-value" id="wv3RTSessions">—</div></div>
          <div class="wv3-card"><div class="wv3-label">Views</div><div class="wv3-value" id="wv3RTViews">—</div></div>
          <div class="wv3-card"><div class="wv3-label">Window</div><div class="wv3-value">30m</div></div>
        </div>

        <div class="wv3-chart">
          <canvas id="wv3RealtimeChart"></canvas>
        </div>

        <p class="wv3-muted">If blank: tracking isn’t collecting yet (try Incognito or disable “Exclude admins”).</p>
      </div>
    </div>
    <?php
  }

  // ------------------ REFERRERS ------------------
  public function referrers() {
    global $wpdb;
    $f = $this->get_filter('webnalytics-referrers');
    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view filter.
    $view = sanitize_text_field( wp_unslash( $_GET['view'] ?? 'all' ) );
    if (!in_array($view, ['all','search','social','growth'], true)) $view = 'all';

    // Pull more than 200 so filtering by bucket still has enough rows.
    $base_rows = $wpdb->get_results($wpdb->prepare("
      SELECT ref_domain,
             COUNT(*) AS sessions,
             COUNT(DISTINCT NULLIF(visitor_id,'')) AS visitors
      FROM $sessions
      WHERE last_seen BETWEEN %s AND %s
        AND ref_domain <> ''
      GROUP BY ref_domain
      ORDER BY sessions DESC
      LIMIT 800
    ", $f['start_dt'],$f['end_dt']), ARRAY_A);

    $rows = [];
    if ($view === 'growth') {
      // Growth is based on sessions current-period vs previous-period.
      $cur = $wpdb->get_results($wpdb->prepare("
        SELECT ref_domain, COUNT(*) AS sessions, COUNT(DISTINCT NULLIF(visitor_id,'')) AS visitors
        FROM $sessions
        WHERE last_seen BETWEEN %s AND %s AND ref_domain <> ''
        GROUP BY ref_domain
      ", $f['start_dt'],$f['end_dt']), OBJECT_K);

      $prev = $wpdb->get_results($wpdb->prepare("
        SELECT ref_domain, COUNT(*) AS sessions
        FROM $sessions
        WHERE last_seen BETWEEN %s AND %s AND ref_domain <> ''
        GROUP BY ref_domain
      ", $f['prev_start_dt'],$f['prev_end_dt']), OBJECT_K);

      $tmp = [];
      foreach ($cur as $dom => $obj) {
        $dom = (string)$dom;
        if ($dom === '') continue;
        $c = (int)($obj->sessions ?? 0);
        $p = isset($prev[$dom]) ? (int)($prev[$dom]->sessions ?? 0) : 0;
        // Growth score: percentage, but handle zero previous.
        $growth = $p > 0 ? ($c - $p) / $p : ($c > 0 ? 1 : 0);
        $tmp[] = [
          'ref_domain' => $dom,
          'sessions'   => $c,
          'visitors'   => (int)($obj->visitors ?? 0),
          'previous'   => $p,
          'growth'     => $growth,
          'delta'      => $c - $p,
          'bucket'     => $this->referrer_bucket($dom),
        ];
      }
      // Sort by growth then delta.
      usort($tmp, function($a,$b){
        $g = ($b['growth'] <=> $a['growth']);
        if ($g !== 0) return $g;
        return ($b['delta'] <=> $a['delta']);
      });
      $rows = array_slice($tmp, 0, 200);
    } else {
      foreach ($base_rows as $r) {
        $dom = (string)($r['ref_domain'] ?? '');
        if ($dom === '') continue;
        $bucket = $this->referrer_bucket($dom);
        if ($view === 'search' && $bucket !== 'search') continue;
        if ($view === 'social' && $bucket !== 'social') continue;
        $rows[] = [
          'ref_domain' => $dom,
          'bucket'     => $bucket,
          'sessions'   => (int)($r['sessions'] ?? 0),
          'visitors'   => (int)($r['visitors'] ?? 0),
        ];
        if (count($rows) >= 200) break;
      }
    }

    ?>
    <div class="wrap webnalytics-v3">
      <?php $this->topbar('Referrers', 'webnalytics-referrers'); ?>

      <div class="wv3-panel">
        <div class="wv3-panel-head">
          <div class="wv3-panel-title">Referrers</div>
          <div class="wv3-panel-note">Top 200</div>
        </div>

        <div class="wv3-tabs" style="margin: 10px 0 14px;">
          <?php
            $tab = function($key, $label) use ($f, $view) {
              $url = $f['base'] . '&start=' . rawurlencode($f['start']) . '&end=' . rawurlencode($f['end']) . '&compare=' . (int)$f['compare'] . '&view=' . rawurlencode($key);
              $cls = 'button' . ($view === $key ? ' button-primary' : '');
              echo '<a class="' . esc_attr($cls) . '" style="margin-right:6px" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
            };
            $tab('all','All');
            $tab('search','Search');
            $tab('social','Social');
            $tab('growth','Fastest-growing');
          ?>
        </div>

        <table class="widefat striped" data-wv3-table="webnalytics-referrers">
          <thead><tr>
            <th style="width:44px">#</th>
            <th>Referrer Domain</th>
            <th style="width:120px">Type</th>
            <th style="width:120px">Sessions</th>
            <th style="width:120px">Visitors</th>
            <?php if ($view === 'growth'): ?>
              <th style="width:120px">Previous</th>
              <th style="width:120px">Δ</th>
              <th style="width:120px">Growth</th>
            <?php endif; ?>
          </tr></thead>
          <tbody>
          <?php if (!$rows): ?>
            <tr><td colspan="14">No data yet.</td></tr>
          <?php else: $i=1; foreach($rows as $r): ?>
            <tr>
              <td><?php echo esc_html($i++); ?></td>
              <td><?php echo esc_html($r['ref_domain']); ?></td>
              <td><span class="wv3-pill"><?php echo esc_html($this->referrer_bucket_label($r['bucket'] ?? 'other')); ?></span></td>
              <td><?php echo esc_html((int)($r['sessions'] ?? 0)); ?></td>
              <td><?php echo esc_html((int)($r['visitors'] ?? 0)); ?></td>
              <?php if ($view === 'growth'): ?>
                <td><?php echo esc_html((int)($r['previous'] ?? 0)); ?></td>
                <td><?php echo esc_html((int)($r['delta'] ?? 0)); ?></td>
                <td><?php echo esc_html(round(((float)($r['growth'] ?? 0))*100, 1)); ?>%</td>
              <?php endif; ?>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>

        <p class="wv3-muted">
          Tip: “Search” and “Social” are classified by common referrer domains. If a custom domain is used (e.g., link shorteners), it may appear under “Other”.
        </p>
      </div>
    </div>
    <?php
  }

  // ------------------ DEVICES ------------------
  public function devices() {
    global $wpdb;
    $f = $this->get_filter('webnalytics-devices');
    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);

    $by_device = $wpdb->get_results($wpdb->prepare("
      SELECT COALESCE(NULLIF(TRIM(device), ''), 'Unknown') AS device, COUNT(*) AS sessions
      FROM $sessions
      WHERE last_seen BETWEEN %s AND %s
      GROUP BY COALESCE(NULLIF(TRIM(device), ''), 'Unknown')
      ORDER BY sessions DESC, device ASC
    ", $f['start_dt'],$f['end_dt']), ARRAY_A);

    $by_browser = $wpdb->get_results($wpdb->prepare("
      SELECT COALESCE(NULLIF(TRIM(browser), ''), 'Unknown') AS browser, COUNT(*) AS sessions
      FROM $sessions
      WHERE last_seen BETWEEN %s AND %s
      GROUP BY COALESCE(NULLIF(TRIM(browser), ''), 'Unknown')
      ORDER BY sessions DESC, browser ASC
    ", $f['start_dt'],$f['end_dt']), ARRAY_A);

    $by_os = $wpdb->get_results($wpdb->prepare("
      SELECT COALESCE(NULLIF(TRIM(os), ''), 'Unknown') AS os, COUNT(*) AS sessions
      FROM $sessions
      WHERE last_seen BETWEEN %s AND %s
      GROUP BY COALESCE(NULLIF(TRIM(os), ''), 'Unknown')
      ORDER BY sessions DESC, os ASC
    ", $f['start_dt'],$f['end_dt']), ARRAY_A);

    $render_device_rows = function($rows, $type) {
      if (empty($rows)) {
        echo '<tr><td colspan="2">No data yet.</td></tr>';
        return;
      }
      foreach ($rows as $r) {
        $label = isset($r[$type]) ? (string) $r[$type] : 'Unknown';
        $count = isset($r['sessions']) ? (int) $r['sessions'] : 0;
        echo '<tr>';
        echo '<td>';
        if ($type === 'device') {
          echo wp_kses_post( $this->kses_svg_html( $this->icon_wrap( $this->icon_svg_device( $label ), $label ) ) );
        } elseif ($type === 'browser') {
          echo wp_kses_post( $this->kses_svg_html( $this->icon_wrap( $this->icon_svg_browser( $label ), $label ) ) );
        } else {
          echo wp_kses_post( $this->kses_svg_html( $this->icon_wrap( $this->icon_svg_os( $label ), $label ) ) );
        }
        echo ' ' . esc_html($label);
        echo '</td>';
        echo '<td>' . esc_html( (string) $count ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
        echo '</tr>';
      }
    };

    $total_sessions = array_sum(array_map(static function($row){ return (int) ($row['sessions'] ?? 0); }, (array) $by_device));
    ?>
    <div class="wrap webnalytics-v3 webnalytics-devices-page">
      <?php $this->topbar('Devices', 'webnalytics-devices'); ?>

      <div class="wv3-grid-3-devices">
        <div class="wv3-panel">
          <div class="wv3-panel-head"><div class="wv3-panel-title">Device Type</div><div class="wv3-panel-note"><?php echo esc_html($total_sessions); ?> sessions</div></div>
          <div class="wv3-chart" style="height:220px"><canvas id="wv3DevicesChart" data-wv3-donut='<?php echo esc_attr(wp_json_encode($by_device)); ?>' data-wv3-label-key="device" data-wv3-value-key="sessions"></canvas></div>
          <table class="widefat striped" data-wv3-table="webnalytics-devices">
            <thead><tr><th>Device</th><th class="wv3-col-sessions">Sessions</th></tr></thead>
            <tbody><?php $render_device_rows($by_device, 'device'); ?></tbody>
          </table>
        </div>

        <div class="wv3-panel">
          <div class="wv3-panel-head"><div class="wv3-panel-title">Browsers</div><div class="wv3-panel-note"></div></div>
          <div class="wv3-chart" style="height:220px"><canvas id="wv3BrowsersChart" data-wv3-donut='<?php echo esc_attr(wp_json_encode($by_browser)); ?>' data-wv3-label-key="browser" data-wv3-value-key="sessions"></canvas></div>
          <table class="widefat striped" data-wv3-table="webnalytics-devices">
            <thead><tr><th>Browser</th><th class="wv3-col-sessions">Sessions</th></tr></thead>
            <tbody><?php $render_device_rows($by_browser, 'browser'); ?></tbody>
          </table>
        </div>

        <div class="wv3-panel">
          <div class="wv3-panel-head"><div class="wv3-panel-title">OS</div><div class="wv3-panel-note"></div></div>
          <div class="wv3-chart" style="height:220px"><canvas id="wv3OsChart" data-wv3-donut='<?php echo esc_attr(wp_json_encode($by_os)); ?>' data-wv3-label-key="os" data-wv3-value-key="sessions"></canvas></div>
          <table class="widefat striped" data-wv3-table="webnalytics-devices">
            <thead><tr><th>OS</th><th class="wv3-col-sessions">Sessions</th></tr></thead>
            <tbody><?php $render_device_rows($by_os, 'os'); ?></tbody>
          </table>
        </div>
      </div>
    </div>
    <?php
  }

  // ------------------ GEOGRAPHIC ------------------
  public function geo() {
    global $wpdb;
    $f = $this->get_filter('webnalytics-geo');
    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);
    $visitors = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_VISITORS);

    $visitors_exists = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $visitors)) === $visitors);

    if ($visitors_exists) {
      $by_country = $wpdb->get_results($wpdb->prepare("
        SELECT
          s.country,
          COUNT(DISTINCT COALESCE(s.visitor_id, s.session_id)) AS visitors,
          COUNT(DISTINCT CASE
            WHEN s.visitor_id IS NULL THEN s.session_id
            WHEN v.first_seen BETWEEN %s AND %s THEN s.visitor_id
            ELSE NULL
          END) AS new_visitors,
          COUNT(DISTINCT CASE
            WHEN s.visitor_id IS NOT NULL AND v.first_seen < %s THEN s.visitor_id
            ELSE NULL
          END) AS returning_visitors
        FROM $sessions s
        LEFT JOIN $visitors v ON v.visitor_id = s.visitor_id
        WHERE s.last_seen BETWEEN %s AND %s
          AND s.country <> ''
          AND s.country <> 'XX'
        GROUP BY s.country
        ORDER BY visitors DESC
        LIMIT 200
      ", $f['start_dt'], $f['end_dt'], $f['start_dt'], $f['start_dt'], $f['end_dt']), ARRAY_A);
    } else {
      $by_country = $wpdb->get_results($wpdb->prepare("
        SELECT
          s.country,
          COUNT(DISTINCT COALESCE(s.visitor_id, s.session_id)) AS visitors,
          0 AS new_visitors,
          0 AS returning_visitors
        FROM $sessions s
        WHERE s.last_seen BETWEEN %s AND %s
          AND s.country <> ''
          AND s.country <> 'XX'
        GROUP BY s.country
        ORDER BY visitors DESC
        LIMIT 200
      ", $f['start_dt'], $f['end_dt']), ARRAY_A);
    }

    $country_labels = array(
      'US' => __('United States', 'webnalytics'),
      'CA' => __('Canada', 'webnalytics'),
      'MX' => __('Mexico', 'webnalytics'),
      'BR' => __('Brazil', 'webnalytics'),
      'GB' => __('United Kingdom', 'webnalytics'),
      'FR' => __('France', 'webnalytics'),
      'DE' => __('Germany', 'webnalytics'),
      'ES' => __('Spain', 'webnalytics'),
      'IT' => __('Italy', 'webnalytics'),
      'NL' => __('Netherlands', 'webnalytics'),
      'IN' => __('India', 'webnalytics'),
      'CN' => __('China', 'webnalytics'),
      'JP' => __('Japan', 'webnalytics'),
      'AU' => __('Australia', 'webnalytics'),
      'ZA' => __('South Africa', 'webnalytics'),
    );

    $processed = array();
    $map_data = array();
    $total_visitors = 0;
    foreach ($by_country as $r) {
      $code = strtoupper((string)($r['country'] ?? ''));
      if ($code === '' || $code === 'XX') continue;
      $visitors_count = (int)($r['visitors'] ?? 0);
      $new_count = (int)($r['new_visitors'] ?? 0);
      $returning_count = (int)($r['returning_visitors'] ?? 0);
      $name = isset($country_labels[$code]) ? $country_labels[$code] : $code;
      $processed[] = array(
        'code' => $code,
        'name' => $name,
        'visitors' => $visitors_count,
        'new' => $new_count,
        'returning' => $returning_count,
      );
      $map_data[$code] = array(
        'code' => $code,
        'name' => $name,
        'visitors' => $visitors_count,
        'new' => $new_count,
        'returning' => $returning_count,
      );
      $total_visitors += $visitors_count;
    }

    foreach ($processed as $idx => $row) {
      $processed[$idx]['share'] = $total_visitors > 0 ? round(($row['visitors'] / $total_visitors) * 100, 1) : 0;
      $map_data[$row['code']]['share'] = $processed[$idx]['share'];
    }

    usort($processed, function($a, $b){ return $b['visitors'] <=> $a['visitors']; });
    $top = array_slice($processed, 0, 6);
    $summary_top = !empty($processed) ? $processed[0]['name'] : '—';
    $insight_top = !empty($processed) ? sprintf('%s (%s%%)', $processed[0]['name'], number_format_i18n($processed[0]['share'], 1)) : __('No data', 'webnalytics');
    $new_sorted = $processed;
    usort($new_sorted, function($a, $b){ return $b['new'] <=> $a['new']; });
    $insight_new = !empty($new_sorted) ? $new_sorted[0]['name'] : __('No data', 'webnalytics');
    $ret_sorted = $processed;
    usort($ret_sorted, function($a, $b){ return $b['returning'] <=> $a['returning']; });
    $insight_ret = (!empty($ret_sorted) && (int)$ret_sorted[0]['returning'] > 0) ? $ret_sorted[0]['name'] : __('No returning visitors yet', 'webnalytics');

    $summary_new_share = $total_visitors > 0 ? round((array_sum(array_map(function($item){ return (int)$item['new']; }, $processed)) / $total_visitors) * 100, 1) : 0;
    ?>
    <div class="wrap webnalytics-v3 webnalytics-geo-page">
      <?php $this->topbar('Geographic', 'webnalytics-geo'); ?>

      <div id="wv3GeoModule" class="wv3-geo-module" data-geo='<?php echo esc_attr(wp_json_encode(array(
        'countries' => $map_data,
        'hasData' => !empty($processed),
      ))); ?>'>

        <div class="wv3-geo-summary-grid">
          <div class="wv3-panel wv3-geo-summary-card">
            <div class="wv3-geo-summary-label"><?php echo esc_html__('Countries Reached', 'webnalytics'); ?></div>
            <div class="wv3-geo-summary-value"><?php echo esc_html(number_format_i18n(count($processed))); ?></div>
            <div class="wv3-panel-note"><?php echo esc_html__('Unique countries in selected range', 'webnalytics'); ?></div>
          </div>
          <div class="wv3-panel wv3-geo-summary-card">
            <div class="wv3-geo-summary-label"><?php echo esc_html__('Top Market', 'webnalytics'); ?></div>
            <div class="wv3-geo-summary-value"><?php echo esc_html($summary_top); ?></div>
            <div class="wv3-panel-note"><?php echo esc_html__('Highest visitor share by country', 'webnalytics'); ?></div>
          </div>
          <div class="wv3-panel wv3-geo-summary-card">
            <div class="wv3-geo-summary-label"><?php echo esc_html__('Total Visitors', 'webnalytics'); ?></div>
            <div class="wv3-geo-summary-value"><?php echo esc_html(number_format_i18n($total_visitors)); ?></div>
            <div class="wv3-panel-note"><?php echo esc_html__('All geographic visits tracked', 'webnalytics'); ?></div>
          </div>
          <div class="wv3-panel wv3-geo-summary-card">
            <div class="wv3-geo-summary-label"><?php echo esc_html__('New Visitor Share', 'webnalytics'); ?></div>
            <div class="wv3-geo-summary-value"><?php echo esc_html(number_format_i18n($summary_new_share, 1)); ?>%</div>
            <div class="wv3-panel-note"><?php echo esc_html__('Share of new visitors across countries', 'webnalytics'); ?></div>
          </div>
        </div>

        <div class="wv3-geo-lower-grid">
          <div class="wv3-panel">
            <div class="wv3-panel-head"><div class="wv3-panel-title"><?php echo esc_html__('Top Countries', 'webnalytics'); ?></div></div>
            <?php if (empty($top)) : ?>
              <div class="wv3-geo-empty-state">
                <div class="wv3-geo-empty-icon">🌍</div>
                <h3><?php echo esc_html__('No geographic data yet', 'webnalytics'); ?></h3>
                <p><?php echo esc_html__('Enable Cloudflare country headers or connect a GeoIP provider to start visualizing visitor locations.', 'webnalytics'); ?></p>
              </div>
            <?php else : ?>
              <div class="wv3-geo-rank-list" id="wv3GeoRankList">
                <?php foreach ($top as $row) : ?>
                  <button type="button" class="wv3-geo-rank" data-country="<?php echo esc_attr($row['code']); ?>">
                    <span class="wv3-geo-chip"><?php echo esc_html($row['code']); ?></span>
                    <span class="wv3-geo-rank-name"><?php echo esc_html($row['name']); ?></span>
                    <span class="wv3-geo-rank-bar"><i style="width:<?php echo esc_attr((string)min(100, max(8, $row['share']))); ?>%"></i></span>
                    <strong class="wv3-geo-rank-value"><?php echo esc_html(number_format_i18n($row['visitors'])); ?></strong>
                  </button>
                <?php endforeach; ?>
              </div>
              <div class="wv3-geo-pro-note">🔒 <?php echo esc_html__('Interactive visitor map available in Webnalytics Pro', 'webnalytics'); ?></div>
            <?php endif; ?>
          </div>

          <div class="wv3-panel">
            <div class="wv3-panel-head"><div class="wv3-panel-title"><?php echo esc_html__('Geo Insights', 'webnalytics'); ?></div></div>
            <?php if (empty($processed)) : ?>
              <div class="wv3-geo-empty-state">
                <div class="wv3-geo-empty-icon">🌍</div>
                <h3><?php echo esc_html__('No geographic data yet', 'webnalytics'); ?></h3>
                <p><?php echo esc_html__('Enable Cloudflare country headers or connect a GeoIP provider to start visualizing visitor locations.', 'webnalytics'); ?></p>
              </div>
            <?php else : ?>
              <div class="wv3-geo-insights">
                <div class="wv3-geo-insight"><span><?php echo esc_html__('Top Market', 'webnalytics'); ?></span><strong><?php echo esc_html($insight_top); ?></strong></div>
                <div class="wv3-geo-insight"><span><?php echo esc_html__('Highest New Visitors', 'webnalytics'); ?></span><strong><?php echo esc_html($insight_new); ?></strong></div>
                <div class="wv3-geo-insight"><span><?php echo esc_html__('Returning Strongest', 'webnalytics'); ?></span><strong><?php echo esc_html($insight_ret); ?></strong></div>
                <div class="wv3-geo-insight"><span><?php echo esc_html__('Countries Reached', 'webnalytics'); ?></span><strong><?php echo esc_html(number_format_i18n(count($processed))); ?></strong></div>
              </div>
              <div class="wv3-geo-pro-note">🔒 <?php echo esc_html__('AI-powered geographic insights coming soon', 'webnalytics'); ?></div>
            <?php endif; ?>
          </div>
        </div>

        <div class="wv3-panel">
          <div class="wv3-panel-head">
            <div class="wv3-panel-title"><?php echo esc_html__('Country Table', 'webnalytics'); ?></div>
            <input type="search" id="wv3GeoSearch" class="wv3-geo-search" placeholder="<?php echo esc_attr__('Search country…', 'webnalytics'); ?>">
          </div>
          <table class="widefat striped" id="wv3GeoTable" data-wv3-table="webnalytics-geo">
            <thead>
              <tr>
                <th><?php echo esc_html__('Country', 'webnalytics'); ?></th>
                <th style="width:120px"><?php echo esc_html__('Visitors', 'webnalytics'); ?></th>
                <th style="width:120px"><?php echo esc_html__('New', 'webnalytics'); ?></th>
                <th style="width:120px"><?php echo esc_html__('Returning', 'webnalytics'); ?></th>
                <th style="width:120px"><?php echo esc_html__('Share', 'webnalytics'); ?></th>
              </tr>
            </thead>
            <tbody>
            <?php if (empty($processed)) : ?>
              <tr><td colspan="5"><?php echo esc_html__('No geographic data yet. Country data requires the Cloudflare country header or a Geo provider.', 'webnalytics'); ?></td></tr>
            <?php else : foreach ($processed as $row) : ?>
              <tr data-country="<?php echo esc_attr($row['code']); ?>">
                <td><span class="wv3-flag"><?php echo esc_html($this->flag_emoji($row['code'])); ?></span> <?php echo esc_html($row['name']); ?></td>
                <td><?php echo esc_html(number_format_i18n($row['visitors'])); ?></td>
                <td><?php echo esc_html(number_format_i18n($row['new'])); ?></td>
                <td><?php echo esc_html(number_format_i18n($row['returning'])); ?></td>
                <td><?php echo esc_html(number_format_i18n($row['share'], 1)); ?>%</td>
              </tr>
            <?php endforeach; endif; ?>
            </tbody>
          </table>
          <p class="wv3-muted"><?php echo esc_html__('This report uses Cloudflare country headers when available. For more precise geographic granularity, connect a GeoIP provider in a future Pro setup.', 'webnalytics'); ?></p>
        </div>
      </div>
    </div>
    <?php
  }


  // ------------------ SEARCH TERMS (WP + Woo) ------------------
  public function search() {
    global $wpdb;
    $f = $this->get_filter('webnalytics-search');
    $events   = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);
    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);

    // Search terms are stored in events.meta as: {term: "...", type: "wp"|"woo_product"}
    // Visitors uses visitor_id when available (falls back to session_id).
    $wp_terms = $wpdb->get_results($wpdb->prepare("
      SELECT
        COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(e.meta,'$.type')), ''), 'wp') as search_type,
        JSON_UNQUOTE(JSON_EXTRACT(e.meta,'$.term')) as term,
        COUNT(*) as searches,
        COUNT(DISTINCT COALESCE(s.visitor_id, e.session_id)) as visitors
      FROM $events e
      LEFT JOIN $sessions s ON s.session_id = e.session_id
      WHERE e.created_at BETWEEN %s AND %s
        AND e.event_name = 'search'
        AND JSON_UNQUOTE(JSON_EXTRACT(e.meta,'$.term')) IS NOT NULL
        AND JSON_UNQUOTE(JSON_EXTRACT(e.meta,'$.term')) <> ''
      GROUP BY term, search_type
      ORDER BY searches DESC
      LIMIT 200
    ", $f['start_dt'], $f['end_dt']), ARRAY_A);

    // If JSON functions not supported, fallback: simple raw parsing disabled.
    // If you need to be 100% DB-safe, we can store term in a column too.

    ?>
    <div class="wrap webnalytics-v3">
      <?php $this->topbar('Search Terms', 'webnalytics-search'); ?>

      <div class="wv3-panel">
        <div class="wv3-panel-head"><div class="wv3-panel-title">Search Terms</div><div class="wv3-panel-note">Top 200</div></div>

        <table class="widefat striped" data-wv3-table="webnalytics-funnels">
          <thead><tr><th>Type</th><th>Term</th><th style="width:120px">Searches</th><th style="width:120px">Visitors</th></tr></thead>
          <tbody>
          <?php if (!$wp_terms): ?>
            <tr><td colspan="4">No search terms yet.</td></tr>
          <?php else: foreach($wp_terms as $r): ?>
            <tr>
              <td>
                <?php
                  $st = (string)($r['search_type'] ?? 'wp');
                  echo esc_html($st === 'woo_product' ? 'Woo Product' : 'WP');
                ?>
              </td>
              <td><?php echo esc_html($r['term']); ?></td>
              <td><?php echo esc_html((int)$r['searches']); ?></td>
              <td><?php echo esc_html((int)$r['visitors']); ?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>

        <p class="wv3-muted">Note: WooCommerce product search uses WP search on most themes. If you want “Woo search widget terms” we can also capture AJAX endpoint queries.</p>
      </div>
    </div>
    <?php
  }

  public function heatmap() {
    if (!current_user_can('manage_options')) wp_die('No permission');

    $f = $this->get_filter('webnalytics-heatmap');
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UI filter.
    $hm_mode = isset($_GET['hm_mode']) ? sanitize_text_field( wp_unslash( $_GET['hm_mode'] ) ) : 'density';
    if (!in_array($hm_mode, ['density','elements'], true)) $hm_mode = 'density';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UI filter.
    $hm_url = isset($_GET['hm_url']) ? esc_url_raw( wp_unslash( $_GET['hm_url'] ) ) : '';
    if ($hm_url === '') $hm_url = home_url('/');
    $hm_url_clean = $hm_url;
    // Always load heatmap preview in 'clean' mode to avoid duplicate WP admin bars/overlays.
    $hm_url = add_query_arg('webnalytics_preview', '1', $hm_url_clean);

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UI filter.
    $hm_device = isset($_GET['hm_device']) ? sanitize_text_field( wp_unslash( $_GET['hm_device'] ) ) : '';
    if (!in_array($hm_device, ['', 'desktop', 'mobile', 'tablet'], true)) $hm_device = '';

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UI filter.
    $hm_min_pct = isset($_GET['hm_min_pct']) ? (float) sanitize_text_field( wp_unslash( $_GET['hm_min_pct'] ) ) : 0.0;
    if ($hm_min_pct < 0) $hm_min_pct = 0.0;
    if ($hm_min_pct > 25) $hm_min_pct = 25.0;

    $path = wp_parse_url($hm_url, PHP_URL_PATH);
    $page_path = $path ?: '/';
    // Normalize to match stored click paths (no query/fragment, consistent trailing slash).
    $page_path = Webnalytics_V3_DB::normalize_path($page_path);


    // NOTE: Embedding too many points into the admin HTML can freeze/crash some browsers.
    // Keep defaults conservative and allow overriding via filter/param.
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UI filter.
    $hm_limit = isset($_GET['hm_limit']) ? absint( wp_unslash( $_GET['hm_limit'] ) ) : 0;
    if ($hm_limit > 2500) $hm_limit = 2500;

    $max_points_default = 1200;
    $max_points = $hm_limit ? $hm_limit : $max_points_default;
    $max_points = (int) apply_filters('webnalytics_v3_heatmap_points_limit', $max_points);
    if ($max_points < 100) $max_points = 100;
    if ($max_points > 2500) $max_points = 2500;

    $max_elements = (int) apply_filters('webnalytics_v3_heatmap_elements_limit', 250);
    if ($max_elements < 50) $max_elements = 50;
    if ($max_elements > 1000) $max_elements = 1000;

    $points = Webnalytics_V3_DB::get_clicks($page_path, $f['start'], $f['end'], $max_points, $hm_device);
    $elements = Webnalytics_V3_DB::get_click_elements($page_path, $f['start'], $f['end'], $max_elements, $hm_device);


    ?>
    <div class="wrap webnalytics-v3">
      <?php $this->topbar('Heatmap', 'webnalytics-heatmap'); ?>

<?php
  $s = Webnalytics_V3_DB::settings();
  global $wpdb;
  $t_clicks = $wpdb->prefix . Webnalytics_V3_DB::TABLE_CLICKS;

  $hm_exclude_admins = !empty($s['exclude_admins']);
  $is_admin_user = current_user_can('manage_options');

  // Clicks recorded in the last 24 hours (optionally by device)
  $sql24 = "SELECT COUNT(*) FROM {$t_clicks} WHERE created_at >= DATE_SUB(%s, INTERVAL 1 DAY)";
  $p24 = [ current_time('mysql') ];
  if (!empty($hm_device)) { $sql24 .= " AND device = %s"; $p24[] = $hm_device; }
  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic SQL with optional device clause; prepared via spread args.

  $clicks_24h = (int) $wpdb->get_var($wpdb->prepare( $sql24, ...$p24 )); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic SQL with optional device clause; prepared with spread args.

  // Clicks for selected page + selected date range (optionally by device)
  $range_start = $f['start'] . ' 00:00:00';
  $range_end   = $f['end']   . ' 23:59:59';
  $sqlpr = "SELECT COUNT(*) FROM {$t_clicks} WHERE page_path = %s AND created_at BETWEEN %s AND %s";
  $ppr = [ $page_path, $range_start, $range_end ];
  if (!empty($hm_device)) { $sqlpr .= " AND device = %s"; $ppr[] = $hm_device; }
  // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic SQL with optional device clause; prepared via spread args.

  $clicks_page_range = (int) $wpdb->get_var($wpdb->prepare( $sqlpr, ...$ppr )); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic SQL with optional device clause; prepared with spread args.

  // Latest click observed (any page)
  /* phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared */
  $last_click = $wpdb->get_row( "SELECT created_at,page_path,page_url,device FROM {$t_clicks} ORDER BY id DESC LIMIT 1", ARRAY_A );
  $last_click_at = $last_click['created_at'] ?? '';
  $last_click_path = $last_click['page_path'] ?? '';
  $last_click_device = $last_click['device'] ?? '';

  $norm_from_input = Webnalytics_V3_DB::normalize_path($hm_url_clean);
  // Latest frontend ping (collector running)
  $last_ping = get_option('webnalytics_v3_heatmap_last_ping', []);
  $last_ping_at = ''; $last_ping_ua = '';
  if (is_array($last_ping) && !empty($last_ping['ts'])) {
    $last_ping_at = gmdate('Y-m-d H:i:s', (int)$last_ping['ts']) . ' UTC';
    $last_ping_ua = (string) ($last_ping['ua'] ?? '');
  }
?>
<div class="wv3-card" style="padding:14px;margin-top:12px;">
  <div style="display:flex;gap:18px;flex-wrap:wrap;align-items:flex-start;">
    <div style="min-width:260px;">
      <div style="font-weight:700;margin-bottom:6px;">Heatmap collector status</div>
      <div style="font-size:13px;line-height:1.55;">
		<div><strong>Tracking:</strong> <?php echo esc_html( ! empty($s['enabled']) ? 'ON' : 'OFF' ); ?></div>
		<div><strong>Heatmap tracking:</strong> <?php echo esc_html( ! empty($s['track_heatmap']) ? 'ON' : 'OFF' ); ?></div>
		<div><strong>Exclude admins:</strong> <?php echo esc_html( $hm_exclude_admins ? 'ON' : 'OFF' ); ?></div>
        <?php if ($hm_exclude_admins && $is_admin_user): ?>
          <div style="margin-top:6px;padding:8px 10px;border-radius:10px;background:rgba(245,158,11,.12);border:1px solid rgba(245,158,11,.35);">
            You are logged in as an admin and <strong>Exclude admins</strong> is ON, so your clicks will not be recorded. Test in an incognito window or temporarily disable “Exclude admins” in Settings.
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div style="min-width:260px;">
      <div style="font-weight:700;margin-bottom:6px;">Data checkpoint</div>
      <div style="font-size:13px;line-height:1.55;">
		<div><strong>Clicks recorded (last 24h):</strong> <?php echo esc_html( (int) $clicks_24h ); ?></div>
		<div><strong>Clicks for this page (range):</strong> <?php echo esc_html( (int) $clicks_page_range ); ?></div>
		<div><strong>Last click received:</strong> <?php echo $last_click_at ? esc_html($last_click_at) : esc_html('—'); ?></div>
		<div><strong>Last click path:</strong> <?php echo $last_click_path ? esc_html($last_click_path) : esc_html('—'); ?></div>
		<div><strong>Last click device:</strong> <?php echo $last_click_device ? esc_html($last_click_device) : esc_html('—'); ?></div>
		<div><strong>Last collector ping:</strong> <?php echo $last_ping_at ? esc_html($last_ping_at) : esc_html('—'); ?></div>
        <?php if ($last_ping_ua) : ?><div style="opacity:.75"><strong>Ping UA:</strong> <?php echo esc_html($last_ping_ua); ?></div><?php endif; ?>
      </div>
    </div>

    <div style="flex:1;min-width:320px;">
      <div style="font-weight:700;margin-bottom:6px;">Path debug</div>
      <div style="font-size:13px;line-height:1.55;">
        <div><strong>URL input:</strong> <?php echo esc_html($hm_url_clean); ?></div>
        <div><strong>Normalized path used:</strong> <?php echo esc_html($page_path); ?></div>
        <div><strong>Normalized from input:</strong> <?php echo esc_html($norm_from_input); ?></div>
      </div>
    </div>
  </div>
</div>


      <div class="wv3-card" style="padding:14px;">
        <div style="font-weight:600;margin-bottom:8px;">Select a page URL and preview the click heatmap directly on the page (admin-only view).</div>
        <form method="get" action="">
          <input type="hidden" name="page" value="webnalytics-heatmap" />
          <div class="wv3-heatmap-form">
            <label>Page URL</label>
            <input id="wv3-heatmap-url" type="url" name="hm_url" value="<?php echo esc_attr($hm_url_clean); ?>" style="min-width:420px;" required />
            <label style="margin-left:14px;">Device</label>
            <select name="hm_device">
              <option value="" <?php selected($hm_device, ''); ?>>All</option>
              <option value="desktop" <?php selected($hm_device, 'desktop'); ?>>Desktop</option>
              <option value="mobile" <?php selected($hm_device, 'mobile'); ?>>Mobile</option>
              <option value="tablet" <?php selected($hm_device, 'tablet'); ?>>Tablet</option>
            </select>

            <label style="margin-left:14px;">Mode</label>
            <select name="hm_mode">
              <option value="density" <?php selected($hm_mode, 'density'); ?>>Click density</option>
              <option value="elements" <?php selected($hm_mode, 'elements'); ?>>Elements (%)</option>
            </select>

            <label class="wv3-hm-minpct-label" style="margin-left:14px;">Min %</label>
            <input class="wv3-hm-minpct" type="number" step="0.5" min="0" max="25" name="hm_min_pct" value="<?php echo esc_attr($hm_min_pct); ?>" style="width:86px" />
            <button class="button button-primary" type="submit">View Heatmap</button>
          </div>
        </form>
        <div class="wv3-muted" id="wv3-heatmap-hint" style="margin-top:8px;">
		  Showing clicks for <code><?php echo esc_html($page_path); ?></code> from <strong><?php echo esc_html($f['start']); ?></strong> to <strong><?php echo esc_html($f['end']); ?></strong><?php echo $hm_device ? wp_kses_post( ' on <strong>' . esc_html( ucfirst($hm_device) ) . '</strong>' ) : ''; ?>.
        </div>
        <div class="wv3-muted" style="margin-top:6px;">
          Rendering the heatmap uses a safety limit of <strong><?php echo esc_html((int)$max_points); ?></strong> clicks to avoid browser freezes. You can pass <code>hm_limit</code> (max 2500) in the URL if needed.
        </div>
      </div>

      <div class="wv3-heatmap-wrap" id="wv3HeatmapWrap"
        data-url="<?php echo esc_attr($hm_url); ?>"
        data-mode="<?php echo esc_attr($hm_mode); ?>"
        data-min-pct="<?php echo esc_attr($hm_min_pct); ?>"
        data-points="<?php echo esc_attr(wp_json_encode($points)); ?>"
        data-elements="<?php echo esc_attr(wp_json_encode($elements)); ?>">
        <iframe class="wv3-heatmap-iframe" id="wv3-heatmap-frame" src="<?php echo esc_url($hm_url); ?>" loading="lazy"></iframe>
        <canvas class="wv3-heatmap-canvas" id="wv3HeatmapCanvas"></canvas>
        <div class="wv3-heatmap-elements" id="wv3HeatmapElements"></div>
        <div class="wv3-heatmap-legend" id="wv3HeatmapLegend"><?php echo $hm_mode === 'elements' ? 'Heatmap: Elements (% of clicks)' : 'Heatmap: Click density'; ?></div>
        <div class="wv3-heatmap-side" id="wv3HeatmapSide" aria-hidden="false">
          <div class="wv3-hm-side-title">Top elements</div>
          <div class="wv3-hm-side-sub" id="wv3HmSideSub"></div>
          <div class="wv3-hm-side-list" id="wv3HmTopList"></div>
        </div>
      </div>
    </div>
    <?php
  }



  // ------------------ FUNNELS (overall + per product/category) ------------------
  public function funnels() {
    global $wpdb;
    $f = $this->get_filter('webnalytics-funnels');
    $events = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_EVENTS);

    $pv  = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $events WHERE created_at BETWEEN %s AND %s AND event_name='page_view' AND page_type='product'", $f['start_dt'],$f['end_dt']));
    $atc = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $events WHERE created_at BETWEEN %s AND %s AND event_name='add_to_cart'", $f['start_dt'],$f['end_dt']));
    $chk = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $events WHERE created_at BETWEEN %s AND %s AND event_name='begin_checkout'", $f['start_dt'],$f['end_dt']));
    $pur = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT session_id) FROM $events WHERE created_at BETWEEN %s AND %s AND event_name='purchase'", $f['start_dt'],$f['end_dt']));

    // Per product
    $per_product = $wpdb->get_results($wpdb->prepare("
      SELECT object_id as product_id,
        COUNT(DISTINCT CASE WHEN event_name='page_view' AND page_type='product' THEN session_id END) pv_sessions,
        COUNT(DISTINCT CASE WHEN event_name='add_to_cart' THEN session_id END) atc_sessions,
        COUNT(DISTINCT CASE WHEN event_name='purchase' THEN session_id END) pur_sessions
      FROM $events
      WHERE created_at BETWEEN %s AND %s
        AND (
          (event_name='page_view' AND page_type='product')
          OR event_name IN ('add_to_cart','purchase')
        )
      GROUP BY object_id
      ORDER BY pv_sessions DESC
      LIMIT 200
    ", $f['start_dt'],$f['end_dt']), ARRAY_A);

    ?>
    <div class="wrap webnalytics-v3">
      <?php $this->topbar('Funnels', 'webnalytics-funnels'); ?>

      <div class="wv3-cards">
		<?php echo wp_kses_post( $this->card('Product View Sessions', $pv, null) ); ?>
		<?php echo wp_kses_post( $this->card('Add-to-cart Sessions', $atc, null) ); ?>
		<?php echo wp_kses_post( $this->card('Checkout Sessions', $chk, null) ); ?>
		<?php echo wp_kses_post( $this->card('Purchase Sessions', $pur, null) ); ?>
		<?php echo wp_kses_post( $this->card('ATC Rate', $pv>0 ? round(($atc/$pv)*100,1).'%' : '0%', null) ); ?>
		<?php echo wp_kses_post( $this->card('Purchase Rate', $pv>0 ? round(($pur/$pv)*100,1).'%' : '0%', null) ); ?>
      </div>

      <div class="wv3-panel">
        <div class="wv3-panel-head"><div class="wv3-panel-title">Funnels by Product</div><div class="wv3-panel-note">Top 200</div></div>
        <table class="widefat striped" data-wv3-table="webnalytics-search">
          <thead>
            <tr>
              <th style="width:60px">ID</th>
              <th>Product</th>
              <th style="width:140px">PV Sessions</th>
              <th style="width:140px">ATC Sessions</th>
              <th style="width:140px">Purchase Sessions</th>
              <th style="width:100px">ATC%</th>
            </tr>
          </thead>
          <tbody>
          <?php if (!$per_product): ?>
            <tr><td colspan="6">No product funnel data yet.</td></tr>
          <?php else: foreach($per_product as $r):
            $pid = (int)$r['product_id'];
            if ($pid <= 0) continue;
            $name = get_the_title($pid);
            $pvx = (int)$r['pv_sessions'];
            $atx = (int)$r['atc_sessions'];
            $atc_rate = $pvx>0 ? round(($atx/$pvx)*100,1).'%' : '0%';
          ?>
            <tr>
              <td><?php echo esc_html($pid); ?></td>
              <td><?php echo esc_html($name ?: ('#'.$pid)); ?></td>
              <td><?php echo esc_html($pvx); ?></td>
              <td><?php echo esc_html($atx); ?></td>
              <td><?php echo esc_html((int)$r['pur_sessions']); ?></td>
              <td><?php echo esc_html($atc_rate); ?></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php
  }

  // ------------------ ABOUT ------------------
public function upgrade() {
  // Kept for backward compatibility with older installs that may still have this menu slug.
  if (!current_user_can('manage_options')) return;

  echo '<div class="wrap webnalytics-v3">';
  echo '<h1>' . esc_html__( 'Web Analytics (Webnalytics)', 'webnalytics' ) . '</h1>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
  echo '<p>' . esc_html__( 'This plugin provides on-site analytics and heatmaps that run entirely inside your WordPress installation. No external service connection is required.', 'webnalytics' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
  echo '<p class="description">' . esc_html__( 'Tip: Use Settings to control tracking (including click heatmaps) and data retention.', 'webnalytics' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
  echo '</div>';
}

  // ------------------ SETTINGS ------------------

  public function traffic_quality() {
    global $wpdb;
    $f = $this->get_filter('webnalytics-traffic-quality');
    $sessions = Webnalytics_V3_DB::table(Webnalytics_V3_DB::TABLE_SESSIONS);

    $summary = [
      'all' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $sessions WHERE last_seen BETWEEN %s AND %s", $f['start_dt'], $f['end_dt'])),
      'human' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $sessions WHERE last_seen BETWEEN %s AND %s AND traffic_type='human'", $f['start_dt'], $f['end_dt'])),
      'suspected_bot' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $sessions WHERE last_seen BETWEEN %s AND %s AND traffic_type='suspected_bot'", $f['start_dt'], $f['end_dt'])),
      'bot' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $sessions WHERE last_seen BETWEEN %s AND %s AND traffic_type='bot'", $f['start_dt'], $f['end_dt'])),
      'verified_bot' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $sessions WHERE last_seen BETWEEN %s AND %s AND traffic_type='verified_bot'", $f['start_dt'], $f['end_dt'])),
    ];
    $clean = max(0, $summary['human']);
    $all = max(1, $summary['all']);
    $quality = round(($clean / $all) * 100, 1);

    $cats = $wpdb->get_results($wpdb->prepare(
      "SELECT COALESCE(NULLIF(bot_category,''),'unknown') AS bot_category, traffic_type, COUNT(*) AS sessions, MAX(last_seen) AS last_seen, MAX(bot_name) AS bot_name, ROUND(AVG(bot_score),1) AS avg_score
       FROM $sessions
       WHERE last_seen BETWEEN %s AND %s AND traffic_type <> 'human'
       GROUP BY COALESCE(NULLIF(bot_category,''),'unknown'), traffic_type
       ORDER BY sessions DESC, avg_score DESC
       LIMIT 100",
      $f['start_dt'], $f['end_dt']
    ), ARRAY_A);

    $top_bots = $wpdb->get_results($wpdb->prepare(
      "SELECT COALESCE(NULLIF(bot_name,''),'Unknown') AS bot_name, COALESCE(NULLIF(bot_category,''),'unknown') AS bot_category, traffic_type, COUNT(*) AS sessions, ROUND(AVG(bot_score),1) AS avg_score, MAX(last_seen) AS last_seen
       FROM $sessions
       WHERE last_seen BETWEEN %s AND %s AND traffic_type <> 'human'
       GROUP BY COALESCE(NULLIF(bot_name,''),'Unknown'), COALESCE(NULLIF(bot_category,''),'unknown'), traffic_type
       ORDER BY sessions DESC, avg_score DESC
       LIMIT 50",
      $f['start_dt'], $f['end_dt']
    ), ARRAY_A);
    ?>
    <div class="wrap webnalytics-v3">
      <?php $this->topbar('Traffic Quality', 'webnalytics-traffic-quality'); ?>

      <div class="wv3-cards">
        <?php echo wp_kses_post($this->card('Traffic Quality Score', $quality . '%', null)); ?>
        <?php echo wp_kses_post($this->card('Human Sessions', $summary['human'], null)); ?>
        <?php echo wp_kses_post($this->card('Known Bots', $summary['bot'], null)); ?>
        <?php echo wp_kses_post($this->card('Suspected Bots', $summary['suspected_bot'], null)); ?>
        <?php echo wp_kses_post($this->card('Verified Bots', $summary['verified_bot'], null)); ?>
        <?php echo wp_kses_post($this->card('All Sessions', $summary['all'], null)); ?>
      </div>

      <div class="wv3-grid-2" style="display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:start;">
        <div class="wv3-panel">
          <div class="wv3-panel-head">
            <div class="wv3-panel-title">Bot Category Breakdown</div>
            <div class="wv3-panel-note">Sessions by category</div>
          </div>
          <table class="widefat striped">
            <thead><tr><th>Category</th><th>Traffic Type</th><th>Sessions</th><th>Avg Score</th><th>Last Seen</th></tr></thead>
            <tbody>
              <?php if (empty($cats)): ?>
                <tr><td colspan="5">No bot traffic detected for the selected range.</td></tr>
              <?php else: foreach ($cats as $row): ?>
                <tr>
                  <td><span class="wv3-pill"><?php echo esc_html(str_replace('_', ' ', (string) $row['bot_category'])); ?></span></td>
                  <td><?php echo esc_html(str_replace('_', ' ', (string) $row['traffic_type'])); ?></td>
                  <td><?php echo esc_html((int) $row['sessions']); ?></td>
                  <td><?php echo esc_html((float) $row['avg_score']); ?></td>
                  <td><?php echo esc_html((string) $row['last_seen']); ?></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>

        <div class="wv3-panel">
          <div class="wv3-panel-head">
            <div class="wv3-panel-title">Top Bots & Crawlers</div>
            <div class="wv3-panel-note">Most frequent non-human sessions</div>
          </div>
          <table class="widefat striped">
            <thead><tr><th>Bot</th><th>Category</th><th>Traffic Type</th><th>Sessions</th><th>Avg Score</th><th>Last Seen</th></tr></thead>
            <tbody>
              <?php if (empty($top_bots)): ?>
                <tr><td colspan="6">No bot identities logged yet.</td></tr>
              <?php else: foreach ($top_bots as $row): ?>
                <tr>
                  <td><?php echo esc_html((string) $row['bot_name']); ?></td>
                  <td><?php echo esc_html(str_replace('_', ' ', (string) $row['bot_category'])); ?></td>
                  <td><?php echo esc_html(str_replace('_', ' ', (string) $row['traffic_type'])); ?></td>
                  <td><?php echo esc_html((int) $row['sessions']); ?></td>
                  <td><?php echo esc_html((float) $row['avg_score']); ?></td>
                  <td><?php echo esc_html((string) $row['last_seen']); ?></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php
  }

  public function settings() {
    $s = Webnalytics_V3_DB::settings();
    $bot_summary = Webnalytics_V3_DB::recent_bot_summary(7);
    ?>
    <div class="wrap webnalytics-v3">
      <h1>Settings</h1>
      <?php
        $diag = isset( $_GET['diag'] ) ? sanitize_text_field( wp_unslash( $_GET['diag'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only diagnostics query param.
      ?>
      <?php if ($diag !== ''): ?>
        <?php if ($diag === 'sent'): ?>
        <?php else: ?>
        <?php endif; ?>
      <?php endif; ?>

      <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="wv3-panel">
        <?php wp_nonce_field('webnalytics_v3_save'); ?>
        <input type="hidden" name="action" value="webnalytics_v3_save">

        <table class="form-table">
          <tr><th>Enable tracking</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked(!empty($s['enabled'])); ?>> Enabled</label></td></tr>
          <tr><th>Exclude admins</th><td><label><input type="checkbox" name="exclude_admins" value="1" <?php checked(!empty($s['exclude_admins'])); ?>> Don’t track admins</label></td></tr>
          <tr><th>Track scroll depth</th><td><label><input type="checkbox" name="track_scroll" value="1" <?php checked(!empty($s['track_scroll'])); ?>> Track scroll</label></td></tr>
          <tr><th>Track click heatmap</th><td><label><input type="checkbox" name="track_heatmap" value="1" <?php checked(!empty($s['track_heatmap'])); ?>> Track clicks for heatmap</label></td></tr>
          <tr><th>Retention days</th><td><input type="number" name="retention_days" min="7" max="3650" value="<?php echo esc_attr((int)$s['retention_days']); ?>"></td></tr>
<tr><th>Geographic Tracking Mode</th><td>
  <select name="geo_mode">
    <option value="auto" <?php selected($s['geo_mode'] ?? 'auto', 'auto'); ?>>Auto (Cloudflare → Buyer Country)</option>
    <option value="cloudflare" <?php selected($s['geo_mode'] ?? '', 'cloudflare'); ?>>Cloudflare Header</option>
    <option value="buyer_only" <?php selected($s['geo_mode'] ?? '', 'buyer_only'); ?>>Buyer Country Only (Woo)</option>
    <option value="geolite2" <?php selected($s['geo_mode'] ?? '', 'geolite2'); ?>>GeoLite2 (Local DB)</option>
    <option value="ipapi" <?php selected($s['geo_mode'] ?? '', 'ipapi'); ?>>IP-to-Geo API</option>
    <option value="off" <?php selected($s['geo_mode'] ?? '', 'off'); ?>>Off</option>
  </select>
</td></tr>

<tr><th>IP Geo Provider</th><td>
  <select name="geo_ipapi_provider">
    <option value="ipapi" <?php selected($s['geo_ipapi_provider'] ?? 'ipapi', 'ipapi'); ?>>ipapi.co</option>
    <option value="ipinfo" <?php selected($s['geo_ipapi_provider'] ?? '', 'ipinfo'); ?>>ipinfo.io</option>
  </select>
</td></tr>

<tr><th>IP Geo API Key</th><td>
  <input type="text" name="geo_ipapi_key" style="width:420px"
    value="<?php echo esc_attr($s['geo_ipapi_key'] ?? ''); ?>">
</td></tr>

<tr><th>GeoLite2 DB Path</th><td>
  <input type="text" name="geo_geolite2_path" style="width:420px"
    placeholder="/full/path/to/GeoLite2-City.mmdb"
    value="<?php echo esc_attr($s['geo_geolite2_path'] ?? ''); ?>">
</td></tr>

          <tr><th>REST API Key</th><td>
            <input type="text" class="regular-text" name="developer_token" value="<?php echo esc_attr($s['developer_token'] ?? ''); ?>" />
            <p class="description">Use this key to access the local REST endpoints (e.g. <code>/wp-json/webnalytics/v3/pages</code>). Send it as <code>Authorization: Bearer &lt;key&gt;</code> or <code>X-API-Key: &lt;key&gt;</code>. Keep it private.</p>
          </td></tr>
</table>

        <p><button class="button button-primary">Save</button></p>
      </form>

      <div class="wv3-panel" style="margin-top:16px;">
        <h2 style="margin-top:0;">Bot diagnostics (last 7 days)</h2>
        <p>Skipped or classified traffic summary based on the current bot rules.</p>
        <table class="widefat striped" style="max-width:860px;">
          <tbody>
            <tr><th style="width:260px;">Known bots filtered</th><td><?php echo esc_html((int)($bot_summary['bot'] ?? 0)); ?></td></tr>
            <tr><th>Suspected bots flagged</th><td><?php echo esc_html((int)($bot_summary['suspected_bot'] ?? 0)); ?></td></tr>
            <tr><th>Verified bots logged</th><td><?php echo esc_html((int)($bot_summary['verified_bot'] ?? 0)); ?></td></tr>
            <tr><th>Top categories</th><td><?php echo !empty($bot_summary['categories']) ? esc_html(implode(', ', array_map(function($k, $v){ return $k . ' (' . (int)$v . ')'; }, array_keys($bot_summary['categories']), $bot_summary['categories']))) : '—'; ?></td></tr>
            <tr><th>Top bot names</th><td><?php echo !empty($bot_summary['names']) ? esc_html(implode(', ', array_map(function($k, $v){ return $k . ' (' . (int)$v . ')'; }, array_keys($bot_summary['names']), $bot_summary['names']))) : '—'; ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
    <?php
  }


  

  

  public function save_settings() {
    if (!current_user_can('manage_options')) wp_die('Not allowed');
    check_admin_referer('webnalytics_v3_save');

    $s = Webnalytics_V3_DB::settings();


    // Base settings
    $geo_mode = sanitize_text_field( wp_unslash( $_POST['geo_mode'] ?? 'auto' ) );
    $allowed_geo = ['auto','cloudflare','buyer_only','geolite2','ipapi','off'];
    if (!in_array($geo_mode, $allowed_geo, true)) $geo_mode = 'auto';

    $geo_provider = sanitize_text_field( wp_unslash( $_POST['geo_ipapi_provider'] ?? 'ipapi' ) );
    $allowed_providers = ['ipapi','ipinfo'];
    if (!in_array($geo_provider, $allowed_providers, true)) $geo_provider = 'ipapi';

    Webnalytics_V3_DB::update_settings([
      'enabled' => isset($_POST['enabled']) ? 1 : 0,
      'exclude_admins' => isset($_POST['exclude_admins']) ? 1 : 0,
      'track_scroll' => isset($_POST['track_scroll']) ? 1 : 0,
      'track_heatmap' => isset($_POST['track_heatmap']) ? 1 : 0,
      'retention_days' => max( 7, absint( wp_unslash( $_POST['retention_days'] ?? 90 ) ) ),

      // Geo settings
      'geo_mode' => $geo_mode,
      'geo_ipapi_provider' => $geo_provider,
      'geo_ipapi_key' => sanitize_text_field( wp_unslash( $_POST['geo_ipapi_key'] ?? '' ) ),
      'geo_geolite2_path' => sanitize_text_field( wp_unslash( $_POST['geo_geolite2_path'] ?? '' ) ),
      'exclude_known_bots' => isset($_POST['exclude_known_bots']) ? 1 : 0,
      'exclude_suspected_bots' => isset($_POST['exclude_suspected_bots']) ? 1 : 0,
      'track_verified_bots' => isset($_POST['track_verified_bots']) ? 1 : 0,
      'bot_sensitivity' => in_array(sanitize_text_field( wp_unslash( $_POST['bot_sensitivity'] ?? 'balanced' ) ), ['low','balanced','strict'], true) ? sanitize_text_field( wp_unslash( $_POST['bot_sensitivity'] ?? 'balanced' ) ) : 'balanced',
      'log_bot_reasons' => isset($_POST['log_bot_reasons']) ? 1 : 0,
      'developer_token' => sanitize_text_field( wp_unslash( $_POST['developer_token'] ?? ($s['developer_token'] ?? '') ) ),
    ]);

    wp_safe_redirect(admin_url('admin.php?page=webnalytics-settings&saved=1'));
    exit;
  }


  private function page_title($path) {
    static $cache = [];
    $path = (string)$path;
    if (isset($cache[$path])) return $cache[$path];

    $url = home_url($path);
    $post_id = url_to_postid($url);
    if ($post_id) {
      $t = get_the_title($post_id);
      $cache[$path] = $t ? $t : $path;
      return $cache[$path];
    }

    // Fallback for archives/cart/checkout or non-post URLs
    $cache[$path] = $path;
    return $cache[$path];
  }

  private function truncate($text, $max = 30) {
    $text = (string)$text;
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
      if (mb_strlen($text) <= $max) return $text;
      return mb_substr($text, 0, $max) . '…';
    }
    if (strlen($text) <= $max) return $text;
    return substr($text, 0, $max) . '…';
  }

}


// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
