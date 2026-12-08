<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Reviews {

	public static function init() {
		if ( is_admin() ) {
			add_action( 'woocommerce_admin_field_hupiko_page_select', array( __CLASS__, 'render_page_select_field' ) );
			add_action( 'admin_post_hupiko_create_reviews_page', array( __CLASS__, 'create_reviews_page' ) );
		}

		if ( hupiko_on( 'hupiko_reviews_page_enabled' ) ) {
			add_filter( 'the_content', array( __CLASS__, 'append_reviews_to_page' ) );
		}

		if ( hupiko_on( 'hupiko_reviews_hide_verified_badge' ) ) {

			add_filter( 'option_woocommerce_review_rating_verification_label', array( __CLASS__, 'return_no' ) );
			add_filter( 'default_option_woocommerce_review_rating_verification_label', array( __CLASS__, 'return_no' ) );
		}

		if ( hupiko_on( 'hupiko_reviews_remove_cookie_consent' ) ) {

			add_filter( 'comment_form_fields', array( __CLASS__, 'remove_cookie_consent_field' ), 20 );
		}

		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	public static function return_no() {
		return 'no';
	}

	public static function remove_cookie_consent_field( $fields ) {
		unset( $fields['cookies'] );
		return $fields;
	}

	public static function append_reviews_to_page( $content ) {
		$page_id = absint( get_option( 'hupiko_reviews_page_id', 0 ) );
		if ( ! $page_id || ! is_page( $page_id ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( has_shortcode( $content, 'hupiko-reviews' ) ) {
			return $content;
		}
		return $content . Hupiko_Shortcodes::woo_reviews();
	}

	public static function render_page_select_field( $value ) {
		$requires = isset( $value['custom_attributes']['data-hupiko-requires'] )
			? $value['custom_attributes']['data-hupiko-requires']
			: '';

		$dropdown = wp_dropdown_pages( array(
			'name'              => esc_attr( $value['id'] ),
			'id'                => esc_attr( $value['id'] ),

			'class'             => 'hupiko-page-select',
			'selected'          => absint( $value['value'] ),
			'show_option_none'  => esc_html__( 'Select a page…', 'hupiko' ),
			'option_none_value' => '0',
			'echo'              => 0,
		) );
		if ( $requires ) {
			$dropdown = str_replace( '<select ', '<select data-hupiko-requires="' . esc_attr( $requires ) . '" ', $dropdown );
		}

		$create_url = wp_nonce_url( admin_url( 'admin-post.php?action=hupiko_create_reviews_page' ), 'hupiko-create-reviews-page' );
		?>
		<tr>
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $value['id'] ); ?>"><?php echo esc_html( $value['title'] ); ?></label>
			</th>
			<td class="forminp">
				<?php
 ?>
				<span style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
					<?php
					echo wp_kses(
						$dropdown,
						array(
							'select' => array( 'name' => true, 'id' => true, 'class' => true, 'data-hupiko-requires' => true ),
							'option' => array( 'class' => true, 'value' => true, 'selected' => true ),
						)
					);
					?>
					<a href="<?php echo esc_url( $create_url ); ?>" class="button"><?php esc_html_e( 'Create a new "Reviews" page', 'hupiko' ); ?></a>
				</span>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function create_reviews_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! check_admin_referer( 'hupiko-create-reviews-page' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'hupiko' ) );
		}

		$existing = absint( get_option( 'hupiko_reviews_page_id' ) );
		if ( $existing && 'publish' === get_post_status( $existing ) && 'page' === get_post_type( $existing ) ) {
			wp_safe_redirect( add_query_arg( 'hupiko_notice', 'reviews_page_exists', Hupiko_Settings::tab_url( 'reviews' ) ) );
			exit;
		}

		$page_id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => __( 'Reviews', 'hupiko' ),
			'post_content' => '[hupiko-reviews]',
		) );

		if ( is_wp_error( $page_id ) || ! $page_id ) {
			wp_die( esc_html__( 'The page could not be created.', 'hupiko' ) );
		}

		update_option( 'hupiko_reviews_page_id', $page_id );

		wp_safe_redirect( add_query_arg( 'hupiko_notice', 'reviews_page_created', Hupiko_Settings::tab_url( 'reviews' ) ) );
		exit;
	}

	public static function register_rest() {
		register_rest_route( 'hupiko/v1', '/reviews/(?P<id>\d+)/reply', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'handle_reply' ),

			'permission_callback' => function () {
				return current_user_can( 'manage_woocommerce' );
			},
			'args'                => array(
				'id'   => array( 'type' => 'integer' ),
				'text' => array( 'type' => 'string' ),
			),
		) );
	}

	public static function handle_reply( $request ) {

		$text = trim( sanitize_textarea_field( (string) $request->get_param( 'text' ) ) );
		if ( '' === $text ) {
			return new WP_Error( 'empty_reply', __( 'Reply text cannot be empty', 'hupiko' ), array( 'status' => 400 ) );
		}

		$text = mb_substr( $text, 0, 2000 );

		$comment_id = (int) $request->get_param( 'id' );
		$comment    = get_comment( $comment_id );
		if ( ! $comment || in_array( $comment->comment_approved, array( 'trash', 'spam' ), true ) ) {
			return new WP_Error( 'invalid_review', __( 'Review not found', 'hupiko' ), array( 'status' => 404 ) );
		}

		if ( 'product' !== get_post_type( (int) $comment->comment_post_ID ) ) {
			return new WP_Error( 'not_product_review', __( 'This comment is not a product review', 'hupiko' ), array( 'status' => 400 ) );
		}

		$user = wp_get_current_user();

		$existing = get_comments( array(
			'parent'  => $comment_id,
			'user_id' => $user->ID,
			'status'  => 'approve',
			'number'  => 1,
			'count'   => true,
		) );
		if ( $existing > 0 ) {
			return new WP_Error( 'already_replied', __( 'You have already replied to this review', 'hupiko' ), array( 'status' => 409 ) );
		}

		$new_id = wp_insert_comment( wp_slash( array(
			'comment_post_ID'      => (int) $comment->comment_post_ID,
			'comment_parent'       => $comment_id,
			'comment_content'      => $text,
			'comment_approved'     => 1,
			'comment_type'         => 'comment',
			'comment_author'       => $user->display_name,
			'comment_author_email' => $user->user_email,
			'user_id'              => $user->ID,
		) ) );

		if ( ! $new_id ) {
			return new WP_Error( 'insert_failed', __( 'The reply could not be saved', 'hupiko' ), array( 'status' => 500 ) );
		}

		$new_comment = get_comment( $new_id );
		return new WP_REST_Response( array(
			'id'   => (int) $new_id,
			'date' => $new_comment ? $new_comment->comment_date_gmt : '',
		), 200 );
	}

	public static function settings_fields() {
		return array(
			array(
				'title' => __( 'Reviews Page', 'hupiko' ),
				'type'  => 'title',
				'desc'  => __( 'Displays all product reviews in the store on a single page (<code>[hupiko-reviews]</code> output: rating summary, star distribution, paginated review list).', 'hupiko' ),
				'id'    => 'hupiko_reviews_page_section',
			),
			array(
				'title'    => __( 'Reviews page', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'The review list appears automatically on the page you select.', 'hupiko' ),
				'hupiko_more' => __( 'Reviews are shown automatically on the selected page - they are appended to the end of the content even if the page content does not contain the <code>[hupiko-reviews]</code> shortcode (if the shortcode is present, no duplicate display occurs).', 'hupiko' ),
				'id'       => 'hupiko_reviews_page_enabled',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'             => __( 'Page', 'hupiko' ),
				'desc'              => __( 'Select an existing page or use the button to create a new "Reviews" page with ready-made content.', 'hupiko' ),
				'id'                => 'hupiko_reviews_page_id',
				'type'              => 'hupiko_page_select',
				'default'           => '0',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_reviews_page_enabled' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_reviews_page_section',
			),
			array(
				'title' => __( 'Review Display', 'hupiko' ),
				'type'  => 'title',
				'id'    => 'hupiko_reviews_display_section',
			),
			array(
				'title'   => __( 'Welcome text', 'hupiko' ),
				'desc'    => __( 'The <code>{urun_sayisi}</code> and <code>{yorum_sayisi}</code> tags are replaced with the actual numbers.', 'hupiko' ),
				'hupiko_more' => __( 'E.g. "340 reviews shared for 120 products in our store". If left empty, no text is shown.', 'hupiko' ),
				'id'      => 'hupiko_reviews_summary_message',
				'type'    => 'text',

				'default' => Hupiko_Shortcodes::default_reviews_message(),
				'css'     => 'min-width:640px;',
			),
			array(
				'title'    => __( 'Summary card', 'hupiko' ),
				'desc'     => __( 'Show', 'hupiko' ),
				'desc_tip' => __( 'The average rating + star distribution bars card above the review list.', 'hupiko' ),
				'id'       => 'hupiko_reviews_show_summary',
				'type'     => 'checkbox',
				'default'  => 'yes',
			),
			array(
				'title'    => __( 'Verified badge', 'hupiko' ),
				'desc'     => __( 'Remove badge', 'hupiko' ),
				'desc_tip' => __( 'The "(verified owner)" label in product reviews is hidden - regardless of WooCommerce\'s own setting.', 'hupiko' ),
				'id'       => 'hupiko_reviews_hide_verified_badge',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Cookie consent checkbox', 'hupiko' ),
				'desc'     => __( 'Remove from form', 'hupiko' ),
				'desc_tip' => __( 'Removes the "Save my name, email" cookie consent box from the comment form.', 'hupiko' ),
				'hupiko_more' => __( 'Removes the "Save my name, email, and website in this browser for the next time I comment" cookie consent checkbox from the comment form (including product reviews and blog comments).', 'hupiko' ),
				'id'       => 'hupiko_reviews_remove_cookie_consent',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_reviews_display_section',
			),
		);
	}
}
