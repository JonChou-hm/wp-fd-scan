<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A "Step" (quickout_step) is a real, public, Elementor/Gutenberg-editable
 * post — this is what actually gets designed and shown on the front end
 * (landing page, checkout page, thank-you page). Saving a Funnel the first
 * time auto-creates its Landing + Checkout + Thank You steps, matching how
 * CartFlows itself works, so merchants can click straight into "Edit with
 * Elementor" instead of building a Page separately and linking it in.
 *
 * The link back to its funnel is the same postmeta convention the plugin
 * has used from the start (_quickout_funnel_id / _quickout_step_type /
 * _quickout_step_order) — see Quickout_Funnel_CPT::get_steps().
 */
class Quickout_Step_CPT {

	const POST_TYPE = 'quickout_step';
	const BLOCKED_META_KEY = '_quickout_limit_blocked';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'elementor/init', array( __CLASS__, 'register_elementor_support' ) );
		add_action( 'save_post_' . Quickout_Funnel_CPT::POST_TYPE, array( __CLASS__, 'maybe_create_default_steps' ) );
		add_action( 'add_meta_boxes_' . Quickout_Funnel_CPT::POST_TYPE, array( __CLASS__, 'add_steps_meta_box' ) );
		add_action( 'wp_ajax_quickout_add_step', array( __CLASS__, 'ajax_add_step' ) );
		add_filter( 'template_include', array( __CLASS__, 'maybe_use_page_template' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
	}

	public static function enqueue_admin_assets( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || Quickout_Funnel_CPT::POST_TYPE !== $screen->post_type ) {
			return;
		}
		wp_enqueue_script(
			'quickout-admin-add-step',
			QUICKOUT_URL . 'assets/js/admin-add-step.js',
			array(),
			QUICKOUT_VERSION,
			true
		);
	}

	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Funnel Steps', 'quickout' ),
					'singular_name' => __( 'Funnel Step', 'quickout' ),
				),
				'public'            => true,
				'show_ui'           => true, // Needs real edit screens — see below.
				'show_in_menu'      => false, // ...but no own top-level menu; managed from inside the Funnel screen instead.
				'show_in_admin_bar' => false,
				'show_in_rest'      => true, // Needed for the Gutenberg editor and Elementor's REST calls.
				'capability_type'   => 'page',
				'map_meta_cap'      => true,
				'hierarchical'      => false,
				'supports'          => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
				'has_archive'       => false,
				'rewrite'           => array( 'slug' => 'step', 'with_front' => false ),
			)
		);
	}

	/**
	 * Elementor only offers "Edit with Elementor" on post types explicitly
	 * whitelisted in its own `elementor_cpt_support` option — this is the
	 * documented way a plugin opts its own CPT into that list.
	 */
	public static function register_elementor_support() {
		$supported = get_option( 'elementor_cpt_support', array() );
		if ( ! is_array( $supported ) ) {
			$supported = array();
		}
		if ( ! in_array( self::POST_TYPE, $supported, true ) ) {
			$supported[] = self::POST_TYPE;
			update_option( 'elementor_cpt_support', $supported );
		}
	}

	public static function maybe_create_default_steps( $funnel_id ) {
		$funnel = get_post( $funnel_id );
		if ( ! $funnel || 'auto-draft' === $funnel->post_status ) {
			return; // Don't create steps just because someone opened "Add New" and hasn't saved yet.
		}

		// "Does it already have steps?" (rather than a one-time flag) is the
		// idempotency check on purpose: it also means a funnel that was
		// blocked by the free-plan limit gets its steps created for free
		// the moment the site upgrades to Pro and the funnel is saved again.
		if ( Quickout_Funnel_CPT::get_steps( $funnel_id ) ) {
			return;
		}

		if ( ! Quickout_Limits::can_use_funnel( $funnel_id ) ) {
			update_post_meta( $funnel_id, self::BLOCKED_META_KEY, '1' );
			return;
		}

		delete_post_meta( $funnel_id, self::BLOCKED_META_KEY );

		// Just two steps by default: the Landing page carries the product
		// buy-box AND the checkout form together (a single-page "landing +
		// order form" layout), redirecting to Thank You on purchase. A
		// separate Checkout step can still be added manually via "Add Step"
		// below for merchants who want a classic multi-page funnel instead.
		$steps = array(
			array(
				'type'  => 'landing',
				/* translators: %s: funnel title */
				'title' => sprintf( __( '%s — Landing', 'quickout' ), $funnel->post_title ),
			),
			array(
				'type'  => 'thankyou',
				/* translators: %s: funnel title */
				'title' => sprintf( __( '%s — Thank You', 'quickout' ), $funnel->post_title ),
			),
		);

		foreach ( $steps as $order => $step ) {
			self::create_step( $funnel_id, $step['type'], $step['title'], $order + 1 );
		}
	}

	/**
	 * Pre-filled with the actual working blocks so the step works the
	 * moment it's created — no manual "go find and drag the right widget
	 * in Elementor" step required. It's still just normal Gutenberg block
	 * markup in post_content, so it can be edited/rearranged in either
	 * Gutenberg or (by clicking "Edit with Elementor") rebuilt with the
	 * matching Elementor widgets if the merchant wants full visual control.
	 */
	private static function default_content_for_type( $type ) {
		switch ( $type ) {
			case 'landing':
				return "<!-- wp:quickout/product-buybox /-->\n\n<!-- wp:quickout/checkout-form /-->";
			case 'thankyou':
				return '<!-- wp:paragraph --><p>' . esc_html__( 'Thank you for your order! We will contact you shortly to confirm delivery.', 'quickout' ) . '</p><!-- /wp:paragraph -->';
			default:
				return '';
		}
	}

	private static function create_step( $funnel_id, $type, $title, $order ) {
		$step_id = wp_insert_post(
			array(
				'post_type'    => self::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => self::default_content_for_type( $type ),
			)
		);

		if ( is_wp_error( $step_id ) || ! $step_id ) {
			return 0;
		}

		update_post_meta( $step_id, '_quickout_funnel_id', $funnel_id );
		update_post_meta( $step_id, '_quickout_step_type', $type );
		update_post_meta( $step_id, '_quickout_step_order', $order );

		self::seed_elementor_data( $step_id, $type );

		return $step_id;
	}

	/**
	 * Without this, the FIRST time someone clicks "Edit with Elementor" on a
	 * step, Elementor imports the existing post_content into a legacy "Text
	 * Editor" widget. Since that content is our dynamic block markup
	 * (`<!-- wp:quickout/... -->`), WordPress re-executes it live inside
	 * that widget's `the_content` rendering — producing a second, fully
	 * functional Buy Box + Checkout Form on the page, with duplicate
	 * `#order_review`/`#place_order` IDs that break WooCommerce's own
	 * `update_checkout` AJAX targeting. Pre-seeding real widget data means
	 * Elementor finds `_elementor_data` already present and never runs that
	 * legacy-import path at all.
	 */
	private static function seed_elementor_data( $step_id, $type ) {
		if ( ! did_action( 'elementor/loaded' ) ) {
			return;
		}

		if ( 'landing' === $type ) {
			// One combined widget (Buy Box + Checkout Form together) rather
			// than two separate ones a merchant has to add individually —
			// harder to end up with only one of the pair, or duplicate one
			// by accident.
			$widgets = array(
				array( 'quickout-funnel-landing', array( 'heading' => __( 'Your Products', 'quickout' ), 'layout' => 'two-column' ) ),
			);
		} elseif ( 'checkout' === $type ) {
			$widgets = array(
				array( 'quickout-checkout-form', array( 'layout' => 'two-column' ) ),
			);
		} else {
			return;
		}

		$sections = array();
		foreach ( $widgets as $widget ) {
			list( $widget_type, $settings ) = $widget;
			$sections[] = array(
				'id'       => self::random_elementor_id(),
				'elType'   => 'container',
				'settings' => array(),
				'isInner'  => false,
				'elements' => array(
					array(
						'id'         => self::random_elementor_id(),
						'elType'     => 'widget',
						'settings'   => $settings,
						'elements'   => array(),
						'widgetType' => $widget_type,
					),
				),
			);
		}

		update_post_meta( $step_id, '_elementor_data', wp_slash( wp_json_encode( $sections ) ) );
		update_post_meta( $step_id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $step_id, '_elementor_template_type', 'wp-page' );
		update_post_meta( $step_id, '_elementor_version', get_option( 'elementor_version', '3.0.0' ) );

		// Landing/checkout steps are meant to be a distraction-free funnel
		// page — the theme's header, nav menu, sidebar, and footer would only
		// give the shopper a way to click out of the funnel before paying.
		// "Elementor Canvas" is Elementor core's own blank, full-width
		// template (no header/footer at all), so this reuses it rather than
		// building a competing one.
		update_post_meta( $step_id, '_wp_page_template', 'elementor_canvas' );
	}

	private static function random_elementor_id() {
		return substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 7 );
	}

	public static function add_steps_meta_box() {
		add_meta_box(
			'quickout_funnel_steps',
			__( 'Funnel Steps', 'quickout' ),
			array( __CLASS__, 'render_steps_meta_box' ),
			Quickout_Funnel_CPT::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function render_steps_meta_box( $funnel ) {
		if ( 'auto-draft' === $funnel->post_status ) {
			esc_html_e( 'Save the funnel first — its steps are created automatically.', 'quickout' );
			return;
		}

		if ( get_post_meta( $funnel->ID, self::BLOCKED_META_KEY, true ) ) {
			?>
			<p style="color:#b32d2e;">
				<?php esc_html_e( 'Quickout Free is limited to 1 active funnel, so steps were not created for this one.', 'quickout' ); ?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=quickout_funnel&page=quickout-upgrade' ) ); ?>"><?php esc_html_e( 'Upgrade to Pro', 'quickout' ); ?></a>
			</p>
			<?php
			return;
		}

		$steps = Quickout_Funnel_CPT::get_steps( $funnel->ID );
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Step', 'quickout' ); ?></th>
					<th><?php esc_html_e( 'Type', 'quickout' ); ?></th>
					<th><?php esc_html_e( 'Status', 'quickout' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'quickout' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $steps ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'No steps yet.', 'quickout' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $steps as $step ) : ?>
					<?php $step_post = get_post( $step->ID ); ?>
					<tr>
						<td><strong><?php echo esc_html( $step_post ? $step_post->post_title : '' ); ?></strong></td>
						<td><span class="quickout-badge quickout-badge--<?php echo esc_attr( $step->step_type ); ?>"><?php echo esc_html( ucfirst( $step->step_type ) ); ?></span></td>
						<td><span class="quickout-badge quickout-badge--<?php echo esc_attr( $step_post ? $step_post->post_status : '' ); ?>"><?php echo esc_html( $step_post ? ucfirst( $step_post->post_status ) : '' ); ?></span></td>
						<td>
							<a class="button" href="<?php echo esc_url( get_edit_post_link( $step->ID ) ); ?>"><?php esc_html_e( 'Edit', 'quickout' ); ?></a>
							<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post.php?post=' . $step->ID . '&action=elementor' ) ); ?>"><?php esc_html_e( 'Edit with Elementor', 'quickout' ); ?></a>
							<?php if ( 'publish' === $step_post->post_status ) : ?>
								<a class="button" target="_blank" href="<?php echo esc_url( get_permalink( $step->ID ) ); ?>"><?php esc_html_e( 'View', 'quickout' ); ?></a>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p style="margin-top:16px;">
			<label for="quickout_add_step_type"><?php esc_html_e( 'Add another step:', 'quickout' ); ?></label>
			<select id="quickout_add_step_type">
				<option value="landing"><?php esc_html_e( 'Landing page', 'quickout' ); ?></option>
				<option value="checkout"><?php esc_html_e( 'Checkout page', 'quickout' ); ?></option>
				<option value="thankyou"><?php esc_html_e( 'Thank you page', 'quickout' ); ?></option>
			</select>
			<button type="button" class="button" id="quickout_add_step_btn" data-funnel-id="<?php echo esc_attr( $funnel->ID ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'quickout_add_step' ) ); ?>"><?php esc_html_e( 'Add Step', 'quickout' ); ?></button>
		</p>
		<?php
	}

	public static function ajax_add_step() {
		check_ajax_referer( 'quickout_add_step', 'nonce' );

		$funnel_id = isset( $_POST['funnel_id'] ) ? absint( $_POST['funnel_id'] ) : 0;
		$step_type = isset( $_POST['step_type'] ) ? sanitize_key( $_POST['step_type'] ) : 'landing';

		if ( ! $funnel_id || ! current_user_can( 'edit_post', $funnel_id ) ) {
			wp_send_json_error();
		}

		$funnel        = get_post( $funnel_id );
		$existing      = Quickout_Funnel_CPT::get_steps( $funnel_id );
		$next_order    = count( $existing ) + 1;
		$type_labels   = array(
			'landing'  => __( 'Landing', 'quickout' ),
			'checkout' => __( 'Checkout', 'quickout' ),
			'thankyou' => __( 'Thank You', 'quickout' ),
		);
		$label = isset( $type_labels[ $step_type ] ) ? $type_labels[ $step_type ] : ucfirst( $step_type );

		$step_id = self::create_step( $funnel_id, $step_type, $funnel->post_title . ' — ' . $label, $next_order );

		if ( ! $step_id ) {
			wp_send_json_error();
		}

		wp_send_json_success( array( 'step_id' => $step_id ) );
	}

	public static function maybe_use_page_template( $template ) {
		if ( ! is_singular( self::POST_TYPE ) ) {
			return $template;
		}

		// If the theme has no dedicated single-quickout_step.php, prefer its
		// normal page.php over a bare index.php fallback so steps look like
		// any other page on the site (header/footer/styling intact).
		if ( false !== strpos( $template, 'index.php' ) ) {
			$page_template = locate_template( array( 'page.php' ) );
			if ( $page_template ) {
				return $page_template;
			}
		}

		return $template;
	}
}
