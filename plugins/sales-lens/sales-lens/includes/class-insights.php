<?php
/**
 * Insights: rule-based (free, on-site) and AI (WordPress 7.0+ AI Client, optional).
 *
 * @package SalesLens
 */

namespace SalesLens;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a report into plain-language insights.
 */
class Insights {

	/**
	 * Rule-based insights.
	 *
	 * @param array $r Report.
	 * @return string[]
	 */
	public static function rules( array $r ) {
		$out  = array();
		$k    = $r['kpis'];
		$noun = self::noun( $r['range']['type'] );
		$vs   = self::compare_phrase( $r );

		if ( 0 === $k['orders']['value'] ) {
			$out[] = $r['range']['is_future'] ? __( 'This period has not started yet.', 'sales-lens' ) : __( 'No counted orders in this period.', 'sales-lens' );
		} else {
			// 1. Headline.
			$chg = $k['total_sales']['change'];
			if ( null === $vs ) {
				/* translators: 1: total sales, 2: number of orders */
				$out[] = sprintf( __( 'Total sales of %1$s from %2$s orders.', 'sales-lens' ), self::money( $k['total_sales']['value'] ), number_format_i18n( $k['orders']['value'] ) );
			} elseif ( null === $chg ) {
				/* translators: 1: total sales, 2: comparison phrase */
				$out[] = sprintf( __( 'Total sales of %1$s; there were no sales in %2$s.', 'sales-lens' ), self::money( $k['total_sales']['value'] ), $vs );
			} elseif ( abs( $chg ) < 1 ) {
				/* translators: 1: total sales, 2: comparison phrase */
				$out[] = sprintf( __( 'Total sales of %1$s are flat vs %2$s.', 'sales-lens' ), self::money( $k['total_sales']['value'] ), $vs );
			} else {
				$out[] = sprintf(
					/* translators: 1: up/down, 2: percent, 3: comparison phrase, 4: current, 5: previous */
					__( 'Total sales are %1$s %2$s%% vs %3$s (%4$s vs %5$s).', 'sales-lens' ),
					$chg > 0 ? __( 'up', 'sales-lens' ) : __( 'down', 'sales-lens' ),
					number_format_i18n( abs( $chg ), 1 ),
					$vs,
					self::money( $k['total_sales']['value'] ),
					self::money( $k['total_sales']['previous'] )
				);
			}

			// 2. Projection.
			if ( ! empty( $r['projection'] ) ) {
				$out[] = sprintf(
					/* translators: 1: projected total, 2: period noun, 3: percent elapsed */
					__( 'On track for about %1$s this %2$s at the current pace (%3$s%% of the %2$s gone).', 'sales-lens' ),
					self::money( $r['projection']['total_sales'] ),
					$noun,
					number_format_i18n( $r['projection']['elapsed_pct'], 0 )
				);
			}

			// 3. AOV.
			if ( null !== $k['aov']['change'] && abs( $k['aov']['change'] ) >= 10 ) {
				$out[] = sprintf(
					/* translators: 1: rose/fell, 2: percent, 3: new AOV */
					__( 'Average order value %1$s %2$s%% to %3$s.', 'sales-lens' ),
					$k['aov']['change'] > 0 ? __( 'rose', 'sales-lens' ) : __( 'fell', 'sales-lens' ),
					number_format_i18n( abs( $k['aov']['change'] ), 1 ),
					self::money( $k['aov']['value'] )
				);
			}

			// 4. Returning customers.
			if ( $k['customers']['value'] >= 5 ) {
				$out[] = sprintf(
					/* translators: 1: percent returning, 2: number of customers */
					__( '%1$s%% of %2$s customers were returning buyers.', 'sales-lens' ),
					number_format_i18n( $k['returning_rate']['value'], 0 ),
					number_format_i18n( $k['customers']['value'] )
				);
			}

			// 5. Refunds.
			if ( $k['refund_rate']['value'] >= 5 ) {
				$out[] = sprintf(
					/* translators: 1: refund amount, 2: percent of gross sales */
					__( 'Refunds are high: %1$s (%2$s%% of gross sales).', 'sales-lens' ),
					self::money( $k['refunds']['value'] ),
					number_format_i18n( $k['refund_rate']['value'], 1 )
				);
			}

			// 6. Discounts.
			if ( $k['discounted_rate']['value'] >= 30 ) {
				$out[] = sprintf(
					/* translators: 1: percent of orders, 2: discount total */
					__( '%1$s%% of orders used a discount (%2$s off in total).', 'sales-lens' ),
					number_format_i18n( $k['discounted_rate']['value'], 0 ),
					self::money( $k['discounts']['value'] )
				);
			}
		}

		$bd = $r['breakdowns'];

		// 7. Products.
		if ( ! empty( $bd['products'] ) ) {
			$top   = $bd['products'][0];
			$out[] = sprintf(
				/* translators: 1: product, 2: qty, 3: sales */
				__( 'Top product: %1$s – %2$s sold, %3$s.', 'sales-lens' ),
				$top['name'],
				number_format_i18n( $top['qty'] ),
				self::money( $top['net'] )
			);
			$drop = null;
			foreach ( array_slice( $bd['products'], 0, 20 ) as $p ) {
				if ( isset( $p['change'] ) && null !== $p['change'] && $p['change'] <= -30 && $p['prev_net'] > 0 && ( null === $drop || $p['change'] < $drop['change'] ) ) {
					$drop = $p;
				}
			}
			if ( $drop ) {
				/* translators: 1: product, 2: percent */
				$out[] = sprintf( __( 'Watch: %1$s sales are down %2$s%%.', 'sales-lens' ), $drop['name'], number_format_i18n( abs( $drop['change'] ), 0 ) );
			}
		}

		$total = (float) $r['kpis']['total_sales']['value'];

		// 8. Payment methods.
		if ( count( $bd['payment'] ) > 1 && $total > 0 ) {
			$share = $bd['payment'][0]['net'] / max( 0.01, array_sum( array_column( $bd['payment'], 'net' ) ) ) * 100;
			if ( $share >= 60 ) {
				/* translators: 1: method, 2: percent */
				$out[] = sprintf( __( '%1$s brings in %2$s%% of order value.', 'sales-lens' ), $bd['payment'][0]['name'], number_format_i18n( $share, 0 ) );
			}
		}

		// 9. Locations.
		if ( count( $bd['locations'] ) > 1 ) {
			$loc   = $bd['locations'][0];
			$sum   = max( 0.01, array_sum( array_column( $bd['locations'], 'net' ) ) );
			$out[] = sprintf(
				/* translators: 1: location, 2: percent */
				__( 'Top location: %1$s with %2$s%% of order value.', 'sales-lens' ),
				$loc['state'] ? $loc['state'] . ', ' . $loc['country'] : $loc['country'],
				number_format_i18n( $loc['net'] / $sum * 100, 0 )
			);
		}

		// 10. Best day / hour.
		$best = self::best_times( $r['heatmap'] );
		if ( $best ) {
			/* translators: 1: weekday, 2: hour range */
			$out[] = sprintf( __( 'Busiest time: %1$s, around %2$s.', 'sales-lens' ), $best['day'], $best['hour'] );
		}

		// 11. Cancelled / failed.
		$bad = 0;
		$all = 0;
		foreach ( $r['statuses'] as $s ) {
			$all += $s['orders'];
			if ( in_array( $s['id'], array( 'cancelled', 'failed' ), true ) ) {
				$bad += $s['orders'];
			}
		}
		if ( $all >= 10 && $bad / $all >= 0.1 ) {
			/* translators: 1: percent, 2: count */
			$out[] = sprintf( __( '%1$s%% of orders were cancelled or failed (%2$s orders) – check payment and checkout.', 'sales-lens' ), number_format_i18n( $bad / $all * 100, 0 ), number_format_i18n( $bad ) );
		}

		/**
		 * Filter rule-based insights.
		 *
		 * @param string[] $out Sentences.
		 * @param array    $r   Report.
		 */
		return (array) apply_filters( 'sales_lens_rule_insights', $out, $r );
	}

	/**
	 * Busiest weekday and hour (needs at least 10 orders).
	 *
	 * @param array $heat Heatmap.
	 * @return array|null
	 */
	public static function best_times( array $heat ) {
		if ( empty( $heat['cells'] ) ) {
			return null;
		}
		$days  = array_fill( 0, 7, 0 );
		$hours = array_fill( 0, 24, 0 );
		$n     = 0;
		foreach ( $heat['cells'] as $wd => $row ) {
			foreach ( $row as $hr => $cell ) {
				$days[ $wd ]  += $cell[0];
				$hours[ $hr ] += $cell[0];
				$n            += $cell[0];
			}
		}
		if ( $n < 10 ) {
			return null;
		}
		$d = array_keys( $days, max( $days ), true )[0];
		$h = array_keys( $hours, max( $hours ), true )[0];
		return array(
			'day'  => $heat['days'][ $d ],
			'hour' => sprintf( '%02d:00–%02d:00', $h, ( $h + 1 ) % 24 ),
		);
	}

	/**
	 * "the previous month", "the same month last year", or a custom label.
	 *
	 * @param array $r Report.
	 * @return string|null
	 */
	private static function compare_phrase( array $r ) {
		$c = $r['compare'];
		if ( ! $c ) {
			return null;
		}
		$noun = self::noun( $r['range']['type'] );
		if ( 'custom' === $c['mode'] ) {
			return $c['label'];
		}
		if ( 'year' === $c['mode'] ) {
			return $c['to_date']
				/* translators: %s: period noun */
				? sprintf( __( 'the same point of this %s last year', 'sales-lens' ), $noun )
				/* translators: %s: period noun */
				: sprintf( __( 'the same %s last year', 'sales-lens' ), $noun );
		}
		if ( 'day' === $r['range']['type'] ) {
			return $c['to_date'] ? __( 'the same hours yesterday', 'sales-lens' ) : __( 'the previous day', 'sales-lens' );
		}
		return $c['to_date']
			/* translators: %s: period noun */
			? sprintf( __( 'the same point last %s', 'sales-lens' ), $noun )
			/* translators: %s: period noun */
			: sprintf( __( 'the previous %s', 'sales-lens' ), $noun );
	}

	/**
	 * Instructions shared by the site AI and the browser AI.
	 *
	 * @return string
	 */
	public static function system_prompt() {
		return 'You are a concise retail analyst for an online store. Using only the JSON provided, write: '
			. '1) a one-sentence headline; 2) up to four short bullet insights with numbers (trends, products, customers, timing); '
			. '3) up to three practical next actions. Never invent data. Use the store currency. Plain text, no markdown headings. '
			. 'Reply in this language: ' . get_locale() . '.';
	}

	/**
	 * Live AI capability check (no API call). Runs on every request, so the AI view switches on
	 * by itself as soon as the site is updated to WordPress 7.0+ and a provider is connected.
	 *
	 * @return array
	 */
	public static function ai_status() {
		$mode   = Settings::ai_mode();
		$wp     = (string) get_bloginfo( 'version' );
		$exists = function_exists( 'wp_ai_client_prompt' );
		$ready  = false;
		if ( $exists && in_array( $mode, array( 'auto', 'site' ), true ) ) {
			try {
				$b     = wp_ai_client_prompt( 'ping' );
				$ready = is_object( $b ) && method_exists( $b, 'is_supported_for_text_generation' ) && $b->is_supported_for_text_generation();
			} catch ( \Throwable $e ) {
				$ready = false;
			}
		}

		if ( ! in_array( $mode, array( 'auto', 'site' ), true ) ) {
			$reason = 'disabled';
		} elseif ( $ready ) {
			$reason = 'ready';
		} elseif ( $exists ) {
			$reason = 'no_provider';
		} elseif ( version_compare( $wp, '7.0', '<' ) ) {
			$reason = 'wp_old';
		} else {
			$reason = 'no_client';
		}

		$connectors = file_exists( ABSPATH . 'wp-admin/options-connectors.php' )
			? admin_url( 'options-connectors.php' )
			: admin_url( 'options-general.php?page=connectors-wp-admin' );

		return array(
			'mode'            => $mode,
			'site'            => array(
				'ready'          => $ready,
				'reason'         => $reason,
				'wp_version'     => $wp,
				'php_version'    => PHP_VERSION,
				'php_ok'         => version_compare( PHP_VERSION, '7.4', '>=' ),
				'connectors_url' => $exists && current_user_can( 'manage_options' ) ? $connectors : '',
				'update_url'     => current_user_can( 'update_core' ) ? admin_url( 'update-core.php' ) : '',
			),
			'browser_allowed' => in_array( $mode, array( 'auto', 'browser' ), true ),
			'system_prompt'   => self::system_prompt(),
			'locale'          => get_locale(),
		);
	}

	/**
	 * Whether the site AI (WordPress AI Client) is ready.
	 *
	 * @return bool
	 */
	public static function ai_available() {
		$s = self::ai_status();
		return $s['site']['ready'];
	}

	/**
	 * Site AI summary. Only aggregates and product/category names are sent – never customer data.
	 *
	 * @param array $r Report.
	 * @return string|\WP_Error
	 */
	public static function ai_summary( array $r ) {
		$status = self::ai_status();
		if ( ! $status['site']['ready'] ) {
			$msg = 'wp_old' === $status['site']['reason']
				/* translators: %s: WordPress version */
				? sprintf( __( 'Site AI needs WordPress 7.0 or newer (this site runs %s).', 'sales-lens' ), $status['site']['wp_version'] )
				: ( 'disabled' === $status['site']['reason'] ? __( 'Site AI is turned off in Sales Lens settings.', 'sales-lens' ) : __( 'No AI provider is connected. Add one under Settings → Connectors.', 'sales-lens' ) );
			return new \WP_Error( 'sales_lens_ai_unavailable', $msg, array( 'status' => 400 ) );
		}
		$payload = self::ai_payload( $r );
		$key     = 'sales_lens_ai_' . md5( wp_json_encode( $payload ) );
		$cached  = get_transient( $key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$text = wp_ai_client_prompt( wp_json_encode( $payload ) )
			->using_system_instruction( self::system_prompt() )
			->using_temperature( 0.3 )
			->using_max_tokens( 600 )
			->generate_text();

		if ( is_wp_error( $text ) ) {
			return $text;
		}
		$text = trim( wp_strip_all_tags( (string) $text ) );
		set_transient( $key, $text, HOUR_IN_SECONDS );
		return $text;
	}

	/**
	 * Add live AI status (+ the privacy-safe payload for browser AI) to a report response.
	 *
	 * @param array $report Report.
	 * @return array
	 */
	public static function attach_ai( array $report ) {
		$status                 = self::ai_status();
		$report['ai']           = $status;
		$report['ai_available'] = $status['site']['ready'];
		$report['ai_payload']   = 'off' === $status['mode'] ? null : self::ai_payload( $report );
		return $report;
	}

	/**
	 * Privacy-safe payload for the AI provider.
	 *
	 * @param array $r Report.
	 * @return array
	 */
	public static function ai_payload( array $r ) {
		$kpis = array();
		foreach ( $r['kpis'] as $key => $v ) {
			$kpis[ $key ] = array( $v['value'], $v['previous'], $v['change'] );
		}
		$series = array();
		foreach ( array_slice( $r['series'], 0, 60 ) as $i => $b ) {
			$series[] = array(
				$b['label'],
				$b['total_sales'],
				$b['orders'],
				isset( $r['compare_series'][ $i ] ) ? $r['compare_series'][ $i ]['total_sales'] : null,
			);
		}
		$pick = static function ( $rows, $fields, $n = 5 ) {
			$out = array();
			foreach ( array_slice( $rows, 0, $n ) as $row ) {
				$out[] = array_intersect_key( $row, array_flip( $fields ) );
			}
			return $out;
		};
		return array(
			'currency'                          => $r['currency'],
			'period'                            => $r['range']['label'],
			'period_type'                       => $r['range']['type'],
			'in_progress'                       => $r['range']['in_progress'],
			'compared_with'                     => $r['compare'] ? $r['compare']['label'] . ( $r['compare']['to_date'] ? ' (same elapsed time)' : '' ) : null,
			'kpis_value_previous_changepct'     => $kpis,
			'projection'                        => $r['projection'],
			'series_label_total_orders_compare' => $series,
			'top_products'                      => $pick( $r['breakdowns']['products'], array( 'name', 'qty', 'net', 'prev_net', 'change' ) ),
			'top_categories'                    => $pick( $r['breakdowns']['categories'], array( 'name', 'net', 'change' ) ),
			'payment_methods'                   => $pick( $r['breakdowns']['payment'], array( 'name', 'orders', 'net' ) ),
			'locations'                         => $pick( $r['breakdowns']['locations'], array( 'country', 'state', 'orders', 'net' ) ),
			'busiest_time'                      => self::best_times( $r['heatmap'] ),
		);
	}

	/**
	 * Plain-text money.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Period noun.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function noun( $type ) {
		$map = array(
			'day'     => __( 'day', 'sales-lens' ),
			'week'    => __( 'week', 'sales-lens' ),
			'month'   => __( 'month', 'sales-lens' ),
			'quarter' => __( 'quarter', 'sales-lens' ),
			'year'    => __( 'year', 'sales-lens' ),
		);
		return isset( $map[ $type ] ) ? $map[ $type ] : __( 'period', 'sales-lens' );
	}
}
