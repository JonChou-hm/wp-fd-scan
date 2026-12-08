<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Activity_Context_Renderer {

	const CLAVES_INTERNAS = array( 'mensaje_autogenerado' );

	public static function render( $event_type, $event_level, $context ) {
		if ( is_string( $context ) ) {
			$decoded = json_decode( $context, true );
			$context = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $context ) || empty( $context ) ) {
			return '';
		}

		switch ( $event_type ) {
			case 'sync_started':
				return self::render_sync_started( $context );
			case 'sync_completed':
				return self::render_sync_completed( $context );
			case 'sync_failed':
				return self::render_sync_failed( $context );
			case 'sync_batch':
				return self::render_sync_batch( $context );
			case 'config_changed':
				return self::render_config_changed( $context );
			case 'drift_detected':
				return self::render_drift_detected( $context );
			case 'drift_resolved':
				return self::render_drift_resolved( $context );
			case 'autosync_run':
				return self::render_autosync_run( $context );
			case 'autosync_skipped':
				return self::render_autosync_skipped( $context );
			case 'api_error':
				return self::render_api_error( $context );
			case 'rate_limited':
				return self::render_rate_limited( $context );
			case 'widget_updated':
				return self::render_widget_updated( $context );
			case 'plugin_activated':
			case 'plugin_deactivated':
				return self::render_plugin_lifecycle( $context );
			case 'key_verified':
			case 'key_disconnected':
				return self::render_key_event( $context );
			case 'conversion_tracked':
				return self::render_conversion_tracked( $context );
			case 'conversion_failed':
				return self::render_conversion_failed( $context );
		}

		return self::render_fallback( $context );
	}

	public static function reader_summary( $event_type, $context, $mensaje_guardado ) {
		if ( is_string( $context ) ) {
			$decoded = json_decode( $context, true );
			$context = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $context ) ) {
			$context = array();
		}

		if ( 'key_verified' === $event_type ) {
			$verified = self::key_verified_summary( $mensaje_guardado );
			if ( null !== $verified ) {
				return $verified;
			}
		}

		$by_event = self::summary_by_event( $event_type, $context );
		if ( null !== $by_event ) {
			return $by_event;
		}

		return self::summary( $event_type, $context, $mensaje_guardado );
	}

	public static function summary( $event_type, $context, $mensaje_guardado ) {
		if ( is_string( $context ) ) {
			$decoded = json_decode( $context, true );
			$context = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $context ) ) {
			$context = array();
		}

		if ( empty( $context['mensaje_autogenerado'] ) ) {
			return $mensaje_guardado;
		}

		$synced = isset( $context['synced'] ) ? (int) $context['synced'] : null;
		$failed = isset( $context['failed'] ) ? (int) $context['failed'] : 0;

		switch ( $event_type ) {
			case 'sync_completed':
				if ( null === $synced ) {
					break;
				}
				return sprintf(
					/* translators: 1: products sent phrase, 2: errors phrase */
					__( 'Submission finished: %1$s, %2$s', 'neuroon-search' ),
					/* translators: %s: number of products sent */ sprintf( _n( '%s product sent', '%s products sent', $synced, 'neuroon-search' ), number_format_i18n( $synced ) ),
					/* translators: %s: number of failed products */ sprintf( _n( '%s error', '%s errors', $failed, 'neuroon-search' ), number_format_i18n( $failed ) )
				);
			case 'sync_batch':
				if ( ! isset( $context['deleted'] ) ) {
					break;
				}
				return sprintf(
					/* translators: 1: submission mode, 2: number of products removed */
					__( 'Batch (%1$s): %2$s products removed from Neuroon', 'neuroon-search' ),
					self::humanize_sync_mode( isset( $context['mode'] ) ? (string) $context['mode'] : '' ),
					number_format_i18n( (int) $context['deleted'] )
				);
			case 'sync_started':
				if ( ! isset( $context['total'] ) ) {
					break;
				}
				return sprintf(
					/* translators: %s: number of products queued */
					_n( 'Submission started: %s product queued', 'Submission started: %s products queued', (int) $context['total'], 'neuroon-search' ),
					number_format_i18n( (int) $context['total'] )
				);
			case 'sync_failed':
				return sprintf(
					/* translators: %s: number of products with errors */
					__( 'Submission with errors: %s products failed', 'neuroon-search' ),
					number_format_i18n( $failed )
				);
			case 'index_reconciled':
				if ( isset( $context['held'] ) ) {
					return sprintf(
						/* translators: %s: number of unpublished products still indexed */
						__( 'Automatic removal held: %s unpublished products exceed the safety threshold. Review them from the Products tab notice.', 'neuroon-search' ),
						number_format_i18n( (int) $context['held'] )
					);
				}
				if ( ! isset( $context['unpublished'] ) && ! isset( $context['ghosts'] ) ) {
					break;
				}
				return sprintf(
					/* translators: 1: number of unpublished products queued for removal, 2: number of deleted products queued for removal */
					__( 'Index reconciled: %1$s unpublished and %2$s deleted products queued for removal from Neuroon', 'neuroon-search' ),
					number_format_i18n( isset( $context['unpublished'] ) ? (int) $context['unpublished'] : 0 ),
					number_format_i18n( isset( $context['ghosts'] ) ? (int) $context['ghosts'] : 0 )
				);
			case 'remote_index_audited':
				if ( isset( $context['held'] ) ) {
					return sprintf(
						/* translators: %s: number of stale remote items still in the Neuroon index */
						__( 'Remote audit held: %s stale items exceed the safety threshold. Nothing was removed.', 'neuroon-search' ),
						number_format_i18n( (int) $context['held'] )
					);
				}
				if ( ! isset( $context['stale_deleted'] ) && ! isset( $context['stale_hidden'] ) ) {
					break;
				}
				return sprintf(
					/* translators: 1: number of deleted-product ghosts queued for removal, 2: number of hidden products queued for removal */
					__( 'Remote index audited: %1$s deleted-product ghosts and %2$s hidden products queued for removal from Neuroon', 'neuroon-search' ),
					number_format_i18n( isset( $context['stale_deleted'] ) ? (int) $context['stale_deleted'] : 0 ),
					number_format_i18n( isset( $context['stale_hidden'] ) ? (int) $context['stale_hidden'] : 0 )
				);
		}

		return $mensaje_guardado;
	}

	private static function key_verified_summary( $mensaje_guardado ) {
		if ( ! is_string( $mensaje_guardado ) ) {
			return null;
		}
		if ( 1 !== preg_match( '/^API Key verified for store (?:"|&quot;)(.*)(?:"|&quot;)$/s', $mensaje_guardado, $matches ) ) {
			return null;
		}

		return sprintf(
			/* translators: %s: store/shop name */
			__( 'API Key verified for store "%s"', 'neuroon-search' ),
			html_entity_decode( $matches[1], ENT_QUOTES, 'UTF-8' )
		);
	}

	private static function summary_by_event( $event_type, $context ) {
		$fixed = self::fixed_summaries();
		if ( isset( $fixed[ $event_type ] ) ) {
			return $fixed[ $event_type ];
		}

		return self::contextual_summary( $event_type, $context );
	}

	private static function fixed_summaries() {
		return array(
			'plugin_activated'   => __( 'Neuroon Search plugin activated', 'neuroon-search' ),
			'plugin_deactivated' => __( 'Neuroon Search plugin deactivated', 'neuroon-search' ),
			'key_disconnected'   => __( 'API Key disconnected', 'neuroon-search' ),
			'key_unreadable'     => __( 'The stored API Key could not be decrypted. Search is disabled on the storefront until the key is re-entered.', 'neuroon-search' ),
		);
	}

	private static function contextual_summary( $event_type, $context ) {
		$summaries = array(
			'conversion_tracked' => self::conversion_tracked_summary( $context ),
			'sync_failed'        => self::sync_failed_summary( $context ),
			'config_changed'     => self::config_changed_summary( $context ),
		);

		return isset( $summaries[ $event_type ] ) ? $summaries[ $event_type ] : null;
	}

	private static function conversion_tracked_summary( $context ) {
		if ( ! isset( $context['order_id'], $context['count'] ) ) {
			return null;
		}

		return sprintf(
			/* translators: 1: WooCommerce order ID, 2: attributed products phrase */
			__( 'Conversion tracked for order #%1$d (%2$s)', 'neuroon-search' ),
			(int) $context['order_id'],
			sprintf(
				/* translators: %d: number of attributed products */
				_n( '%d attributed product', '%d attributed products', (int) $context['count'], 'neuroon-search' ),
				(int) $context['count']
			)
		);
	}

	private static function sync_failed_summary( $context ) {
		if ( isset( $context['deferred'], $context['transport_error'] ) ) {
			return sprintf(
				/* translators: 1: error returned by the API or the network, 2: number of products that stay queued */
				__( 'Could not deliver the batch to Neuroon (%1$s). %2$d products stay queued without spending a retry; the next run will try again.', 'neuroon-search' ),
				(string) $context['transport_error'],
				(int) $context['deferred']
			);
		}
		if ( isset( $context['unconfirmed'] ) ) {
			return sprintf(
				/* translators: %d: number of products Neuroon received but did not confirm as indexed */
				__( 'Neuroon received %d products but did not confirm they were indexed. They stay queued and will be sent again on the next run.', 'neuroon-search' ),
				(int) $context['unconfirmed']
			);
		}

		return null;
	}

	private static function config_changed_summary( $context ) {
		if ( array_key_exists( 'fields', $context ) ) {
			return __( 'Sync field configuration updated', 'neuroon-search' );
		}
		if ( isset( $context['enabled'], $context['interval'], $context['batch_size'] ) ) {
			return __( 'Auto-sync settings updated', 'neuroon-search' );
		}
		return isset( $context['site_url'] ) ? self::store_address_summary( $context['site_url'] ) : null;
	}

	private static function store_address_summary( $site_url ) {
		return sprintf(
			/* translators: %s: address of this site remembered as the one Neuroon has for the store */
			__( 'Store address remembered: %s', 'neuroon-search' ),
			(string) $site_url
		);
	}

	private static function card_open( $title, $icon = 'info' ) {
		$out  = '<div class="neuroon-card-v2 neuroon-activity-context-card">';
		$out .= '<div class="neuroon-card-v2-header">';
		$out .= '<span class="neuroon-activity-context-card-icon">' . Neuroon_Verification::get_lucide_icon( $icon ) . '</span>';
		$out .= '<span class="neuroon-card-v2-title">' . esc_html( $title ) . '</span>';
		$out .= '</div>';
		$out .= '<div class="neuroon-card-v2-body">';
		return $out;
	}

	private static function card_close() {
		return '</div></div>';
	}

	private static function stats_row( $stats ) {
		$out = '<div class="neuroon-activity-stats-row">';
		foreach ( $stats as $stat ) {
			$variant = isset( $stat['variant'] ) ? $stat['variant'] : 'info';
			$value   = isset( $stat['value'] ) ? $stat['value'] : '0';
			$label   = isset( $stat['label'] ) ? $stat['label'] : '';
			$out    .= '<div class="neuroon-activity-stat neuroon-activity-stat--' . esc_attr( $variant ) . '">';
			$out    .= '<span class="neuroon-activity-stat-value">' . esc_html( (string) $value ) . '</span>';
			$out    .= '<span class="neuroon-activity-stat-label">' . esc_html( $label ) . '</span>';
			$out    .= '</div>';
		}
		$out .= '</div>';
		return $out;
	}

	private static function kv_list( $rows ) {
		$out = '<dl class="neuroon-activity-kv-list">';
		foreach ( $rows as $row ) {
			$key   = isset( $row['key'] ) ? $row['key'] : '';
			$value = isset( $row['value'] ) ? $row['value'] : '';
			$out  .= '<div class="neuroon-activity-kv-row">';
			$out  .= '<dt>' . esc_html( $key ) . '</dt>';
			$out  .= '<dd>' . esc_html( $value ) . '</dd>';
			$out  .= '</div>';
		}
		$out .= '</dl>';
		return $out;
	}

	private static function render_sync_started( $ctx ) {
		$rows = array();
		if ( isset( $ctx['mode'] ) ) {
			$rows[] = array( 'key' => __( 'Mode', 'neuroon-search' ), 'value' => self::humanize_sync_mode( (string) $ctx['mode'] ) );
		}
		if ( isset( $ctx['batch_size'] ) ) {
			$rows[] = array( 'key' => __( 'Batch size', 'neuroon-search' ), 'value' => (string) (int) $ctx['batch_size'] );
		}
		if ( isset( $ctx['total'] ) ) {
			$rows[] = array( 'key' => __( 'Products queued', 'neuroon-search' ), 'value' => (string) (int) $ctx['total'] );
		}
		if ( empty( $rows ) ) {
			return '';
		}
		return self::card_open( __( 'Submission started', 'neuroon-search' ), 'play' )
			. self::kv_list( $rows )
			. self::card_close();
	}

	private static function render_sync_completed( $ctx ) {
		$synced  = isset( $ctx['synced'] ) ? (int) $ctx['synced'] : 0;
		$failed  = isset( $ctx['failed'] ) ? (int) $ctx['failed'] : 0;
		$batches = isset( $ctx['batches'] ) ? (int) $ctx['batches'] : 0;

		$stats = array(
			array( 'value' => number_format_i18n( $synced ), 'label' => __( 'Synced', 'neuroon-search' ), 'variant' => 'success' ),
			array( 'value' => number_format_i18n( $failed ), 'label' => __( 'Failures', 'neuroon-search' ), 'variant' => $failed > 0 ? 'error' : 'muted' ),
			array( 'value' => number_format_i18n( $batches ), 'label' => __( 'Batches', 'neuroon-search' ), 'variant' => 'info' ),
		);

		$body  = self::card_open( __( 'Submission summary', 'neuroon-search' ), 'check-circle' );
		$body .= self::stats_row( $stats );
		if ( isset( $ctx['duration_ms'] ) ) {
			$body .= '<p class="neuroon-activity-context-note">' . esc_html( sprintf(
				/* translators: %s: duration in seconds */
				__( 'Duration: %s s', 'neuroon-search' ),
				number_format_i18n( ( (int) $ctx['duration_ms'] ) / 1000, 1 )
			) ) . '</p>';
		}
		$body .= self::card_close();
		return $body;
	}

	private static function render_sync_failed( $ctx ) {
		$failed = isset( $ctx['failed'] ) ? (int) $ctx['failed'] : 0;
		$out    = self::card_open( __( 'Submission with errors', 'neuroon-search' ), 'x-circle' );

		$stats = array(
			array( 'value' => number_format_i18n( $failed ), 'label' => __( 'Products with errors', 'neuroon-search' ), 'variant' => 'error' ),
		);
		if ( isset( $ctx['synced'] ) ) {
			$stats[] = array( 'value' => number_format_i18n( (int) $ctx['synced'] ), 'label' => __( 'Synced', 'neuroon-search' ), 'variant' => 'success' );
		}
		$out .= self::stats_row( $stats );

		if ( isset( $ctx['errors'] ) && is_array( $ctx['errors'] ) && ! empty( $ctx['errors'] ) ) {
			$out .= '<ul class="neuroon-activity-error-list">';
			$shown = 0;
			foreach ( $ctx['errors'] as $err ) {
				if ( $shown >= 5 ) {
					break;
				}
				$sku    = isset( $err['sku'] ) ? (string) $err['sku'] : ( isset( $err['product_id'] ) ? '#' . (int) $err['product_id'] : '' );
				$reason = isset( $err['reason'] ) ? self::humanize_error_reason( (string) $err['reason'] ) : ( isset( $err['message'] ) ? (string) $err['message'] : '' );
				$out   .= '<li><strong>' . esc_html( $sku ) . '</strong> &middot; <span>' . esc_html( $reason ) . '</span></li>';
				$shown++;
			}
			$total = count( $ctx['errors'] );
			if ( $total > 5 ) {
				$out .= '<li class="neuroon-activity-error-more">' . esc_html( sprintf(
					/* translators: %d: count of remaining errors */
					_n( 'and %d more error', 'and %d more errors', $total - 5, 'neuroon-search' ),
					$total - 5
				) ) . '</li>';
			}
			$out .= '</ul>';
		}

		$out .= self::card_close();
		return $out;
	}

	private static function render_sync_batch( $ctx ) {
		$current = isset( $ctx['batch'] ) ? (int) $ctx['batch'] : ( isset( $ctx['current'] ) ? (int) $ctx['current'] : 0 );
		$total   = isset( $ctx['total_batches'] ) ? (int) $ctx['total_batches'] : ( isset( $ctx['total'] ) ? (int) $ctx['total'] : 0 );
		$synced  = isset( $ctx['synced'] ) ? (int) $ctx['synced'] : 0;
		$failed  = isset( $ctx['failed'] ) ? (int) $ctx['failed'] : 0;

		$stats = array();
		if ( $current && $total ) {
			$stats[] = array(
				'value'   => sprintf( '%d / %d', $current, $total ),
				'label'   => __( 'Batch', 'neuroon-search' ),
				'variant' => 'info',
			);
		}
		$stats[] = array( 'value' => number_format_i18n( $synced ), 'label' => __( 'Synced', 'neuroon-search' ), 'variant' => 'success' );
		$stats[] = array( 'value' => number_format_i18n( $failed ), 'label' => __( 'Failures', 'neuroon-search' ), 'variant' => $failed > 0 ? 'error' : 'muted' );

		return self::card_open( __( 'Batch processed', 'neuroon-search' ), 'package' )
			. self::stats_row( $stats )
			. self::card_close();
	}

	private static function render_config_changed( $ctx ) {
		$rows = array();
		if ( isset( $ctx['setting'] ) && isset( $ctx['old_value'] ) && isset( $ctx['new_value'] ) ) {
			$rows[] = array(
				'key'   => self::humanize_setting_key( (string) $ctx['setting'] ),
				'value' => sprintf(
					'%s → %s',
					self::stringify_value( $ctx['old_value'] ),
					self::stringify_value( $ctx['new_value'] )
				),
			);
		} else {
			foreach ( $ctx as $k => $v ) {
				$rows[] = array( 'key' => self::humanize_setting_key( (string) $k ), 'value' => self::stringify_value( $v ) );
			}
		}
		return self::card_open( __( 'Settings change', 'neuroon-search' ), 'settings' )
			. self::kv_list( $rows )
			. self::card_close();
	}

	private static function render_drift_detected( $ctx ) {
		$count = isset( $ctx['count'] ) ? (int) $ctx['count'] : ( isset( $ctx['detected'] ) ? (int) $ctx['detected'] : 0 );
		$out   = self::card_open( __( 'Changes detected', 'neuroon-search' ), 'alert-triangle' );
		$out  .= self::stats_row( array(
			array( 'value' => number_format_i18n( $count ), 'label' => __( 'Products with changes', 'neuroon-search' ), 'variant' => 'warning' ),
		) );
		if ( isset( $ctx['fields'] ) && is_array( $ctx['fields'] ) && ! empty( $ctx['fields'] ) ) {
			$rows = array();
			foreach ( $ctx['fields'] as $field => $count_in_field ) {
				$rows[] = array( 'key' => self::humanize_field_key( (string) $field ), 'value' => number_format_i18n( (int) $count_in_field ) );
			}
			$out .= self::kv_list( $rows );
		}
		$out .= self::card_close();
		return $out;
	}

	private static function render_drift_resolved( $ctx ) {
		$count      = isset( $ctx['count'] ) ? (int) $ctx['count'] : ( isset( $ctx['resolved'] ) ? (int) $ctx['resolved'] : 0 );
		$resolution = isset( $ctx['resolution'] ) ? (string) $ctx['resolution'] : '';
		$out        = self::card_open( __( 'Changes resolved', 'neuroon-search' ), 'check-circle-2' );
		$out       .= self::stats_row( array(
			array( 'value' => number_format_i18n( $count ), 'label' => __( 'Products resolved', 'neuroon-search' ), 'variant' => 'success' ),
		) );
		if ( $resolution ) {
			$out .= '<p class="neuroon-activity-context-note">' . esc_html( self::humanize_resolution( $resolution ) ) . '</p>';
		}
		$out .= self::card_close();
		return $out;
	}

	private static function render_autosync_run( $ctx ) {
		$processed = isset( $ctx['processed'] ) ? (int) $ctx['processed'] : ( isset( $ctx['synced'] ) ? (int) $ctx['synced'] : 0 );
		$duration  = isset( $ctx['duration_ms'] ) ? (int) $ctx['duration_ms'] : 0;
		$stats     = array(
			array( 'value' => number_format_i18n( $processed ), 'label' => __( 'Products processed', 'neuroon-search' ), 'variant' => 'info' ),
		);
		if ( $duration ) {
			$stats[] = array(
				'value'   => number_format_i18n( $duration / 1000, 1 ) . ' s',
				'label'   => __( 'Duration', 'neuroon-search' ),
				'variant' => 'muted',
			);
		}
		return self::card_open( __( 'Auto-sync run', 'neuroon-search' ), 'refresh-cw' )
			. self::stats_row( $stats )
			. self::card_close();
	}

	private static function render_autosync_skipped( $ctx ) {
		$reason = isset( $ctx['reason'] ) ? (string) $ctx['reason'] : '';
		return self::card_open( __( 'Auto-sync skipped', 'neuroon-search' ), 'skip-forward' )
			. '<p class="neuroon-activity-context-note">' . esc_html( self::humanize_skip_reason( $reason ) ) . '</p>'
			. self::card_close();
	}

	private static function render_api_error( $ctx ) {
		$endpoint    = isset( $ctx['endpoint'] ) ? (string) $ctx['endpoint'] : '';
		$status      = isset( $ctx['status'] ) ? (int) $ctx['status'] : 0;
		$message     = isset( $ctx['message'] ) ? (string) $ctx['message'] : '';
		$retry_after = isset( $ctx['retry_after'] ) ? (int) $ctx['retry_after'] : 0;

		$rows = array();
		if ( $endpoint ) {
			$rows[] = array( 'key' => __( 'Endpoint', 'neuroon-search' ), 'value' => $endpoint );
		}
		if ( $status ) {
			$rows[] = array( 'key' => __( 'HTTP status code', 'neuroon-search' ), 'value' => (string) $status );
		}
		if ( $message ) {
			$rows[] = array( 'key' => __( 'Message', 'neuroon-search' ), 'value' => $message );
		}
		if ( $retry_after > 0 ) {
			$rows[] = array(
				'key'   => __( 'Retry-After', 'neuroon-search' ),
				'value' => sprintf(
					/* translators: %d: number of seconds */
					_n( '%d second', '%d seconds', $retry_after, 'neuroon-search' ),
					$retry_after
				),
			);
		}

		if ( empty( $rows ) ) {
			return '';
		}

		return self::card_open( __( 'API error', 'neuroon-search' ), 'cloud-off' )
			. self::kv_list( $rows )
			. self::card_close();
	}

	private static function render_rate_limited( $ctx ) {
		$endpoint    = isset( $ctx['endpoint'] ) ? (string) $ctx['endpoint'] : '';
		$retry_after = isset( $ctx['retry_after'] ) ? (int) $ctx['retry_after'] : 0;
		$remaining   = isset( $ctx['retries_remaining'] ) ? (int) $ctx['retries_remaining'] : ( isset( $ctx['remaining'] ) ? (int) $ctx['remaining'] : -1 );

		$rows = array();
		if ( $endpoint ) {
			$rows[] = array( 'key' => __( 'Endpoint', 'neuroon-search' ), 'value' => $endpoint );
		}
		if ( $retry_after > 0 ) {
			$rows[] = array(
				'key'   => __( 'Retry-After', 'neuroon-search' ),
				'value' => sprintf(
					/* translators: %d: number of seconds */
					_n( '%d second', '%d seconds', $retry_after, 'neuroon-search' ),
					$retry_after
				),
			);
		}
		if ( $remaining >= 0 ) {
			$rows[] = array( 'key' => __( 'Retries remaining', 'neuroon-search' ), 'value' => (string) $remaining );
		}

		if ( empty( $rows ) ) {
			return '';
		}

		return self::card_open( __( 'Rate limit reached', 'neuroon-search' ), 'clock' )
			. self::kv_list( $rows )
			. self::card_close();
	}

	private static function render_widget_updated( $ctx ) {
		$rows = array();
		foreach ( $ctx as $k => $v ) {
			$rows[] = array( 'key' => self::humanize_widget_key( (string) $k ), 'value' => self::stringify_value( $v ) );
		}
		return self::card_open( __( 'Widget update', 'neuroon-search' ), 'palette' )
			. self::kv_list( $rows )
			. self::card_close();
	}

	private static function render_plugin_lifecycle( $ctx ) {
		$rows = array();
		if ( isset( $ctx['version'] ) ) {
			$rows[] = array( 'key' => __( 'Version', 'neuroon-search' ), 'value' => (string) $ctx['version'] );
		}
		if ( isset( $ctx['previous_version'] ) ) {
			$rows[] = array( 'key' => __( 'Previous version', 'neuroon-search' ), 'value' => (string) $ctx['previous_version'] );
		}
		if ( empty( $rows ) ) {
			return '';
		}
		return self::card_open( __( 'Plugin details', 'neuroon-search' ), 'power' )
			. self::kv_list( $rows )
			. self::card_close();
	}

	private static function render_key_event( $ctx ) {
		$rows = array();
		if ( isset( $ctx['domain'] ) ) {
			$rows[] = array( 'key' => __( 'Domain', 'neuroon-search' ), 'value' => (string) $ctx['domain'] );
		}
		if ( isset( $ctx['shop_id'] ) ) {
			$rows[] = array( 'key' => __( 'Shop ID', 'neuroon-search' ), 'value' => (string) $ctx['shop_id'] );
		}
		if ( empty( $rows ) ) {
			return '';
		}
		return self::card_open( __( 'Key status', 'neuroon-search' ), 'key' )
			. self::kv_list( $rows )
			. self::card_close();
	}

	private static function render_conversion_tracked( $ctx ) {
		$rows = array();
		if ( isset( $ctx['order_id'] ) ) {
			$rows[] = array( 'key' => __( 'Order', 'neuroon-search' ), 'value' => '#' . (int) $ctx['order_id'] );
		}
		if ( isset( $ctx['total'] ) ) {
			$currency = isset( $ctx['currency'] ) ? (string) $ctx['currency'] : '';
			$rows[]   = array(
				'key'   => __( 'Amount', 'neuroon-search' ),
				'value' => trim( self::stringify_value( $ctx['total'] ) . ' ' . $currency ),
			);
		}
		if ( isset( $ctx['product_id'] ) ) {
			$rows[] = array( 'key' => __( 'Product', 'neuroon-search' ), 'value' => '#' . (int) $ctx['product_id'] );
		}
		if ( empty( $rows ) ) {
			return '';
		}
		return self::card_open( __( 'Conversion recorded', 'neuroon-search' ), 'shopping-cart' )
			. self::kv_list( $rows )
			. self::card_close();
	}

	private static function render_conversion_failed( $ctx ) {
		$rows = array();
		if ( isset( $ctx['order_id'] ) ) {
			$rows[] = array( 'key' => __( 'Order', 'neuroon-search' ), 'value' => '#' . (int) $ctx['order_id'] );
		}
		if ( isset( $ctx['reason'] ) ) {
			$rows[] = array( 'key' => __( 'Reason', 'neuroon-search' ), 'value' => self::humanize_error_reason( (string) $ctx['reason'] ) );
		}
		if ( isset( $ctx['message'] ) ) {
			$rows[] = array( 'key' => __( 'Message', 'neuroon-search' ), 'value' => (string) $ctx['message'] );
		}
		if ( empty( $rows ) ) {
			return '';
		}
		return self::card_open( __( 'Failed conversion', 'neuroon-search' ), 'shopping-cart' )
			. self::kv_list( $rows )
			. self::card_close();
	}

	private static function render_fallback( $ctx ) {
		$rows = array();
		foreach ( $ctx as $k => $v ) {
			if ( in_array( $k, self::CLAVES_INTERNAS, true ) ) {
				continue;
			}
			$rows[] = array( 'key' => self::humanize_generic_key( (string) $k ), 'value' => self::stringify_value( $v ) );
		}
		if ( empty( $rows ) ) {
			return '';
		}
		return self::card_open( __( 'Details', 'neuroon-search' ), 'info' )
			. self::kv_list( $rows )
			. self::card_close();
	}

	private static function stringify_value( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? __( 'yes', 'neuroon-search' ) : __( 'no', 'neuroon-search' );
		}
		if ( is_null( $value ) ) {
			return '—';
		}
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}
		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( $value as $k => $v ) {
				$parts[] = ( is_string( $k ) ? $k . ': ' : '' ) . self::stringify_value( $v );
			}
			return implode( ', ', $parts );
		}
		return '';
	}

	private static function humanize_generic_key( $key ) {
		$map = array(
			'synced'             => __( 'Synced', 'neuroon-search' ),
			'failed'             => __( 'Failures', 'neuroon-search' ),
			'batches'            => __( 'Batches', 'neuroon-search' ),
			'batch'              => __( 'Batch', 'neuroon-search' ),
			'total'              => __( 'Total', 'neuroon-search' ),
			'processed'          => __( 'Processed', 'neuroon-search' ),
			'duration_ms'        => __( 'Duration (ms)', 'neuroon-search' ),
			'endpoint'           => __( 'Endpoint', 'neuroon-search' ),
			'status'             => __( 'HTTP status code', 'neuroon-search' ),
			'message'            => __( 'Message', 'neuroon-search' ),
			'reason'             => __( 'Reason', 'neuroon-search' ),
			'retry_after'        => __( 'Retry-After', 'neuroon-search' ),
			'retries_remaining'  => __( 'Retries remaining', 'neuroon-search' ),
			'domain'             => __( 'Domain', 'neuroon-search' ),
			'shop_id'            => __( 'Shop ID', 'neuroon-search' ),
			'version'            => __( 'Version', 'neuroon-search' ),
			'previous_version'   => __( 'Previous version', 'neuroon-search' ),
			'order_id'           => __( 'Order', 'neuroon-search' ),
			'product_id'         => __( 'Product', 'neuroon-search' ),
			'sku'                => __( 'SKU', 'neuroon-search' ),
			'mode'               => __( 'Mode', 'neuroon-search' ),
			'count'              => __( 'Quantity', 'neuroon-search' ),
			'resolution'         => __( 'Resolution', 'neuroon-search' ),
		);
		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}
		return ucfirst( str_replace( '_', ' ', $key ) );
	}

	private static function humanize_setting_key( $key ) {
		$map = array(
			'autosync_enabled'  => __( 'Auto-sync enabled', 'neuroon-search' ),
			'autosync_interval' => __( 'Auto-sync interval', 'neuroon-search' ),
			'batch_size'        => __( 'Batch size', 'neuroon-search' ),
			'api_url'           => __( 'API URL', 'neuroon-search' ),
			'tracking_consent'  => __( 'Tracking consent', 'neuroon-search' ),
		);
		return isset( $map[ $key ] ) ? $map[ $key ] : self::humanize_generic_key( $key );
	}

	private static function humanize_widget_key( $key ) {
		$map = array(
			'theme'         => __( 'Theme', 'neuroon-search' ),
			'language'      => __( 'Language', 'neuroon-search' ),
			'placement'     => __( 'Placement', 'neuroon-search' ),
			'click_tracking' => __( 'Click tracking', 'neuroon-search' ),
		);
		return isset( $map[ $key ] ) ? $map[ $key ] : self::humanize_generic_key( $key );
	}

	private static function humanize_field_key( $key ) {
		$map = array(
			'price'       => __( 'Price', 'neuroon-search' ),
			'sale_price'  => __( 'Sale price', 'neuroon-search' ),
			'stock'       => __( 'Stock', 'neuroon-search' ),
			'name'        => __( 'Name', 'neuroon-search' ),
			'description' => __( 'Description', 'neuroon-search' ),
			'image_url'   => __( 'Image', 'neuroon-search' ),
			'url'         => __( 'URL', 'neuroon-search' ),
			'category'    => __( 'Category', 'neuroon-search' ),
			'tags'        => __( 'Tags', 'neuroon-search' ),
		);
		return isset( $map[ $key ] ) ? $map[ $key ] : self::humanize_generic_key( $key );
	}

	private static function humanize_sync_mode( $mode ) {
		$map = array(
			'all'      => __( 'Send all', 'neuroon-search' ),
			'changes'  => __( 'Send changes', 'neuroon-search' ),
			'selected' => __( 'Send selection', 'neuroon-search' ),
			'errors'   => __( 'Retry errors', 'neuroon-search' ),
		);
		return isset( $map[ $mode ] ) ? $map[ $mode ] : $mode;
	}

	private static function humanize_skip_reason( $reason ) {
		$map = array(
			'lock_active'    => __( 'Another sync is in progress', 'neuroon-search' ),
			'cooldown'       => __( 'Within the wait window', 'neuroon-search' ),
			'wc_inactive'    => __( 'WooCommerce is not active', 'neuroon-search' ),
			'no_pending'     => __( 'No pending products', 'neuroon-search' ),
			'plan_exceeded'  => __( 'Plan quota exceeded', 'neuroon-search' ),
			'not_verified'   => __( 'Shop not verified', 'neuroon-search' ),
		);
		return isset( $map[ $reason ] ) ? $map[ $reason ] : $reason;
	}

	private static function humanize_resolution( $resolution ) {
		$map = array(
			'keep_wc'      => __( 'WooCommerce data was kept', 'neuroon-search' ),
			'keep_neuroon' => __( 'Neuroon data was kept', 'neuroon-search' ),
			'discarded'    => __( 'Changes were discarded', 'neuroon-search' ),
		);
		return isset( $map[ $resolution ] ) ? $map[ $resolution ] : $resolution;
	}

	private static function humanize_error_reason( $reason ) {
		$map = array(
			'timeout'           => __( 'Timed out', 'neuroon-search' ),
			'validation_failed' => __( 'Validation failed', 'neuroon-search' ),
			'not_found'         => __( 'Not found', 'neuroon-search' ),
			'unauthorized'      => __( 'Unauthorized', 'neuroon-search' ),
			'forbidden'         => __( 'Access denied', 'neuroon-search' ),
			'rate_limited'      => __( 'Rate limit', 'neuroon-search' ),
			'server_error'      => __( 'Server error', 'neuroon-search' ),
			'network_error'     => __( 'Network error', 'neuroon-search' ),
			'invalid_payload'   => __( 'Invalid payload', 'neuroon-search' ),
			'unknown'           => __( 'Unknown reason', 'neuroon-search' ),
		);
		return isset( $map[ $reason ] ) ? $map[ $reason ] : $reason;
	}
}
