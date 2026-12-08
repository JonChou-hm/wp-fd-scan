<?php
/**
 * WordPress Abilities API (WordPress 6.9 and later). AI assistants and other tools connected to this site can read
 * the Google rating and reviews, get the code that shows them on a page, refresh them, set the plugin up and check
 * the review requests after WooCommerce orders and after appointments, each with the same capability as the
 * matching admin screen. The abilities only
 * answer the site's own clients; they send nothing anywhere.
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_Abilities {

	const CATEGORY = 'featherstar';
	const ID_RE    = '^[A-Za-z0-9_-]{4,64}$';

	public static function init() {
		// These actions only exist from WordPress 6.9 on; on older sites nothing is registered. The callbacks also
		// check that the functions exist, in case another plugin fires the actions on an older WordPress.
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Google reviews (Featherstar)', 'featherstar-widget-for-google-reviews' ),
				'description' => __( 'Read the Google rating and reviews shown on this site, add them to pages, and set up the Featherstar plugin.', 'featherstar-widget-for-google-reviews' ),
			)
		);
	}

	public static function register() {
		$widget_id = array(
			'type'        => 'string',
			'pattern'     => self::ID_RE,
			'description' => __( 'A Featherstar widget ID. Leave it out to use the one set under Featherstar → Reviews widget.', 'featherstar-widget-for-google-reviews' ),
		);
		$only_id   = array(
			'type'                 => 'object',
			'properties'           => array( 'widget_id' => $widget_id ),
			'additionalProperties' => false,
			'default'              => array(),
		);
		$read      = array( 'readonly' => true, 'destructive' => false, 'idempotent' => true );
		$write     = array( 'readonly' => false, 'destructive' => false, 'idempotent' => true );

		self::add(
			'featherstar/get-review-summary',
			array(
				'label'               => __( 'Get the Google rating', 'featherstar-widget-for-google-reviews' ),
				'description'         => __( 'Returns the business name, its average Google rating, the number of Google reviews, the link to all reviews on Google, the link where customers write a review, and when this site last downloaded the reviews.', 'featherstar-widget-for-google-reviews' ),
				'input_schema'        => $only_id,
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'widget_id'        => array( 'type' => 'string' ),
						'business_name'    => array( 'type' => 'string' ),
						'rating'           => array( 'type' => 'number' ),
						'review_count'     => array( 'type' => 'integer' ),
						'reviews_url'      => array( 'type' => 'string' ),
						'write_review_url' => array( 'type' => 'string' ),
						'shown_on_site'    => array( 'type' => 'boolean' ),
						'last_downloaded'  => array(
							'type'        => 'string',
							'description' => 'ISO 8601, UTC',
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'summary' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'meta'                => self::meta( $read ),
			)
		);

		self::add(
			'featherstar/list-reviews',
			array(
				'label'               => __( 'List Google reviews', 'featherstar-widget-for-google-reviews' ),
				'description'         => __( 'Returns the most recent Google reviews this site has: reviewer name, stars, text, date and the owner\'s reply. Optional: only reviews with at least some stars, only reviews with text, and how many (1–50, default 10).', 'featherstar-widget-for-google-reviews' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'widget_id'      => $widget_id,
						'min_stars'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 5,
						),
						'only_with_text' => array( 'type' => 'boolean' ),
						'limit'          => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 50,
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'business_name' => array( 'type' => 'string' ),
						'rating'        => array( 'type' => 'number' ),
						'review_count'  => array( 'type' => 'integer' ),
						'reviews'       => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'author' => array( 'type' => 'string' ),
									'stars'  => array( 'type' => array( 'integer', 'null' ) ),
									'text'   => array( 'type' => 'string' ),
									'date'   => array( 'type' => 'string' ),
									'reply'  => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
				'execute_callback'    => array( __CLASS__, 'reviews' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'meta'                => self::meta( $read ),
			)
		);

		self::add(
			'featherstar/get-embed-code',
			array(
				'label'               => __( 'Get the code that shows Google reviews', 'featherstar-widget-for-google-reviews' ),
				'description'         => __( 'Returns a shortcode and block markup that show the Google reviews in a post, page or template. Add the block markup to the content to place the reviews. Layouts: grid, list, masonry, carousel, slider (one review at a time), badge, inline (one line of stars), button ("Review us") and popup (in a corner). Leave settings out to use the ones chosen in the Featherstar dashboard.', 'featherstar-widget-for-google-reviews' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'widget_id' => $widget_id,
						'layout'    => array(
							'type' => 'string',
							'enum' => Featherstar_Render::LAYOUTS,
						),
						'theme'     => array(
							'type' => 'string',
							'enum' => Featherstar_Render::THEMES,
						),
						'max'       => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 50,
							'description' => __( 'How many reviews to show at most.', 'featherstar-widget-for-google-reviews' ),
						),
					),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'shortcode' => array( 'type' => 'string' ),
						'block'     => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'embed' ),
				'permission_callback' => array( __CLASS__, 'can_edit' ),
				'meta'                => self::meta( $read ),
			)
		);

		self::add(
			'featherstar/refresh-reviews',
			array(
				'label'               => __( 'Download the latest Google reviews', 'featherstar-widget-for-google-reviews' ),
				'description'         => __( 'Downloads the latest copy of the reviews from Featherstar now instead of waiting for the daily update. Featherstar itself updates them from Google once a day.', 'featherstar-widget-for-google-reviews' ),
				'input_schema'        => $only_id,
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'widget_id'       => array( 'type' => 'string' ),
						'review_count'    => array( 'type' => 'integer' ),
						'last_downloaded' => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => array( __CLASS__, 'refresh' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => self::meta( $write ),
			)
		);

		self::add(
			'featherstar/update-settings',
			array(
				'label'               => __( 'Change the Featherstar settings', 'featherstar-widget-for-google-reviews' ),
				'description'         => __( 'Sets the widget whose reviews the site shows by default (its ID is in the Featherstar dashboard at featherstar.app; demo_en shows fictional demo reviews), and whether a small "by Featherstar" link appears below the reviews (off unless switched on). Returns the saved settings.', 'featherstar-widget-for-google-reviews' ),
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'widget_id'   => array(
							'type'        => 'string',
							'pattern'     => '^([A-Za-z0-9_-]{4,64})?$',
							'description' => __( 'The widget ID; an empty string removes it.', 'featherstar-widget-for-google-reviews' ),
						),
						'show_credit' => array( 'type' => 'boolean' ),
					),
					'additionalProperties' => false,
					'minProperties'        => 1,
				),
				'output_schema'       => self::settings_schema(),
				'execute_callback'    => array( __CLASS__, 'update_settings' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'meta'                => self::meta( $write ),
			)
		);

		if ( class_exists( 'Featherstar_Review_Requests' ) && class_exists( 'WooCommerce' ) ) {
			self::add(
				'featherstar/get-review-request-status',
				array(
					'label'               => __( 'Get the WooCommerce review request status', 'featherstar-widget-for-google-reviews' ),
					'description'         => __( 'Says whether customers are emailed a Google review request after completed orders, after how many days, which permission is used, how it works with WooCommerce\'s own review request email, how many requests went out, and whether packing slips carry a Google review QR code. Read only: changes are made in Featherstar → Review requests.', 'featherstar-widget-for-google-reviews' ),
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => array(
							'enabled'                  => array( 'type' => 'boolean' ),
							'days_after_completion'    => array( 'type' => 'integer' ),
							'permission'               => array(
								'type' => 'string',
								'enum' => array( 'checkbox', 'existing_customer' ),
							),
							'woocommerce_review_email' => array(
								'type'        => 'string',
								'enum'        => array( 'off', 'combined', 'both', 'block_editor' ),
								'description' => 'off: WooCommerce sends no review email of its own; combined: the Google button rides in it; both: two emails; block_editor: two emails, the button cannot be added yet.',
							),
							'review_link'              => array( 'type' => 'string' ),
							'requests_sent'            => array( 'type' => 'integer' ),
							'last_sent'                => array( 'type' => 'string' ),
							'packing_slip_qr_code'     => array( 'type' => 'boolean' ),
						),
					),
					'execute_callback'    => array( __CLASS__, 'review_requests' ),
					'permission_callback' => array( __CLASS__, 'can_manage_shop' ),
					'meta'                => self::meta( $read ),
				)
			);
		}

		if ( class_exists( 'Featherstar_Booking_Requests' ) && Featherstar_Booking_Requests::sources() ) {
			self::add(
				'featherstar/get-booking-review-request-status',
				array(
					'label'               => __( 'Get the review request status after appointments', 'featherstar-widget-for-google-reviews' ),
					'description'         => __( 'Says whether customers of the booking plugin (Amelia, Bookly or LatePoint) are emailed a Google review request after their appointment, after how many days, which permission is used, how many requests went out, and what happened to the latest appointments. Read only: changes are made under Featherstar → Review requests.', 'featherstar-widget-for-google-reviews' ),
					'output_schema'       => array(
						'type'       => 'object',
						'properties' => array(
							'enabled'                => array( 'type' => 'boolean' ),
							'booking_plugins'        => array(
								'type'  => 'array',
								'items' => array( 'type' => 'string' ),
							),
							'days_after_appointment' => array( 'type' => 'integer' ),
							'permission'             => array(
								'type' => 'string',
								'enum' => array( 'checkbox', 'existing_customer' ),
							),
							'review_link'            => array( 'type' => 'string' ),
							'requests_sent'          => array( 'type' => 'integer' ),
							'latest'                 => array(
								'type'        => 'array',
								'description' => 'The 10 latest appointments handled, newest first. result: sent, failed, no_email, no_consent, unsubscribed, recent (a request in the last 12 months), skipped (by a filter), no_link, sending.',
								'items'       => array(
									'type'       => 'object',
									'properties' => array(
										'time'    => array( 'type' => 'string' ),
										'booking' => array( 'type' => 'string' ),
										'result'  => array( 'type' => 'string' ),
									),
								),
							),
						),
					),
					'execute_callback'    => array( 'Featherstar_Booking_Requests', 'status' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
					'meta'                => self::meta( $read ),
				)
			);
		}
	}

	private static function add( $name, $args ) {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$args['category'] = self::CATEGORY;
		wp_register_ability( $name, $args );
	}

	/** Offered to the REST API and to AI clients (the MCP adapter); the permission callbacks still apply. */
	private static function meta( $annotations ) {
		return array(
			'annotations'  => $annotations,
			'show_in_rest' => true,
			'public'       => true,
			'mcp'          => array( 'public' => true ),
		);
	}

	private static function settings_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'widget_id'     => array( 'type' => 'string' ),
				'show_credit'   => array( 'type' => 'boolean' ),
				'business_name' => array( 'type' => 'string' ),
			),
		);
	}

	public static function can_edit() {
		return current_user_can( 'edit_posts' );
	}

	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	public static function can_manage_shop() {
		return current_user_can( 'manage_woocommerce' );
	}

	private static function requested_id( $input ) {
		return is_array( $input ) && ! empty( $input['widget_id'] ) ? (string) $input['widget_id'] : Featherstar_Plugin::default_widget_id();
	}

	/** @return array|WP_Error The widget ID and its snapshot, or what to do. */
	private static function snapshot( $input ) {
		$id = self::requested_id( $input );
		if ( '' === $id ) {
			return self::no_widget();
		}
		$snap = Featherstar_Snapshot::get( $id );
		if ( ! $snap ) {
			/* translators: %s: why the download failed and what to do */
			return new WP_Error( 'featherstar_not_downloaded', sprintf( __( 'The reviews for this widget could not be downloaded. %s', 'featherstar-widget-for-google-reviews' ), Featherstar_Snapshot::error_message( $id ) ) );
		}
		return array( $id, $snap );
	}

	private static function no_widget() {
		return new WP_Error( 'featherstar_no_widget', __( 'No widget is set yet. Create one at featherstar.app and save its ID under Featherstar → Reviews widget (or with featherstar/update-settings). demo_en shows fictional demo reviews.', 'featherstar-widget-for-google-reviews' ) );
	}

	private static function downloaded_at( $id ) {
		$status = Featherstar_Snapshot::status( $id );
		return ! empty( $status['fetched_at'] ) ? gmdate( 'c', (int) $status['fetched_at'] ) : '';
	}

	public static function summary( $input = null ) {
		$s = self::snapshot( $input );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		list( $id, $snap ) = $s;
		$src               = (array) $snap['source'];
		return array(
			'widget_id'        => $id,
			'business_name'    => (string) ( $src['name'] ?? '' ),
			'rating'           => (float) ( $src['rating'] ?? 0 ),
			'review_count'     => (int) ( $src['total'] ?? 0 ),
			'reviews_url'      => (string) ( $src['url'] ?? '' ),
			'write_review_url' => (string) ( $src['review_url'] ?? '' ),
			'shown_on_site'    => 'active' === ( $snap['status'] ?? '' ),
			'last_downloaded'  => self::downloaded_at( $id ),
		);
	}

	public static function reviews( $input = null ) {
		$s = self::snapshot( $input );
		if ( is_wp_error( $s ) ) {
			return $s;
		}
		list( , $snap ) = $s;
		$min            = isset( $input['min_stars'] ) ? (int) $input['min_stars'] : 1;
		$text           = ! empty( $input['only_with_text'] );
		$limit          = isset( $input['limit'] ) ? (int) $input['limit'] : 10;
		$out            = array();
		foreach ( (array) $snap['reviews'] as $r ) {
			if ( ! is_array( $r ) ) {
				continue;
			}
			$stars = isset( $r['stars'] ) && null !== $r['stars'] ? (int) $r['stars'] : null;
			// A Facebook recommendation counts as 5 stars, a non-recommendation as 1, as in the widget.
			$score = null !== $stars ? $stars : ( ! empty( $r['recommends'] ) ? 5 : 1 );
			if ( $score < $min || ( $text && '' === trim( (string) ( $r['text'] ?? '' ) ) ) ) {
				continue;
			}
			$out[] = array(
				'author' => (string) ( $r['author'] ?? '' ),
				'stars'  => $stars,
				'text'   => (string) ( $r['text'] ?? '' ),
				'date'   => (string) ( $r['time'] ?? '' ),
				'reply'  => (string) ( $r['reply'] ?? '' ),
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		$src = (array) $snap['source'];
		return array(
			'business_name' => (string) ( $src['name'] ?? '' ),
			'rating'        => (float) ( $src['rating'] ?? 0 ),
			'review_count'  => (int) ( $src['total'] ?? 0 ),
			'reviews'       => $out,
		);
	}

	public static function embed( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$atts  = array();
		$block = array();
		if ( ! empty( $input['widget_id'] ) ) {
			$atts['id']        = (string) $input['widget_id'];
			$block['widgetId'] = (string) $input['widget_id'];
		}
		foreach ( array( 'layout', 'theme' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$atts[ $key ]  = (string) $input[ $key ];
				$block[ $key ] = (string) $input[ $key ];
			}
		}
		if ( ! empty( $input['max'] ) ) {
			$atts['max']  = (string) (int) $input['max'];
			$block['max'] = (int) $input['max'];
		}
		$shortcode = '[featherstar';
		foreach ( $atts as $key => $value ) {
			$shortcode .= ' ' . $key . '="' . $value . '"';
		}
		return array(
			'shortcode' => $shortcode . ']',
			'block'     => '<!-- wp:featherstar/reviews ' . ( $block ? wp_json_encode( $block ) . ' ' : '' ) . '/-->',
		);
	}

	public static function refresh( $input = null ) {
		$id = self::requested_id( $input );
		if ( '' === $id ) {
			return self::no_widget();
		}
		$data = Featherstar_Snapshot::fetch( $id, true );
		if ( ! $data ) {
			/* translators: %s: why the download failed and what to do */
			return new WP_Error( 'featherstar_refresh_failed', sprintf( __( 'The reviews could not be downloaded. %s', 'featherstar-widget-for-google-reviews' ), Featherstar_Snapshot::error_message( $id ) ) );
		}
		return array(
			'widget_id'       => $id,
			'review_count'    => (int) ( $data['source']['total'] ?? 0 ),
			'last_downloaded' => self::downloaded_at( $id ),
		);
	}

	public static function update_settings( $input = null ) {
		$input   = is_array( $input ) ? $input : array();
		$current = (array) get_option( Featherstar_Plugin::OPTION, array() );
		$next    = array(
			'widget_id'   => isset( $current['widget_id'] ) ? (string) $current['widget_id'] : '',
			'show_credit' => empty( $current['show_credit'] ) ? 0 : 1,
		);
		if ( array_key_exists( 'widget_id', $input ) ) {
			$id = trim( (string) $input['widget_id'] );
			if ( '' !== $id && ! Featherstar_Snapshot::valid_id( $id ) ) {
				return new WP_Error( 'featherstar_unknown_widget', __( 'That does not look like a Featherstar widget ID.', 'featherstar-widget-for-google-reviews' ) );
			}
			if ( '' !== $id && ! Featherstar_Snapshot::fetch( $id, true ) ) {
				/* translators: %s: why the download failed and what to do */
				return new WP_Error( 'featherstar_unknown_widget', sprintf( __( 'The widget could not be downloaded from Featherstar, so nothing was changed. %s', 'featherstar-widget-for-google-reviews' ), Featherstar_Snapshot::error_message( $id ) ) );
			}
			$next['widget_id'] = $id;
		}
		if ( array_key_exists( 'show_credit', $input ) ) {
			$next['show_credit'] = $input['show_credit'] ? 1 : 0;
		}
		update_option( Featherstar_Plugin::OPTION, $next );
		$snap = '' !== $next['widget_id'] ? Featherstar_Snapshot::get( $next['widget_id'] ) : null;
		return array(
			'widget_id'     => $next['widget_id'],
			'show_credit'   => (bool) $next['show_credit'],
			'business_name' => $snap ? (string) ( $snap['source']['name'] ?? '' ) : '',
		);
	}

	public static function review_requests( $input = null ) {
		$s     = Featherstar_Review_Requests::settings();
		$stats = Featherstar_Review_Requests::stats();
		$state = Featherstar_Review_Requests::woocommerce_request_state();
		if ( 'off' === $state ) {
			$with = 'off';
		} elseif ( 'block' === $state ) {
			$with = 'block_editor';
		} else {
			$with = 'combine' === $s['with_wc'] ? 'combined' : 'both';
		}
		return array(
			'enabled'                  => (bool) $s['enabled'],
			'days_after_completion'    => (int) $s['delay'],
			'permission'               => (string) $s['consent'],
			'woocommerce_review_email' => $with,
			'review_link'              => Featherstar_Review_Requests::review_url(),
			'requests_sent'            => $stats['orders'],
			'last_sent'                => $stats['last'] ? gmdate( 'c', (int) $stats['last'] ) : '',
			'packing_slip_qr_code'     => class_exists( 'Featherstar_Review_QR' ) && Featherstar_Review_QR::active(),
		);
	}
}
