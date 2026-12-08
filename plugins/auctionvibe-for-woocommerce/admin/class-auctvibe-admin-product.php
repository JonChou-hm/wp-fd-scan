<?php
/**
 * Admin Product Type Management
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/admin
 */

namespace Auctvibe\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AUCTVIBE_Admin_Product {



	/**
	 * Define custom meta boxes
	 */
	public function add_meta_boxes() {
		add_meta_box(
			'auctvibe_bid_history',
			__( 'Auction Bid History', 'auctionvibe-for-woocommerce' ),
			array( $this, 'render_bid_history_meta_box' ),
			'product',
			'normal',
			'core'
		);
	}

	/**
	 * Render Bid History
	 */
	public function render_bid_history_meta_box( $post ) {
		$product = wc_get_product( $post->ID );
		if ( ! $product || 'auction' !== $product->get_type() ) {
			echo '<p>' . esc_html__( 'This is not an auction product. Bid history is unavailable.', 'auctionvibe-for-woocommerce' ) . '</p>';
			return;
		}

		global $wpdb;

		$cache_key = 'auctvibe_bid_history_' . $post->ID;
		$bids      = wp_cache_get( $cache_key );

		if ( false === $bids ) {
			$bids = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}auctvibe_bids WHERE product_id = %d ORDER BY bid_amount DESC", $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			wp_cache_set( $cache_key, $bids, '', 30 ); // Longer cache for admin view
		}

		if ( empty( $bids ) ) {
			echo '<p>' . esc_html__( 'No bids have been placed on this auction yet.', 'auctionvibe-for-woocommerce' ) . '</p>';
			return;
		}

		$nonce = wp_create_nonce( 'auctvibe_admin_cancel_bid_nonce' );

		echo '<table class="wp-list-table widefat fixed striped">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Bid Amount', 'auctionvibe-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'User Info', 'auctionvibe-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Date', 'auctionvibe-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Actions', 'auctionvibe-for-woocommerce' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $bids as $bid ) {
			echo '<tr id="auctvibe-bid-row-' . esc_attr( $bid->id ) . '">';
			echo '<td><strong>' . wp_kses_post( wc_price( $bid->bid_amount ) ) . '</strong></td>';
			$user         = get_user_by( 'id', $bid->user_id );
			$user_display = $user ? esc_html( $user->display_name ) . ' (#' . absint( $bid->user_id ) . ')' : absint( $bid->user_id );
			echo '<td>' . esc_html( $user_display ) . '</td>';
			echo '<td>' . esc_html( $bid->date ) . '</td>';
			echo '<td><a href="#" class="button auctvibe-cancel-bid auctionvibe-cancel-bid" data-bid="' . esc_attr( $bid->id ) . '" data-product="' . esc_attr( $post->ID ) . '" data-nonce="' . esc_attr( $nonce ) . '">' . esc_html__( 'Cancel Bid', 'auctionvibe-for-woocommerce' ) . '</a></td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Add 'auction' to the product type selector.
	 */
	public function add_auctvibe_auction_product_type( $types ) {
		$types['auction'] = __( 'Auction', 'auctionvibe-for-woocommerce' );
		return $types;
	}

	/**
	 * Add 'Auction Settings' tab.
	 */
	public function add_auctvibe_auction_product_tab( $tabs ) {
		$tabs['auction'] = array(
			'label'    => __( 'Auction Settings', 'auctionvibe-for-woocommerce' ),
			'target'   => 'auction_product_data',
			'class'    => array( 'show_if_auction' ),
			'priority' => 25,
		);
		return $tabs;
	}

	/**
	 * Output the auction settings tab content.
	 */
	public function auction_product_tab_content() {
		global $post;

		// Fetch global defaults from plugin settings
		$def_start_price   = get_option( 'auctvibe_default_start_price', '0.00' );
		$def_bid_increment = get_option( 'auctvibe_default_bid_increment', '1.00' );
		$def_hours         = (int) get_option( 'auctvibe_default_duration', '168' );

		$start_price_val   = get_post_meta( $post->ID, '_auctvibe_auction_start_price', true );
		$bid_increment_val = get_post_meta( $post->ID, '_auctvibe_auction_bid_increment', true );
		$end_datetime_val  = get_post_meta( $post->ID, '_auctvibe_auction_end_datetime', true );

		if ( 'auto-draft' === $post->post_status ) {
			if ( '' === $start_price_val ) {
				$start_price_val = $def_start_price;
			}
			if ( '' === $bid_increment_val ) {
				$bid_increment_val = $def_bid_increment;
			}
			if ( '' === $end_datetime_val ) {
				$end_datetime_val = gmdate( 'Y-m-d\TH:i', time() + ( $def_hours * HOUR_IN_SECONDS ) );
			}
		}

		echo '<div id="auction_product_data" class="panel woocommerce_options_panel hidden">';

		wp_nonce_field( 'auctvibe_save_meta', 'auctvibe_meta_nonce' );

		// Start Price
		woocommerce_wp_text_input(
			array(
				'id'                => '_auctvibe_auction_start_price',
				'value'             => $start_price_val,
				'label'             => __( 'Start Price', 'auctionvibe-for-woocommerce' ),
				'placeholder'       => '0.00',
				'desc_tip'          => true,
				'description'       => __( 'The starting bid amount for the auction.', 'auctionvibe-for-woocommerce' ),
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0',
				),
			)
		);

		// Bid Increment
		woocommerce_wp_text_input(
			array(
				'id'                => '_auctvibe_auction_bid_increment',
				'value'             => $bid_increment_val,
				'label'             => __( 'Bid Increment', 'auctionvibe-for-woocommerce' ),
				'placeholder'       => '1.00',
				'desc_tip'          => true,
				'description'       => __( 'The minimum amount the next bid must increase by.', 'auctionvibe-for-woocommerce' ),
				'type'              => 'number',
				'custom_attributes' => array(
					'step' => 'any',
					'min'  => '0.01',
				),
			)
		);

		// End Date & Time
		woocommerce_wp_text_input(
			array(
				'id'          => '_auctvibe_auction_end_datetime',
				'value'       => $end_datetime_val,
				'label'       => __( 'End Date & Time', 'auctionvibe-for-woocommerce' ),
				'placeholder' => 'YYYY-MM-DD HH:MM',
				'desc_tip'    => true,
				'description' => __( 'The exact moment the auction concludes.', 'auctionvibe-for-woocommerce' ),
				'type'        => 'datetime-local',
			)
		);

		// Upcoming features — display-only previews to gauge interest. These are
		// disabled and never saved (not in the save whitelist); the non-underscore
		// IDs keep them out of the auction meta namespace.
		echo '<p class="form-field" style="border-top:1px solid #eee;padding-top:12px;margin-top:8px;"><strong>' . esc_html__( 'Coming Soon', 'auctionvibe-for-woocommerce' ) . '</strong> — ' . esc_html__( 'features on the roadmap. Tell us in the support forum which you want next.', 'auctionvibe-for-woocommerce' ) . '</p>';
		woocommerce_wp_text_input(
			array(
				'id'                => 'auctvibe_teaser_reserve_price',
				'label'             => __( 'Reserve Price', 'auctionvibe-for-woocommerce' ),
				'placeholder'       => __( 'Coming soon', 'auctionvibe-for-woocommerce' ),
				'desc_tip'          => true,
				'description'       => __( 'A hidden minimum price the top bid must reach to win. Coming in a future update.', 'auctionvibe-for-woocommerce' ),
				'type'              => 'text',
				'custom_attributes' => array( 'disabled' => 'disabled' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => 'auctvibe_teaser_buy_now_price',
				'label'             => __( 'Buy It Now Price', 'auctionvibe-for-woocommerce' ),
				'placeholder'       => __( 'Coming soon', 'auctionvibe-for-woocommerce' ),
				'desc_tip'          => true,
				'description'       => __( 'Let a buyer purchase instantly at a set price and end the auction early. Coming in a future update.', 'auctionvibe-for-woocommerce' ),
				'type'              => 'text',
				'custom_attributes' => array( 'disabled' => 'disabled' ),
			)
		);

		$end_timestamp = (int) get_post_meta( $post->ID, '_auctvibe_auction_end_timestamp', true );
		$is_closed     = get_post_meta( $post->ID, '_auctvibe_auction_closed', true );

		$is_ended = false;
		if ( 'yes' === $is_closed ) {
			$is_ended = true;
		} elseif ( $end_timestamp > 0 && $end_timestamp <= time() ) {
			$is_ended = true;
		}

		if ( ! $is_ended && 'auto-draft' !== $post->post_status ) {
			$nonce = wp_create_nonce( 'auctvibe_admin_action_nonce' );
			echo '<p class="form-field"><label></label>';
			printf(
				'<a href="#" class="button button-secondary auctvibe-end-now auctvibe-end-now" data-product="%d" data-nonce="%s">%s</a>',
				absint( $post->ID ),
				esc_attr( $nonce ),
				esc_html__( 'End Auction Now', 'auctionvibe-for-woocommerce' )
			);
			echo '<span class="description">' . esc_html__( 'Click to immediately stop this auction.', 'auctionvibe-for-woocommerce' ) . '</span></p>';
		} elseif ( $is_ended ) {
			$nonce = wp_create_nonce( 'auctvibe_admin_action_nonce' );
			echo '<p class="form-field"><label></label>';
			printf(
				'<a href="#" class="button button-secondary auctvibe-relist auctvibe-relist" data-product="%d" data-nonce="%s">%s</a>',
				absint( $post->ID ),
				esc_attr( $nonce ),
				esc_html__( 'Relist Auction', 'auctionvibe-for-woocommerce' )
			);
			echo '<span class="description">' . esc_html__( 'Click to relist this concluded auction.', 'auctionvibe-for-woocommerce' ) . '</span></p>';
		}

		echo '</div>';
	}

	/**
	 * Save the custom auction meta fields.
	 *
	 * @param int $post_id The post ID being saved.
	 */
	public function save_auctvibe_auction_product_meta( $post_id ) {
		// Skip autosave revisions.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Verify nonce.
		if ( ! isset( $_POST['auctvibe_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['auctvibe_meta_nonce'] ) ), 'auctvibe_save_meta' ) ) {
			return;
		}

		// Capability check — only users who can edit this product may modify its auction meta.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$fields = array(
			'_auctvibe_auction_start_price',
			'_auctvibe_auction_bid_increment',
			'_auctvibe_auction_end_datetime',
		);

		foreach ( $fields as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				$val = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
				update_post_meta( $post_id, $field, $val );

				if ( '_auctvibe_auction_end_datetime' === $field && ! empty( $val ) ) {
					try {
						$dt = new \DateTime( $val, wp_timezone() );
						update_post_meta( $post_id, '_auctvibe_auction_end_timestamp', $dt->getTimestamp() );
					} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Invalid date input is intentionally ignored; the existing end timestamp is kept.
						unset( $e );
					}
				}
			}
		}
	}

	/**
	 * Output admin JS to handle hiding general pricing tabs for auction products.
	 */
	public function admin_scripts( $hook ) {
		global $post;

		// Register the accessible modal helper once; admin scripts depend on it.
		wp_register_script(
			'auctvibe-modal',
			AUCTVIBE_PLUGIN_URL . 'admin/js/auctvibe-modal.js',
			array(),
			AUCTVIBE_VERSION,
			true
		);

		$auctvibe_strings = array(
			'ajax_url'               => admin_url( 'admin-ajax.php' ),
			'confirm_end_now'        => __( 'Are you sure you want to end this auction IMMEDIATELY? This action cannot be undone.', 'auctionvibe-for-woocommerce' ),
			'confirm_cancel_bid'     => __( 'Are you sure you want to permanently delete this exact bid? The highest bid will accurately recalculate.', 'auctionvibe-for-woocommerce' ),
			'prompt_relist_hours'    => __( 'How many hours from now should the relisted auction run? (Default: 168 for 7 days)', 'auctionvibe-for-woocommerce' ),
			'confirm_clear_bids'     => __( 'Do you want to clear all previous bids? Click OK to wipe all bids and start fresh.', 'auctionvibe-for-woocommerce' ),
			'confirm_import_samples' => __( 'This will create 5 sample auction products. Continue?', 'auctionvibe-for-woocommerce' ),
			'importing_text'         => __( 'Importing...', 'auctionvibe-for-woocommerce' ),
			'import_again_text'      => __( 'Import Again', 'auctionvibe-for-woocommerce' ),
			'error_text'             => __( 'An error occurred. Please try again.', 'auctionvibe-for-woocommerce' ),
			'error_title'            => __( 'Error', 'auctionvibe-for-woocommerce' ),
			'import_button_text'     => __( 'Import 5 Sample Auctions', 'auctionvibe-for-woocommerce' ),
			'end_now_title'          => __( 'End Auction Now', 'auctionvibe-for-woocommerce' ),
			'relist_title'           => __( 'Relist Auction', 'auctionvibe-for-woocommerce' ),
			'cancel_bid_title'       => __( 'Cancel Bid', 'auctionvibe-for-woocommerce' ),
			'import_samples_title'   => __( 'Import Sample Auctions', 'auctionvibe-for-woocommerce' ),
			'clear_bids_title'       => __( 'Clear Existing Bids?', 'auctionvibe-for-woocommerce' ),
			'clear_bids_yes'         => __( 'Yes, clear all bids', 'auctionvibe-for-woocommerce' ),
			'clear_bids_no'          => __( 'No, keep existing bids', 'auctionvibe-for-woocommerce' ),
			'confirm_button_text'    => __( 'Continue', 'auctionvibe-for-woocommerce' ),
			'cancel_button_text'     => __( 'Cancel', 'auctionvibe-for-woocommerce' ),
		);

		// Enqueue admin JS for auction actions on product screens.
		if ( in_array( $hook, array( 'post.php', 'post-new.php', 'edit.php' ), true ) ) {
			$screen = get_current_screen();
			if ( $screen && 'product' === $screen->post_type ) {
				wp_enqueue_script(
					'auctvibe-admin-actions-js',
					AUCTVIBE_PLUGIN_URL . 'admin/js/auctionvibe-admin.js',
					array( 'jquery', 'auctvibe-modal' ),
					AUCTVIBE_VERSION,
					true
				);
				wp_localize_script( 'auctvibe-admin-actions-js', 'AuctvibeAdmin', $auctvibe_strings );
			}
		}

		// Enqueue sample import JS on dashboard page.
		if ( in_array( $hook, array( 'toplevel_page_auctionvibe-for-woocommerce' ), true ) ) {
			wp_enqueue_script(
				'auctvibe-sample-import-js',
				AUCTVIBE_PLUGIN_URL . 'admin/js/auctionvibe-sample-import.js',
				array( 'jquery', 'auctvibe-modal' ),
				AUCTVIBE_VERSION,
				true
			);
			wp_localize_script( 'auctvibe-sample-import-js', 'AuctvibeAdmin', $auctvibe_strings );
		}

		// Also enqueue admin CSS on product pages.
		if ( in_array( $hook, array( 'post.php', 'post-new.php', 'edit.php' ), true ) ) {
			$screen = get_current_screen();
			if ( $screen && 'product' === $screen->post_type ) {
				wp_enqueue_style(
					'auctvibe-admin-styles',
					AUCTVIBE_PLUGIN_URL . 'admin/css/auctvibe-admin-styles.css',
					array(),
					AUCTVIBE_VERSION
				);
			}
		}
	}

	/**
	 * Add Auction Status column to the products list table.
	 */
	public function add_auction_status_column( $columns ) {
		$new_columns = array();
		foreach ( $columns as $key => $title ) {
			$new_columns[ $key ] = $title;
			if ( 'name' === $key ) { // Put it right after the name column
				$new_columns['auctvibe_auction_status'] = __( 'Auction Status', 'auctionvibe-for-woocommerce' );
			}
		}
		// Fallback if 'name' column isn't found
		if ( ! isset( $new_columns['auctvibe_auction_status'] ) ) {
			$new_columns['auctvibe_auction_status'] = __( 'Auction Status', 'auctionvibe-for-woocommerce' );
		}
		return $new_columns;
	}

	/**
	 * Render Auction Status column content.
	 */
	public function render_auction_status_column( $column, $post_id ) {
		if ( 'auctvibe_auction_status' !== $column ) {
			return;
		}

		$product = wc_get_product( $post_id );
		if ( ! $product || 'auction' !== $product->get_type() ) {
			echo '<span class="na">&ndash;</span>';
			return;
		}

		$is_closed     = $product->get_meta( '_auctvibe_auction_closed' );
		$end_timestamp = (int) $product->get_meta( '_auctvibe_auction_end_timestamp' );
		$current_time  = (int) time();
		$has_ended     = false;

		if ( 'yes' === $is_closed || ( $end_timestamp > 0 && $current_time >= $end_timestamp ) ) {
			$has_ended = true;
		}

		if ( ! $has_ended ) {
			echo '<span class="auctvibe-status-badge auctvibe-status-badge--live">' . esc_html__( 'Live', 'auctionvibe-for-woocommerce' ) . '</span>';
		} else {
			echo '<span class="auctvibe-status-badge auctvibe-status-badge--ended">' . esc_html__( 'Ended', 'auctionvibe-for-woocommerce' ) . '</span>';

			// Check for winner
			$winning_bid_id = $product->get_meta( '_auctvibe_auction_winning_bid_id' );
			if ( $winning_bid_id ) {
				global $wpdb;
				$auctvibe_wb_cache_key = 'auctvibe_winning_bid_' . $winning_bid_id;
				$winning_bid           = wp_cache_get( $auctvibe_wb_cache_key );
				if ( false === $winning_bid ) {
					$winning_bid = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
						$wpdb->prepare( "SELECT bid_amount FROM {$wpdb->prefix}auctvibe_bids WHERE id = %d", $winning_bid_id )
					);
						wp_cache_set( $auctvibe_wb_cache_key, $winning_bid, '', 300 );
				}
				if ( $winning_bid ) {
					echo '<div class="auctvibe-status-winner">' . esc_html__( 'Won:', 'auctionvibe-for-woocommerce' ) . ' ' . wp_kses_post( wc_price( $winning_bid->bid_amount ) ) . '</div>';
				}
			}
		}
	}

	/**
	 * Output inline CSS in the admin head to fix the custom column width.
	 */
	/**
	 * Ensure admin stylesheet is loaded on the products list screen.
	 * Column widths and badge styles are now in the static CSS file.
	 */
	public function admin_head_styles() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-product' !== $screen->id ) {
			return;
		}

		if ( ! wp_style_is( 'auctvibe-admin-styles', 'enqueued' ) ) {
			wp_enqueue_style(
				'auctvibe-admin-styles',
				AUCTVIBE_PLUGIN_URL . 'admin/css/auctvibe-admin-styles.css',
				array(),
				AUCTVIBE_VERSION
			);
		}
	}
}
