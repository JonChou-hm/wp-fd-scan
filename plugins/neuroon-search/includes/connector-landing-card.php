<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Neuroon_Landing_Card {
	const PENDING_OPTION = 'neuroon_connector_onboarding_pending';

	const TRACKING_PROMPT_DISMISSED_OPTION = 'neuroon_tracking_prompt_dismissed';

	const DISMISS_TRACKING_ACTION = 'neuroon_dismiss_tracking_prompt';

	public static function should_render() {
		return neuroon_connector_has_connect_block()
			&& (bool) get_option( 'neuroon_verified', false )
			&& (bool) get_option( self::PENDING_OPTION, false )
			&& ! get_option( 'neuroon_wizard_completed', false );
	}

	public static function catalogue_step_requested() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation to the catalogue step
		return isset( $_GET['neuroon_wizard'] ) && 'catalogue' === sanitize_key( wp_unslash( $_GET['neuroon_wizard'] ) );
	}

	public static function catalogue_start_step() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation to the wizard step
		$paso = isset( $_GET['neuroon_wizard_paso'] ) ? absint( wp_unslash( $_GET['neuroon_wizard_paso'] ) ) : 3;

		return in_array( $paso, array( 3, 4, 5 ), true ) ? $paso : 3;
	}

	public static function activated_within_a_week() {
		$activated_at = get_option( 'neuroon_activated_at', '' );
		if ( empty( $activated_at ) ) {
			return false;
		}

		$activated_time = strtotime( $activated_at );
		if ( false === $activated_time ) {
			return false;
		}

		return $activated_time >= time() - ( 7 * DAY_IN_SECONDS );
	}

	public static function html() {
		$host     = (string) wp_parse_url( get_site_url(), PHP_URL_HOST );
		/* translators: %s: store domain */
		$headline = sprintf( __( 'Connected to Neuroon · %s', 'neuroon-search' ), $host );
		$state    = self::gem_state();

		$card = '<div class="neuroon-card-v2 neuroon-mb-md"><div class="neuroon-card-v2-body">'
			. '<p class="neuroon-mt-0">✓ ' . esc_html( $headline ) . '</p>';

		if ( 'inactive' === $state ) {
			return $card . self::activate_block() . '</div></div>';
		}

		$progress = self::progress();

		if ( 'active' === $state && in_array( $progress['missing'], array( '', 'sending' ), true ) ) {
			return $card . self::ready_markup( $progress ) . '</div></div>';
		}

		if ( 'active' === $state ) {
			$card .= '<p><strong>' . esc_html__( 'Search', 'neuroon-search' ) . '</strong> · ' . esc_html( self::plan_name() ) . '</p>';
		}

		return $card . self::next_step_markup( $progress ) . '</div></div>';
	}

	private static function ready_markup( array $progress ) {
		$plan  = self::gem_plan();
		$parts = array( '<strong>' . esc_html__( 'Search', 'neuroon-search' ) . '</strong>' );

		if ( '' !== $plan ) {
			$parts[] = esc_html( $plan );
		}

		$parts[] = esc_html( _x( 'Active', 'Search status shown when every setup step is done', 'neuroon-search' ) );

		if ( ! get_option( 'neuroon_tracking_consent', false ) ) {
			$parts[] = '<a class="neuroon-tracking-off-link" href="' . esc_url( neuroon_tracking_settings_url() ) . '">' . esc_html__( 'Sales tracking off', 'neuroon-search' ) . '</a>';
		}

		$line = self::sent_line( $progress['sent'] );

		if ( 'sending' === $progress['missing'] ) {
			if ( $progress['resend'] > 0 ) {
				$line .= self::sending_line( $progress['resend'], true );
			}
			if ( $progress['new'] > 0 ) {
				$line .= self::sending_line( $progress['new'], false );
			}
		}

		return '<p>' . implode( ' · ', $parts ) . '</p>' . $line;
	}

	private static function sending_line( $pending, $resend ) {
		$count = number_format_i18n( (int) $pending );

		if ( $resend ) {
			return '<p class="description">' . esc_html( sprintf(
				/* translators: %s: number of products Neuroon is updating, already sent before */
				_n( 'Updating %s product', 'Updating %s products', (int) $pending, 'neuroon-search' ),
				$count
			) ) . '</p>';
		}

		return '<p class="description">' . esc_html( sprintf(
			/* translators: %s: number of products Neuroon is sending for the first time */
			_n( 'Sending %s product', 'Sending %s products', (int) $pending, 'neuroon-search' ),
			$count
		) ) . '</p>';
	}

	private static function sent_line( $synced ) {
		return '<p class="description">' . esc_html( sprintf(
			/* translators: %d: number of products sent to Neuroon */
			_n( '%d product sent to Neuroon.', '%d products sent to Neuroon.', (int) $synced, 'neuroon-search' ),
			$synced
		) ) . '</p>';
	}

	private static function progress() {
		require_once NEUROON_PLUGIN_DIR . 'includes/class-neuroon-sync-stats.php';

		$stats   = Neuroon_Sync_Stats::get_sync_stats();
		$missing = self::first_missing_step( $stats );
		$queued_again = 'sending' === $missing ? (int) $stats['queued_ever_sent'] : 0;
		$first_time   = 'sending' === $missing ? max( 0, (int) $stats['queued'] - (int) $stats['queued_ever_sent'] ) + Neuroon_Sync_Stats::count_untracked_syncable() : 0;

		return self::progress_of( $missing, (int) $stats['sent'], $first_time, $queued_again );
	}

	private static function progress_of( $missing, $sent, $new, $resend ) {
		return array( 'missing' => $missing, 'sent' => $sent, 'new' => $new, 'resend' => $resend );
	}

	public static function shows_first_send_welcome( array $stats, $total_products, $send_blocked ) {
		return (int) $total_products > 0 && 0 === (int) $stats['ever_sent'] && 0 === (int) $stats['syncing'] && ! $send_blocked;
	}

	private static function first_missing_step( array $stats ) {
		$missing = '';

		if ( 0 === (int) $stats['ever_sent'] ) {
			$missing = 'catalogue';
		} elseif ( ! get_option( 'neuroon_autosync_enabled', true ) ) {
			$missing = 'autosync';
		} elseif ( (int) $stats['queued'] > 0 || Neuroon_Sync_Stats::count_untracked_syncable() > 0 ) {
			$missing = 'sending';
		} elseif ( ! get_option( 'neuroon_tracking_consent', false ) && ! get_option( self::TRACKING_PROMPT_DISMISSED_OPTION, false ) ) {
			$missing = 'tracking';
		}

		return $missing;
	}

	private static function next_step_markup( array $progress ) {
		$admin_url = admin_url( 'admin.php' );
		$settings  = add_query_arg( array( 'page' => 'neuroon-search', 'tab' => 'config' ), $admin_url );

		switch ( $progress['missing'] ) {
			case 'catalogue':
				$start  = add_query_arg( array( 'page' => 'neuroon-search', 'neuroon_wizard' => 'catalogue' ), $admin_url );
				$markup = '<p>' . esc_html__( 'Step 1 of 3: send your catalogue', 'neuroon-search' ) . '</p>'
					. '<p class="description">' . esc_html__( 'Neuroon Search needs each product’s name, description, price, stock, image, link, category and rating. You can choose the fields in Settings.', 'neuroon-search' ) . '</p>'
					. '<div class="neuroon-card-actions"><a class="neuroon-btn-v2 neuroon-btn-v2--primary" href="' . esc_url( $start ) . '">' . esc_html__( 'Start', 'neuroon-search' ) . '</a></div>';
				break;

			case 'autosync':
				$markup = '<p>' . esc_html__( 'Step 2 of 3: turn on automatic sending', 'neuroon-search' ) . '</p>'
					. '<div class="neuroon-card-actions"><a class="neuroon-btn-v2 neuroon-btn-v2--primary" href="' . esc_url( $settings . '#neuroon-autosync-settings' ) . '">' . esc_html__( 'Open automatic sending settings', 'neuroon-search' ) . '</a></div>';
				break;

			case 'tracking':
				$markup = '<p>' . esc_html__( 'Step 3 of 3: turn on sales tracking', 'neuroon-search' ) . '</p>'
					. '<p class="description">' . esc_html__( 'Until it is on, Neuroon cannot tell which sales came from search, so no sale is attributed.', 'neuroon-search' ) . '</p>'
					. '<div class="neuroon-card-actions"><a class="neuroon-btn-v2 neuroon-btn-v2--primary" href="' . esc_url( neuroon_tracking_settings_url() ) . '">' . esc_html__( 'Open Privacy & Tracking settings', 'neuroon-search' ) . '</a>'
					. self::dismiss_tracking_form() . '</div>';
				break;

			default:
				$markup = self::sent_line( $progress['sent'] );
		}

		return $markup;
	}

	private static function dismiss_tracking_form() {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="neuroon-card-actions__form">'
			. '<input type="hidden" name="action" value="' . esc_attr( self::DISMISS_TRACKING_ACTION ) . '">'
			. wp_nonce_field( self::DISMISS_TRACKING_ACTION, '_neuroon_nonce', true, false )
			. '<button type="submit" class="neuroon-btn-v2 neuroon-btn-v2--secondary neuroon-btn-v2--sm">' . esc_html__( 'No, thanks', 'neuroon-search' ) . '</button>'
			. '</form>';
	}

	public static function handle_dismiss_tracking_prompt() {
		check_admin_referer( self::DISMISS_TRACKING_ACTION, '_neuroon_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'neuroon-search' ), 403 );
		}

		update_option( self::TRACKING_PROMPT_DISMISSED_OPTION, 1 );

		wp_safe_redirect( add_query_arg( array( 'page' => 'neuroon-search' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function gem_manager_loaded() {
		if ( ! class_exists( 'Neuroon_Product_Sync_Manager' ) ) {
			require_once NEUROON_PLUGIN_DIR . 'includes/product-sync-manager.php';
		}

		return class_exists( 'Neuroon_Product_Sync_Manager' );
	}

	private static function gem_state() {
		return self::gem_manager_loaded() ? Neuroon_Product_Sync_Manager::gem_state() : 'unknown';
	}

	private static function gem_plan() {
		return self::gem_manager_loaded() ? Neuroon_Product_Sync_Manager::gem_plan_name() : '';
	}

	public static function lacks_gem() {
		return self::gem_manager_loaded() && Neuroon_Product_Sync_Manager::store_lacks_gem();
	}

	public static function allowed_html() {
		$allowed                = wp_kses_allowed_html( 'post' );
		$allowed['form']        = array( 'method' => true, 'action' => true, 'class' => true );
		$allowed['input']       = array( 'type' => true, 'name' => true, 'value' => true, 'id' => true );
		$allowed['button']      = array( 'type' => true, 'class' => true );

		return $allowed;
	}

	public static function top_block() {
		if ( (bool) get_option( 'neuroon_verified', false ) || self::should_render() || self::lacks_gem() ) {
			return self::html();
		}

		return '';
	}

	public static function not_active_notice() {
		return '<p><strong>' . esc_html__( 'Search', 'neuroon-search' ) . '</strong> · ' . esc_html__( 'Not active on this store yet', 'neuroon-search' ) . '</p>';
	}

	public static function activate_block() {
		return self::not_active_notice()
			. '<a class="neuroon-btn-v2 neuroon-btn-v2--primary" href="' . esc_url( self::activation_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Activate', 'neuroon-search' ) . '</a>';
	}

	private static function plan_name() {
		$plan = self::gem_plan();

		return '' === $plan ? _x( 'Connected', 'Search status shown when the plan name is not known', 'neuroon-search' ) : $plan;
	}

	private static function activation_url() {
		return add_query_arg(
			array( 'shopId' => (string) get_option( 'neuroon_shop_id', '' ) ),
			neuroon_panel_url( '/dashboard/gems/search', neuroon_get_api_url() )
		);
	}
}
