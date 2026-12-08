<?php
/**
 * Yönetim paneli: dışa aktar, içe aktar, yedekler, zamanlama; AJAX uç noktaları ve indirme.
 *
 * @package TiboYedek
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sekmeler.
 *
 * @return array
 */
function tiboyedek_tabs() {
	$t = array(
		'export'   => __( 'Export', 'tiboyedek' ),
		'import'   => __( 'Import', 'tiboyedek' ),
		'backups'  => __( 'Backups', 'tiboyedek' ),
		'schedule' => __( 'Schedule', 'tiboyedek' ),
	);
	$t = (array) apply_filters( 'tiboyedek_admin_tabs', $t );
	if ( ! tiboyedek_is_pro() ) {
		$t['pro'] = __( 'Pro', 'tiboyedek' );
	}
	return $t;
}

/**
 * Menü simgeleri (24×24 SVG yolları).
 *
 * @return array
 */
function tiboyedek_tab_icons() {
	return (array) apply_filters(
		'tiboyedek_tab_icons',
		array(
			'export'   => 'M12 15V3m0 0L7 8m5-5l5 5M4 15v4a2 2 0 002 2h12a2 2 0 002-2v-4',
			'import'   => 'M12 3v12m0 0l-5-5m5 5l5-5M4 15v4a2 2 0 002 2h12a2 2 0 002-2v-4',
			'backups'  => 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zm0 0v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3',
			'schedule' => 'M12 7v5l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z',
			'pro'      => 'M12 2l2.9 6.9L22 9.7l-5.5 4.8L18.2 22 12 18.3 5.8 22l1.7-7.5L2 9.7l7.1-.8z',
		)
	);
}

add_action(
	'admin_menu',
	function () {
		add_menu_page( 'TiboYedek', 'TiboYedek', tiboyedek_cap(), 'tiboyedek', 'tiboyedek_page', 'dashicons-backup', 81 );
	}
);

add_action(
	'admin_enqueue_scripts',
	function ( $hook ) {
		if ( 'toplevel_page_tiboyedek' !== $hook ) {
			return;
		}
		$v = function ( $f ) {
			return TIBOYEDEK_VERSION . '.' . filemtime( TIBOYEDEK_DIR . '/assets/' . $f );
		};
		wp_enqueue_style( 'tiboyedek-ui', TIBOYEDEK_URL . 'assets/ui.css', array(), $v( 'ui.css' ) );
		wp_enqueue_style( 'tiboyedek-admin', TIBOYEDEK_URL . 'assets/admin.css', array( 'tiboyedek-ui' ), $v( 'admin.css' ) );
		wp_enqueue_script( 'tiboyedek-admin', TIBOYEDEK_URL . 'assets/admin.js', array(), $v( 'admin.js' ), true );
		$chunk = (int) min( 8 * 1048576, max( 262144, wp_max_upload_size() - 131072 ) );
		wp_add_inline_script(
			'tiboyedek-admin',
			'window.tiboyedekAdmin=' . wp_json_encode(
				array(
					'ajax'  => admin_url( 'admin-ajax.php' ),
					'nonce' => wp_create_nonce( 'tiboyedek_admin' ),
					'chunk' => $chunk,
					'list'  => admin_url( 'admin.php?page=tiboyedek&tab=backups' ),
					'i18n'  => array(
						'working'    => __( 'Working…', 'tiboyedek' ),
						'starting'   => __( 'Starting…', 'tiboyedek' ),
						'uploading'  => __( 'Uploading…', 'tiboyedek' ),
						'exportDone' => __( 'Backup ready.', 'tiboyedek' ),
						'download'   => __( 'Download', 'tiboyedek' ),
						'failed'     => __( 'Something went wrong:', 'tiboyedek' ),
						'netError'   => __( 'The server did not respond. Retrying…', 'tiboyedek' ),
						'gaveUp'     => __( 'The server stopped responding. Please try again.', 'tiboyedek' ),
						'confirm'    => __( 'Restoring replaces this site\'s database and files with the content of the backup. This cannot be undone. Continue?', 'tiboyedek' ),
						'importDone' => __( 'Import complete.', 'tiboyedek' ),
						'relogin'    => __( 'The database now contains the user accounts of the imported site, so you have been logged out. Log in with a username and password from that site.', 'tiboyedek' ),
						'login'      => __( 'Log in', 'tiboyedek' ),
						'dbErrors'   => __( 'Some database rows could not be written:', 'tiboyedek' ),
						'badFile'    => __( 'Please choose a .tybk backup file.', 'tiboyedek' ),
						'cancel'     => __( 'Cancel', 'tiboyedek' ),
						'leave'      => __( 'A task is running. Leaving this page stops it.', 'tiboyedek' ),
						'delete'     => __( 'Delete this backup permanently?', 'tiboyedek' ),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}
);

// Ekran tam bir uygulamadır: diğer eklentilerin uyarıları gösterilmez.
add_action(
	'in_admin_header',
	function () {
		$sc = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $sc && 'toplevel_page_tiboyedek' === $sc->id ) {
			remove_all_actions( 'admin_notices' );
			remove_all_actions( 'all_admin_notices' );
		}
	},
	1000
);

// WebTibo temaları ürünlerini yönetim menüsünde tek "WebTibo" başlığı altında toplar.
add_filter(
	'webtibo_menu_group',
	function ( $g ) {
		$g[] = 'tiboyedek';
		return $g;
	}
);

/**
 * Sayfa.
 */
function tiboyedek_page() {
	if ( ! current_user_can( tiboyedek_cap() ) ) {
		return;
	}
	$tabs = tiboyedek_tabs();
	$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'export'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( ! isset( $tabs[ $tab ] ) ) {
		$tab = 'export';
	}
	$icons = tiboyedek_tab_icons();
	echo '<div class="wrap tiboyedek-ui-wrap"><h1 class="screen-reader-text">TiboYedek</h1><div class="tiboyedek-ui-app">';
	echo '<aside class="tiboyedek-ui-side"><div class="tiboyedek-ui-brand"><span class="tiboyedek-ui-logo" style="background:linear-gradient(135deg,#0ea5e9,#2563eb)"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" d="M4 12a8 8 0 1 0 2.3-5.7M4 4v4h4"/></svg></span><b>TiboYedek</b>' . ( tiboyedek_is_pro() ? '<span class="tiboyedek-ui-pro-badge">PRO</span>' : '' ) . '<small>v' . esc_html( TIBOYEDEK_VERSION ) . '</small></div><nav class="tiboyedek-ui-nav">';
	foreach ( $tabs as $k => $label ) {
		$d = isset( $icons[ $k ] ) ? $icons[ $k ] : 'M12 3v18M3 12h18';
		echo '<a class="' . ( $k === $tab ? 'is-on' : '' ) . ( 'pro' === $k ? ' is-pro' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=tiboyedek&tab=' . $k ) ) . '"><svg class="tiboyedek-ui-i" viewBox="0 0 24 24" aria-hidden="true"><path d="' . esc_attr( $d ) . '"/></svg><span>' . esc_html( $label ) . '</span></a>';
	}
	echo '</nav><div class="tiboyedek-ui-side-foot"><a href="https://webtibo.com/docs/tiboyedek/" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'tiboyedek' ) . '</a></div></aside>';
	echo '<main class="tiboyedek-ui-main"><header class="tiboyedek-ui-head"><h2>' . esc_html( $tabs[ $tab ] ) . '</h2></header>';
	$msgs = array(
		'saved'   => __( 'Settings saved.', 'tiboyedek' ),
		'deleted' => __( 'Backup deleted.', 'tiboyedek' ),
	);
	$msg  = isset( $_GET['tiboyedek_msg'] ) ? sanitize_key( wp_unslash( $_GET['tiboyedek_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $msgs[ $msg ] ) ) {
		echo '<div class="tiboyedek-ui-toast is-ok" role="status">' . esc_html( $msgs[ $msg ] ) . '</div>';
	}
	if ( is_multisite() ) {
		echo '<p class="tiboyedek-ui-note is-warn">' . esc_html__( 'This is a multisite network. The whole network is exported and can only be restored to a multisite network with the same structure.', 'tiboyedek' ) . '</p>';
	}
	global $is_nginx;
	if ( $is_nginx && in_array( $tab, array( 'export', 'backups' ), true ) ) {
		$loc = wp_parse_url( content_url( tiboyedek_dir_name() ), PHP_URL_PATH );
		echo '<p class="tiboyedek-ui-note is-warn">' . esc_html__( 'This server runs Nginx, which ignores .htaccess files. The backup folder has a random name that cannot be guessed, but to block it completely add this rule to your Nginx site configuration:', 'tiboyedek' ) . '<br><code>location ^~ ' . esc_html( (string) $loc ) . '/ { deny all; }</code></p>';
	}
	$fn = 'tiboyedek_tab_' . $tab;
	if ( function_exists( $fn ) ) {
		$fn();
	} else {
		do_action( 'tiboyedek_tab_' . $tab );
	}
	echo '</main></div></div>';
}

/**
 * Aç/kapat satırı.
 *
 * @param string $name  Alan adı.
 * @param bool   $on    Açık mı.
 * @param string $label Başlık.
 * @param string $desc  Açıklama.
 */
function tiboyedek_toggle( $name, $on, $label, $desc = '' ) {
	echo '<label class="tiboyedek-ui-toggle"><input type="hidden" name="' . esc_attr( $name ) . '" value="0"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . '><span class="tiboyedek-ui-sw"></span><span class="tiboyedek-ui-tl"><b>' . esc_html( $label ) . '</b>' . ( $desc ? '<small>' . esc_html( $desc ) . '</small>' : '' ) . '</span></label>';
}

/**
 * Dışlama seçenekleri (dışa aktarma ve zamanlama ortak).
 *
 * @param string $prefix Alan adı öneki.
 * @param array  $vals   Değerler.
 */
function tiboyedek_exclude_fields( $prefix, $vals ) {
	$f = array(
		'no_media'     => array( __( 'Exclude media library', 'tiboyedek' ), __( 'Images and other files in wp-content/uploads.', 'tiboyedek' ) ),
		'no_themes'    => array( __( 'Exclude themes', 'tiboyedek' ), '' ),
		'no_plugins'   => array( __( 'Exclude plugins', 'tiboyedek' ), __( 'Also excludes must-use plugins.', 'tiboyedek' ) ),
		'no_spam'      => array( __( 'Exclude spam comments', 'tiboyedek' ), '' ),
		'no_revisions' => array( __( 'Exclude post revisions', 'tiboyedek' ), '' ),
		'no_cache'     => array( __( 'Exclude cache folders', 'tiboyedek' ), __( 'Page cache files are rebuilt automatically on the new site.', 'tiboyedek' ) ),
	);
	foreach ( $f as $k => $l ) {
		tiboyedek_toggle( $prefix . $k . ']', ! empty( $vals[ $k ] ), $l[0], $l[1] );
	}
}

/**
 * Dışa aktarma sekmesi.
 */
function tiboyedek_tab_export() {
	echo '<section class="tiboyedek-ui-card"><header><h2>' . esc_html__( 'Back up the whole site to one file', 'tiboyedek' ) . '</h2><p>' . esc_html__( 'The database, media, themes and plugins are packed into a single .tybk file. The backup runs in short steps, so it also works on shared hosting with low limits.', 'tiboyedek' ) . '</p></header>';
	echo '<form class="tiboyedek-job-form" data-tiboyedek-export><div class="tiboyedek-opts">';
	tiboyedek_exclude_fields(
		'opts[',
		array(
			'no_spam'  => 1,
			'no_cache' => 1,
		)
	);
	do_action( 'tiboyedek_export_fields' );
	echo '</div><div class="tiboyedek-ui-savebar is-inline"><button type="submit" class="tiboyedek-ui-btn is-primary">' . esc_html__( 'Create backup', 'tiboyedek' ) . '</button></div></form>';
	tiboyedek_progress_box();
	echo '</section>';
	echo '<p class="tiboyedek-ui-help">' . esc_html__( 'Backups are stored in a protected folder inside wp-content that cannot be opened from the web. You can find them under Backups.', 'tiboyedek' ) . '</p>';
}

/**
 * İlerleme kutusu.
 */
function tiboyedek_progress_box() {
	echo '<div class="tiboyedek-progress" hidden aria-live="polite"><div class="tiboyedek-bar"><i></i></div><p class="tiboyedek-progress-msg"></p><div class="tiboyedek-progress-result"></div><button type="button" class="tiboyedek-ui-link is-danger tiboyedek-cancel">' . esc_html__( 'Cancel', 'tiboyedek' ) . '</button></div>';
}

/**
 * Geri yükleme seçenekleri ve uyarı (içe aktarma ve yedek listesi ortak).
 */
function tiboyedek_restore_note() {
	echo '<div class="tiboyedek-ui-note is-warn"><b>' . esc_html__( 'Before you restore', 'tiboyedek' ) . '</b><br>' . esc_html__( 'The database and files of this site are replaced with the content of the backup. The addresses and server paths of the old site are changed to this site\'s automatically, including serialized data.', 'tiboyedek' ) . '<br>' . esc_html__( 'User accounts are part of the database: when the import finishes you are logged out and you log in with a username and password from the imported site. This is the standard, safe behavior of migration tools.', 'tiboyedek' ) . '</div>';
	echo '<div class="tiboyedek-opts tiboyedek-restore-opts">';
	$o = array(
		'all'   => __( 'Everything', 'tiboyedek' ),
		'db'    => __( 'Only the database', 'tiboyedek' ),
		'media' => __( 'Only the media library', 'tiboyedek' ),
		'files' => __( 'Only themes, plugins and other files', 'tiboyedek' ),
	);
	echo '<div class="tiboyedek-ui-field"><label>' . esc_html__( 'What to restore', 'tiboyedek' ) . '</label><div class="tiboyedek-ui-seg">';
	foreach ( $o as $k => $l ) {
		echo '<label><input type="radio" name="opts[restore_parts]" value="' . esc_attr( $k ) . '" ' . checked( 'all', $k, false ) . '><span>' . esc_html( $l ) . '</span></label>';
	}
	echo '</div><p class="tiboyedek-ui-help">' . esc_html__( 'When the database is not restored, you stay logged in.', 'tiboyedek' ) . '</p></div>';
	do_action( 'tiboyedek_import_fields' );
	echo '</div>';
}

/**
 * İçe aktarma sekmesi.
 */
function tiboyedek_tab_import() {
	echo '<section class="tiboyedek-ui-card"><header><h2>' . esc_html__( 'Import a backup', 'tiboyedek' ) . '</h2><p>' . esc_html__( 'Choose a .tybk file created by TiboYedek on this or another site. Large files are uploaded in small parts, so the server upload limit does not matter.', 'tiboyedek' ) . '</p></header>';
	/* translators: %s: parça boyutu */
	echo '<form class="tiboyedek-job-form" data-tiboyedek-import><label class="tiboyedek-drop"><input type="file" accept=".tybk" required><span><b>' . esc_html__( 'Choose a backup file', 'tiboyedek' ) . '</b><small>' . esc_html( sprintf( __( 'or drop it here. It is uploaded in parts of %s.', 'tiboyedek' ), tiboyedek_size( (int) min( 8 * 1048576, max( 262144, wp_max_upload_size() - 131072 ) ) ) ) ) . '</small></span></label>';
	tiboyedek_restore_note();
	echo '<div class="tiboyedek-ui-savebar is-inline"><button type="submit" class="tiboyedek-ui-btn is-primary">' . esc_html__( 'Upload and restore', 'tiboyedek' ) . '</button></div></form>';
	tiboyedek_progress_box();
	echo '</section>';
}

/**
 * Yedekler sekmesi.
 */
function tiboyedek_tab_backups() {
	$list = tiboyedek_backups();
	echo '<section class="tiboyedek-ui-card"><header><h2>' . esc_html__( 'Stored backups', 'tiboyedek' ) . '</h2><p>' . esc_html__( 'Download a copy to keep it safe, restore it on this site, or delete it.', 'tiboyedek' ) . '</p></header>';
	if ( ! $list ) {
		echo '<p class="tiboyedek-ui-empty">' . esc_html__( 'There are no backups yet.', 'tiboyedek' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=tiboyedek' ) ) . '">' . esc_html__( 'Create your first backup', 'tiboyedek' ) . '</a></p></section>';
		return;
	}
	echo '<div class="tiboyedek-table-wrap"><table class="tiboyedek-ui-table"><thead><tr><th>' . esc_html__( 'Backup', 'tiboyedek' ) . '</th><th>' . esc_html__( 'Date', 'tiboyedek' ) . '</th><th>' . esc_html__( 'Size', 'tiboyedek' ) . '</th><th class="tiboyedek-ui-actions">' . esc_html__( 'Actions', 'tiboyedek' ) . '</th></tr></thead><tbody>';
	foreach ( $list as $b ) {
		$p    = tiboyedek_ar_package( $b['path'] );
		$from = is_array( $p ) && isset( $p['home'] ) ? $p['home'] : '';
		$tag  = $b['auto'] ? '<span class="tiboyedek-ui-tag">' . esc_html__( 'Scheduled', 'tiboyedek' ) . '</span> ' : '';
		if ( is_array( $p ) && ! empty( $p['encrypted'] ) ) {
			$tag .= '<span class="tiboyedek-ui-tag">' . esc_html__( 'Encrypted', 'tiboyedek' ) . '</span> ';
		}
		echo '<tr><td><div class="tiboyedek-ui-ellipsis"><b>' . esc_html( $b['name'] ) . '</b></div>' . $tag . ( $from ? '<small class="tiboyedek-from">' . esc_html( $from ) . '</small>' : '' ) . ( is_wp_error( $p ) ? '<small class="tiboyedek-bad">' . esc_html( $p->get_error_message() ) . '</small>' : '' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $tag yalnız kaçışlı parçalardan oluşur.
		echo '<td>' . esc_html( wp_date( get_option( 'date_format' ) . ' H:i', $b['time'] ) ) . '</td><td>' . esc_html( tiboyedek_size( $b['size'] ) ) . '</td><td class="tiboyedek-ui-actions">';
		echo '<a class="tiboyedek-ui-btn" href="' . esc_url( tiboyedek_download_url( $b['name'] ) ) . '">' . esc_html__( 'Download', 'tiboyedek' ) . '</a> ';
		if ( ! is_wp_error( $p ) ) {
			echo '<button type="button" class="tiboyedek-ui-btn" data-tiboyedek-restore="' . esc_attr( $b['name'] ) . '">' . esc_html__( 'Restore', 'tiboyedek' ) . '</button> ';
		}
		do_action( 'tiboyedek_backup_actions', $b );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-tiboyedek-delete>';
		wp_nonce_field( 'tiboyedek_delete' );
		echo '<input type="hidden" name="action" value="tiboyedek_delete"><input type="hidden" name="file" value="' . esc_attr( $b['name'] ) . '"><button type="submit" class="tiboyedek-ui-link is-danger">' . esc_html__( 'Delete', 'tiboyedek' ) . '</button></form></td></tr>';
	}
	echo '</tbody></table></div></section>';
	echo '<section class="tiboyedek-ui-card tiboyedek-restore-card" hidden><header><h2>' . esc_html__( 'Restore', 'tiboyedek' ) . ' <code class="tiboyedek-restore-name"></code></h2></header><form class="tiboyedek-job-form" data-tiboyedek-restore-form>';
	tiboyedek_restore_note();
	echo '<div class="tiboyedek-ui-savebar is-inline"><button type="submit" class="tiboyedek-ui-btn is-primary">' . esc_html__( 'Restore now', 'tiboyedek' ) . '</button></div></form>';
	tiboyedek_progress_box();
	echo '</section>';
}

/**
 * Zamanlama sekmesi.
 */
function tiboyedek_tab_schedule() {
	$s    = tiboyedek_settings();
	$next = wp_next_scheduled( 'tiboyedek_scheduled' );
	$last = get_option( 'tiboyedek_last_auto' );
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'tiboyedek_save' );
	echo '<input type="hidden" name="action" value="tiboyedek_save">';
	echo '<section class="tiboyedek-ui-card"><header><h2>' . esc_html__( 'Scheduled backups', 'tiboyedek' ) . '</h2><p>' . esc_html__( 'Backups are created automatically with WP-Cron and stored in the protected backup folder.', 'tiboyedek' ) . '</p></header>';
	echo '<div class="tiboyedek-ui-field"><label>' . esc_html__( 'Frequency', 'tiboyedek' ) . '</label><div class="tiboyedek-ui-seg">';
	foreach ( tiboyedek_frequencies() as $k => $l ) {
		echo '<label><input type="radio" name="tiboyedek[schedule]" value="' . esc_attr( $k ) . '" ' . checked( $s['schedule'], $k, false ) . '><span>' . esc_html( $l ) . '</span></label>';
	}
	echo '</div></div>';
	do_action( 'tiboyedek_schedule_fields', $s );
	echo '<div class="tiboyedek-ui-field is-narrow"><label for="tiboyedek-keep">' . esc_html__( 'Keep the last', 'tiboyedek' ) . '</label><input id="tiboyedek-keep" type="number" min="1" max="100" name="tiboyedek[keep]" value="' . esc_attr( (string) (int) $s['keep'] ) . '"><p class="tiboyedek-ui-help">' . esc_html__( 'Older scheduled backups are deleted automatically. Backups you create yourself are never deleted.', 'tiboyedek' ) . '</p></div>';
	if ( $next ) {
		/* translators: %s: tarih */
		echo '<p class="tiboyedek-ui-help">' . esc_html( sprintf( __( 'Next backup: %s', 'tiboyedek' ), wp_date( get_option( 'date_format' ) . ' H:i', $next ) ) ) . '</p>';
	}
	if ( is_array( $last ) && ! empty( $last['time'] ) ) {
		/* translators: 1: tarih, 2: durum */
		echo '<p class="tiboyedek-ui-help">' . esc_html( sprintf( __( 'Last scheduled run: %1$s (%2$s)', 'tiboyedek' ), wp_date( get_option( 'date_format' ) . ' H:i', (int) $last['time'] ), $last['error'] ? $last['error'] : ( $last['done'] ? __( 'completed', 'tiboyedek' ) : __( 'in progress', 'tiboyedek' ) ) ) ) . '</p>';
	}
	if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
		echo '<p class="tiboyedek-ui-note is-warn">' . esc_html__( 'WP-Cron is disabled on this site (DISABLE_WP_CRON). Scheduled backups run only if your host calls wp-cron.php regularly.', 'tiboyedek' ) . '</p>';
	}
	echo '</section><section class="tiboyedek-ui-card"><header><h2>' . esc_html__( 'What scheduled backups include', 'tiboyedek' ) . '</h2></header>';
	$vals = array();
	foreach ( array( 'no_media', 'no_themes', 'no_plugins', 'no_spam', 'no_revisions', 'no_cache' ) as $k ) {
		$vals[ $k ] = $s[ 'sch_' . $k ];
	}
	tiboyedek_exclude_fields( 'tiboyedek[sch_', $vals );
	echo '</section><div class="tiboyedek-ui-savebar"><button type="submit" class="tiboyedek-ui-btn is-primary">' . esc_html__( 'Save', 'tiboyedek' ) . '</button></div></form>';
}

/**
 * Pro sekmesi (ücretsiz sürümde yalnız tanıtım; hiçbir özellik kilitli değildir).
 */
function tiboyedek_tab_pro() {
	$f = array(
		array( __( 'Remote destinations', 'tiboyedek' ), __( 'Send backups to Google Drive, Amazon S3 compatible storage, FTP or SFTP automatically.', 'tiboyedek' ) ),
		array( __( 'Advanced schedule', 'tiboyedek' ), __( 'Run scheduled backups at a time of day you choose.', 'tiboyedek' ) ),
		array( __( 'Email notifications', 'tiboyedek' ), __( 'A short report after every backup, or only when something fails.', 'tiboyedek' ) ),
		array( __( 'Encrypted backups', 'tiboyedek' ), __( 'Protect backup files with a password (AES-256).', 'tiboyedek' ) ),
	);
	echo '<section class="tiboyedek-ui-card tiboyedek-ui-cta is-accent"><div><h2>TiboYedek Pro</h2><p>' . esc_html__( 'Every feature of the free version works fully on its own. Pro adds extras for agencies and busy sites.', 'tiboyedek' ) . '</p></div><a class="tiboyedek-ui-btn is-primary" href="' . esc_url( tiboyedek_pro_url( 'pro-tab' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Explore Pro', 'tiboyedek' ) . '</a></section><ul class="tiboyedek-ui-feat">';
	foreach ( $f as $x ) {
		echo '<li><b>' . esc_html( $x[0] ) . '</b><span>' . esc_html( $x[1] ) . '</span></li>';
	}
	echo '</ul>';
}

/* ------------------------------------------------------------------ İstek işleyicileri */

/**
 * AJAX güvenlik denetimi.
 */
function tiboyedek_ajax_guard() {
	if ( ! current_user_can( tiboyedek_cap() ) ) {
		wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'tiboyedek' ) ), 403 );
	}
	if ( ! check_ajax_referer( 'tiboyedek_admin', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'The page has expired. Please reload it.', 'tiboyedek' ) ), 403 );
	}
}

/**
 * Gönderilen seçenekleri temizle (süzgeçlerden önce). Anahtarlar sanitize_key; değerler metin.
 * "password" ile biten anahtarlar parola olduğu için yalnız eğik çizgilerden arındırılır.
 *
 * @return array
 */
function tiboyedek_posted_opts() {
	$out = array();
	$raw = isset( $_POST['opts'] ) && is_array( $_POST['opts'] ) ? wp_unslash( $_POST['opts'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce tiboyedek_ajax_guard() içinde; aşağıda tek tek temizlenir.
	foreach ( $raw as $k => $v ) {
		$k = sanitize_key( $k );
		if ( '' === $k || is_array( $v ) ) {
			continue;
		}
		$out[ $k ] = 'password' === substr( $k, -8 ) ? (string) $v : sanitize_text_field( (string) $v );
	}
	return $out;
}

add_action(
	'wp_ajax_tiboyedek_export_start',
	function () {
		tiboyedek_ajax_guard();
		$job = tiboyedek_job_create( 'export', tiboyedek_export_opts( tiboyedek_posted_opts() ) );
		wp_send_json_success( tiboyedek_job_status( $job ) );
	}
);

add_action(
	'wp_ajax_tiboyedek_import_start',
	function () {
		tiboyedek_ajax_guard();
		$name = isset( $_POST['file'] ) ? sanitize_file_name( wp_unslash( $_POST['file'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$path = tiboyedek_backup_path( $name );
		if ( ! $path ) {
			wp_send_json_error( array( 'message' => __( 'The backup file was not found.', 'tiboyedek' ) ) );
		}
		$in   = tiboyedek_posted_opts();
		$rp   = isset( $in['restore_parts'] ) ? $in['restore_parts'] : 'all';
		$opts = (array) apply_filters( 'tiboyedek_import_opts', array( 'restore_parts' => in_array( $rp, array( 'all', 'db', 'media', 'files' ), true ) ? $rp : 'all' ), $in );
		$job  = tiboyedek_job_create( 'import', $opts, array( 'archive' => $path ) );
		wp_send_json_success( tiboyedek_job_status( $job ) );
	}
);

add_action(
	'wp_ajax_tiboyedek_run',
	function () {
		tiboyedek_ajax_guard();
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$st = tiboyedek_job_run( $id );
		if ( ! empty( $st['done'] ) && tiboyedek_job_id_ok( $id ) ) {
			wp_delete_file( tiboyedek_job_file( $id ) );
		}
		wp_send_json_success( $st );
	}
);

add_action(
	'wp_ajax_tiboyedek_cancel',
	function () {
		tiboyedek_ajax_guard();
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		tiboyedek_job_cancel( $id );
		wp_send_json_success();
	}
);

/**
 * Yükleme kaydı.
 *
 * @param string     $token Belirteç.
 * @param array|null $set   Yazılacak veri.
 * @return array|null
 */
function tiboyedek_upload_meta( $token, $set = null ) {
	if ( ! preg_match( '/^[a-z0-9]{20}$/', (string) $token ) ) {
		return null;
	}
	$f = tiboyedek_dir( 'work' ) . '/up-' . $token . '.json';
	if ( null !== $set ) {
		file_put_contents( $f, wp_json_encode( $set ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $set;
	}
	$m = is_file( $f ) ? json_decode( (string) file_get_contents( $f ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions
	return is_array( $m ) ? $m : null;
}

add_action(
	'wp_ajax_tiboyedek_upload_start',
	function () {
		tiboyedek_ajax_guard();
		$name = isset( $_POST['name'] ) ? sanitize_file_name( wp_unslash( $_POST['name'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$size = isset( $_POST['size'] ) ? absint( $_POST['size'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! preg_match( '/\.tybk$/i', $name ) || $size < 16 ) {
			wp_send_json_error( array( 'message' => __( 'Please choose a .tybk backup file.', 'tiboyedek' ) ) );
		}
		$token = strtolower( wp_generate_password( 20, false, false ) );
		tiboyedek_upload_meta(
			$token,
			array(
				'name' => $name,
				'size' => $size,
				'user' => get_current_user_id(),
			)
		);
		file_put_contents( tiboyedek_dir( 'work' ) . '/up-' . $token . '.part', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_send_json_success( array( 'token' => $token ) );
	}
);

add_action(
	'wp_ajax_tiboyedek_upload_chunk',
	function () {
		tiboyedek_ajax_guard();
		$token = isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$off   = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$meta  = tiboyedek_upload_meta( $token );
		$part  = tiboyedek_dir( 'work' ) . '/up-' . $token . '.part';
		if ( ! $meta || (int) $meta['user'] !== get_current_user_id() || ! is_file( $part ) ) {
			wp_send_json_error( array( 'message' => __( 'The upload has expired. Please start again.', 'tiboyedek' ) ) );
		}
		$tmp = isset( $_FILES['chunk']['tmp_name'] ) && is_string( $_FILES['chunk']['tmp_name'] ) ? $_FILES['chunk']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- Geçici dosya yolu; is_uploaded_file() ile doğrulanır (wp_unslash Windows yolunu bozar).
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			wp_send_json_error( array( 'message' => __( 'The file part could not be received.', 'tiboyedek' ) ) );
		}
		clearstatcache();
		$have = (int) filesize( $part );
		if ( $off !== $have ) {
			wp_send_json_success( array( 'have' => $have ) ); // İstemci doğru konumdan devam eder.
		}
		$data = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( 0 === $have && 0 !== strpos( $data, TIBOYEDEK_MAGIC ) && ! apply_filters( 'tiboyedek_accept_upload_magic', false, substr( $data, 0, 16 ) ) ) {
			wp_delete_file( $part );
			wp_send_json_error( array( 'message' => __( 'This is not a TiboYedek backup file.', 'tiboyedek' ) ) );
		}
		if ( $have + strlen( $data ) > (int) $meta['size'] ) {
			wp_send_json_error( array( 'message' => __( 'The file part could not be received.', 'tiboyedek' ) ) );
		}
		file_put_contents( $part, $data, FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		clearstatcache();
		wp_send_json_success( array( 'have' => (int) filesize( $part ) ) );
	}
);

add_action(
	'wp_ajax_tiboyedek_upload_done',
	function () {
		tiboyedek_ajax_guard();
		$token = isset( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$meta  = tiboyedek_upload_meta( $token );
		$work  = tiboyedek_dir( 'work' );
		$part  = $work . '/up-' . $token . '.part';
		if ( ! $meta || (int) $meta['user'] !== get_current_user_id() || ! is_file( $part ) ) {
			wp_send_json_error( array( 'message' => __( 'The upload has expired. Please start again.', 'tiboyedek' ) ) );
		}
		clearstatcache();
		if ( (int) filesize( $part ) !== (int) $meta['size'] ) {
			wp_send_json_error( array( 'message' => __( 'The upload is incomplete. Please try again.', 'tiboyedek' ) ) );
		}
		$pkg = tiboyedek_ar_package( $part );
		if ( is_wp_error( $pkg ) ) {
			wp_delete_file( $part );
			wp_delete_file( $work . '/up-' . $token . '.json' );
			wp_send_json_error( array( 'message' => $pkg->get_error_message() ) );
		}
		$base = preg_replace( '/[^A-Za-z0-9._-]/', '', preg_replace( '/\.tybk$/i', '', (string) $meta['name'] ) );
		$base = substr( '' === $base ? 'imported' : $base, 0, 120 );
		$name = $base . '.tybk';
		$i    = 1;
		while ( file_exists( tiboyedek_dir() . '/' . $name ) ) {
			$name = $base . '-' . ( ++$i ) . '.tybk';
		}
		rename( $part, tiboyedek_dir() . '/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		wp_delete_file( $work . '/up-' . $token . '.json' );
		wp_send_json_success( array( 'file' => $name ) );
	}
);

add_action(
	'admin_post_tiboyedek_download',
	function () {
		if ( ! current_user_can( tiboyedek_cap() ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tiboyedek_download' );
		$name = isset( $_GET['file'] ) ? sanitize_file_name( wp_unslash( $_GET['file'] ) ) : '';
		$path = tiboyedek_backup_path( $name );
		if ( ! $path ) {
			wp_die( esc_html__( 'The backup file was not found.', 'tiboyedek' ), '', array( 'response' => 404 ) );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . basename( $path ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		$fh = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		while ( $fh && ! feof( $fh ) ) {
			echo fread( $fh, 1048576 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions -- İkili dosya akışı.
			flush();
		}
		if ( $fh ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		exit;
	}
);

add_action(
	'admin_post_tiboyedek_delete',
	function () {
		if ( ! current_user_can( tiboyedek_cap() ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tiboyedek_delete' );
		$name = isset( $_POST['file'] ) ? sanitize_file_name( wp_unslash( $_POST['file'] ) ) : '';
		$path = tiboyedek_backup_path( $name );
		if ( $path ) {
			wp_delete_file( $path );
			do_action( 'tiboyedek_backup_deleted', $name );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=tiboyedek&tab=backups&tiboyedek_msg=deleted' ) );
		exit;
	}
);

add_action(
	'admin_post_tiboyedek_save',
	function () {
		if ( ! current_user_can( tiboyedek_cap() ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tiboyedek_save' );
		$raw = isset( $_POST['tiboyedek'] ) && is_array( $_POST['tiboyedek'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['tiboyedek'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw = array_combine( array_map( 'sanitize_key', array_keys( $raw ) ), array_values( $raw ) );
		$old = tiboyedek_settings();
		$new = $old;
		$new['schedule'] = isset( $raw['schedule'], tiboyedek_frequencies()[ $raw['schedule'] ] ) ? $raw['schedule'] : 'off';
		$new['keep']     = isset( $raw['keep'] ) ? max( 1, min( 100, absint( $raw['keep'] ) ) ) : 5;
		foreach ( array( 'no_media', 'no_themes', 'no_plugins', 'no_spam', 'no_revisions', 'no_cache' ) as $k ) {
			$new[ 'sch_' . $k ] = empty( $raw[ 'sch_' . $k ] ) ? 0 : 1;
		}
		$new = (array) apply_filters( 'tiboyedek_sanitize_settings', $new, $raw, $old );
		update_option( 'tiboyedek_settings', $new, false );
		tiboyedek_settings( true );
		tiboyedek_reschedule();
		wp_safe_redirect( admin_url( 'admin.php?page=tiboyedek&tab=schedule&tiboyedek_msg=saved' ) );
		exit;
	}
);
