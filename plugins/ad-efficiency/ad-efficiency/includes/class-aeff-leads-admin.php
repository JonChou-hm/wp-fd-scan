<?php
/**
 * Settings > Ad-Efficiency leads screen.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * The Leads screen: the list, status and value changes, the default value
 * per form, the connect link, and the notice while lead capture is off.
 * Every change checks a nonce and the leads capability.
 */
class AEFF_Leads_Admin {

	/**
	 * Page slug.
	 */
	const PAGE = 'ad-efficiency-leads';

	/**
	 * Ad-Efficiency page the connect button opens.
	 */
	const CONNECT_URL = 'https://app.ad-efficiency.com/dashboard';

	/**
	 * Hook in.
	 */
	public function hook() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Add Settings > Ad-Efficiency leads.
	 */
	public function add_page() {
		$hook = add_options_page(
			__( 'Ad-Efficiency leads', 'ad-efficiency' ),
			__( 'Ad-Efficiency leads', 'ad-efficiency' ),
			AEFF_Leads::capability(),
			self::PAGE,
			array( $this, 'render' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'handle' ) );
		}
	}

	/**
	 * Base URL of the screen.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( $args, admin_url( 'options-general.php?page=' . self::PAGE ) );
	}

	/**
	 * Link that sets one lead's status.
	 *
	 * @param string $lead_id Lead id.
	 * @param string $status  Status.
	 * @return string
	 */
	public static function status_url( $lead_id, $status ) {
		return wp_nonce_url(
			self::url(
				array(
					'aeff_action' => 'set_status',
					'lead'        => $lead_id,
					'status'      => $status,
				)
			),
			'aeff_lead_status_' . $lead_id
		);
	}

	/**
	 * Link to a lead's edit form.
	 *
	 * @param string $lead_id Lead id.
	 * @return string
	 */
	public static function edit_url( $lead_id ) {
		return self::url(
			array(
				'view' => 'edit',
				'lead' => $lead_id,
			)
		);
	}

	/**
	 * The form plugin's admin page of a lead's entry, where it has one.
	 *
	 * @param array $row Lead row.
	 * @return string
	 */
	public static function entry_url( array $row ) {
		$entry = (string) $row['entry_id'];
		if ( '' === $entry || ! ctype_digit( $entry ) ) {
			return '';
		}
		if ( 'wpforms' === $row['form_source'] ) {
			return admin_url( 'admin.php?page=wpforms-entries&view=details&entry_id=' . rawurlencode( $entry ) );
		}
		if ( 'gravityforms' === $row['form_source'] && ctype_digit( (string) $row['form_id'] ) ) {
			return admin_url( 'admin.php?page=gf_entries&view=entry&id=' . rawurlencode( $row['form_id'] ) . '&lid=' . rawurlencode( $entry ) );
		}
		return '';
	}

	/**
	 * Notice while lead capture is off and a supported form plugin is
	 * active: on the Plugins screen and the plugin's own screens.
	 */
	public function notice() {
		if ( current_user_can( 'manage_options' ) && AEFF_Leads::install_failed() ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Ad-Efficiency could not create its lead tables in the database, so no leads are recorded. It tries again every hour. Check that the database user may create tables, or ask your host.', 'ad-efficiency' )
			);
		}
		if ( AEFF_Settings::get( 'lead_capture' ) || ! current_user_can( 'manage_options' ) || ! AEFF_Lead_Capture::forms_detected() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'settings_page_' . AEFF_Admin::PAGE, 'settings_page_' . self::PAGE ), true ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html__( 'Ad-Efficiency can record your form submissions as leads (which form, when, the page, the Google Ads click and consent, never what visitors typed) and send generate_lead to Tag Manager. It is off until you turn it on. Update your privacy policy first: the plugin suggests a text for it.', 'ad-efficiency' ),
			esc_url( admin_url( 'options-general.php?page=' . AEFF_Admin::PAGE . '#aeff_lead_capture' ) ),
			esc_html__( 'Lead settings', 'ad-efficiency' )
		);
	}

	/**
	 * Handle a change, then redirect back to the list.
	 */
	public function handle() {
		if ( ! current_user_can( AEFF_Leads::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change leads.', 'ad-efficiency' ), 403 );
		}
		AEFF_Leads::maybe_upgrade();
		// phpcs:disable WordPress.Security.NonceVerification -- Each branch checks its own nonce before it changes anything.
		$action = isset( $_REQUEST['aeff_action'] ) ? sanitize_key( wp_unslash( $_REQUEST['aeff_action'] ) ) : '';
		$bulk   = '';
		foreach ( array( 'action', 'action2' ) as $key ) {
			if ( '' === $bulk && isset( $_REQUEST[ $key ] ) && 0 === strpos( sanitize_key( wp_unslash( $_REQUEST[ $key ] ) ), 'status_' ) ) {
				$bulk = substr( sanitize_key( wp_unslash( $_REQUEST[ $key ] ) ), 7 );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification
		if ( '' !== $bulk ) {
			check_admin_referer( 'bulk-leads' );
			$ids = isset( $_REQUEST['lead'] ) ? array_filter( array_map( 'sanitize_key', (array) wp_unslash( $_REQUEST['lead'] ) ), array( 'AEFF_Leads', 'is_uuid' ) ) : array();
			$this->done( AEFF_Leads::set_status( $ids, $bulk ) );
		}
		if ( 'set_status' === $action ) {
			$lead = isset( $_GET['lead'] ) ? sanitize_key( wp_unslash( $_GET['lead'] ) ) : '';
			check_admin_referer( 'aeff_lead_status_' . $lead );
			$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
			$this->done( AEFF_Leads::set_status( array( $lead ), $status ) );
		}
		if ( 'save_lead' === $action ) {
			$lead = isset( $_POST['lead'] ) ? sanitize_key( wp_unslash( $_POST['lead'] ) ) : '';
			check_admin_referer( 'aeff_save_lead_' . $lead );
			$status   = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
			$value    = AEFF_Leads::parse_value( isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '' );
			$currency = isset( $_POST['currency'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['currency'] ) ) ) : '';
			if ( false === $value || ! preg_match( '/^[A-Z]{3}$/', $currency ) || ! AEFF_Leads::find( $lead ) ) {
				$this->done( 0, 'invalid' );
			}
			$changed  = AEFF_Leads::set_status( array( $lead ), $status );
			$changed += AEFF_Leads::set_value( $lead, $value, $currency ) ? 1 : 0;
			$this->done( $changed );
		}
		if ( 'save_form_values' === $action ) {
			check_admin_referer( 'aeff_save_form_values' );
			$raw    = isset( $_POST['form_value'] ) && is_array( $_POST['form_value'] ) ? map_deep( wp_unslash( $_POST['form_value'] ), 'sanitize_text_field' ) : array();
			$values = AEFF_Leads::form_values();
			foreach ( $raw as $key => $value ) {
				$parsed = AEFF_Leads::parse_value( $value );
				if ( false === $parsed ) {
					$this->done( 0, 'invalid' );
				}
				$values[ (string) $key ] = $parsed;
			}
			AEFF_Leads::save_form_values( $values );
			$this->done( 1 );
		}
	}

	/**
	 * Redirect back to the list with a result.
	 *
	 * @param int    $changed Leads changed.
	 * @param string $error   Error code, or ''.
	 */
	private function done( $changed, $error = '' ) {
		$args = array( 'aeff_changed' => (int) $changed );
		if ( '' !== $error ) {
			$args['aeff_error'] = $error;
		}
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Render the screen.
	 */
	public function render() {
		if ( ! current_user_can( AEFF_Leads::capability() ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only.
		$view    = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$lead    = isset( $_GET['lead'] ) ? sanitize_key( wp_unslash( $_GET['lead'] ) ) : '';
		$changed = isset( $_GET['aeff_changed'] ) ? absint( $_GET['aeff_changed'] ) : null;
		$error   = isset( $_GET['aeff_error'] ) ? sanitize_key( wp_unslash( $_GET['aeff_error'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Ad-Efficiency leads', 'ad-efficiency' ) . '</h1>';
		if ( 'invalid' === $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Nothing was saved: a value must be a number with at most two decimals, and a currency a three letter code.', 'ad-efficiency' ) . '</p></div>';
		} elseif ( null !== $changed ) {
			/* translators: %s: number of leads. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( _n( '%s change saved.', '%s changes saved.', $changed, 'ad-efficiency' ), number_format_i18n( $changed ) ) ) . '</p></div>';
		}
		if ( ! AEFF_Settings::get( 'lead_capture' ) ) {
			echo '<p>' . esc_html__( 'Lead capture is off. Turn it on in Settings, Ad-Efficiency, after you have updated your privacy policy.', 'ad-efficiency' ) . '</p>';
		}
		$row = 'edit' === $view ? AEFF_Leads::find( $lead ) : null;
		if ( $row ) {
			$this->render_edit( $row );
		} else {
			$this->render_list();
		}
		echo '</div>';
	}

	/**
	 * The list, the form values and the connect section.
	 */
	private function render_list() {
		echo '<p>' . esc_html__( 'Each lead is one form submission: which form, when, on which page, whether the visitor came from a Google Ads click, and their consent at that moment. What visitors typed is never stored here; your form plugin keeps it. Set the status of leads that became customers, and Ad-Efficiency can send them to Google Ads as conversions once you approve it there.', 'ad-efficiency' ) . '</p>';
		$table = new AEFF_Leads_Table();
		$table->prepare_items();
		$table->views();
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		$table->display();
		echo '</form>';
		$this->render_form_values();
		$this->render_connect();
	}

	/**
	 * Edit one lead: status, value and currency.
	 *
	 * @param array $row Lead row.
	 */
	private function render_edit( array $row ) {
		echo '<h2>' . esc_html__( 'Edit lead', 'ad-efficiency' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( 'aeff_save_lead_' . $row['lead_id'] );
		echo '<input type="hidden" name="aeff_action" value="save_lead" />';
		echo '<input type="hidden" name="lead" value="' . esc_attr( $row['lead_id'] ) . '" />';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="aeff_lead_status">' . esc_html__( 'Status', 'ad-efficiency' ) . '</label></th><td><select id="aeff_lead_status" name="status">';
		foreach ( AEFF_Leads_Table::status_labels() as $status => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $status ), selected( $row['status'], $status, false ), esc_html( $label ) );
		}
		echo '</select></td></tr>';
		$value = null === $row['lead_value'] || '' === $row['lead_value'] ? '' : number_format( (float) $row['lead_value'], 2, '.', '' );
		echo '<tr><th scope="row"><label for="aeff_lead_value">' . esc_html__( 'Value', 'ad-efficiency' ) . '</label></th><td><input type="text" inputmode="decimal" id="aeff_lead_value" name="value" value="' . esc_attr( $value ) . '" class="small-text" /> ';
		echo '<input type="text" name="currency" value="' . esc_attr( $row['currency'] ) . '" class="small-text" maxlength="3" aria-label="' . esc_attr__( 'Currency', 'ad-efficiency' ) . '" />';
		echo '<p class="description">' . esc_html__( 'Leave the value empty for none. The currency is a three letter code, such as GBP.', 'ad-efficiency' ) . '</p></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Save lead', 'ad-efficiency' ) );
		echo '</form>';
		echo '<p><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to the leads', 'ad-efficiency' ) . '</a></p>';
	}

	/**
	 * The forms that can have a default value: those with leads, and the
	 * Contact Form 7 and WPForms forms of this site.
	 *
	 * @return array "source:form id" => title.
	 */
	public static function known_forms() {
		global $wpdb;
		$forms = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT form_source, form_id, MAX(form_title) AS form_title FROM %i GROUP BY form_source, form_id ORDER BY form_source, form_id LIMIT 200', AEFF_Leads::table() ), ARRAY_A );
		foreach ( (array) $rows as $row ) {
			$forms[ $row['form_source'] . ':' . $row['form_id'] ] = '' !== $row['form_title'] ? $row['form_title'] : $row['form_id'];
		}
		$types = array(
			'cf7'     => 'wpcf7_contact_form',
			'wpforms' => 'wpforms',
		);
		foreach ( $types as $source => $type ) {
			if ( ! in_array( $source, AEFF_Lead_Capture::forms_detected(), true ) ) {
				continue;
			}
			$posts = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);
			foreach ( $posts as $post ) {
				$forms[ $source . ':' . $post->ID ] = get_the_title( $post );
			}
		}
		return $forms;
	}

	/**
	 * Default value per form.
	 */
	private function render_form_values() {
		$forms = self::known_forms();
		echo '<h2>' . esc_html__( 'Default value per form', 'ad-efficiency' ) . '</h2>';
		if ( ! $forms ) {
			echo '<p>' . esc_html__( 'Forms appear here once Contact Form 7 or WPForms is active, or once a form has a lead.', 'ad-efficiency' ) . '</p>';
			return;
		}
		/* translators: %s: currency code. */
		echo '<p>' . esc_html( sprintf( __( 'Optional. A new lead from a form starts with this value (in %s), and generate_lead carries it. Leave empty for none.', 'ad-efficiency' ), AEFF_Leads::currency() ) ) . '</p>';
		echo '<form method="post" action="' . esc_url( self::url() ) . '">';
		wp_nonce_field( 'aeff_save_form_values' );
		echo '<input type="hidden" name="aeff_action" value="save_form_values" />';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Form', 'ad-efficiency' ) . '</th><th>' . esc_html__( 'Default value', 'ad-efficiency' ) . '</th></tr></thead><tbody>';
		$values  = AEFF_Leads::form_values();
		$sources = AEFF_Leads_Table::source_labels();
		foreach ( $forms as $key => $title ) {
			list( $source ) = explode( ':', $key, 2 );
			$value          = isset( $values[ $key ] ) ? number_format( (float) $values[ $key ], 2, '.', '' ) : '';
			printf(
				'<tr><td>%1$s <span class="description">(%2$s)</span></td><td><input type="text" inputmode="decimal" class="small-text" name="form_value[%3$s]" value="%4$s" aria-label="%5$s" /></td></tr>',
				esc_html( $title ),
				esc_html( isset( $sources[ $source ] ) ? $sources[ $source ] : $source ),
				esc_attr( $key ),
				esc_attr( $value ),
				esc_attr__( 'Default value', 'ad-efficiency' )
			);
		}
		echo '</tbody></table>';
		submit_button( __( 'Save default values', 'ad-efficiency' ) );
		echo '</form>';
	}

	/**
	 * The connect section.
	 */
	public function render_connect() {
		$url = add_query_arg( 'wpleads_url', rawurlencode( home_url() ), self::CONNECT_URL ) . '#accounts';
		echo '<hr /><h2>' . esc_html__( 'Connect to Ad-Efficiency', 'ad-efficiency' ) . '</h2>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only says that Disconnect was done.
		if ( isset( $_GET['disconnected'] ) ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Disconnected. The key Ad-Efficiency used no longer works.', 'ad-efficiency' ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Ad-Efficiency can read these leads (never what visitors typed) and, only after you approve each upload there, send the customers among them to Google Ads as conversions. The button opens Ad-Efficiency with this site filled in; this site then asks you to approve the connection. If you do, this plugin makes a key for this site only. The key works only for this plugin\'s own routes (/wp-json/ad-efficiency/v1): it cannot log in, install or remove plugins or themes, manage users, change WordPress settings or reach any other part of WordPress. Through those routes Ad-Efficiency reads these leads and writes back the result of each upload. Only if you turn on Product content or Pages in Settings > Ad-Efficiency can it also read and change the content of your products, make new draft pages and change the pages it made, each only after you approve the change there. It needs HTTPS.', 'ad-efficiency' ) . '</p>';
		$c = AEFF_Connection::get();
		if ( null !== $c ) {
			$user = get_userdata( (int) $c['user_id'] );
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: date and time, 2: user login */
						__( 'Connected on %1$s, approved by %2$s.', 'ad-efficiency' ),
						wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), isset( $c['created'] ) ? (int) $c['created'] : time() ),
						$user ? $user->user_login : '?'
					)
				)
			);
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( AEFF_Connection::DISCONNECT );
			echo '<input type="hidden" name="action" value="' . esc_attr( AEFF_Connection::DISCONNECT ) . '" />';
			submit_button( __( 'Disconnect', 'ad-efficiency' ), 'secondary', 'submit', false );
			echo '</form>';
			return;
		}
		// rel is "noopener" only: Ad-Efficiency fills this site in only when the
		// browser tells it the visit comes from this site (the referrer, which
		// WordPress admin pages send as the site's origin and nothing more).
		printf(
			'<p><a class="button button-secondary" href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a></p>',
			esc_url( $url ),
			esc_html__( 'Connect to Ad-Efficiency', 'ad-efficiency' ),
			esc_html__( '(opens in a new tab)', 'ad-efficiency' )
		);
	}
}
