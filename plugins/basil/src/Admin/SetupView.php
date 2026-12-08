<?php
/**
 * Server-rendered guided setup view.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\Admin;

use BasilCache\Lifecycle\DropinService;
use BasilCache\Lifecycle\SetupService;
use BasilCache\Lifecycle\WpConfigService;
use BasilCache\PageCache\InvalidationService;

/**
 * Escapes and renders setup results, environment state, and the enable form.
 */
final class SetupView {

	/**
	 * Notice persistence boundary.
	 *
	 * @var NoticeController
	 */
	private readonly NoticeController $notices;

	/**
	 * Create the setup view with an optional shared notice controller.
	 *
	 * @param NoticeController|null $notices Persistent notice boundary.
	 */
	public function __construct( ?NoticeController $notices = null ) {
		$this->notices = $notices ?? new NoticeController();
	}

	/**
	 * Render the dashboard's compact operational summary.
	 *
	 * @param array<string, mixed> $state Current environment state.
	 * @phpstan-param array{
	 *     config: string, dropin: string, cache_ready: bool,
	 *     statistics_available: bool, cache_entries: int, cache_bytes: int,
	 *     next_cleanup: int|null, conflicts: list<string>,
	 *     object_cache: bool, multisite: bool
	 * } $state
	 */
	public function render_overview( array $state ): void {
		print '<h2>' . esc_html__( 'Cache status', 'basil' ) . '</h2>';
		print '<table class="widefat striped"><tbody>';
		$this->status_row(
			__( 'Page cache', 'basil' ),
			$this->runtime_status( $state )
		);
		$this->status_row(
			__( 'WP_CACHE', 'basil' ),
			$this->config_label( $state['config'] )
		);
		$this->status_row(
			__( 'advanced-cache.php', 'basil' ),
			$this->dropin_label( $state['dropin'] )
		);
		$this->status_row(
			__( 'Cache storage', 'basil' ),
			$state['cache_ready']
				? __( 'Ready', 'basil' )
				: __( 'Unavailable', 'basil' )
		);
		$this->status_row(
			__( 'Cached pages', 'basil' ),
			$state['statistics_available']
				? number_format_i18n( $state['cache_entries'] )
				: __( 'Unavailable', 'basil' )
		);
		$this->status_row(
			__( 'Cache size', 'basil' ),
			$this->cache_size_label(
				$state['statistics_available'],
				$state['cache_bytes']
			)
		);
		$this->status_row(
			__( 'Next cleanup', 'basil' ),
			$this->next_cleanup_label( $state['next_cleanup'] )
		);
		print '</tbody></table>';
	}

	/**
	 * Render configuration and conflict notices.
	 *
	 * @param array<string, mixed> $state Current environment state.
	 * @phpstan-param array{
	 *     config: string, dropin: string, cache_ready: bool,
	 *     statistics_available: bool, cache_entries: int, cache_bytes: int,
	 *     next_cleanup: int|null, conflicts: list<string>,
	 *     object_cache: bool, multisite: bool
	 * } $state
	 */
	public function render_state( array $state ): void {
		if ( $state['multisite'] ) {
			$this->notice(
				'error',
				__(
					'Basil version 1 does not support multisite. Page caching remains disabled.',
					'basil'
				)
			);
		}

		$this->render_config_state( $state['config'] );
		$this->render_dropin_state( $state['dropin'] );

		if ( array() !== $state['conflicts'] ) {
			print '<div class="notice notice-warning is-dismissible"><p>';
			print esc_html__(
				'These active plugins may also provide full-page caching.',
				'basil'
			);
			print ' ' . esc_html__( 'Basil will not change them:', 'basil' );
			print '</p><ul class="ul-disc">';
			foreach ( $state['conflicts'] as $name ) {
				print '<li>' . esc_html( $name ) . '</li>';
			}
			print '</ul></div>';
		}

		if ( $state['object_cache'] ) {
			$message = __( 'An object-cache.php drop-in is installed.', 'basil' )
				. ' '
				. __(
					'Object caching is compatible with Basil and will not be changed.',
					'basil'
				);
			$this->notice( 'info', $message );
		}

		if ( $state['cache_ready'] && DropinService::STATUS_CURRENT === $state['dropin'] ) {
			$this->notice(
				'success',
				__( 'Basil page caching is configured.', 'basil' ),
				NoticeController::NOTICE_CONFIGURED
			);
		}
	}

	/**
	 * Render the protected repair control only for stale Basil config markers.
	 *
	 * @param array<string, mixed> $state      Current environment state.
	 * @param string               $action_url Escaped later as the form target.
	 */
	public function render_config_repair_form( array $state, string $action_url ): void {
		if ( $state['multisite'] || WpConfigService::STATUS_CORRUPT !== $state['config'] ) {
			return;
		}

		print '<h2>' . esc_html__( 'Configuration repair', 'basil' ) . '</h2>';
		print '<p>';
		print esc_html__(
			'Basil will remove only exact Basil blocks and Basil marker comments.',
			'basil'
		);
		print ' ';
		print esc_html__(
			'Other WP_CACHE declarations and plugin configuration will be preserved.',
			'basil'
		);
		print '</p>';
		print '<form method="post" action="' . esc_url( $action_url ) . '">';
		print '<input type="hidden" name="basil_cache_action" value="repair_config">';
		wp_nonce_field( 'basil_cache_manage', 'basil_cache_nonce' );
		submit_button( __( 'Repair Basil Configuration', 'basil' ), 'primary', 'submit', false );
		print '</form>';
	}

	/**
	 * Render the protected one-click all-pages Lite setup.
	 *
	 * @param array<string, mixed> $state       Current environment state.
	 * @param bool                 $already_on  Whether the exact Lite site rule is enabled.
	 * @param string               $action_url  Escaped later as the form target.
	 */
	public function render_quick_start_form(
		array $state,
		bool $already_on,
		string $action_url
	): void {
		$config_safe = in_array(
			$state['config'],
			array(
				WpConfigService::STATUS_MISSING,
				WpConfigService::STATUS_TRUE,
				WpConfigService::STATUS_OWNED,
			),
			true
		);
		$dropin_safe = in_array(
			$state['dropin'],
			array(
				DropinService::STATUS_MISSING,
				DropinService::STATUS_CURRENT,
				DropinService::STATUS_OUTDATED,
			),
			true
		);
		if ( $state['multisite'] || ! $config_safe || ! $dropin_safe || $already_on ) {
			return;
		}

		print '<h2>' . esc_html__( 'Quick start', 'basil' ) . '</h2>';
		print '<p>';
		print esc_html__(
			'Enable Basil and cache every otherwise eligible page with the Lite profile.',
			'basil'
		);
		print '</p>';
		print '<form method="post" action="' . esc_url( $action_url ) . '">';
		print '<input type="hidden" name="basil_cache_action" value="enable_all_lite">';
		wp_nonce_field( 'basil_cache_manage', 'basil_cache_nonce' );
		submit_button( __( 'Enable Cache on All Pages', 'basil' ), 'primary', 'submit', false );
		print '</form>';
	}

	/**
	 * Render the enable control only when automated setup is safe to attempt.
	 *
	 * @param array<string, mixed> $state      Current environment state.
	 * @param string               $action_url Escaped later as the form target.
	 * @phpstan-param array{
	 *     config: string, dropin: string, cache_ready: bool,
	 *     statistics_available: bool, cache_entries: int, cache_bytes: int,
	 *     next_cleanup: int|null, conflicts: list<string>,
	 *     object_cache: bool, multisite: bool
	 * } $state
	 */
	public function render_enable_form( array $state, string $action_url ): void {
		$config_safe = in_array(
			$state['config'],
			array(
				WpConfigService::STATUS_MISSING,
				WpConfigService::STATUS_TRUE,
				WpConfigService::STATUS_OWNED,
			),
			true
		);
		$dropin_safe = in_array(
			$state['dropin'],
			array(
				DropinService::STATUS_MISSING,
				DropinService::STATUS_CURRENT,
				DropinService::STATUS_OUTDATED,
			),
			true
		);
		if (
			$state['multisite']
			|| ! $config_safe
			|| ! $dropin_safe
			|| ( $state['cache_ready'] && DropinService::STATUS_CURRENT === $state['dropin'] )
		) {
			return;
		}

		print '<h2>' . esc_html__( 'Page cache setup', 'basil' ) . '</h2>';
		print '<p>';
		print esc_html__( 'Basil will create its owned cache directory and drop-in.', 'basil' );
		print ' ';
		print esc_html__(
			'It adds a guarded WP_CACHE block only when the constant is absent.',
			'basil'
		);
		print '</p>';
		print '<form method="post" action="' . esc_url( $action_url ) . '">';
		print '<input type="hidden" name="basil_cache_action" value="enable">';
		wp_nonce_field( 'basil_cache_manage', 'basil_cache_nonce' );
		submit_button( __( 'Enable Page Cache', 'basil' ), 'primary', 'submit', false );
		print '</form>';
	}

	/**
	 * Render protected full and same-site URL purge controls when cache is ready.
	 *
	 * @param array<string, mixed> $state      Current environment state.
	 * @param string               $action_url Escaped later as the form target.
	 * @phpstan-param array{
	 *     config: string, dropin: string, cache_ready: bool,
	 *     statistics_available: bool, cache_entries: int, cache_bytes: int,
	 *     next_cleanup: int|null, conflicts: list<string>,
	 *     object_cache: bool, multisite: bool
	 * } $state
	 */
	public function render_purge_forms( array $state, string $action_url ): void {
		if (
			$state['multisite']
			|| ! $state['cache_ready']
			|| DropinService::STATUS_CURRENT !== $state['dropin']
		) {
			return;
		}

		print '<h2>' . esc_html__( 'Purge cache', 'basil' ) . '</h2>';
		print '<form method="post" action="' . esc_url( $action_url ) . '">';
		print '<input type="hidden" name="basil_cache_action" value="purge_all">';
		wp_nonce_field( 'basil_cache_manage', 'basil_cache_nonce' );
		submit_button( __( 'Purge All', 'basil' ), 'secondary', 'submit', false );
		print '</form>';

		print '<form method="post" action="' . esc_url( $action_url ) . '">';
		print '<input type="hidden" name="basil_cache_action" value="purge_url">';
		wp_nonce_field( 'basil_cache_manage', 'basil_cache_nonce' );
		print '<p><label for="basil-cache-purge-url">';
		print esc_html__( 'Absolute same-site URL', 'basil' );
		print '</label></p>';
		print '<input class="regular-text code" id="basil-cache-purge-url" ';
		print 'name="basil_cache_url" type="url" required value="';
		print esc_attr( home_url( '/' ) ) . '"> ';
		submit_button( __( 'Purge URL', 'basil' ), 'secondary', 'submit', false );
		print '</form>';
	}

	/**
	 * Render the result of a setup attempt.
	 *
	 * @param string $result Stable setup result code.
	 */
	public function render_result( string $result ): void {
		$messages = array(
			WpConfigService::REPAIR_REPAIRED         => array(
				'success',
				__(
					'Stale Basil markers were removed. Other wp-config.php content was preserved.',
					'basil'
				),
			),
			WpConfigService::REPAIR_NOT_NEEDED       => array(
				'info',
				__( 'The Basil configuration no longer needs repair.', 'basil' ),
			),
			WpConfigService::REPAIR_FAILED           => array(
				'error',
				__(
					'Basil could not safely repair wp-config.php and left it unchanged.',
					'basil'
				),
			),
			SetupController::RESULT_ALL_LITE_ENABLED => array(
				'success',
				__( 'Lite caching is enabled for all otherwise eligible pages.', 'basil' ),
			),
			SetupController::RESULT_ALL_LITE_FAILED  => array(
				'error',
				__( 'Basil could not create the all-pages Lite rule.', 'basil' ),
			),
			SetupService::RESULT_ENABLED             => array(
				'success',
				__( 'Basil page caching was enabled and verified.', 'basil' ),
			),
			SetupService::RESULT_MULTISITE           => array(
				'error',
				__( 'Basil version 1 cannot enable page caching on multisite.', 'basil' ),
			),
			SetupService::RESULT_INVALID_ORIGIN      => array(
				'error',
				__( 'The configured site URL is not safe for cache-key generation.', 'basil' ),
			),
			SetupService::RESULT_CACHE_UNAVAILABLE   => array(
				'error',
				__( 'Basil could not create or verify its owned cache directory.', 'basil' ),
			),
			SetupService::RESULT_CONFIG_FALSE        => array(
				'error',
				__( 'WP_CACHE is already defined as false. Basil left it unchanged.', 'basil' ),
			),
			SetupService::RESULT_CONFIG_DYNAMIC      => array(
				'error',
				__( 'WP_CACHE is dynamically defined. Basil left it unchanged.', 'basil' ),
			),
			SetupService::RESULT_CONFIG_CORRUPT      => array(
				'error',
				__( 'The Basil markers in wp-config.php are incomplete or changed.', 'basil' ),
			),
			SetupService::RESULT_CONFIG_UNAVAILABLE  => array(
				'error',
				__(
					'Basil could not update wp-config.php through the WordPress Filesystem API.',
					'basil'
				),
			),
			SetupService::RESULT_DROPIN_FOREIGN      => array(
				'error',
				__( 'A foreign advanced-cache.php file was preserved.', 'basil' ),
			),
			SetupService::RESULT_DROPIN_ERROR        => array(
				'error',
				__( 'The existing advanced-cache.php file could not be validated.', 'basil' ),
			),
			SetupService::RESULT_INSTALL_FAILED      => array(
				'error',
				__( 'Setup could not be completed.', 'basil' )
					. ' '
					. __( 'Basil rolled back new artifacts where possible.', 'basil' ),
			),
			InvalidationService::RESULT_PURGED       => array(
				'success',
				__( 'The requested Basil cache entries were purged.', 'basil' ),
			),
			InvalidationService::RESULT_INVALID_URL  => array(
				'error',
				__( 'Enter a valid absolute URL without a query string or fragment.', 'basil' ),
			),
			InvalidationService::RESULT_FOREIGN_URL  => array(
				'error',
				__( 'Basil can purge URLs only from this WordPress site.', 'basil' ),
			),
			InvalidationService::RESULT_UNAVAILABLE  => array(
				'error',
				__( 'The owned Basil cache is unavailable for purging.', 'basil' ),
			),
		);

		$message = $messages[ $result ] ?? $messages[ SetupService::RESULT_INSTALL_FAILED ];
		$this->notice( $message[0], $message[1] );
	}

	/**
	 * Return a plain operational state label.
	 *
	 * @param array<string, mixed> $state Current environment state.
	 * @phpstan-param array{
	 *     config: string, dropin: string, cache_ready: bool,
	 *     statistics_available: bool, cache_entries: int, cache_bytes: int,
	 *     next_cleanup: int|null, conflicts: list<string>,
	 *     object_cache: bool, multisite: bool
	 * } $state
	 */
	private function runtime_status( array $state ): string {
		if ( $state['multisite'] ) {
			return __( 'Unsupported on multisite', 'basil' );
		}

		$config_enabled = in_array(
			$state['config'],
			array( WpConfigService::STATUS_TRUE, WpConfigService::STATUS_OWNED ),
			true
		);
		if (
			$config_enabled
			&& DropinService::STATUS_CURRENT === $state['dropin']
			&& $state['cache_ready']
		) {
			return __( 'Enabled', 'basil' );
		}

		$owned_footprint = in_array(
			$state['config'],
			array( WpConfigService::STATUS_OWNED, WpConfigService::STATUS_CORRUPT ),
			true
		)
			|| in_array(
				$state['dropin'],
				array( DropinService::STATUS_CURRENT, DropinService::STATUS_OUTDATED ),
				true
			);

		return $owned_footprint
			? __( 'Needs attention', 'basil' )
			: __( 'Not enabled', 'basil' );
	}

	/**
	 * Translate a configuration status into a compact table value.
	 *
	 * @param string $status Configuration status.
	 */
	private function config_label( string $status ): string {
		return match ( $status ) {
			WpConfigService::STATUS_OWNED => __( 'Enabled by Basil', 'basil' ),
			WpConfigService::STATUS_TRUE => __( 'Enabled outside Basil', 'basil' ),
			WpConfigService::STATUS_FALSE => __( 'Defined as false', 'basil' ),
			WpConfigService::STATUS_DYNAMIC => __( 'Dynamically defined', 'basil' ),
			WpConfigService::STATUS_MISSING => __( 'Not defined', 'basil' ),
			WpConfigService::STATUS_CORRUPT => __( 'Needs repair', 'basil' ),
			default => __( 'Unavailable', 'basil' ),
		};
	}

	/**
	 * Translate a drop-in status into a compact table value.
	 *
	 * @param string $status Drop-in status.
	 */
	private function dropin_label( string $status ): string {
		return match ( $status ) {
			DropinService::STATUS_CURRENT => __( 'Current Basil version', 'basil' ),
			DropinService::STATUS_OUTDATED => __( 'Basil update required', 'basil' ),
			DropinService::STATUS_FOREIGN => __( 'Owned by another plugin', 'basil' ),
			DropinService::STATUS_MISSING => __( 'Not installed', 'basil' ),
			default => __( 'Unavailable', 'basil' ),
		};
	}

	/**
	 * Format the next maintenance event in the site's configured timezone.
	 *
	 * @param int|null $timestamp Scheduled Unix timestamp or null.
	 */
	private function next_cleanup_label( ?int $timestamp ): string {
		if ( null === $timestamp || 0 >= $timestamp ) {
			return __( 'Not scheduled', 'basil' );
		}

		$date_format = get_option( 'date_format', 'F j, Y' );
		$time_format = get_option( 'time_format', 'g:i a' );
		$date_format = is_string( $date_format ) ? $date_format : 'F j, Y';
		$time_format = is_string( $time_format ) ? $time_format : 'g:i a';

		$formatted = wp_date( $date_format . ' ' . $time_format, $timestamp );

		if ( ! is_string( $formatted ) ) {
			return __( 'Unavailable', 'basil' );
		}

		return sprintf(
			/* translators: 1: Scheduled date and time. 2: WordPress timezone. */
			__( '%1$s (%2$s)', 'basil' ),
			$formatted,
			wp_timezone_string()
		);
	}

	/**
	 * Format a byte total while handling a failed WordPress conversion.
	 *
	 * @param bool $available Whether statistics were read completely.
	 * @param int  $bytes     Validated active-cache byte total.
	 */
	private function cache_size_label( bool $available, int $bytes ): string {
		if ( ! $available ) {
			return __( 'Unavailable', 'basil' );
		}

		$formatted = size_format( $bytes, 2 );

		return is_string( $formatted )
			? $formatted
			: __( 'Unavailable', 'basil' );
	}

	/**
	 * Render one escaped dashboard summary row.
	 *
	 * @param string $label Translated row heading.
	 * @param string $value Translated or formatted row value.
	 */
	private function status_row( string $label, string $value ): void {
		print '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		print esc_html( $value );
		print '</td></tr>';
	}

	/**
	 * Explain the detected WP_CACHE state, including pre-existing definitions.
	 *
	 * @param string $status Configuration status.
	 */
	private function render_config_state( string $status ): void {
		if ( WpConfigService::STATUS_TRUE === $status ) {
			$message = __( 'WP_CACHE is already defined as true outside Basil.', 'basil' )
				. ' '
				. __(
					'Basil will preserve it when the plugin is disabled or removed.',
					'basil'
				);
			$this->notice( 'warning', $message );

			return;
		}

		if ( WpConfigService::STATUS_FALSE === $status ) {
			$this->manual_config_notice(
				__(
					'WP_CACHE is false, so Basil cannot enable page caching automatically.',
					'basil'
				)
			);

			return;
		}

		if ( WpConfigService::STATUS_DYNAMIC === $status ) {
			$this->manual_config_notice(
				__(
					'WP_CACHE is dynamic, so Basil cannot determine or change its value safely.',
					'basil'
				)
			);

			return;
		}

		if ( WpConfigService::STATUS_CORRUPT === $status ) {
			$this->notice(
				'error',
				__( 'Basil found stale or incomplete markers in wp-config.php.', 'basil' )
					. ' '
					. __( 'Use the safe repair action below to continue.', 'basil' )
			);
		}

		if ( WpConfigService::STATUS_UNAVAILABLE === $status ) {
			$this->notice(
				'error',
				__( 'Basil could not locate or read wp-config.php safely.', 'basil' )
			);
		}
	}

	/**
	 * Explain the detected advanced-cache.php state.
	 *
	 * @param string $status Drop-in status.
	 */
	private function render_dropin_state( string $status ): void {
		if ( DropinService::STATUS_FOREIGN === $status ) {
			$this->notice(
				'error',
				__(
					'A non-Basil advanced-cache.php exists. Basil will not overwrite it.',
					'basil'
				)
			);
		}

		if ( DropinService::STATUS_OUTDATED === $status ) {
			$this->notice(
				'warning',
				__(
					'Basil owns advanced-cache.php, but the file needs a safe update.',
					'basil'
				)
			);
		}

		if ( DropinService::STATUS_ERROR === $status ) {
			$this->notice(
				'error',
				__( 'Basil could not read or validate advanced-cache.php.', 'basil' )
			);
		}
	}

	/**
	 * Render exact manual guidance for an existing unsafe WP_CACHE definition.
	 *
	 * @param string $reason State-specific explanation.
	 */
	private function manual_config_notice( string $reason ): void {
		print '<div class="notice notice-error is-dismissible"><p>';
		print esc_html( $reason ) . '</p><p>';
		print esc_html__( 'Review the existing declaration in wp-config.php.', 'basil' );
		print ' ';
		print esc_html__(
			'It must resolve to this value before wp-settings.php is loaded:',
			'basil'
		);
		print '</p><p><code>' . esc_html( "define( 'WP_CACHE', true );" ) . '</code></p></div>';
	}

	/**
	 * Print one escaped WordPress notice.
	 *
	 * @param string      $type      WordPress notice type.
	 * @param string      $message   Already translated plain text.
	 * @param string|null $notice_id Stable persistent notice identifier, if any.
	 */
	private function notice( string $type, string $message, ?string $notice_id = null ): void {
		if ( null !== $notice_id && $this->notices->is_dismissed( $notice_id ) ) {
			return;
		}

		$allowed = array( 'error', 'info', 'success', 'warning' );
		$type    = in_array( $type, $allowed, true ) ? $type : 'info';
		$class   = 'notice notice-' . $type . ' is-dismissible';

		print '<div class="' . esc_attr( $class ) . '"';
		if ( null !== $notice_id ) {
			print ' data-basil-cache-notice="' . esc_attr( $notice_id ) . '"';
		}
		print '><p>';
		print esc_html( $message );
		print '</p></div>';
	}
}
