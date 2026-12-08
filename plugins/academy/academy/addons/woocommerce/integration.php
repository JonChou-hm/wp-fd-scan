<?php

namespace AcademyWoocommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use Academy\Traits\Earning;

class Integration {

	use Earning;

	public static function init() {
		$self = new self();
		add_filter( 'academy/frontend_dashboard_menu_items', array( $self, 'add_store_dashboard_menu' ), 10, 1 );
		/**
		 * After create new order
		 */
		add_action( 'woocommerce_new_order', array( $self, 'create_course_order_from_admin' ), 10, 3 );

		/**
		 * Order Status Hook
		 *
		 * Remove course from active courses if an order is cancelled or refunded
		 */
		add_action( 'woocommerce_order_status_changed', array( $self, 'enrolled_courses_status_change' ), 10, 3 );

		// save meta value
		add_filter( 'product_type_options', array( $self, 'add_academy_type_in_wc_product' ) );
		add_action( 'save_post_product', array( $self, 'save_wc_product_meta' ) );
		add_action( 'rest_after_insert_academy_courses', array( $self, 'update_product_meta' ), 10, 1 );

		// remove course product from shop page
		if ( \Academy\Helper::get_settings( 'hide_course_product_from_shop_page' ) ) {
			add_action( 'woocommerce_product_query', array( $self, 'remove_course_product_from_shop' ) );
		}

		/**
		 * Add Earning Data
		 */
		if ( \Academy\Helper::get_addon_active_status( 'multi_instructor' ) ) {
			add_action( 'woocommerce_new_order_item', array( $self, 'save_earning_data' ), 10, 3 );
			add_action( 'woocommerce_order_status_changed', array( $self, 'save_earning_data_status_change' ), 10, 3 );
		}

		/**
		 * Customer Order Details Page
		 */
		add_action( 'woocommerce_thankyou', array( $self, 'add_frontend_dashboard_menu_link' ) );

		/**
		 * Add Frontend Dashboard Menu Link
		 */
		add_filter( 'woocommerce_account_menu_items', array( $self, 'add_frontend_dashboard_menu_item' ) );
		add_filter( 'woocommerce_get_endpoint_url', array( $self, 'set_frontend_dashboard_menu_item_url' ), 10, 2 );
		/**
		 * Modify academy course type
		 */
		add_filter( 'rest_prepare_academy_courses', array( $self, 'add_course_price' ), 10, 3 );
		// delete order
		add_action( 'woocommerce_before_delete_order', array( $self, 'academy_woo_order_delete' ), 10, 2 );

		// Add dropdown field in product data -> General tab
		add_action( 'woocommerce_product_options_general_product_data', array( $self, 'academy_courses_linked_with_woo_product' ), 10, 2 );
		// Save product with courses
		add_action( 'woocommerce_admin_process_product_object', array( $self, 'save_academy_courses_meta' ) );
	}

	public function add_store_dashboard_menu( $menu ) {
		if ( function_exists( 'wc_get_page_permalink' ) && \Academy\Helper::get_settings( 'store_link_inside_frontend_dashboard', true ) ) {
			$menu['store-dashboard'] = array(
				'label' => \Academy\Helper::get_settings( 'store_link_label_inside_frontend_dashboard', __( 'Store Dashboard', 'academy' ) ),
				'area'     => 'learning',
				'icon'  => 'academy-icon academy-icon--calender',
				'permalink' => wc_get_page_permalink( 'myaccount' ),
				'public' => true,
				'priority' => 27,
			);
		}
		return $menu;
	}

	public function create_course_order_from_admin( $order_id ) {
		if ( ! is_admin() ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$customer_id = $order->get_customer_id();
		if ( ! $customer_id ) {
			$customer_id = $this->create_user_by_order_details( $order );
		}
		foreach ( $order->get_items() as $item ) {
			$product_id    = $item->get_product_id();
			$if_has_course = \Academy\Helper::product_belongs_with_course( $product_id );
			if ( $if_has_course ) {
				$course_id   = $if_has_course->post_id;
				\Academy\Helper::do_enroll( $course_id, $customer_id, $order_id );
			}
		}
	}

	public function enrolled_courses_status_change( $order_id, $status_from, $status_to ) {
		global $wpdb;
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		/* Group PLUS : ignore if purchase mode: team */
		foreach ( $order->get_items() as $item_id => $item ) {
			// check if academy group info present as line item meta
			if ( ! empty( $item->get_meta( 'academy_group' ) ) ) {
				return;
			}
		}
		/* Group PLUS : END */

		$course_enrolled_by_order = \Academy\Helper::get_course_enrolled_ids_by_order_id( $order_id );
		if ( $course_enrolled_by_order && is_array( $course_enrolled_by_order ) && count( $course_enrolled_by_order ) ) {
			foreach ( $course_enrolled_by_order as $enrolled_info ) {
				// Only a status that enrolls may be completed: a cancelled, failed
				// or refunded order must not open the course.
				if ( ! is_admin() && in_array( $status_to, self::get_enroll_order_statuses(), true ) && self::is_order_will_be_automatically_completed( $order_id ) ) {
					$status_to = 'completed';
					self::order_mark_as_completed( $order_id );
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update( $wpdb->posts, array( 'post_status' => $status_to ), array( 'ID' => $enrolled_info['enrolled_id'] ) );
				if ( 'completed' === $status_to ) {
					$enrolled_user_id = get_post_field( 'post_author', $enrolled_info['enrolled_id'] );
					do_action( 'academy/course/after_enroll', $enrolled_info['course_id'], $enrolled_info['enrolled_id'], $enrolled_user_id );
				}
			}
		} elseif ( $order ) {
			$order_status = self::get_enroll_order_statuses();
			$items = $order->get_items();
			foreach ( $items as $item ) {
				$product_id = $item->get_product_id();
				$has_course = \Academy\Helper::product_belongs_with_course( $product_id );
				if ( $has_course ) {
					if ( in_array( $order->get_status(), $order_status, true ) ) {
						$customer_id = $order->get_customer_id();
						if ( ! $customer_id ) {
							$customer_id = $this->create_user_by_order_details( $order );
						}
						if ( ! $customer_id ) {
							continue;
						}
						$course_id = $has_course->post_id;
						$course_attach_product_id = $has_course->meta_value;
						if ( $course_id && $course_attach_product_id ) {
							$enroll_id = \Academy\Helper::do_enroll( $course_id, $customer_id, $order_id );
							// make order auto complete
							if ( ! is_admin() && self::is_order_will_be_automatically_completed( $order_id ) ) {
								$status_to = 'completed';
								self::order_mark_as_completed( $order_id );
							}
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
							$wpdb->update( $wpdb->posts, array( 'post_status' => $status_to ), array( 'ID' => $enroll_id ) );
							if ( 'completed' === $status_to ) {
								$enrolled_user_id = get_post_field( 'post_author', $enroll_id );
								do_action( 'academy/course/after_enroll', $course_id, $enroll_id, $enrolled_user_id );
							}
						}
					}//end if
				}//end if
			}//end foreach
		}//end if
	}

	public function add_academy_type_in_wc_product( $types ) {
		$types['academy_product'] = array(
			'id'            => '_academy_product',
			'wrapper_class' => 'show_if_simple',
			'label'         => __( 'For Academy LMS', 'academy' ),
			'description'   => __( 'This checkmark ensure that you will sell a specific course via this product.', 'academy' ),
			'default'       => 'no',
		);
		return $types;
	}

	public function save_wc_product_meta( $post_ID ) {
		// Only the product edit screen posts this checkbox. Any other save (quick edit,
		// REST, bulk edit) must leave the flag alone rather than read "unchecked".
		if ( ! isset( $_POST['woocommerce_meta_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ), 'woocommerce_save_data' ) ) {
			return;
		}
		$is_academy_product = isset( $_POST['_academy_product'] ) ? sanitize_text_field( wp_unslash( $_POST['_academy_product'] ) ) : '';
		if ( 'on' === $is_academy_product ) {
			update_post_meta( $post_ID, '_academy_product', 'yes' );
		} else {
			delete_post_meta( $post_ID, '_academy_product' );
		}
	}

	public function update_product_meta( $post ) {
		$product_id = (int) get_post_meta( $post->ID, 'academy_course_product_id', true );
		if ( $product_id ) {
			update_post_meta( $product_id, '_virtual', 'yes' );
			update_post_meta( $product_id, '_academy_product', 'yes' );
		}
	}

	public function remove_course_product_from_shop( $wp_query ) {
		$wp_query->set(
			'meta_query',
			array(
				array(
					'key'     => '_academy_product',
					'compare' => 'NOT EXISTS',
				),
			)
		);
		return $wp_query;
	}

	public function save_earning_data( $item_id, $item, $order_id ) {
		$is_enabled_earning = (bool) \Academy\Helper::get_settings( 'is_enabled_earning' );
		if ( ! \Academy\Helper::get_addon_active_status( 'multi_instructor' ) || ! $is_enabled_earning ) {
			return;
		}

		$item       = new \WC_Order_Item_Product( $item );
		$product_id = $item->get_product_id();
		$course     = \Academy\Helper::product_belongs_with_course( $product_id );
		if ( $course ) {
			\Academy\Helper::save_instructor_earnings( $course->post_id, $item, $order_id );
		}//end if
	}
	public function save_earning_data_status_change( $order_id, $status_from, $status_to ) {
		$is_enabled_earning = (bool) \Academy\Helper::get_settings( 'is_enabled_earning' );
		if ( ! \Academy\Helper::get_addon_active_status( 'multi_instructor' ) || ! $is_enabled_earning ) {
			return;
		}

		if ( ! get_post_meta( $order_id, 'is_academy_order_for_course', true ) ) {
			return;
		}

		if ( ! is_admin() && self::is_order_will_be_automatically_completed( $order_id ) ) {
			$status_to = 'completed';
			self::order_mark_as_completed( $order_id );
		}

		if ( count( self::get_earning_by_order_id( $order_id ) ) ) {
			self::update_earning_status_by_order_id( $order_id, $status_to );
		}
	}

	public function add_frontend_dashboard_menu_item( $menu_links ) {
		$allow_fontend_dashbaord = (bool) \Academy\Helper::get_settings( 'is_enabled_fd_link_inside_woo_dashboard' );
		$fontend_dashbaord_label = (string) \Academy\Helper::get_settings( 'store_link_label_inside_frontend_dashboard' );
		if ( ! $allow_fontend_dashbaord || empty( $fontend_dashbaord_label ) ) {
			return $menu_links;
		}

		$menu = [];
		foreach ( $menu_links as $key => $value ) {
			$menu[ $key ] = $value;
			if ( 'dashboard' === $key ) {
				$menu['academy_frontend_dashboard'] = esc_html( $fontend_dashbaord_label );
			}
		}
		return $menu;
	}

	public function set_frontend_dashboard_menu_item_url( $url, $endpoint ) {
		if ( 'academy_frontend_dashboard' === $endpoint ) {
			return esc_url( \Academy\Helper::get_page_permalink( 'frontend_dashboard_page' ) );
		}
		return $url;
	}

	public function add_frontend_dashboard_menu_link( $order_id ) {
		$allow_fontend_dashbaord = (bool) \Academy\Helper::get_settings( 'is_enabled_fd_link_inside_woo_order_page' );
		$fontend_dashbaord_label = (string) \Academy\Helper::get_settings( 'woo_order_page_fd_link_label' );
		if ( ! $allow_fontend_dashbaord || empty( $fontend_dashbaord_label ) ) {
			return;
		}

		$product_id = 0;
		$order = new \WC_Order( $order_id );
		$items = $order->get_items();
		foreach ( $items as $item ) {
			if ( isset( $item['product_id'] ) && ! empty( $item['product_id'] ) ) {
				$product_id = $item['product_id'];
				break;
			}
		}

		if ( 'yes' === get_post_meta( $product_id, '_academy_product', true ) ) {
			?>
			<div class="academy-customizer-backto-dashboard-wrap" style="margin: 50px; text-align: center;">
				<a class="button" href="<?php echo esc_url( \Academy\Helper::get_page_permalink( 'frontend_dashboard_page' ) ); ?>"><?php echo esc_html( $fontend_dashbaord_label ); ?></a>
			</div>
			<?php
		}
	}

	/**
	 * Order statuses (without the "wc-" prefix) that give the customer course access.
	 *
	 * The setting lives in a JSON option, so it can come back as something other
	 * than a list (a string after a bad save or import, for instance). Passing
	 * that to in_array() is a fatal TypeError on every order status change, so
	 * anything that is not an array falls back to the default statuses.
	 *
	 * @return string[]
	 */
	public static function get_enroll_order_statuses() {
		$statuses = \Academy\Helper::get_settings( 'woo_order_auto_complete_status' );
		if ( ! is_array( $statuses ) ) {
			return [ 'on-hold', 'pending', 'processing', 'completed' ];
		}
		return $statuses;
	}

	public static function is_order_will_be_automatically_completed( $order_id ) {
		$enable_woo_order_auto_complete     = (bool) \Academy\Helper::get_settings( 'woo_order_auto_complete' );
		if ( ! $enable_woo_order_auto_complete ) {
			return false;
		}
		$order         = wc_get_order( $order_id );
		$order_data    = is_object( $order ) && method_exists( $order, 'get_data' ) ? $order->get_data() : array();
		$payment_method = isset( $order_data['payment_method'] ) ? $order_data['payment_method'] : '';
		if ( $enable_woo_order_auto_complete ) {
			return true;
		}
		return false;
	}

	public static function order_mark_as_completed( $order_id ) {
		global $wpdb;
		if ( 'yes' === get_option( 'woocommerce_custom_orders_table_enabled' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$is_update = $wpdb->update(
				"{$wpdb->prefix}wc_orders",
				array( 'status' => 'wc-completed' ),
				array( 'ID' => $order_id )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$is_update = $wpdb->update(
				$wpdb->posts,
				array( 'post_status' => 'wc-completed' ),
				array( 'ID' => $order_id )
			);
		}
		return $is_update;
	}

	/**
	 * The account a guest order enrolls: the one already registered with the
	 * billing email, or a new one. Only the visitor who is placing the order is
	 * signed in, and only to an account created for them just now.
	 *
	 * @param \WC_Order $order Order without a customer.
	 * @return int User ID, 0 when no account can be used.
	 */
	public static function create_user_by_order_details( $order ) {
		$billing_address = $order->get_address( 'billing' );
		$email           = sanitize_email( $billing_address['email'] ?? '' );
		if ( ! $email ) {
			return 0;
		}

		// A billing email proves nothing: never sign in to an existing account.
		$existing_id = email_exists( $email );
		if ( $existing_id ) {
			return (int) $existing_id;
		}

		$base     = sanitize_user( (string) strstr( $email, '@', true ), true );
		$base     = $base ? $base : 'student';
		$username = $base;
		$suffix   = 1;
		while ( username_exists( $username ) ) {
			$username = $base . ++$suffix;
		}

		$user_id = wp_create_user( $username, wp_generate_password(), $email );
		if ( is_wp_error( $user_id ) ) {
			return 0;
		}
		// Send the new user notification email
		wp_new_user_notification( $user_id, null, 'both' );

		if ( ! is_user_logged_in() && self::is_order_of_current_visitor( $order->get_id() ) ) {
			wp_set_current_user( $user_id );
			wp_set_auth_cookie( $user_id );
		}

		// Set the created user ID as the customer ID in the order object
		$order->set_customer_id( $user_id );
		$order->save();
		return $user_id;
	}

	/**
	 * Whether this request's checkout session is paying for the order. False for
	 * payment gateway callbacks, cron and an admin editing the order.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	private static function is_order_of_current_visitor( $order_id ) {
		if ( ! function_exists( 'WC' ) || empty( WC()->session ) ) {
			return false;
		}
		foreach ( array( 'order_awaiting_payment', 'store_api_draft_order' ) as $key ) {
			if ( (int) WC()->session->get( $key ) === (int) $order_id ) {
				return true;
			}
		}
		return false;
	}

	public function add_course_price( $response, $post ) {
		if ( 'paid' === \Academy\Helper::get_course_type( $post->ID ) ) {
			$product_id = get_post_meta(
				$post->ID,
				'academy_course_product_id',
				true
			);
			if ( ! $product_id ) {
				return $response;
			}
			$symbol = function_exists( 'get_woocommerce_currency_symbol' )
				? html_entity_decode(
					get_woocommerce_currency_symbol(),
					ENT_HTML5,
					'UTF-8'
				)
				: '';
			$prices = [];
			$regular_price = get_post_meta( $product_id, '_regular_price', true );
			$sale_price = get_post_meta( $product_id, '_sale_price', true );
			if ( $regular_price ) {
				$prices[] = $symbol . number_format( $regular_price, 2 );
			}
			if ( $sale_price ) {
				$prices[] = $symbol . number_format( $sale_price, 2 );
			}
			if ( count( $prices ) ) {
				$response->data['academy_course_price'] = implode( '|', $prices );
				$response->data['meta']['academy_ecommerce_engine'] = 'woocommerce';
			}
		}//end if

		return $response;
	}

	public function academy_woo_order_delete( $order_id ) {
		// Check if the order is an academy order
		if ( empty( get_post_meta( $order_id, 'is_academy_order_for_course', true ) ) ) {
			return;
		}

		if ( ! $order_id ) {
			return;
		}

		// Retrieve enrollment info
		$enrolled_info = \Academy\Helper::get_course_enrolled_ids_by_order_id( $order_id );
		if ( empty( $enrolled_info ) ) {
			return;
		}

		$info = reset( $enrolled_info );
		$enrolled_post = get_post( $info['enrolled_id'] );
		if ( ! $enrolled_post ) {
			return;
		}

		// Cancel course enrollment
		wp_delete_post( $info['enrolled_id'] );
		delete_post_meta( $order_id, 'is_academy_order_for_course' );
		delete_post_meta( $order_id, 'academy_order_for_course_id_' . $info['course_id'] );
		delete_user_meta( $enrolled_post->post_author, 'academy_course_' . $info['course_id'] . '_completed_topics' );
	}

	public function academy_courses_linked_with_woo_product() {
		// phpcs:disable WordPressVIPMinimum.Performance.NoPaging.posts_per_page_posts_per_page -- needs the complete (small, bounded) set
		$courses = get_posts( [
			'post_type' => 'academy_courses',
			'posts_per_page' => -1,
			'post_status' => 'publish'
		] );
		// phpcs:enable WordPressVIPMinimum.Performance.NoPaging.posts_per_page_posts_per_page

		if ( $courses ) {
			woocommerce_wp_select( [
				'id'      => '_linked_academy_courses',
				'label'   => __( 'Linked Academy Courses', 'academy' ),
				'options' => wp_list_pluck( $courses, 'post_title', 'ID' ),
				'desc_tip' => true,
				'description' => __( 'Select a course to link with this product.', 'academy' ),
			] );
		}
	}

	public function save_academy_courses_meta( $product ) {
		if ( empty( $_POST['_linked_academy_courses'] ) ) {// phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}

		$course_id  = absint( wp_unslash( $_POST['_linked_academy_courses'] ) );// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$product_id = absint( $product->get_id() );

		// The id comes from the product form: it must be a real course the current user may link.
		if ( 'academy_courses' !== get_post_type( $course_id ) || ! $this->current_user_can_link_course( $course_id ) ) {
			return;
		}

		if ( ! empty( $_POST['_academy_product'] ) ) {// phpcs:ignore WordPress.Security.NonceVerification.Missing
			// Paid course
			$product->update_meta_data( '_linked_academy_courses', $course_id );
			update_post_meta( $course_id, 'academy_course_product_id', $product_id );
			update_post_meta( $course_id, 'academy_course_type', 'paid' );
		} else {
			// Free course
			update_post_meta( $course_id, 'academy_course_product_id', 0 );
			update_post_meta( $course_id, 'academy_course_type', 'free' );
		}
	}

	/**
	 * Store staff may link any course; anyone else only a course they author or
	 * are assigned to. edit_post can't be used: courses map it to a flat
	 * capability that is not tied to the course and store managers don't have.
	 *
	 * @param int $course_id Course ID.
	 * @return bool
	 */
	protected function current_user_can_link_course( $course_id ) {
		if ( current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ) ) {
			return true;
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}

		return (int) get_post_field( 'post_author', $course_id ) === $user_id
			|| in_array( (int) $course_id, array_map( 'intval', \Academy\Helper::get_assigned_courses_ids_by_instructor_id( $user_id ) ), true );
	}
}
