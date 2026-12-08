<?php
/**
 * Plantillas de certificado: tipo de contenido + editor visual.
 *
 * @package CINSIG_Certificados
 */

defined( 'ABSPATH' ) || exit;

class CINSIG_Templates {

	const POST_TYPE = 'cinsig_template';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
		add_action( 'admin_action_cinsig_duplicate', array( __CLASS__, 'duplicate' ) );
	}

	/**
	 * Registra el tipo de contenido (privado, solo admin).
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Certificate templates', 'insignio-certificados-insignias-tutor-lms' ),
					'singular_name'      => __( 'Certificate template', 'insignio-certificados-insignias-tutor-lms' ),
					'add_new'            => __( 'Add template', 'insignio-certificados-insignias-tutor-lms' ),
					'add_new_item'       => __( 'Add certificate template', 'insignio-certificados-insignias-tutor-lms' ),
					'edit_item'          => __( 'Edit certificate template', 'insignio-certificados-insignias-tutor-lms' ),
					'new_item'           => __( 'New template', 'insignio-certificados-insignias-tutor-lms' ),
					'search_items'       => __( 'Search templates', 'insignio-certificados-insignias-tutor-lms' ),
					'not_found'          => __( 'No templates yet.', 'insignio-certificados-insignias-tutor-lms' ),
					'not_found_in_trash' => __( 'No templates in Trash.', 'insignio-certificados-insignias-tutor-lms' ),
					'all_items'          => __( 'Templates', 'insignio-certificados-insignias-tutor-lms' ),
					'menu_name'          => __( 'Certificates', 'insignio-certificados-insignias-tutor-lms' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'cinsig-certificados',
				'supports'        => array( 'title' ),
				'capability_type' => 'post',
				'capabilities'    => array(
					'edit_post'          => 'manage_options',
					'read_post'          => 'manage_options',
					'delete_post'        => 'manage_options',
					'edit_posts'         => 'manage_options',
					'edit_others_posts'  => 'manage_options',
					'publish_posts'      => 'manage_options',
					'read_private_posts' => 'manage_options',
					'delete_posts'       => 'manage_options',
					'create_posts'       => 'manage_options',
				),
				'map_meta_cap'    => false,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	/**
	 * Metaboxes del editor.
	 */
	public static function meta_boxes() {
		add_meta_box( 'cinsig_designer', __( 'Certificate design', 'insignio-certificados-insignias-tutor-lms' ), array( __CLASS__, 'render_designer' ), self::POST_TYPE, 'normal', 'high' );
		add_meta_box( 'cinsig_usage', __( 'Usage', 'insignio-certificados-insignias-tutor-lms' ), array( __CLASS__, 'render_usage' ), self::POST_TYPE, 'side', 'default' );
	}

	/**
	 * Fuentes disponibles en el editor.
	 * Valor: false = fuente del sistema; string = variantes de Google Fonts (CSS2) que existen.
	 *
	 * @return array nombre => false|string
	 */
	public static function fonts() {
		$italics = 'ital,wght@0,400;0,700;1,400;1,700';
		return array(
			'Georgia'           => false,
			'Times New Roman'   => false,
			'Arial'             => false,
			'Helvetica'         => false,
			'Berkshire Swash'   => '',
			'Open Sans'         => $italics,
			'Montserrat'        => $italics,
			'Poppins'           => $italics,
			'Roboto'            => $italics,
			'Lora'              => $italics,
			'Playfair Display'  => $italics,
			'Merriweather'      => $italics,
			'EB Garamond'       => $italics,
			'Libre Baskerville' => 'ital,wght@0,400;0,700;1,400',
			'Cinzel'            => 'wght@400;700',
			'Great Vibes'       => '',
			'Dancing Script'    => 'wght@400;700',
			'Alex Brush'        => '',
			'Pinyon Script'     => '',
		);
	}

	/**
	 * URL de Google Fonts con las fuentes usadas por las plantillas.
	 *
	 * @param array|null $only Limitar a estas familias.
	 * @return string
	 */
	public static function google_fonts_url( $only = null ) {
		if ( empty( CINSIG_Data::settings()['google_fonts'] ) ) {
			return '';
		}
		$families = array();
		foreach ( self::fonts() as $name => $spec ) {
			if ( false === $spec ) {
				continue;
			}
			if ( is_array( $only ) && ! in_array( $name, $only, true ) ) {
				continue;
			}
			$families[] = 'family=' . str_replace( ' ', '+', $name ) . ( $spec ? ':' . $spec : '' );
		}
		if ( ! $families ) {
			return '';
		}
		return 'https://fonts.googleapis.com/css2?' . implode( '&', $families ) . '&display=swap';
	}

	/**
	 * Valores de ejemplo para la vista previa del editor.
	 *
	 * @return array
	 */
	public static function sample_values() {
		return array(
			'student_name'       => __( 'Jane Elizabeth Smith', 'insignio-certificados-insignias-tutor-lms' ),
			'student_first_name' => __( 'Jane Elizabeth', 'insignio-certificados-insignias-tutor-lms' ),
			'student_last_name'  => __( 'Smith', 'insignio-certificados-insignias-tutor-lms' ),
			'student_email'      => __( 'student@example.com', 'insignio-certificados-insignias-tutor-lms' ),
			'course_title'       => __( 'Digital Marketing for Beginners', 'insignio-certificados-insignias-tutor-lms' ),
			'course_category'    => __( 'Training', 'insignio-certificados-insignias-tutor-lms' ),
			'course_duration'    => __( '2 hours 30 minutes', 'insignio-certificados-insignias-tutor-lms' ),
			'completion_date'    => date_i18n( CINSIG_Data::settings()['date_format'] ),
			'instructor_name'    => CINSIG_Brand::get()['name'],
			'certificate_id'     => 'A1B2C3D4E5F6A7B8',
			'verify_url'         => home_url( '/?cert_hash=a1b2c3d4e5f6a7b8' ),
			'site_name'          => CINSIG_Brand::get()['name'],
		);
	}

	/**
	 * Scripts del editor.
	 *
	 * @param string $hook Pantalla.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		global $post;

		wp_enqueue_media();
		if ( self::google_fonts_url() ) {
			wp_enqueue_style( 'cinsig-google-fonts', self::google_fonts_url(), array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		}
		wp_enqueue_style( 'cinsig-admin', CINSIG_URL . 'assets/css/admin.css', array(), CINSIG_VERSION );
		CINSIG_Frontend::register_render_scripts();
		wp_enqueue_script( 'cinsig-editor', CINSIG_URL . 'assets/js/cinsig-editor.js', CINSIG_Frontend::render_deps( array( 'jquery' ) ), CINSIG_VERSION, true );

		$data = CINSIG_Data::template_data( $post->ID );
		if ( 'auto-draft' === $post->post_status && ! $data['fields'] ) {
			$data['fields'] = array_values( array_filter( array_map( array( __CLASS__, 'sanitize_field' ), CINSIG_Presets::layout_fields( 'clasico' ) ) ) );
		}
		if ( ! $data['bg'] && ! $data['design']['style'] ) {
			$data['design']['style'] = 'clasico';
		}
		$raw_design = json_decode( (string) get_post_meta( $post->ID, '_cinsig_design', true ), true );
		$brand      = CINSIG_Brand::get();
		$layouts    = array();
		foreach ( array_keys( CINSIG_Presets::styles() ) as $style ) {
			$layouts[ $style ] = array_values( array_filter( array_map( array( __CLASS__, 'sanitize_field' ), CINSIG_Presets::layout_fields( $style ) ) ) );
		}

		wp_localize_script(
			'cinsig-editor',
			'CINSIG_EDITOR',
			array(
				'template'     => $data,
				'sample'       => self::sample_values(),
				'placeholders' => CINSIG_Data::placeholders(),
				'fonts'        => array_keys( self::fonts() ),
				'brand'        => array(
					'primary' => $brand['primary'],
					'accent'  => $brand['accent'],
					'source'  => $brand['source'],
				),
				'design'       => array(
					'style'   => $data['design']['style'] ? $data['design']['style'] : ( $data['bg'] ? '' : 'clasico' ),
					'primary' => is_array( $raw_design ) && ! empty( $raw_design['primary'] ) ? $raw_design['primary'] : 'auto',
					'accent'  => is_array( $raw_design ) && ! empty( $raw_design['accent'] ) ? $raw_design['accent'] : 'auto',
					'seal'    => is_array( $raw_design ) && isset( $raw_design['seal'] ) ? $raw_design['seal'] : __( 'OFFICIAL CERTIFICATE', 'insignio-certificados-insignias-tutor-lms' ),
				),
				'styles'       => CINSIG_Presets::styles(),
				'layouts'      => $layouts,
				'i18n'         => array(
					'officialCertificate'  => __( 'OFFICIAL CERTIFICATE', 'insignio-certificados-insignias-tutor-lms' ),
					'qrCode'               => __( 'QR code', 'insignio-certificados-insignias-tutor-lms' ),
					'image'                => __( 'Image', 'insignio-certificados-insignias-tutor-lms' ),
					'text'                 => __( 'Text', 'insignio-certificados-insignias-tutor-lms' ),
					'newText'              => __( 'New text', 'insignio-certificados-insignias-tutor-lms' ),
					'showHide'             => __( 'Show/hide', 'insignio-certificados-insignias-tutor-lms' ),
					'moveUp'               => __( 'Move up', 'insignio-certificados-insignias-tutor-lms' ),
					'duplicate'            => __( 'Duplicate', 'insignio-certificados-insignias-tutor-lms' ),
					'remove'               => __( 'Delete', 'insignio-certificados-insignias-tutor-lms' ),
					'selectElement'        => __( 'Select an element to edit it.', 'insignio-certificados-insignias-tutor-lms' ),
					'properties'           => __( 'Properties', 'insignio-certificados-insignias-tutor-lms' ),
					'internalName'         => __( 'Internal name', 'insignio-certificados-insignias-tutor-lms' ),
					'insertData'           => __( 'Insert data…', 'insignio-certificados-insignias-tutor-lms' ),
					'font'                 => __( 'Font', 'insignio-certificados-insignias-tutor-lms' ),
					'size'                 => __( 'Size', 'insignio-certificados-insignias-tutor-lms' ),
					'color'                => __( 'Color', 'insignio-certificados-insignias-tutor-lms' ),
					'alignLeft'            => __( 'Align left', 'insignio-certificados-insignias-tutor-lms' ),
					'alignCenter'          => __( 'Align center', 'insignio-certificados-insignias-tutor-lms' ),
					'alignRight'           => __( 'Align right', 'insignio-certificados-insignias-tutor-lms' ),
					'bold'                 => __( 'Bold', 'insignio-certificados-insignias-tutor-lms' ),
					'italic'               => __( 'Italic', 'insignio-certificados-insignias-tutor-lms' ),
					'uppercase'            => __( 'UPPERCASE', 'insignio-certificados-insignias-tutor-lms' ),
					'fitOneLine'           => __( 'Shrink to fit on one line', 'insignio-certificados-insignias-tutor-lms' ),
					'maxWidth'             => __( 'Max width (%)', 'insignio-certificados-insignias-tutor-lms' ),
					'noWrapHint'           => __( '0 = no line wrapping', 'insignio-certificados-insignias-tutor-lms' ),
					'lineHeight'           => __( 'Line height', 'insignio-certificados-insignias-tutor-lms' ),
					'letterSpacing'        => __( 'Letter spacing', 'insignio-certificados-insignias-tutor-lms' ),
					'qrHelp'               => __( 'The QR code links to the certificate verification page.', 'insignio-certificados-insignias-tutor-lms' ),
					'background'           => __( 'Background', 'insignio-certificados-insignias-tutor-lms' ),
					'margin'               => __( 'Margin', 'insignio-certificados-insignias-tutor-lms' ),
					'backgroundColor'      => __( 'Background color', 'insignio-certificados-insignias-tutor-lms' ),
					'chooseImage'          => __( 'Choose image', 'insignio-certificados-insignias-tutor-lms' ),
					'width'                => __( 'Width', 'insignio-certificados-insignias-tutor-lms' ),
					'opacity'              => __( 'Opacity', 'insignio-certificados-insignias-tutor-lms' ),
					'positionX'            => __( 'Position X (%)', 'insignio-certificados-insignias-tutor-lms' ),
					'positionY'            => __( 'Position Y (%)', 'insignio-certificados-insignias-tutor-lms' ),
					'centerHorizontally'   => __( 'Center horizontally', 'insignio-certificados-insignias-tutor-lms' ),
					/* translators: %s: element name */
					'copyOf'               => __( '%s (copy)', 'insignio-certificados-insignias-tutor-lms' ),
					'mediaTitle'           => __( 'Choose image (logo, signature, seal)', 'insignio-certificados-insignias-tutor-lms' ),
					'confirmApplyLayout'   => __( 'Arrange the elements using the suggested layout for this design? (Current elements will be replaced)', 'insignio-certificados-insignias-tutor-lms' ),
					'confirmReplaceLayout' => __( 'The current elements will be replaced by the suggested layout. Continue?', 'insignio-certificados-insignias-tutor-lms' ),
				),
			)
		);
	}

	/**
	 * Editor visual.
	 *
	 * @param WP_Post $post Plantilla.
	 */
	public static function render_designer( $post ) {
		wp_nonce_field( 'cinsig_save_template', 'cinsig_nonce' );
		?>
		<input type="hidden" name="cinsig_fields" id="cinsig-fields" value="">
		<input type="hidden" name="cinsig_design" id="cinsig-design" value="">

		<div class="cinsig-toolbar cinsig-design-bar">
			<strong><?php esc_html_e( 'Design:', 'insignio-certificados-insignias-tutor-lms' ); ?></strong>
			<select id="cinsig-design-style">
				<?php foreach ( CINSIG_Presets::styles() as $slug => $label ) : ?>
					<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<span class="cinsig-design-opts">
				<label><input type="checkbox" id="cinsig-design-auto"> <?php esc_html_e( 'Brand colors', 'insignio-certificados-insignias-tutor-lms' ); ?></label>
				<label class="cinsig-design-custom"><?php esc_html_e( 'Primary', 'insignio-certificados-insignias-tutor-lms' ); ?> <input type="color" id="cinsig-design-primary"></label>
				<label class="cinsig-design-custom"><?php esc_html_e( 'Accent', 'insignio-certificados-insignias-tutor-lms' ); ?> <input type="color" id="cinsig-design-accent"></label>
				<label><?php esc_html_e( 'Seal', 'insignio-certificados-insignias-tutor-lms' ); ?> <input type="text" id="cinsig-design-seal" class="regular-text" style="width:200px" placeholder="<?php esc_attr_e( 'Empty = no seal', 'insignio-certificados-insignias-tutor-lms' ); ?>"></label>
			</span>
			<button type="button" class="button" id="cinsig-design-layout"><?php esc_html_e( 'Apply suggested layout', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
		</div>

		<div class="cinsig-toolbar">
			<?php do_action( 'cinsig_designer_toolbar', $post ); ?>
			<button type="button" class="button" data-cinsig-add="text">+ <?php esc_html_e( 'Text', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
			<button type="button" class="button" data-cinsig-add="qr">+ <?php esc_html_e( 'QR code', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
			<button type="button" class="button" data-cinsig-add="image">+ <?php esc_html_e( 'Image / signature', 'insignio-certificados-insignias-tutor-lms' ); ?></button>
			<span class="cinsig-hint"><?php esc_html_e( 'Drag the elements on the certificate. Arrow keys = fine move (Shift = faster).', 'insignio-certificados-insignias-tutor-lms' ); ?></span>
		</div>

		<div class="cinsig-designer">
			<div class="cinsig-stage-wrap">
				<div class="cinsig-stage" id="cinsig-stage">
					<canvas id="cinsig-canvas"></canvas>
					<div class="cinsig-overlay" id="cinsig-overlay"></div>
					<div class="cinsig-empty" id="cinsig-empty">
						<p><strong><?php esc_html_e( 'Choose a design', 'insignio-certificados-insignias-tutor-lms' ); ?></strong></p>
						<p><?php esc_html_e( 'Above you can choose one of the included designs; they use your site\'s logo and colors.', 'insignio-certificados-insignias-tutor-lms' ); ?></p>
					</div>
				</div>
			</div>

			<div class="cinsig-panel">
				<h4><?php esc_html_e( 'Elements', 'insignio-certificados-insignias-tutor-lms' ); ?></h4>
				<ul class="cinsig-layers" id="cinsig-layers"></ul>
				<div id="cinsig-props" class="cinsig-props"></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Caja lateral de uso.
	 *
	 * @param WP_Post $post Plantilla.
	 */
	public static function render_usage( $post ) {
		$settings = CINSIG_Data::settings();
		$is_def   = (int) $settings['default_template'] === (int) $post->ID;
		global $wpdb;
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
				CINSIG_Data::META_COURSE_TEMPLATE,
				(string) $post->ID
			)
		);
		echo '<p><label><input type="checkbox" name="cinsig_make_default" value="1" ' . checked( $is_def, true, false ) . '> ' . esc_html__( 'Use as the default template for all courses', 'insignio-certificados-insignias-tutor-lms' ) . '</label></p>';
		echo '<p>' . wp_kses_post(
			sprintf(
				/* translators: %s: number of courses */
				_n( 'Specifically assigned to %s course.', 'Specifically assigned to %s courses.', $count, 'insignio-certificados-insignias-tutor-lms' ),
				'<strong>' . esc_html( number_format_i18n( $count ) ) . '</strong>'
			)
		) . '</p>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=cinsig-cursos' ) ) . '">' . esc_html__( 'Assign templates per course →', 'insignio-certificados-insignias-tutor-lms' ) . '</a></p>';
	}

	/**
	 * Guarda la plantilla.
	 *
	 * @param int     $post_id ID.
	 * @param WP_Post $post    Post.
	 */
	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['cinsig_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['cinsig_nonce'] ), 'cinsig_save_template' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_POST['cinsig_design'] ) ) {
			$raw    = json_decode( wp_unslash( $_POST['cinsig_design'] ), true ); // phpcs:ignore
			$raw    = is_array( $raw ) ? $raw : array();
			$style  = sanitize_key( $raw['style'] ?? '' );
			$colors = function ( $v ) {
				$c = sanitize_hex_color( (string) $v );
				return $c ? $c : 'auto';
			};
			$design = array(
				'style'   => in_array( $style, CINSIG_Data::design_styles(), true ) ? $style : '',
				'primary' => $colors( $raw['primary'] ?? '' ),
				'accent'  => $colors( $raw['accent'] ?? '' ),
				'seal'    => sanitize_text_field( $raw['seal'] ?? '' ),
			);
			update_post_meta( $post_id, '_cinsig_design', wp_slash( wp_json_encode( $design ) ) );
		}

		if ( isset( $_POST['cinsig_fields'] ) && '' !== $_POST['cinsig_fields'] ) {
			$raw    = json_decode( wp_unslash( $_POST['cinsig_fields'] ), true ); // phpcs:ignore
			$fields = is_array( $raw ) ? array_values( array_filter( array_map( array( __CLASS__, 'sanitize_field' ), $raw ) ) ) : array();
			update_post_meta( $post_id, '_cinsig_fields', wp_slash( wp_json_encode( $fields ) ) );
		}

		$settings = CINSIG_Data::settings();
		if ( ! empty( $_POST['cinsig_make_default'] ) ) {
			CINSIG_Data::update_settings( array( 'default_template' => $post_id ) );
		} elseif ( (int) $settings['default_template'] === (int) $post_id ) {
			CINSIG_Data::update_settings( array( 'default_template' => 0 ) );
		}
	}

	/**
	 * Limpia un campo del editor.
	 *
	 * @param mixed $f Campo.
	 * @return array|null
	 */
	public static function sanitize_field( $f ) {
		if ( ! is_array( $f ) ) {
			return null;
		}
		$type  = in_array( $f['type'] ?? '', array( 'text', 'qr', 'image' ), true ) ? $f['type'] : 'text';
		$num   = function ( $v, $min, $max, $def ) {
			return is_numeric( $v ) ? max( $min, min( $max, (float) $v ) ) : $def;
		};
		$color = function ( $v, $def ) {
			$c = sanitize_hex_color( (string) $v );
			return $c ? $c : $def;
		};
		$fonts = array_keys( self::fonts() );
		$out   = array(
			'id'     => sanitize_key( $f['id'] ?? wp_generate_password( 6, false ) ),
			'type'   => $type,
			'label'  => sanitize_text_field( $f['label'] ?? '' ),
			'x'      => $num( $f['x'] ?? 50, -50, 150, 50 ),
			'y'      => $num( $f['y'] ?? 50, -50, 150, 50 ),
			'size'   => $num( $f['size'] ?? 30, 1, 1000, 30 ),
			'color'  => $color( $f['color'] ?? '', 'qr' === $type ? '#000000' : '#222222' ),
			'hidden' => ! empty( $f['hidden'] ),
		);
		if ( 'text' === $type ) {
			$out['text']       = sanitize_textarea_field( $f['text'] ?? '' );
			$out['w']          = $num( $f['w'] ?? 0, 0, 100, 0 );
			$out['font']       = in_array( $f['font'] ?? '', $fonts, true ) ? $f['font'] : 'Georgia';
			$out['weight']     = in_array( (string) ( $f['weight'] ?? '400' ), array( '400', '700' ), true ) ? (string) $f['weight'] : '400';
			$out['italic']     = ! empty( $f['italic'] );
			$out['uppercase']  = ! empty( $f['uppercase'] );
			$out['fit']        = ! empty( $f['fit'] );
			$out['align']      = in_array( $f['align'] ?? '', array( 'left', 'center', 'right' ), true ) ? $f['align'] : 'center';
			$out['spacing']    = $num( $f['spacing'] ?? 0, -20, 100, 0 );
			$out['lineHeight'] = $num( $f['lineHeight'] ?? 1.25, 0.8, 3, 1.25 );
		} elseif ( 'qr' === $type ) {
			$out['bgColor']  = $color( $f['bgColor'] ?? '', '#ffffff' );
			$out['qrBg']     = ! isset( $f['qrBg'] ) || ! empty( $f['qrBg'] );
			$out['qrMargin'] = ! empty( $f['qrMargin'] );
		} else {
			$out['src']     = esc_url_raw( $f['src'] ?? '' );
			$out['imgId']   = absint( $f['imgId'] ?? 0 );
			$out['opacity'] = $num( $f['opacity'] ?? 1, 0, 1, 1 );
		}
		return $out;
	}

	/**
	 * Columnas del listado.
	 *
	 * @param array $cols Columnas.
	 * @return array
	 */
	public static function columns( $cols ) {
		$new = array();
		foreach ( $cols as $k => $v ) {
			if ( 'title' === $k ) {
				$new['cinsig_thumb'] = __( 'Preview', 'insignio-certificados-insignias-tutor-lms' );
			}
			$new[ $k ] = $v;
			if ( 'title' === $k ) {
				$new['cinsig_default'] = __( 'Default', 'insignio-certificados-insignias-tutor-lms' );
			}
		}
		return $new;
	}

	/**
	 * Contenido de columnas.
	 *
	 * @param string $col Columna.
	 * @param int    $id  Post.
	 */
	public static function column_content( $col, $id ) {
		if ( 'cinsig_thumb' === $col ) {
			$bg = (int) get_post_meta( $id, '_cinsig_bg_id', true );
			if ( $bg ) {
				echo wp_get_attachment_image( $bg, array( 120, 85 ), false, array( 'style' => 'max-width:120px;height:auto;border:1px solid #ddd' ) ); // phpcs:ignore
			} else {
				$d      = CINSIG_Data::template_design( $id );
				$styles = CINSIG_Presets::styles();
				echo $d['style'] ? '<span style="display:inline-flex;align-items:center;gap:6px"><span style="width:14px;height:14px;border-radius:3px;background:' . esc_attr( $d['primary'] ) . '"></span><span style="width:14px;height:14px;border-radius:3px;background:' . esc_attr( $d['accent'] ) . '"></span>' . esc_html(
					sprintf(
						/* translators: %s: design style name */
						__( '%s design', 'insignio-certificados-insignias-tutor-lms' ),
						$styles[ $d['style'] ]
					)
				) . '</span>' : '—';
			}
		} elseif ( 'cinsig_default' === $col ) {
			echo (int) CINSIG_Data::settings()['default_template'] === (int) $id ? '<span class="dashicons dashicons-yes-alt" style="color:#00a32a"></span>' : '';
		}
	}

	/**
	 * Acción "Duplicar".
	 *
	 * @param array   $actions Acciones.
	 * @param WP_Post $post    Post.
	 * @return array
	 */
	public static function row_actions( $actions, $post ) {
		if ( self::POST_TYPE === $post->post_type && current_user_can( 'manage_options' ) ) {
			$url                    = wp_nonce_url( admin_url( 'admin.php?action=cinsig_duplicate&post=' . $post->ID ), 'cinsig_dup_' . $post->ID );
			$actions['cinsig_duplicate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Duplicate', 'insignio-certificados-insignias-tutor-lms' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Duplica una plantilla.
	 */
	public static function duplicate() {
		$id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( 'cinsig_dup_' . $id );
		if ( ! current_user_can( 'manage_options' ) || self::POST_TYPE !== get_post_type( $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insignio-certificados-insignias-tutor-lms' ) );
		}
		$new = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				/* translators: %s: original template title */
				'post_title'  => sprintf( __( '%s (copy)', 'insignio-certificados-insignias-tutor-lms' ), get_the_title( $id ) ),
				'post_status' => 'draft',
			)
		);
		if ( $new && ! is_wp_error( $new ) ) {
			update_post_meta( $new, '_cinsig_bg_id', (int) get_post_meta( $id, '_cinsig_bg_id', true ) );
			update_post_meta( $new, '_cinsig_fields', wp_slash( (string) get_post_meta( $id, '_cinsig_fields', true ) ) );
			update_post_meta( $new, '_cinsig_design', wp_slash( (string) get_post_meta( $id, '_cinsig_design', true ) ) );
			wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $new ) );
			exit;
		}
		wp_die( esc_html__( 'Could not duplicate.', 'insignio-certificados-insignias-tutor-lms' ) );
	}
}
