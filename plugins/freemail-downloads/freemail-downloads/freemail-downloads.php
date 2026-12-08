<?php
/**
 * Plugin Name: FREEMAIL DOWNLOADS
 * Description: Collect email addresses and deliver temporary download links for downloads.
 * Version: 1.0.8
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Ostertag.pm
 * Author URI: https://ostertag.pm/
 * License: GPLv2 or later
 * Text Domain: freemail-downloads
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class OSTERTAG_FREEMAIL_DOWNLOADS {
	const VERSION = '1.0.8';
	const TABLE = 'ostertag_freemail_downloads_leads';

	public static function init() {
		if ( get_option( 'ostertag_freemail_downloads_db_version' ) !== self::VERSION ) {
			self::activate();
			update_option( 'ostertag_freemail_downloads_db_version', self::VERSION );
		}
		self::migrate_legacy_settings();
		// Keep the original shortcode and register the documented legacy alias.
		add_shortcode( 'freemail-downloads', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'free-downloads', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_privacy_policy_content' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
		add_action( 'admin_post_nopriv_ostertag_freemail_submit', array( __CLASS__, 'submit' ) );
		add_action( 'admin_post_ostertag_freemail_submit', array( __CLASS__, 'submit' ) );
		add_action( 'admin_post_nopriv_ostertag_freemail_file', array( __CLASS__, 'download' ) );
		add_action( 'admin_post_ostertag_freemail_file', array( __CLASS__, 'download' ) );
	}
	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = $wpdb->prefix . self::TABLE;
		$legacy_table = $wpdb->prefix . 'free_' . 'downloads_leads';
		$legacy_like = $wpdb->esc_like( $legacy_table );
		$new_like = $wpdb->esc_like( $table );
		// These schema checks run only during the plugin's versioned database migration.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema inspection during a one-time migration; results must reflect the live schema.
		$legacy_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $legacy_like ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema inspection during a one-time migration; results must reflect the live schema.
		$new_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $new_like ) );
		if ( $legacy_exists === $legacy_table && ! $new_exists ) {
			// Table identifiers cannot be passed as SQL value placeholders. Validate the complete identifiers before quoting them.
			$legacy_identifier = preg_replace( '/[^A-Za-z0-9_]/', '', $legacy_table );
			$new_identifier = preg_replace( '/[^A-Za-z0-9_]/', '', $table );
			if ( $legacy_identifier === $legacy_table && $new_identifier === $table ) {
				// Preserve existing leads by renaming the legacy plugin table before dbDelta creates anything.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-time schema migration; identifiers are strictly allow-listed above and cannot be bound as SQL values.
				$wpdb->query( 'RENAME TABLE `' . esc_sql( $legacy_identifier ) . '` TO `' . esc_sql( $new_identifier ) . '`' );
			}
		}
		$charset = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE $table (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			email varchar(190) NOT NULL,
			file_url text NOT NULL,
			created_at datetime NOT NULL,
			clicked_at datetime NULL,
			PRIMARY KEY  (id),
			KEY email (email)
		) $charset;";
		dbDelta( $sql );
	}
	public static function assets() {
		wp_register_style( 'freemail-downloads', plugins_url( 'assets/free-downloads.css', __FILE__ ), array(), self::VERSION );
	}
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array(
			'url' => '',
			'title' => __( 'Télécharger le fichier', 'freemail-downloads' ),
			'button' => __( 'Recevoir le lien', 'freemail-downloads' ),
		), $atts, 'freemail-downloads' );
		$url = esc_url( $atts['url'] );
		if ( ! $url || ! wp_http_validate_url( $url ) ) {
			return '<p class="ostertag-freemail-downloads-message ostertag-freemail-downloads-error">' . esc_html__( 'URL de fichier invalide.', 'freemail-downloads' ) . '</p>';
		}
		wp_enqueue_style( 'freemail-downloads' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public status flag; no state is changed.
		if ( isset( $_GET['ostertag_freemail_downloads_sent'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['ostertag_freemail_downloads_sent'] ) ) ) {
			return '<div class="ostertag-freemail-downloads-notice ostertag-freemail-downloads-success" role="status">' . esc_html__( 'Merci ! Votre demande a été traitée et le lien a été confié au système d’envoi de votre site. Consultez votre messagerie, y compris les courriers indésirables.', 'freemail-downloads' ) . '</div>';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public status flag; no state is changed.
		if ( isset( $_GET['ostertag_freemail_downloads_error'] ) && 'mail' === sanitize_key( wp_unslash( $_GET['ostertag_freemail_downloads_error'] ) ) ) {
			return '<div class="ostertag-freemail-downloads-notice ostertag-freemail-downloads-error" role="alert">' . esc_html__( 'L’envoi de l’email a échoué. Veuillez réessayer plus tard ou contacter le responsable du site.', 'freemail-downloads' ) . '</div>';
		}
		$attachment_id = attachment_url_to_postid( $url );
		$file_path = $attachment_id ? get_attached_file( $attachment_id ) : '';
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) || ! $file_path || ! is_readable( $file_path ) ) {
			return '<p class="ostertag-freemail-downloads-message ostertag-freemail-downloads-error">' . esc_html__( 'Le fichier doit être un média présent et accessible dans la médiathèque de ce site.', 'freemail-downloads' ) . '</p>';
		}
		$id = wp_unique_id( 'ostertag-freemail-downloads-email-' );
		ob_start(); ?>
		<div class="ostertag-freemail-downloads-box">
			<h3 class="ostertag-freemail-downloads-title"><?php echo esc_html( $atts['title'] ); ?></h3>
			<form class="ostertag-freemail-downloads-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Votre adresse email', 'freemail-downloads' ); ?></label>
				<input id="<?php echo esc_attr( $id ); ?>" type="email" name="ostertag_freemail_email" required autocomplete="email" maxlength="190">
				<input type="hidden" name="ostertag_freemail_attachment_id" value="<?php echo esc_attr( $attachment_id ); ?>">
				<input type="hidden" name="ostertag_freemail_file_signature" value="<?php echo esc_attr( self::file_signature( $attachment_id ) ); ?>">
				<input type="hidden" name="action" value="ostertag_freemail_submit">
				<?php wp_nonce_field( 'ostertag_freemail_submit_' . $attachment_id, 'ostertag_freemail_nonce' ); ?>
				<button type="submit"><?php echo esc_html( $atts['button'] ); ?></button>
				<p class="ostertag-freemail-downloads-privacy"><?php esc_html_e( 'Votre adresse email est enregistrée sur ce site pour traiter votre demande et conserver un historique accessible aux administrateurs. Elle est utilisée pour vous envoyer le lien et n’est pas vendue.', 'freemail-downloads' ); ?></p>
			</form>
		</div><?php
		return ob_get_clean();
	}
	public static function file_signature( $attachment_id ) {
		return hash_hmac( 'sha256', 'ostertag_freemail_attachment|' . absint( $attachment_id ), wp_salt( 'auth' ) );
	}
	public static function submit() {
		$attachment_id = isset( $_POST['ostertag_freemail_attachment_id'] ) ? absint( wp_unslash( $_POST['ostertag_freemail_attachment_id'] ) ) : 0;
		$nonce = isset( $_POST['ostertag_freemail_nonce'] ) && is_string( $_POST['ostertag_freemail_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['ostertag_freemail_nonce'] ) ) : '';
		$signature = isset( $_POST['ostertag_freemail_file_signature'] ) && is_string( $_POST['ostertag_freemail_file_signature'] ) ? sanitize_text_field( wp_unslash( $_POST['ostertag_freemail_file_signature'] ) ) : '';
		if ( ! $attachment_id || ! wp_verify_nonce( $nonce, 'ostertag_freemail_submit_' . $attachment_id ) ) {
			wp_die( esc_html__( 'Vérification de sécurité échouée.', 'freemail-downloads' ), '', array( 'response' => 403 ) );
		}
		$expected_signature = self::file_signature( $attachment_id );
		if ( ! hash_equals( $expected_signature, $signature ) || 'attachment' !== get_post_type( $attachment_id ) ) {
			wp_die( esc_html__( 'Le fichier demandé n’est pas autorisé.', 'freemail-downloads' ), '', array( 'response' => 403 ) );
		}
		$file = get_attached_file( $attachment_id );
		$url = wp_get_attachment_url( $attachment_id );
		if ( ! $file || ! is_readable( $file ) || ! $url ) {
			wp_die( esc_html__( 'Impossible de retrouver le fichier à télécharger dans la médiathèque.', 'freemail-downloads' ), '', array( 'response' => 404 ) );
		}
		$email = isset( $_POST['ostertag_freemail_email'] ) ? sanitize_email( wp_unslash( $_POST['ostertag_freemail_email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_die( esc_html__( 'Adresse email invalide.', 'freemail-downloads' ), '', array( 'response' => 400 ) );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- This is a required write to the plugin-owned leads table; the WordPress database API handles value formats and escaping.
		$inserted = $wpdb->insert( $wpdb->prefix . self::TABLE, array(
			'email' => $email, 'file_url' => $url, 'created_at' => current_time( 'mysql' ),
		), array( '%s', '%s', '%s' ) );
		if ( false === $inserted ) {
			wp_die( esc_html__( 'Impossible d’enregistrer votre demande. Veuillez réessayer.', 'freemail-downloads' ), '', array( 'response' => 500 ) );
		}
		$lead_id = (int) $wpdb->insert_id;
		$token = wp_generate_password( 40, false, false );
		$transient_key = 'ostertag_freemail_file_' . $token;
		$transient_saved = set_transient( $transient_key, array( 'attachment_id' => $attachment_id, 'lead_id' => $lead_id ), DAY_IN_SECONDS );
		if ( ! $transient_saved ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required rollback of the plugin-owned row; caching is not applicable to this write operation.
			$wpdb->delete( $wpdb->prefix . self::TABLE, array( 'id' => $lead_id ), array( '%d' ) );
			wp_die( esc_html__( 'Impossible de créer le lien temporaire. Veuillez réessayer.', 'freemail-downloads' ), '', array( 'response' => 500 ) );
		}
		$link = add_query_arg( array(
			'action'                       => 'ostertag_freemail_file',
			'token'                        => $token,
			'ostertag_freemail_download_nonce' => wp_create_nonce( 'ostertag_freemail_download_' . $token ),
		), admin_url( 'admin-post.php' ) );
		/* translators: %s: site name. */
		$subject = sprintf( __( 'Votre téléchargement – %s', 'freemail-downloads' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		/* translators: %s: temporary download URL. */
		$message = sprintf( __( "Bonjour,\n\nVoici votre lien de téléchargement (valable 24 heures) :\n%s\n\nBonne journée.", 'freemail-downloads' ), $link );
		$from_name = sanitize_text_field( get_option( 'ostertag_freemail_downloads_sender_name', get_bloginfo( 'name' ) ) );
		$from_email = sanitize_email( get_option( 'ostertag_freemail_downloads_sender_email', get_option( 'admin_email' ) ) );
		if ( ! is_email( $from_email ) ) { $from_email = sanitize_email( get_option( 'admin_email' ) ); }
		$headers = array( 'From: ' . $from_name . ' <' . $from_email . '>' );
		$mail_sent = wp_mail( $email, $subject, $message, $headers );
		if ( ! $mail_sent ) {
			delete_transient( $transient_key );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required rollback of the plugin-owned row; caching is not applicable to this write operation.
			$wpdb->delete( $wpdb->prefix . self::TABLE, array( 'id' => $lead_id ), array( '%d' ) );
			wp_safe_redirect( add_query_arg( 'ostertag_freemail_downloads_error', 'mail', wp_get_referer() ?: home_url() ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'ostertag_freemail_downloads_sent', '1', wp_get_referer() ?: home_url() ) );
		exit;
	}

	public static function download() {
		$token = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		$nonce = isset( $_GET['ostertag_freemail_download_nonce'] ) && is_string( $_GET['ostertag_freemail_download_nonce'] ) ? sanitize_text_field( wp_unslash( $_GET['ostertag_freemail_download_nonce'] ) ) : '';
		if ( ! $token || ! preg_match( '/^[a-zA-Z0-9]{40}$/', $token ) || ! wp_verify_nonce( $nonce, 'ostertag_freemail_download_' . $token ) ) {
			wp_die( esc_html__( 'Lien invalide ou vérification de sécurité échouée.', 'freemail-downloads' ), '', array( 'response' => 403 ) );
		}
		$transient_key = 'ostertag_freemail_file_' . $token;
		$payload = get_transient( $transient_key );
		if ( ! is_array( $payload ) || empty( $payload['attachment_id'] ) || empty( $payload['lead_id'] ) ) {
			wp_die( esc_html__( 'Ce lien a expiré ou a déjà été utilisé.', 'freemail-downloads' ), '', array( 'response' => 410 ) );
		}
		$attachment_id = absint( $payload['attachment_id'] );
		$file = get_attached_file( $attachment_id );
		if ( 'attachment' !== get_post_type( $attachment_id ) || ! $file || ! is_readable( $file ) ) {
			wp_die( esc_html__( 'Impossible de retrouver le fichier à télécharger dans la médiathèque.', 'freemail-downloads' ), '', array( 'response' => 404 ) );
		}
		delete_transient( $transient_key );
		$filename = sanitize_file_name( wp_basename( $file ) );
		$mime = get_post_mime_type( $attachment_id ) ?: 'application/octet-stream';
		if ( ob_get_length() ) { ob_end_clean(); }
		nocache_headers();
		header( 'Content-Description: File Transfer' );
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: attachment; filename="' . rawurlencode( $filename ) . '"; filename*=UTF-8\'\'' . rawurlencode( $filename ) );
		header( 'Content-Length: ' . filesize( $file ) );
		header( 'X-Content-Type-Options: nosniff' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Stream the attachment to the visitor; WP_Filesystem would require buffering the entire download.
		readfile( $file );
		exit;
	}

	public static function register_exporter( $exporters ) {
		$exporters['freemail-downloads'] = array(
			'exporter_friendly_name' => __( 'FREEMAIL DOWNLOADS', 'freemail-downloads' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}
	public static function register_eraser( $erasers ) {
		$erasers['freemail-downloads'] = array(
			'eraser_friendly_name' => __( 'FREEMAIL DOWNLOADS', 'freemail-downloads' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}
	public static function export_personal_data( $email_address, $page = 1 ) {
		global $wpdb;
		$table  = $wpdb->prefix . self::TABLE;
		$offset = ( max( 1, absint( $page ) ) - 1 ) * 500;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name is a trusted identifier; email and pagination values are prepared.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, email, file_url, created_at FROM {$table} WHERE email = %s ORDER BY id ASC LIMIT 500 OFFSET %d", $email_address, $offset ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();
		$data = array();
		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => 'freemail-downloads',
				'group_label' => __( 'Demandes de téléchargement', 'freemail-downloads' ),
				'item_id'     => 'ostertag-freemail-downloads-lead-' . absint( $row['id'] ),
				'data'        => array(
					array( 'name' => __( 'Adresse email', 'freemail-downloads' ), 'value' => $row['email'] ),
					array( 'name' => __( 'Fichier demandé', 'freemail-downloads' ), 'value' => $row['file_url'] ),
					array( 'name' => __( 'Date de la demande', 'freemail-downloads' ), 'value' => $row['created_at'] ),
				),
			);
		}
		return array( 'data' => $data, 'done' => count( $rows ) < 500 );
	}
	public static function erase_personal_data( $email_address, $page = 1 ) {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name is a trusted identifier; email and pagination values are prepared.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE email = %s LIMIT 500", $email_address ) );
		if ( false === $deleted ) {
			return array(
				'items_removed'  => false,
				'items_retained' => true,
				'messages'       => array( __( 'La suppression des données FREEMAIL DOWNLOADS a échoué. Veuillez réessayer ou contacter l’administrateur du site.', 'freemail-downloads' ) ),
				'done'           => true,
			);
		}
		$deleted = (int) $deleted;
		return array(
			'items_removed'  => $deleted > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $deleted < 500,
		);
	}
	public static function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'FREEMAIL DOWNLOADS collecte et stocke l’adresse email saisie par le visiteur, l’URL du fichier demandé et la date de la demande dans la base de données de ce site. Ces informations servent à envoyer le lien de téléchargement et à afficher l’historique des demandes aux administrateurs du site.', 'freemail-downloads' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Le plugin utilise la fonction d’envoi d’emails de WordPress (wp_mail). Le mode de transmission dépend de la configuration de messagerie de votre hébergement ou de vos extensions. Le plugin ne transmet pas lui-même ces données à un service externe.', 'freemail-downloads' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Les enregistrements restent dans la base de données jusqu’à leur suppression par les outils de confidentialité de WordPress ou par une intervention de l’administrateur. Les administrateurs disposant des droits nécessaires peuvent consulter les adresses email dans l’administration.', 'freemail-downloads' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Les visiteurs peuvent demander l’exportation ou l’effacement de leurs données personnelles via les outils de confidentialité du site. Les liens de téléchargement temporaires expirent après 24 heures.', 'freemail-downloads' ) . '</p>';
		wp_add_privacy_policy_content( __( 'FREEMAIL DOWNLOADS', 'freemail-downloads' ), wp_kses_post( $content ) );
	}
	public static function admin_menu() {
		add_menu_page( 'FREEMAIL-DOWNLOADS', 'FREEMAIL-DOWNLOADS', 'manage_options', 'freemail-downloads', array( __CLASS__, 'admin_page' ), 'dashicons-download', 58 );
		add_submenu_page( 'freemail-downloads', 'Documentation', 'Documentation', 'manage_options', 'freemail-downloads', array( __CLASS__, 'admin_page' ) );
		add_submenu_page( 'freemail-downloads', 'Emails envoyés', 'Emails envoyés', 'manage_options', 'free-downloads-downloads', array( __CLASS__, 'admin_page' ) );
		add_submenu_page( 'freemail-downloads', 'Expéditeur', 'Expéditeur', 'manage_options', 'free-downloads-sender', array( __CLASS__, 'admin_page' ) );
	}
	public static function admin_assets( $hook ) {
		if ( false === strpos( $hook, 'freemail-downloads' ) ) { return; }
		wp_enqueue_script( 'free-downloads-admin', plugins_url( 'assets/admin.js', __FILE__ ), array(), self::VERSION, true );
	}
	public static function migrate_legacy_settings() {
		// Preserve settings created by versions 1.0.0–1.0.6 while moving to unique option names.
		$legacy_name_key  = 'fd' . '_sender_name';
		$legacy_email_key = 'fd' . '_sender_email';
		if ( false === get_option( 'ostertag_freemail_downloads_sender_name', false ) ) {
			$legacy_name = get_option( $legacy_name_key, false );
			if ( false !== $legacy_name ) { add_option( 'ostertag_freemail_downloads_sender_name', sanitize_text_field( $legacy_name ) ); }
		}
		if ( false === get_option( 'ostertag_freemail_downloads_sender_email', false ) ) {
			$legacy_email = get_option( $legacy_email_key, false );
			if ( false !== $legacy_email ) { add_option( 'ostertag_freemail_downloads_sender_email', sanitize_email( $legacy_email ) ); }
		}
	}
	public static function register_settings() {
		register_setting( 'ostertag_freemail_downloads_settings', 'ostertag_freemail_downloads_sender_name', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'ostertag_freemail_downloads_settings', 'ostertag_freemail_downloads_sender_email', array( 'sanitize_callback' => 'sanitize_email' ) );
	}
	public static function admin_page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page selector; capability is checked above.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'freemail-downloads';
		echo '<div class="wrap"><h1>FREEMAIL-DOWNLOADS</h1>';
		if ( 'free-downloads-sender' === $page ) {
			echo '<div class="card" style="max-width:800px;padding:20px;margin-top:20px"><h2>Expéditeur des emails</h2><form method="post" action="options.php">';
			settings_fields( 'ostertag_freemail_downloads_settings' );
			echo '<p><label for="ostertag_freemail_downloads_sender_name">Nom de l’expéditeur</label><br><input class="regular-text" id="ostertag_freemail_downloads_sender_name" name="ostertag_freemail_downloads_sender_name" value="' . esc_attr( get_option( 'ostertag_freemail_downloads_sender_name', get_bloginfo( 'name' ) ) ) . '"></p><p><label for="ostertag_freemail_downloads_sender_email">Adresse email de l’expéditeur</label><br><input class="regular-text" type="email" id="ostertag_freemail_downloads_sender_email" name="ostertag_freemail_downloads_sender_email" value="' . esc_attr( get_option( 'ostertag_freemail_downloads_sender_email', get_option( 'admin_email' ) ) ) . '"></p><p><button class="button button-primary" type="submit">Enregistrer</button></p></form></div>';
		} elseif ( 'free-downloads-downloads' === $page ) {
			echo '<h2>Emails envoyés</h2><p>200 dernières entrées.</p>';
			global $wpdb; $table = $wpdb->prefix . self::TABLE;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name is a trusted identifier; no user input is interpolated.
			$rows = $wpdb->get_results( "SELECT id, email, file_url, created_at FROM {$table} ORDER BY id DESC LIMIT 200" );
			echo '<table class="widefat striped"><thead><tr><th>ID</th><th>Email</th><th>Fichier</th><th>Demande</th></tr></thead><tbody>';
			foreach ( $rows as $row ) { echo '<tr><td>' . esc_html( $row->id ) . '</td><td>' . esc_html( $row->email ) . '</td><td><a href="' . esc_url( $row->file_url ) . '">' . esc_html( wp_basename( $row->file_url ) ) . '</a></td><td>' . esc_html( $row->created_at ) . '</td></tr>'; }
			echo '</tbody></table>';
		} else {
			$example = '[free-downloads url="https://example.com/wp-content/uploads/mon-fichier.pdf" title="Télécharger mon guide"]';
			echo '<div class="card" style="max-width:900px;padding:20px;margin:20px 0"><h2>Comment afficher un téléchargement ?</h2><p>Copiez ce shortcode dans une page ou un article WordPress, puis remplacez l’URL par celle de votre fichier et adaptez le titre.</p><p><code id="ostertag-freemail-downloads-shortcode" style="font-size:14px;display:block;padding:12px;background:#f0f0f1;white-space:normal">' . esc_html( $example ) . '</code></p><p><button type="button" class="button button-primary" id="ostertag-freemail-downloads-copy-shortcode">Copier le shortcode</button> <span id="ostertag-freemail-downloads-copy-status" role="status"></span></p><h3>Les paramètres</h3><ul><li><code>url</code> : URL complète du fichier (hébergé sur ce site).</li><li><code>title</code> : titre affiché au-dessus du formulaire.</li></ul><p>Le visiteur saisit son adresse email et reçoit un lien temporaire valable 24 heures et utilisable une seule fois.</p><p><strong>Exemple :</strong> <code>[free-downloads url="https://votre-site.fr/wp-content/uploads/guide.pdf" title="Télécharger mon guide"]</code></p></div>';
		}
		echo '</div>';
	}
}
register_activation_hook( __FILE__, array( 'OSTERTAG_FREEMAIL_DOWNLOADS', 'activate' ) );
add_action( 'plugins_loaded', array( 'OSTERTAG_FREEMAIL_DOWNLOADS', 'init' ) );
