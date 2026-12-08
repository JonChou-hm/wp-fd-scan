<?php
/**
 * Admin functionality.
 *
 * @package ODOI_Daily_Image_Block
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin class.
 */
class ODOI_Admin {
	/**
 * Settings page hook suffix.
 *
 * @var string
 */
private $settings_page_hook = '';

/**
 * Constructor.
 */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post_odoi_daily_image', array( $this, 'save_meta_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );

		add_filter( 'manage_odoi_daily_image_posts_columns', array( $this, 'add_columns' ) );
		add_action( 'manage_odoi_daily_image_posts_custom_column', array( $this, 'render_custom_columns' ), 10, 2 );
		add_filter( 'manage_edit-odoi_daily_image_sortable_columns', array( $this, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( $this, 'order_admin_list_by_date' ) );

		add_action( 'admin_menu', array( $this, 'register_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_notices', array( $this, 'render_admin_notices' ) );
	}

	/**
	 * Register metabox.
	 *
	 * @return void
	 */
	public function register_meta_box() {
		add_meta_box(
			'odoi_daily_image_details',
			__( 'Daily Image Details', 'mevabi-daily-image-block' ),
			array( $this, 'render_meta_box' ),
			'odoi_daily_image',
			'normal',
			'default'
		);
	}

	/**
	 * Render metabox.
	 *
	 * @param WP_Post $post Current post.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'odoi_save_daily_image', 'odoi_daily_image_nonce' );

		$image_date        = get_post_meta( $post->ID, 'odoi_image_date', true );
		$image_id          = absint( get_post_meta( $post->ID, 'odoi_image_id', true ) );
		$image_title       = get_post_meta( $post->ID, 'odoi_image_title', true );
		$image_description = get_post_meta( $post->ID, 'odoi_image_description', true );
		$image_thumb       = $image_id ? wp_get_attachment_image_src( $image_id, 'thumbnail' ) : false;
		?>
		<p>
			<label for="odoi_image_date"><strong><?php esc_html_e( 'Date', 'mevabi-daily-image-block' ); ?></strong></label><br />
			<input type="date" id="odoi_image_date" name="odoi_image_date" value="<?php echo esc_attr( $image_date ); ?>" class="regular-text" />
		</p>

		<p>
			<label><strong><?php esc_html_e( 'Image', 'mevabi-daily-image-block' ); ?></strong></label><br />
			<input type="hidden" id="odoi_image_id" name="odoi_image_id" value="<?php echo esc_attr( $image_id ); ?>" />
			<button type="button" class="button" id="odoi-select-image"><?php esc_html_e( 'Select image', 'mevabi-daily-image-block' ); ?></button>
			<button type="button" class="button" id="odoi-remove-image"><?php esc_html_e( 'Remove image', 'mevabi-daily-image-block' ); ?></button>
		</p>
		<div id="odoi-image-preview" class="odoi-image-preview">
			<?php if ( ! empty( $image_thumb[0] ) ) : ?>
				<img src="<?php echo esc_url( $image_thumb[0] ); ?>" alt="" />
			<?php endif; ?>
		</div>

		<p>
			<label for="odoi_image_title"><strong><?php esc_html_e( 'Optional title', 'mevabi-daily-image-block' ); ?></strong></label><br />
			<input type="text" id="odoi_image_title" name="odoi_image_title" value="<?php echo esc_attr( $image_title ); ?>" class="regular-text" />
		</p>

		<p>
			<label for="odoi_image_description"><strong><?php esc_html_e( 'Optional description', 'mevabi-daily-image-block' ); ?></strong></label>
			<textarea id="odoi_image_description" name="odoi_image_description" rows="5" class="large-text"><?php echo esc_textarea( $image_description ); ?></textarea>
		</p>
		<?php
	}

	/**
	 * Save metabox.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function save_meta_box( $post_id ) {
		if ( ! isset( $_POST['odoi_daily_image_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['odoi_daily_image_nonce'] ) ), 'odoi_save_daily_image' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$image_date = isset( $_POST['odoi_image_date'] ) ? sanitize_text_field( wp_unslash( $_POST['odoi_image_date'] ) ) : '';
		$image_id   = isset( $_POST['odoi_image_id'] ) ? absint( $_POST['odoi_image_id'] ) : 0;

		if ( ! empty( $image_date ) && ! $this->is_valid_ymd( $image_date ) ) {
			$image_date = '';
		}

		if ( ! empty( $image_date ) && $this->has_duplicate_date( $image_date, $post_id ) ) {
			add_filter(
				'redirect_post_location',
				static function ( $location ) {
					return add_query_arg( 'odoi_duplicate_date', 1, $location );
				}
			);
			return;
		}

		if ( ! empty( $image_date ) ) {
			update_post_meta( $post_id, 'odoi_image_date', $image_date );
		} else {
			delete_post_meta( $post_id, 'odoi_image_date' );
		}

		if ( $image_id > 0 ) {
			update_post_meta( $post_id, 'odoi_image_id', $image_id );
		} else {
			delete_post_meta( $post_id, 'odoi_image_id' );
		}

		$image_title = isset( $_POST['odoi_image_title'] ) ? sanitize_text_field( wp_unslash( $_POST['odoi_image_title'] ) ) : '';
		if ( '' !== $image_title ) {
			update_post_meta( $post_id, 'odoi_image_title', $image_title );
		} else {
			delete_post_meta( $post_id, 'odoi_image_title' );
		}

		$image_description = isset( $_POST['odoi_image_description'] ) ? wp_kses_post( wp_unslash( $_POST['odoi_image_description'] ) ) : '';
		if ( '' !== trim( wp_strip_all_tags( $image_description ) ) || '' !== trim( $image_description ) ) {
			update_post_meta( $post_id, 'odoi_image_description', $image_description );
		} else {
			delete_post_meta( $post_id, 'odoi_image_description' );
		}

		ODOI_Daily_Image_Data::bump_cache_buster();

		if ( function_exists( 'w3tc_flush_post' ) ) {
			w3tc_flush_post( $post_id );
		}

		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		clean_post_cache( $post_id );
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( ! empty( $this->settings_page_hook ) && $hook === $this->settings_page_hook ) {
			wp_enqueue_style( 'wp-color-picker' );
			wp_enqueue_script(
				'odoi-admin-script',
				ODOI_PLUGIN_URL . 'assets/js/odoi-admin.js',
				array( 'jquery', 'wp-color-picker' ),
				ODOI_PLUGIN_VERSION,
				true
			);
			return;
		}

		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'odoi_daily_image' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style( 'wp-jquery-ui-dialog' );
		wp_enqueue_script( 'jquery-ui-datepicker' );
		wp_enqueue_style(
			'odoi-admin-style',
			ODOI_PLUGIN_URL . 'assets/css/odoi-admin.css',
			array(),
			ODOI_PLUGIN_VERSION
		);
		wp_enqueue_script(
			'odoi-admin-script',
			ODOI_PLUGIN_URL . 'assets/js/odoi-admin.js',
			array( 'jquery', 'jquery-ui-datepicker' ),
			ODOI_PLUGIN_VERSION,
			true
		);
		wp_localize_script(
			'odoi-admin-script',
			'odoiAdmin',
			array(
				'selectTitle'  => esc_html__( 'Select image', 'mevabi-daily-image-block' ),
				'selectButton' => esc_html__( 'Use this image', 'mevabi-daily-image-block' ),
			)
		);
	}

	/**
	 * Add admin list columns.
	 *
	 * @param array<string,string> $columns Current columns.
	 * @return array<string,string>
	 */
	public function add_columns( $columns ) {
		$new_columns = array();

		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;
			if ( 'title' === $key ) {
				$new_columns['odoi_image_date']  = __( 'Date', 'mevabi-daily-image-block' );
				$new_columns['odoi_image_thumb'] = __( 'Thumbnail', 'mevabi-daily-image-block' );
				$new_columns['odoi_meta_title']  = __( 'Image title', 'mevabi-daily-image-block' );
			}
		}

		return $new_columns;
	}

	/**
	 * Render custom columns.
	 *
	 * @param string $column Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public function render_custom_columns( $column, $post_id ) {
		if ( 'odoi_image_date' === $column ) {
			echo esc_html( get_post_meta( $post_id, 'odoi_image_date', true ) );
		}

		if ( 'odoi_image_thumb' === $column ) {
			$image_id = absint( get_post_meta( $post_id, 'odoi_image_id', true ) );
			if ( $image_id ) {
				echo wp_kses_post( wp_get_attachment_image( $image_id, array( 80, 80 ) ) );
			}
		}

		if ( 'odoi_meta_title' === $column ) {
			echo esc_html( get_post_meta( $post_id, 'odoi_image_title', true ) );
		}
	}

	/**
	 * Sortable columns.
	 *
	 * @param array<string,string> $columns Sortable columns.
	 * @return array<string,string>
	 */
	public function sortable_columns( $columns ) {
		$columns['odoi_image_date'] = 'odoi_image_date';
		return $columns;
	}

	/**
	 * Order admin list by image date.
	 *
	 * @param WP_Query $query Query object.
	 * @return void
	 */
	public function order_admin_list_by_date( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'odoi_daily_image' !== $query->get( 'post_type' ) ) {
			return;
		}

		$orderby = $query->get( 'orderby' );
		if ( 'odoi_image_date' === $orderby || empty( $orderby ) ) {
			$query->set( 'meta_key', 'odoi_image_date' );
			$query->set( 'orderby', 'meta_value' );
			$query->set( 'meta_type', 'DATE' );
			$query->set( 'order', 'DESC' );
		}
	}

	/**
	 * Register settings page.
	 *
	 * @return void
	 */
	public function register_settings_page() {
		$this->settings_page_hook = add_submenu_page(
			'edit.php?post_type=odoi_daily_image',
			__( 'Daily Image Settings', 'mevabi-daily-image-block' ),
			__( 'Settings', 'mevabi-daily-image-block' ),
			'manage_options',
			'odoi-daily-image-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'odoi_settings_group',
			ODOI_Daily_Image_Data::SETTINGS_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => ODOI_Daily_Image_Data::get_settings(),
			)
		);

		add_settings_section(
			'odoi_display_settings',
			__( 'Display Settings', 'mevabi-daily-image-block' ),
			'__return_empty_string',
			'odoi-daily-image-settings'
		);

		add_settings_field( 'font_size', __( 'Font size (px)', 'mevabi-daily-image-block' ), array( $this, 'render_number_field' ), 'odoi-daily-image-settings', 'odoi_display_settings', array( 'field' => 'font_size', 'min' => 10, 'max' => 96 ) );
		add_settings_field( 'text_color', __( 'Text color', 'mevabi-daily-image-block' ), array( $this, 'render_color_field' ), 'odoi-daily-image-settings', 'odoi_display_settings', array( 'field' => 'text_color' ) );
		add_settings_field( 'background_color', __( 'Background color', 'mevabi-daily-image-block' ), array( $this, 'render_color_field' ), 'odoi-daily-image-settings', 'odoi_display_settings', array( 'field' => 'background_color' ) );
		add_settings_field( 'random_mode', __( 'Global random mode', 'mevabi-daily-image-block' ), array( $this, 'render_checkbox_field' ), 'odoi-daily-image-settings', 'odoi_display_settings', array( 'field' => 'random_mode', 'label' => __( 'Show a random image instead of daily logic', 'mevabi-daily-image-block' ) ) );
		add_settings_field( 'random_fallback', __( 'Random fallback mode', 'mevabi-daily-image-block' ), array( $this, 'render_checkbox_field' ), 'odoi-daily-image-settings', 'odoi_display_settings', array( 'field' => 'random_fallback', 'label' => __( 'Show a random image only when no image exists for today or earlier', 'mevabi-daily-image-block' ) ) );
	}

	/**
	 * Sanitize settings.
	 *
	 * @param array<string,mixed> $input Raw settings.
	 * @return array<string,mixed>
	 */
	public function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();

		$settings = array(
			'font_size'        => isset( $input['font_size'] ) ? max( 10, min( 96, absint( $input['font_size'] ) ) ) : 18,
			'text_color'       => isset( $input['text_color'] ) ? ( sanitize_hex_color( $input['text_color'] ) ?: '#222222' ) : '#222222',
			'background_color' => isset( $input['background_color'] ) ? ( sanitize_hex_color( $input['background_color'] ) ?: '#ffffff' ) : '#ffffff',
			'random_mode'      => ! empty( $input['random_mode'] ) ? 1 : 0,
			'random_fallback'  => ! empty( $input['random_fallback'] ) ? 1 : 0,
		);

		ODOI_Daily_Image_Data::bump_cache_buster();

		return $settings;
	}

	/**
	 * Render settings page.
	 *
	 * @return void
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'One Day, One Image Settings', 'mevabi-daily-image-block' ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'odoi_settings_group' );
				do_settings_sections( 'odoi-daily-image-settings' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render number field.
	 *
	 * @param array<string,mixed> $args Field args.
	 * @return void
	 */
	public function render_number_field( $args ) {
		$settings = ODOI_Daily_Image_Data::get_settings();
		$field    = $args['field'];
		$min      = isset( $args['min'] ) ? absint( $args['min'] ) : 0;
		$max      = isset( $args['max'] ) ? absint( $args['max'] ) : 999;
		$value    = isset( $settings[ $field ] ) ? absint( $settings[ $field ] ) : '';
		?>
		<input type="number" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" name="<?php echo esc_attr( ODOI_Daily_Image_Data::SETTINGS_OPTION ); ?>[<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $value ); ?>" />
		<?php
	}

	/**
	 * Render color field.
	 *
	 * @param array<string,mixed> $args Field args.
	 * @return void
	 */
	public function render_color_field( $args ) {
		$settings = ODOI_Daily_Image_Data::get_settings();
		$field    = $args['field'];
		$value    = isset( $settings[ $field ] ) ? sanitize_hex_color( $settings[ $field ] ) : '';
		?>
		<input type="text" class="odoi-color-field" name="<?php echo esc_attr( ODOI_Daily_Image_Data::SETTINGS_OPTION ); ?>[<?php echo esc_attr( $field ); ?>]" value="<?php echo esc_attr( $value ); ?>" placeholder="#000000" data-default-color="<?php echo esc_attr( $value ); ?>" />
		<?php
	}

	/**
	 * Render checkbox field.
	 *
	 * @param array<string,mixed> $args Field args.
	 * @return void
	 */
	public function render_checkbox_field( $args ) {
		$settings = ODOI_Daily_Image_Data::get_settings();
		$field    = $args['field'];
		$checked  = ! empty( $settings[ $field ] );
		$label    = isset( $args['label'] ) ? $args['label'] : '';
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( ODOI_Daily_Image_Data::SETTINGS_OPTION ); ?>[<?php echo esc_attr( $field ); ?>]" value="1" <?php checked( $checked ); ?> />
			<?php echo esc_html( $label ); ?>
		</label>
		<?php
	}

	/**
	 * Render admin notices.
	 *
	 * @return void
	 */
	public function render_admin_notices() {
		if ( empty( $_GET['odoi_duplicate_date'] ) ) {
			return;
		}
		?>
		<div class="notice notice-error is-dismissible">
			<p><?php esc_html_e( 'A daily image for this date already exists. Please use a unique date.', 'mevabi-daily-image-block' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Validate Y-m-d date.
	 *
	 * @param string $date Date.
	 * @return bool
	 */
	private function is_valid_ymd( $date ) {
		$parsed = DateTime::createFromFormat( 'Y-m-d', $date );
		return $parsed && $parsed->format( 'Y-m-d' ) === $date;
	}

	/**
	 * Check duplicate date.
	 *
	 * @param string $date Date value.
	 * @param int    $post_id Current post ID.
	 * @return bool
	 */
	private function has_duplicate_date( $date, $post_id ) {
		$query = new WP_Query(
			array(
				'post_type'              => 'odoi_daily_image',
				'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'post__not_in'           => array( $post_id ),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					array(
						'key'   => 'odoi_image_date',
						'value' => $date,
					),
				),
			)
		);

		return ! empty( $query->posts );
	}
}
