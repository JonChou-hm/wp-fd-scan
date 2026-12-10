<?php

namespace GSTEAM;

/**
 * Protect direct access
 */
if ( ! defined( 'ABSPATH' ) ) exit;

class Shortcode {

	public function __construct() {

		// Ajax Filter
		add_action('wp_ajax_gsteam_filter_members', [ $this, 'filter_team_members' ]);
		add_action('wp_ajax_nopriv_gsteam_filter_members', [ $this, 'filter_team_members' ]);

		// Load More Button and Infinite Scroll
		add_action('wp_ajax_gsteam_load_more_members', [ $this, 'load_more_team_members' ]);
		add_action('wp_ajax_nopriv_gsteam_load_more_members', [ $this, 'load_more_team_members' ]);

		// Ajax Pagination
		add_action('wp_ajax_gsteam_ajax_pagination', [ $this, 'ajax_pagination' ]);
		add_action('wp_ajax_nopriv_gsteam_ajax_pagination', [ $this, 'ajax_pagination' ]);

		add_filter( 'post_thumbnail_html', [ $this, 'gsteam_post_thumbnail_html' ], 999999 );
		add_filter( 'posts_clauses', [ $this, 'gsteam_featured_priority_posts_clauses' ], 20, 2 );
		add_shortcode( 'gsteam', [ $this, 'shortcode' ] );		

		if ( gtm_fs()->is_paying_or_trial() ) {
			add_shortcode( 'gs_team_sidebar', [ $this, 'sidebar_shortcode' ] );		
		}
	}

	
	/**
	 * Shortcode IDs are used in HTML attributes, element IDs, transient keys and
	 * query args. Keep letters, numbers, "_" and "-" only.
	 */
	public static function sanitize_shortcode_id( $id ) {
		if ( ! is_scalar( $id ) ) return '';
		return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $id );
	}

	/**
	 * Settings that only live in a transient (builder preview, blocks, Ajax) are
	 * stored under our own prefix, so a shortcode ID can never point at, read or
	 * overwrite a transient that belongs to WordPress or another plugin.
	 */
	public static function settings_transient_key( $id ) {
		return substr( 'gsteam_cfg_' . self::sanitize_shortcode_id( $id ), 0, 160 );
	}

	/**
	 * Front-end Ajax requests are anonymous, and the nonce is printed on every
	 * page, so every value in them is untrusted. Clamp the numbers.
	 */
	private static function ajax_int( $key, $max = null, $min = 0 ) {
		$value = isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? (int) $_POST[ $key ] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by the caller.
		$value = max( $min, $value );
		if ( null !== $max ) $value = min( $max, $value );
		return $value;
	}

	private static function ajax_max_per_page() {
		return max( 1, (int) apply_filters( 'gs_team_ajax_max_items', 1000 ) );
	}

	/**
	 * Only known filter keys, only plain text (or a list of plain text) values.
	 */
	private static function ajax_filters() {

		$raw = isset( $_POST['filters'] ) ? wp_unslash( $_POST['filters'] ) : []; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.

		if ( ! is_array( $raw ) ) return [];

		$allowed = [
			'search', 'tagSearch', 'companySearch', 'designation', 'group', 'language', 'location',
			'gender', 'specialty', 'extra_one', 'extra_two', 'extra_three', 'extra_four', 'extra_five',
		];

		$filters = [];

		foreach ( $allowed as $key ) {

			if ( ! isset( $raw[ $key ] ) ) continue;

			$value = $raw[ $key ];

			if ( is_array( $value ) ) {
				$value = array_values( array_filter( array_map( function ( $v ) {
					return is_scalar( $v ) ? sanitize_text_field( (string) $v ) : '';
				}, array_slice( $value, 0, 50 ) ), 'strlen' ) );
			} elseif ( is_scalar( $value ) ) {
				$value = sanitize_text_field( (string) $value );
			} else {
				continue;
			}

			if ( $value === '' || $value === [] ) continue;

			$filters[ $key ] = $value;
		}

		return $filters;
	}

	public function filter_team_members(){
		if( ! check_ajax_referer('gsteam_user_action') ) wp_send_json_error( __('Unauthorised Request', 'gsteam'), 401 );

		$shortcode_id = self::sanitize_shortcode_id( $_POST['shortcode_id'] ?? '' );
		$is_preview = is_numeric($shortcode_id) ? false : true;
		
		$filters = self::ajax_filters();
		$posts_per_page = self::ajax_int( 'posts_per_page', self::ajax_max_per_page() );
		
		$team_members = $this->shortcode( array( 'id'=> $shortcode_id, 'preview' => $is_preview ), array( 'filters' => $filters, 'posts_per_page' => $posts_per_page, 'paged' => '' ) );

		$found_members = $GLOBALS['gs_team_loop']->found_posts;
		
		$pagination = get_ajax_pagination( $shortcode_id, $posts_per_page, 1 );

		wp_send_json_success(array( 'teamMembers' => $team_members, 'pagination' => $pagination, 'foundMembers' => $found_members ), 200 );
		wp_die();
	}

	public function load_more_team_members(){
		if( ! check_ajax_referer('gsteam_user_action') ) wp_send_json_error( __('Unauthorised Request', 'gsteam'), 401 );

		$shortcode_id = self::sanitize_shortcode_id( $_POST['shortcodeId'] ?? '' );
		$is_preview = is_numeric($shortcode_id) ? false : true;

		$filters = self::ajax_filters();
		$load_per_action = self::ajax_int( 'loadPerAction', self::ajax_max_per_page() );
		$offset = self::ajax_int( 'offset', 100000 );
		
		$team_members = $this->shortcode( array( 'id'=> $shortcode_id, 'preview' => $is_preview ), array( 'filters' => $filters, 'load_per_action' => $load_per_action, 'offset' => $offset ) );

		$found_members = $GLOBALS['gs_team_loop']->found_posts;

		wp_send_json_success(array( 'teamMembers' => $team_members, 'foundMembers' => $found_members ), 200 );
		wp_die();
	}

	public function ajax_pagination(){
		if( ! check_ajax_referer('gsteam_user_action') ) wp_send_json_error( __('Unauthorised Request', 'gsteam'), 401 );

		$shortcode_id = self::sanitize_shortcode_id( $_POST['shortcode_id'] ?? '' );
		$is_preview = is_numeric($shortcode_id) ? false : true;

		$posts_per_page = self::ajax_int( 'posts_per_page', self::ajax_max_per_page() );
		$paged = self::ajax_int( 'paged', 100000, 1 );

		$filters = self::ajax_filters();
		
		$team_members = $this->shortcode( array( 'id'=> $shortcode_id, 'preview' => $is_preview ), array( 'filters' => $filters, 'paged' => $paged, 'posts_per_page' => $posts_per_page ) );

		$found_members = $GLOBALS['gs_team_loop']->found_posts;

		$pagination = get_ajax_pagination( $shortcode_id, $posts_per_page, $paged );

		wp_send_json_success(array( 'teamMembers' => $team_members, 'pagination' => $pagination, 'foundMembers' => $found_members ), 200 );
		wp_die();
	}

	function gsteam_post_thumbnail_html( $html ) {
		remove_all_filters( 'post_thumbnail_html' );
		return $html;
	}

	function gsteam_featured_priority_posts_clauses( $clauses, $query ) {
		if ( ! $query->get( 'gs_team_featured_priority_sort' ) ) {
			return $clauses;
		}

		global $wpdb;

		if ( false === strpos( $clauses['join'], 'gs_team_featured_meta' ) ) {
			$clauses['join'] .= " LEFT JOIN {$wpdb->postmeta} AS gs_team_featured_meta ON ({$wpdb->posts}.ID = gs_team_featured_meta.post_id AND gs_team_featured_meta.meta_key = '_gs_team_featured')";
		}

		$existing_orderby = trim( $clauses['orderby'] );

		if ( empty( $existing_orderby ) ) {
			$existing_orderby = "{$wpdb->posts}.post_date DESC";
		}

		$clauses['orderby'] = "
			CASE
				WHEN gs_team_featured_meta.meta_value = '1' THEN 0
				ELSE 1
			END ASC,
			{$existing_orderby}
		";

		return $clauses;
	}

	function add_company_search_element( $theme ) {
		if ( in_array( $theme, ['gs_tm_theme21_dense'] ) ) return;
		$tag = 'span';
		printf( '<%1$s class="gs-team-member--company" style="display:none!important">%2$s</%1$s>', $tag, esc_html( get_post_meta( get_the_ID(), '_gs_com', true ) ) );
	}

	function add_zip_codes_search_element( $theme ) {
		if ( in_array( $theme, ['gs_tm_theme21_dense'] ) ) return;
		$tag = 'span';
		printf( '<%1$s class="gs-team-member--zip-codes" style="display:none!important">%2$s</%1$s>', $tag, esc_html( get_post_meta( get_the_ID(), '_gs_zip_code', true ) ) );
	}

	function add_tags_search_element( $theme ) {
		if ( in_array( $theme, ['gs_tm_theme21_dense'] ) ) return;
		$tag = 'span';

        $terms = get_the_terms( get_the_ID(), 'gs_team_tag' );
        $terms = ( empty( $terms ) || is_wp_error( $terms ) ) ? '' : join( ' ', wp_list_pluck($terms, 'name') );

		printf( '<%1$s class="gs-team-member--tags" style="display:none!important">%2$s</%1$s>', $tag, esc_html( $terms ) );
	}
	
	function shortcode( $atts, $ajax_datas = array() ) {

		$inline_settings = null;

		// Self-contained render path (Gutenberg block settings — no shortcode DB).
		if ( ! empty( $atts['settings'] ) ) {
			$inline_settings = $atts['settings'];

			if ( is_string( $inline_settings ) ) {
				$decoded = json_decode( wp_unslash( $inline_settings ), true );
				$inline_settings = is_array( $decoded ) ? $decoded : [];
			}

			if ( ! is_array( $inline_settings ) ) {
				$inline_settings = [];
			}

			if ( empty( $atts['id'] ) ) {
				$atts['id'] = 'gstb_' . substr( md5( wp_json_encode( $inline_settings ) ), 0, 20 );
			}

			// Persist for ajax filter / pagination / load-more (non-numeric IDs use transient path).
			set_transient(
				self::settings_transient_key( $atts['id'] ),
				plugin()->builder->validate_shortcode_settings( $inline_settings ),
				0
			);
		}

		// The ID ends up in HTML attributes, element IDs, option/transient keys and
		// query args, so only letters, numbers, "_" and "-" are ever allowed.
		$atts['id'] = isset( $atts['id'] ) ? self::sanitize_shortcode_id( $atts['id'] ) : '';

		if ( empty( $atts['id'] ) ) {
			return __( 'No shortcode ID found', 'gsteam' );
		}

		$is_preview = ! empty( $atts['preview'] );
	
		$settings = (array) $this->get_shortcode_settings( $atts['id'], $is_preview, $inline_settings );
	
		// By default force mode
		$force_asset_load = true;
	
		if ( ! $is_preview ) {
		
			// For Asset Generator
			$main_post_id = gsTeamAssetGenerator()->get_current_page_id();
	
			$asset_data = gsTeamAssetGenerator()->get_assets_data( $main_post_id );
	
			if ( empty($asset_data) ) {
				// Saved assets not found
				// Force load the assets for first time load
				// Generate the assets for later use
				gsTeamAssetGenerator()->generate( $main_post_id, $settings );
			} else {
				// Saved assets found
				// Stop force loading the assets
				// Leave the job for Asset Loader
				$force_asset_load = false;
			}
	
		}
	
		$gs_member_nxt_prev 			= getoption( 'gs_member_nxt_prev', 'off' );
		$single_page_style 				= getoption( 'single_page_style', 'default' );
		$gs_member_search_all_fields 	= getoption( 'gs_member_search_all_fields', 'off' );
		$gs_member_enable_multilingual 	= getoption( 'gs_member_enable_multilingual', 'off' );
		$default_link_type 				= getoption( 'single_link_type', 'single_page' );
	
		$gs_teamfliter_designation 	= get_translation( 'gs_teamfliter_designation' );
		$gs_teamfliter_name 		= get_translation( 'gs_teamfliter_name' );
		$gs_teamfliter_company 		= get_translation( 'gs_teamfliter_company' );
		$gs_teamfliter_zip 			= get_translation( 'gs_teamfliter_zip' );
		$gs_teamfliter_tag 			= get_translation( 'gs_teamfliter_tag' );
		$gs_teamcom_meta 			= get_translation( 'gs_teamcom_meta' );
		$gs_teamadd_meta 			= get_translation( 'gs_teamadd_meta' );
		$gs_teamlandphone_meta 		= get_translation( 'gs_teamlandphone_meta' );
		$gs_teamcellPhone_meta 		= get_translation( 'gs_teamcellPhone_meta' );
		$gs_teamemail_meta 			= get_translation( 'gs_teamemail_meta' );
		$gs_team_zipcode_meta 		= get_translation( 'gs_team_zipcode_meta' );
		$gs_team_follow_me_on 		= get_translation( 'gs_team_follow_me_on' );
		
		$gs_team_read_on 			= get_translation( 'gs_team_read_on' );
		$gs_team_more 				= get_translation( 'gs_team_more' );
		$gs_team_vcard_txt 			= get_translation( 'gs_team_vcard_txt' );
	
		$gs_team_reset_filters_txt 	= get_translation( 'gs_team_reset_filters_txt' );
		$gs_team_next_txt 			= get_translation( 'gs_team_next_txt' );
		$gs_team_prev_txt 			= get_translation( 'gs_team_prev_txt' );
		
		if ( get_query_var('paged') ) {
			$gs_tm_paged = get_query_var('paged');
		} elseif ( get_query_var('page') ) { // 'page' is used instead of 'paged' on Static Front Page
			$gs_tm_paged = get_query_var('page');
		} else {
			$gs_tm_paged = 1;
		}
	
		global $popup_style;
	
		// Extracting shortcode attributes.
		extract( $settings );

		if ( empty( $visibility_settings ) || ! is_array( $visibility_settings ) ) {
			$visibility_settings = plugin()->builder->get_visibility_defaults( $gs_team_theme, $settings );
		}

		$GLOBALS['gs_team_visibility_settings'] = $visibility_settings;
		$GLOBALS['gs_team_shortcode_settings']  = $settings;
		$GLOBALS['gs_team_visibility_group']    = 'initial';

		$hide_empty = $taxonomy_hide_empty === 'on';
	
		$_carousel_enabled 	= $carousel_enabled == 'on';
		$_filter_enabled 	= ! $_carousel_enabled && $filter_enabled == 'on';
		$_drawer_enabled 	= false;
		$_panel_enabled 	= false;
		$_popup_enabled 	= false;
	
		if ( $gs_member_name_is_linked == 'on' ) {
		
			if ( $gs_member_link_type == 'default' ) {
				if ( $default_link_type == 'none' ) $gs_member_name_is_linked = 'off';
			}
	
			if ( ! gtm_fs()->is_paying_or_trial() ) {
				if ( $gs_member_link_type == 'popup' ) $popup_style = 'default';
				if ( in_array($gs_member_link_type, ['panel', 'drawer', 'custom']) ) $gs_member_link_type = 'default';
			}
	
			$_drawer_enabled = ( ! $_carousel_enabled && ! $_filter_enabled && $gs_member_link_type == 'drawer' );
			$_panel_enabled = $gs_member_link_type == 'panel';
			$_popup_enabled = $gs_member_link_type == 'popup';
		}
	
		if ( in_array( $gs_team_theme, ['gs_tm_theme19'] ) ) {
			$_panel_enabled = true;
		}
	
		$carousel_navs_enabled = $carousel_navs_enabled == 'on';
		$carousel_dots_enabled = $carousel_dots_enabled == 'on';
	
		if ( empty($fitler_all_text) ) $fitler_all_text = 'All';
	
		if ( ! gtm_fs()->is_paying_or_trial() && $gs_member_link_type == 'popup' ) $popup_style = 'default';
	
		$args = [
			'order'          => sanitize_text_field( $order ),
			'orderby'        => sanitize_text_field( $orderby ),
			'posts_per_page' => (int) $num,
			'paged'          => (int) $gs_tm_paged,
			'tax_query' 	=> [],
		];

		if( $enable_featuring === 'on' ){
		    $args['gs_team_featured_priority_sort'] = true;
		}
	
		// Include and Exclude (Query tab): members must have one of the included terms and none of the excluded ones.
		foreach ( Shortcode::taxonomy_query_keys() as $taxonomy => $keys ) {

			if ( ! taxonomy_exists( $taxonomy ) ) continue;

			$include = array_map( 'intval', string_to_array( (string) ( $settings[ $keys['include'] ] ?? '' ) ) );
			$exclude = array_map( 'intval', string_to_array( (string) ( $settings[ $keys['exclude'] ] ?? '' ) ) );

			if ( ! empty( $include ) ) {
				$args['tax_query'][] = [
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $include,
				];
			}

			if ( ! empty( $exclude ) ) {
				$args['tax_query'][] = [
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $exclude,
					'operator' => 'NOT IN',
				];
			}
		}

		if ( in_array( $gs_team_theme, ['gs_tm_theme7', 'gs_tm_theme9', 'gs_tm_theme12', 'gs_tm_theme13', 'gs_tm_theme14', 'gs_tm_theme15', 'gs_tm_theme16', 'gs_tm_theme19', 'gs_tm_theme21', 'gs_tm_theme21_dense', 'gs_tm_theme22', 'gs_tm_theme23', 'gs_tm_theme24', 'gs_tm_theme25', 'gs_tm_drawer2'] ) ) {
			$gs_member_pagination = 'off';
		}
		
		if ( in_array( $gs_team_theme, ['gs_tm_theme9', 'gs_tm_theme22'] ) ) {
			$gs_team_filter_type = 'normal-filter';
		}

		$table_themes = ['gs-team-table-one', 'gs-team-table-two', 'gs-team-table-three', 'gs-team-table-four', 'gs-team-table-five'];

		if ( in_array( $gs_team_theme, $table_themes ) ) {
			$filter_enabled = 'off';
		}


		// FILTER OFF
		if ( 'off' === $filter_enabled ) {

			if ( 'off' === $gs_member_pagination ) {
				$args['posts_per_page'] = (int) $num;
			} elseif ( 'on' === $gs_member_pagination ) {

				if ( wp_doing_ajax() && ! empty($ajax_datas) ) {

					if ( 'ajax-pagination' === $pagination_type ) {
						$args["paged"] = (int) $ajax_datas['paged'];
						$args['posts_per_page'] = (int) $ajax_datas['posts_per_page'];

					} elseif ( in_array( $pagination_type, ['load-more-button', 'load-more-scroll'], true ) ) {
						$args['posts_per_page'] = (int) $ajax_datas['load_per_action'];
						$args['offset'] = (int) $ajax_datas['offset'];
					}

				} else {

					if ( 'normal-pagination' === $pagination_type ) {
						$args['posts_per_page'] = (int) $team_per_page;

						$shortcode_id = $id;
						$paged_var = 'paged' . $shortcode_id;
						$paged = max( 1, $_GET[$paged_var] ?? 1 );
						$args["paged"] = $paged;

					} elseif( 'ajax-pagination' === $pagination_type ){
						$args['posts_per_page'] = (int) $team_per_page;
					} elseif ( in_array( $pagination_type, ['load-more-button', 'load-more-scroll'], true ) ) {
						$args['posts_per_page'] = (int) $initial_items;
					}
				}
			}
		}

		// FILTER ON
		elseif ( 'on' === $filter_enabled ) {

			if ( 'normal-filter' === $gs_team_filter_type ) {
				$args['posts_per_page'] = (int) $num;
			} elseif ( 'ajax-filter' === $gs_team_filter_type ) {

				if ( 'off' === $gs_member_pagination ) {
					$args['posts_per_page'] = (int) $num;
				} elseif ( 'on' === $gs_member_pagination ) {

					if ( wp_doing_ajax() && ! empty( $ajax_datas ) ) {

						if ( 'ajax-pagination' === $pagination_type || 'normal-pagination' === $pagination_type ) {
							$args["paged"] = isset( $ajax_datas['paged'] ) ? (int) $ajax_datas['paged'] : 1;
							$args['posts_per_page'] = isset( $ajax_datas['posts_per_page'] ) ? (int) $ajax_datas['posts_per_page'] : (int) $team_per_page;

						} elseif ( in_array( $pagination_type, ['load-more-button', 'load-more-scroll'], true ) && ! empty($ajax_datas['load_per_action']) ) {
							$args['posts_per_page'] = (int) $ajax_datas['load_per_action'];
							$args['offset'] = (int) $ajax_datas['offset'];
						}

					} else {
						if ( 'ajax-pagination' === $pagination_type || 'normal-pagination' === $pagination_type ) {
							$args['posts_per_page'] = (int) $team_per_page;

						} elseif ( in_array( $pagination_type, ['load-more-button', 'load-more-scroll'], true ) ) {
							$args['posts_per_page'] = (int) $initial_items;
						}
					}
				}
			}
		}


		if( ! empty($ajax_datas['filters']) ){

			if( wp_doing_ajax() ){

				if( 'on' === $gs_member_pagination && empty($ajax_datas['load_per_action']) ){
					if ( in_array( $pagination_type, ['load-more-button', 'load-more-scroll'], true ) ) {
						$args['posts_per_page'] = (int) $initial_items;
					}
				}

				$filters = $ajax_datas['filters'];
				
				if( ! empty($filters['search']) ) {
					// Search through title

					if ( 'on' === $gs_member_search_all_fields ) {
						$args['gs_team_search_all_fields'] = true;
						add_filter( 'posts_search', 'GSTEAM\gs_filter_search_all_fields', 10, 2 );
					} else {
						add_filter( 'posts_search', 'GSTEAM\gs_filter_title_search_only', 10, 2 );
					}

					$args['s'] = $filters['search'];
				}
	
				if( ! empty($filters['tagSearch']) ) {
					// Search through tags
	
					$matched_terms = get_terms([
						'taxonomy'   => 'gs_team_tag',
						'hide_empty' => false,
						'name__like' => $filters['tagSearch'],
					]);
	
					$term_ids = wp_list_pluck($matched_terms, 'term_id');
	
					if( ! empty($term_ids) ) {
						$args['tax_query'][] = [
							'taxonomy' => 'gs_team_tag',
							'field'    => 'term_id',
							'terms'    => $term_ids
						];
					}
				}

				if( ! empty($filters['companySearch']) ) {
					// Search through company
					$args['meta_query'][] = [
						'key'     => '_gs_com',
						'value'   => $filters['companySearch']
					];
				}
	
				if( ! empty($filters['designation']) ) {
					// Search through designation
					$args['meta_query'][] = [
						'key'     => '_gs_des',
						'value'   => $filters['designation']
					];
				}
								
				if( ! empty($filters['group']) ) {
					// Search through group
					$args['tax_query'][] = [
						'taxonomy' => 'gs_team_group',
						'field'    => 'slug',
						'terms'    => $filters['group']
					];
				}
	
				if( ! empty($filters['language']) ) {
					// Search through language
					$args['tax_query'][] = [
						'taxonomy' => 'gs_team_language',
						'field'    => 'slug',
						'terms'    => $filters['language']
					];
				}
				
				if( ! empty($filters['location']) ) {
					// Search through location
					$args['tax_query'][] = [
						'taxonomy' => 'gs_team_location',
						'field'    => 'slug',
						'terms'    => $filters['location']
					];
				}
	
				if( ! empty($filters['gender']) ) {
					// Search through gender
					$args['tax_query'][] = [
						'taxonomy' => 'gs_team_gender',
						'field'    => 'slug',
						'terms'    => $filters['gender']
					];
				}
	
				if( ! empty($filters['specialty']) ) {
					// Search through specialty
					$args['tax_query'][] = [
						'taxonomy' => 'gs_team_specialty',
						'field'    => 'slug',
						'terms'    => $filters['specialty']
					];
				}
	
				if( ! empty($filters['extra_one']) ) {
					// Search through extra_one
					$args['tax_query'][] = [
						'taxonomy' => 'gs_team_extra_one',
						'field'    => 'slug',
						'terms'    => $filters['extra_one']
					];
				}
	
				if( ! empty($filters['extra_two']) ) {
					// Search through extra_two
					$args['tax_query'][] = [
						'taxonomy' => 'gs_team_extra_two',
						'field'    => 'slug',
						'terms'    => $filters['extra_two']
					];
				}
	
				if( ! empty($filters['extra_three']) ) {
					// Search through extra_three
					$args['tax_query'][] = [
						'taxonomy' => 'gs_team_extra_three',
						'field'    => 'slug',
						'terms'    => $filters['extra_three']
					];
				}
	
				if( ! empty($filters['extra_four']) ) {
					// Search through extra_four
					$args['tax_query'][] = [
						'taxonomy' => 'gs_team_extra_four',
						'field'    => 'slug',
						'terms'    => $filters['extra_four']
					];
				}
	
				if( ! empty($filters['extra_five']) ) {
					// Search through extra_five
					$args['tax_query'][] = [
						'taxonomy' => 'gs_team_extra_five',
						'field'    => 'slug',
						'terms'    => $filters['extra_five']
					];
				}

			} else{
				if ( in_array( $pagination_type, ['load-more-button', 'load-more-scroll'], true ) ) {
					$args['posts_per_page'] = (int) $initial_items;
				}
			}

		}
		
		$GLOBALS['gs_team_loop'] = get_query( $args );

		remove_filter( 'posts_search', 'GSTEAM\gs_filter_title_search_only', 10 );
		remove_filter( 'posts_search', 'GSTEAM\gs_filter_search_all_fields', 10 );
	
		if ( ! gtm_fs()->is_paying_or_trial() ) {
			
			$free_themes = wp_list_pluck( Builder::get_free_themes() , 'value' );
			$initial_theme = $gs_team_theme;
	
			if ( ! in_array( $initial_theme, $free_themes ) ) {
				$gs_team_theme		             = 'gs-grid-style-five';
				$gs_member_connect               = 'on';
				$gs_member_name                  = 'on';
				$gs_member_role                  = 'on';
				$gs_member_details               = 'on';

				if ( ! isset( $visibility_settings['initial'] ) || ! is_array( $visibility_settings['initial'] ) ) {
					$visibility_settings['initial'] = [];
				}

				foreach ( [ 'member_name', 'member_designation', 'member_details', 'member_social' ] as $force_field ) {
					$visibility_settings['initial'][ $force_field ] = [
						'desktop'          => true,
						'tablet'           => true,
						'mobile_landscape' => true,
						'mobile'           => true,
					];
				}

				$GLOBALS['gs_team_visibility_settings'] = $visibility_settings;
			}
	
			$carousel_navs_style = 'default';
			$carousel_dots_style = 'default';
	
		}
	
		$data_options = [
			// Side the Grid Panel Slide design opens from. The panel library supports left or right only.
			'panel_side' => ( isset( $panel ) && $panel === 'left' ) ? 'left' : 'right',
			'search_through_all_fields' => $gs_member_search_all_fields,
			'enable_clear_filters' => $gs_member_enable_clear_filters,
			'reset_filters_text' => $gs_team_reset_filters_txt,
			'enable_multi_select' => $gs_member_enable_multi_select,
			'multi_select_ellipsis' => $gs_member_multi_select_ellipsis,
			'next_txt' => $gs_team_next_txt,
			'prev_txt' => $gs_team_prev_txt,
			'carousel_autoplay' => $carousel_autoplay,
			'carousel_autoplay_hover_pause' => $carousel_autoplay_hover_pause,
			'carousel_loop' => $carousel_loop,
			'carousel_autoplay_speed' => (int) $carousel_autoplay_speed,
			'carousel_autoplay_timeout' => (int) $carousel_autoplay_timeout,
			'carousel_items_to_scroll' => (int) $carousel_items_to_scroll,
		];

		if( 'ajax-pagination' === $pagination_type || 'normal-pagination' === $pagination_type ){
			$data_options['team_per_page'] = $team_per_page;
		} elseif( 'load-more-button' === $pagination_type ){
			$data_options['load_per_click'] = $load_per_click;
			$data_options['initial_items'] = $initial_items;
		} elseif( 'load-more-scroll' === $pagination_type ){
			$data_options['per_load'] = $per_load;
			$data_options['initial_items'] = $initial_items;
		}
	
		$theme_class = $gs_team_theme;
	
		if ( $gs_team_theme == 'gs_tm_theme25' ) {
			$theme_class .= ' gs_tm_theme22';
		}
	
		
		$v_2_themes = get_themes_list( 2, 'both', 'value' );
	
		if ( in_array( $gs_team_theme, $v_2_themes ) ) {
			$theme_class .= ' gs_tm_theme_v_2';
		} else {
			$theme_class .= ' gs_tm_theme_v_1';
		}

		
		// Load Template Hooks
		if ( 'on' ==  $gs_member_srch_by_zip ) {
			add_action( 'gs_team_before_member_content', [ $this, 'add_zip_codes_search_element' ] );
		}
		if ( 'on' ==  $gs_member_srch_by_tag ) {
			add_action( 'gs_team_before_member_content', [ $this, 'add_tags_search_element' ] );
		}
		if ( 'on' ==  $gs_member_srch_by_company ) {
			add_action( 'gs_team_before_member_content', [ $this, 'add_company_search_element' ] );
		}

		$img_effect_class = '';

		if ( gtm_fs()->is_paying_or_trial() ) {
			$img_effect_class = "gs-team--img-efect_$image_filter gs-team--img-hover-efect_$hover_image_filter";
		}
	
		ob_start(); ?>
		
		<div id="gs_team_area_<?php echo esc_attr($id); ?>" data-shortcode-id="<?php echo esc_attr($id); ?>" class="wrap gs_team_area gs_team_loading <?php echo esc_attr($theme_class); ?> <?php echo esc_attr($img_effect_class); ?>" data-options="<?php echo esc_attr( wp_json_encode( $data_options ) ); ?>" style="visibility: hidden; opacity: 0;">
	
			<?php
	
			do_action( 'gs_team_template_before__loaded', $gs_team_theme );
	
			if ( ! gtm_fs()->is_paying_or_trial() ) {
				// Once per team, not once per page, so every team with a Pro design gets its note.
				include GSTEAM_PLUGIN_DIR . 'includes/restrict-template.php';
			}
	
			if ( $gs_team_theme == 'gs-grid-style-four') {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
				include Template_Loader::locate_template( 'gs-grid-style-four.php' );
			}
	
			if ( $gs_team_theme == 'gs-grid-style-five') {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
				include Template_Loader::locate_template( 'gs-grid-style-five.php' );
			}
	
			if ( $gs_team_theme == 'gs-team-circle-one') {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
				include Template_Loader::locate_template( 'gs-team-circle-one.php' );
			}
	
			if ( $gs_team_theme == 'gs_tm_theme1' || $gs_team_theme == 'gs_tm_theme2' ) {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
				include Template_Loader::locate_template( 'gs-team-layout-default-1.php' );
			}
	
			if ( $gs_team_theme == 'gs_tm_theme3' || $gs_team_theme == 'gs_tm_theme5' ) {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
	
				include Template_Loader::locate_template( 'gs-team-layout-default-2.php' );
			}
	
			if ( $gs_team_theme == 'gs_tm_theme4' || $gs_team_theme == 'gs_tm_theme6' ) {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
	
				include Template_Loader::locate_template( 'gs-team-layout-default-3.php' );
			}
	
			if ( $gs_team_theme == 'gs_tm_theme20' ) {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
	
				include Template_Loader::locate_template( 'gs-team-layout-grid.php' );
			}
			
			if ( $gs_team_theme == 'gs_tm_theme8' ) {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'popup';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
	
				include Template_Loader::locate_template( 'gs-team-layout-popup.php' );
			}
	
			if ( $gs_team_theme == 'gs_tm_theme7' ) {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
	
				include Template_Loader::locate_template( 'gs-team-layout-slider.php' );
			}
	
			if ( $gs_team_theme == 'gs_tm_grid2' ) {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
	
				include Template_Loader::locate_template( 'gs-team-layout-grid-2.php' );
			}
			
			if ( $gs_team_theme == 'gs_tm_theme18' ) {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
	
				include Template_Loader::locate_template( 'gs-team-layout-list-2.php' );
			}
			
			if ( $gs_team_theme == 'gs_tm_theme17' ) {
				
				if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
				if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
	
				include Template_Loader::locate_template( 'gs-team-layout-list.php' );
			}

	
			if ( gtm_fs()->is_paying_or_trial() ) {

				if ( $gs_team_theme == 'gs-grid-style-one') {
						
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-grid-style-one.php' );
				}
				
				if ( $gs_team_theme == 'gs-grid-style-two') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-grid-style-two.php' );
				}
				
				if ( $gs_team_theme == 'gs-grid-style-three') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-grid-style-three.php' );
				}
					
				if ( $gs_team_theme == 'gs-grid-style-six') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-grid-style-six.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-circle-two') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-circle-two.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-circle-three') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-circle-three.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-circle-four') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-circle-four.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-circle-five') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-circle-five.php' );
				}
					
				if ( $gs_team_theme == 'gs-team-horizontal-one') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-horizontal-one.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-horizontal-two') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-horizontal-two.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-horizontal-three') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-horizontal-three.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-horizontal-four') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-horizontal-four.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-horizontal-five') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-horizontal-five.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-flip-one') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-flip-one.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-flip-two') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-flip-two.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-flip-three') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-flip-three.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-flip-four') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-flip-four.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-flip-five') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-flip-five.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-table-one') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-table-one.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-table-two') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-table-two.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-table-three') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-table-three.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-table-four') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-table-four.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-table-five') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-table-five.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-list-style-one') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-list-style-one.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-list-style-two') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-list-style-two.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-list-style-three') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-list-style-three.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-list-style-four') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-list-style-four.php' );
				}
				
				if ( $gs_team_theme == 'gs-team-list-style-five') {
					
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
					
					include Template_Loader::locate_template( 'pro/gs-team-list-style-five.php' );
				}

				if ( $gs_team_theme == 'gs_tm_theme10' ) {
			
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-greyscale.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme_custom_10' ) {
							
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-custom-ten.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme_custom_11' ) {
							
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-custom-eleven.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme11' ) {
				
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-popup-2.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme22' ) {
					include Template_Loader::locate_template( 'pro/gs-team-layout-filter-3.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme9' ) {
				
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'popup';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-filter.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme12' ) {
				
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'popup';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-filter-2.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme24' ) {
				
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-filter-4.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme19' ) {
					include Template_Loader::locate_template( 'pro/gs-team-layout-panelslide.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme13' || $gs_team_theme == 'gs_tm_drawer2' ) {
				
					$gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-drawer.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme23' ) {
				
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-flip.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme14' ) {
				
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-table.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme15' ) {
				
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-table-box.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme16') {
				
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-table-odd-even.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme21' ) {
				
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-table-filter.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme21_dense' ) {
				
					if ( $gs_member_link_type == 'default' ) $gs_member_link_type = 'single_page';
					if ( $gs_member_name_is_linked != 'on' ) $gs_member_link_type = '';
				
					include Template_Loader::locate_template( 'pro/gs-team-layout-table-filter-dense.php' );
				}
				
				if ( $gs_team_theme == 'gs_tm_theme25' ) {
					include Template_Loader::locate_template( 'pro/gs-team-layout-group-filter.php' );
				}
	
			}
			
			do_action( 'gs_team_template_after__loaded', $gs_team_theme );
	
			wp_reset_postdata();
	
			?>
	
		</div>
		
		<?php

	
		// Fire force asset load when needed
		if ( plugin()->integrations->is_builder_preview() || $force_asset_load ) {

			gsTeamAssetGenerator()->force_enqueue_assets( $settings );
			wp_add_inline_script( 'gs-team-public', "jQuery(document).trigger( 'gsteam:scripts:reprocess' );jQuery(function() { jQuery(document).trigger( 'gsteam:scripts:reprocess' ) })" );

			// Shortcode Custom CSS
			$css = gsTeamAssetGenerator()->get_shortcode_custom_css( $settings );
			if ( !empty($css) ) printf( "<style>%s</style>" , minimize_css_simple($css) );
			
			// Prefs Custom CSS
			$css = gsTeamAssetGenerator()->get_prefs_custom_css();
			if ( !empty($css) ) printf( "<style>%s</style>" , minimize_css_simple($css) );

		}

		return ob_get_clean();
	
	}

	/**
	 * Include and Exclude setting keys for each taxonomy in the Query tab.
	 *
	 * @return array Taxonomy => [ 'include' => setting key, 'exclude' => setting key ].
	 */
	public static function taxonomy_query_keys() {
		return [
			'gs_team_group'       => [ 'include' => 'group',               'exclude' => 'exclude_group' ],
			'gs_team_tag'         => [ 'include' => 'tag',                 'exclude' => 'exclude_tag' ],
			'gs_team_language'    => [ 'include' => 'language',            'exclude' => 'exclude_language' ],
			'gs_team_location'    => [ 'include' => 'location',            'exclude' => 'exclude_location' ],
			'gs_team_specialty'   => [ 'include' => 'specialty',           'exclude' => 'exclude_specialty' ],
			'gs_team_gender'      => [ 'include' => 'gender',              'exclude' => 'exclude_gender' ],
			'gs_team_extra_one'   => [ 'include' => 'include_extra_one',   'exclude' => 'exclude_extra_one' ],
			'gs_team_extra_two'   => [ 'include' => 'include_extra_two',   'exclude' => 'exclude_extra_two' ],
			'gs_team_extra_three' => [ 'include' => 'include_extra_three', 'exclude' => 'exclude_extra_three' ],
			'gs_team_extra_four'  => [ 'include' => 'include_extra_four',  'exclude' => 'exclude_extra_four' ],
			'gs_team_extra_five'  => [ 'include' => 'include_extra_five',  'exclude' => 'exclude_extra_five' ],
		];
	}

	public function get_shortcode_settings( $id, $is_preview = false, $inline_settings = null ) {

		$default_settings = array_merge( [ 'id' => $id, 'is_preview' => $is_preview ], plugin()->builder->get_shortcode_default_settings() );

		// Inline settings from Gutenberg (or other builders) — no shortcode table.
		if ( is_array( $inline_settings ) ) {
			$settings = array_merge( $default_settings, $inline_settings, [
				'id'         => $id,
				'is_preview' => false,
			] );

			return plugin()->builder->validate_shortcode_settings( $settings );
		}

		$external_settings = apply_filters( 'gs_team_external_shortcode_settings', null, $id, $is_preview );

		if ( is_array( $external_settings ) ) {
			return plugin()->builder->validate_shortcode_settings( array_merge( $default_settings, $external_settings, [
				'id'         => $id,
				'is_preview' => $is_preview,
			] ) );
		}

		if ( $is_preview ) {
			$preview_settings = plugin()->builder->validate_shortcode_settings( get_transient( self::settings_transient_key( $id ) ) );
			return array_merge( $default_settings, (array) $preview_settings, [
				'id'         => $id,
				'is_preview' => $is_preview,
			] );
		}

		// Block settings recovered for ajax (gstb_* IDs stored as transients).
		if ( is_string( $id ) && strpos( $id, 'gstb_' ) === 0 ) {
			$stored = get_transient( self::settings_transient_key( $id ) );

			if ( ! empty( $stored ) && is_array( $stored ) ) {
				return array_merge( $default_settings, plugin()->builder->validate_shortcode_settings( $stored ), [
					'id'         => $id,
					'is_preview' => false,
				] );
			}
		}

		$shortcode = plugin()->builder->_get_shortcode( $id );

		if ( empty( $shortcode ) || empty( $shortcode['shortcode_settings'] ) ) {
			return $default_settings;
		}

		$settings = array_merge( $default_settings, (array) $shortcode['shortcode_settings'], [
			'id'         => $id,
			'is_preview' => $is_preview,
		] );

		return plugin()->builder->validate_shortcode_settings( $settings );

	}
	
	// -- Shortcode for widget [gs_team_sidebar]
	public function sidebar_shortcode( $atts ) {

		extract(shortcode_atts([
			'total_mem' => -1,
			'group_mem' => ''
		], $atts ));

		$GLOBALS['gs_team_loop_side'] = get_query([
			'posts_per_page'	=> (int) $total_mem,
			'gs_team_group'		=> sanitize_text_field( $group_mem )
		]);

		ob_start();

		include Template_Loader::locate_template( 'pro/gs-team-layout-sidebar.php' );
		
		wp_reset_postdata();

		Scripts::add_dependency_styles( 'gs-team-public', ['gs-font-awesome-5'] );
		wp_enqueue_style( 'gs-team-public' );

		return ob_get_clean();

	}
}
