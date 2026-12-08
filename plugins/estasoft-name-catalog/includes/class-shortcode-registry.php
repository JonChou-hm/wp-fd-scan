<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The single list of every shortcode the plugin offers, with each option.
 *
 * Two features are generated from it, so they can never disagree about what exists:
 *  - the Shortcode Builder on the Getting Started page, and
 *  - the editor blocks (one per shortcode).
 *
 * Both turn the chosen options into shortcode text with build_shortcode(), the only place the rules live (allowed
 * values, number limits, quoting). Blocks render by running that text through do_shortcode(), so a block and the
 * equivalent shortcode always produce identical output.
 */
class WPNED_Shortcode_Registry {

	private static $instance = null;

	const AJAX_ACTION = 'wpned_build_shortcode';
	const NONCE       = 'wpned_build_shortcode';
	const MAX_TEXT    = 100;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_builder_assets' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_build_shortcode' ) );
	}

	private static function text( $label, $help = '' ) {
		return array( 'type' => 'text', 'label' => $label, 'help' => $help, 'default' => '' );
	}

	private static function number( $label, $min, $max, $default = '', $help = '' ) {
		return array( 'type' => 'number', 'label' => $label, 'help' => $help, 'default' => (string) $default, 'min' => $min, 'max' => $max );
	}

	private static function select( $label, array $options, $default ) {
		return array( 'type' => 'select', 'label' => $label, 'help' => '', 'default' => (string) $default, 'options' => $options );
	}

	/**
	 * @return array<string, array{title:string, description:string, icon:string, attributes:array}>
	 */
	public static function all() {
		$columns = self::number( __( 'Columns', 'estasoft-name-catalog' ), 1, 6, '', __( 'Leave empty to use the site setting.', 'estasoft-name-catalog' ) );
		$gender  = self::text( __( 'Only this gender', 'estasoft-name-catalog' ), __( 'The gender\'s slug, e.g. boy or girl.', 'estasoft-name-catalog' ) );
		$origin  = self::text( __( 'Only this origin', 'estasoft-name-catalog' ), __( 'The origin\'s slug, e.g. kurdish.', 'estasoft-name-catalog' ) );

		return array(
			'wpned_search'           => array(
				'title'       => __( 'Name search', 'estasoft-name-catalog' ),
				'description' => __( 'A live search box with the results listed below it.', 'estasoft-name-catalog' ),
				'icon'        => 'search',
				'attributes'  => array(
					'gender'       => $gender,
					'origin'       => $origin,
					'fixed_gender' => self::text( __( 'Always limit to this gender', 'estasoft-name-catalog' ), __( 'Slug. Visitors cannot change it.', 'estasoft-name-catalog' ) ),
					'fixed_origin' => self::text( __( 'Always limit to this origin', 'estasoft-name-catalog' ), __( 'Slug. Visitors cannot change it.', 'estasoft-name-catalog' ) ),
					'fixed_root'   => self::text( __( 'Always limit to this root', 'estasoft-name-catalog' ), __( 'Slug. Visitors cannot change it.', 'estasoft-name-catalog' ) ),
					'columns'      => $columns,
					'target'       => self::text( __( 'Results container ID', 'estasoft-name-catalog' ), __( 'Advanced. Only needed to send results to another part of the page.', 'estasoft-name-catalog' ) ),
				),
			),
			'wpned_az'               => array(
				'title'       => __( 'A-Z bar', 'estasoft-name-catalog' ),
				'description' => __( 'Letters that filter the names list (the alphabet is set under Settings > Display).', 'estasoft-name-catalog' ),
				'icon'        => 'editor-textcolor',
				'attributes'  => array(
					'target' => self::text( __( 'Results container ID', 'estasoft-name-catalog' ), __( 'Advanced. Only needed to control a list elsewhere on the page.', 'estasoft-name-catalog' ) ),
				),
			),
			'wpned_of_day'           => array(
				'title'       => __( 'Name of the day', 'estasoft-name-catalog' ),
				'description' => __( 'One featured name that changes daily.', 'estasoft-name-catalog' ),
				'icon'        => 'calendar-alt',
				'attributes'  => array(),
			),
			'wpned_popular'          => array(
				'title'       => __( 'Popular names', 'estasoft-name-catalog' ),
				'description' => __( 'A short list of the most popular names.', 'estasoft-name-catalog' ),
				'icon'        => 'chart-bar',
				'attributes'  => array(
					'gender' => $gender,
					'count'  => self::number( __( 'How many', 'estasoft-name-catalog' ), 1, 100, 5 ),
					'title'  => self::text( __( 'Heading', 'estasoft-name-catalog' ) ),
				),
			),
			'wpned_ranked_list'      => array(
				'title'       => __( 'Ranked names list', 'estasoft-name-catalog' ),
				'description' => __( 'A grid of names ordered by popularity, views or alphabetically.', 'estasoft-name-catalog' ),
				'icon'        => 'editor-ol',
				'attributes'  => array(
					'gender'  => $gender,
					'origin'  => $origin,
					'count'   => self::number( __( 'How many', 'estasoft-name-catalog' ), 1, 2000, 20 ),
					'columns' => $columns,
					'orderby' => self::select(
						__( 'Order by', 'estasoft-name-catalog' ),
						array(
							'popularity' => __( 'Popularity', 'estasoft-name-catalog' ),
							'views'      => __( 'Page views', 'estasoft-name-catalog' ),
							'title'      => __( 'Alphabetical', 'estasoft-name-catalog' ),
						),
						'popularity'
					),
					'title'   => self::text( __( 'Heading', 'estasoft-name-catalog' ) ),
				),
			),
			'wpned_favorites'        => array(
				'title'       => __( 'My Namelist', 'estasoft-name-catalog' ),
				'description' => __( 'The visitor\'s saved names, with print and share buttons.', 'estasoft-name-catalog' ),
				'icon'        => 'heart',
				'attributes'  => array( 'columns' => $columns ),
			),
			'wpned_name_combo'       => array(
				'title'       => __( 'Name combination checker', 'estasoft-name-catalog' ),
				'description' => __( 'A light-hearted check of how a first, middle and last name sound together.', 'estasoft-name-catalog' ),
				'icon'        => 'editor-spellcheck',
				'attributes'  => array(),
			),
			'wpned_swipe'            => array(
				'title'       => __( 'Swipe names', 'estasoft-name-catalog' ),
				'description' => __( 'One name at a time: swipe right to save, left to skip.', 'estasoft-name-catalog' ),
				'icon'        => 'randomize',
				'attributes'  => array(
					'gender'        => $gender,
					'origin'        => $origin,
					'favorites_url' => self::text( __( 'Address of the My Namelist page', 'estasoft-name-catalog' ), __( 'Adds a "See my list" link.', 'estasoft-name-catalog' ) ),
				),
			),
			'wpned_compare'          => array(
				'title'       => __( 'Compare names', 'estasoft-name-catalog' ),
				'description' => __( 'Side-by-side comparison of two or three names.', 'estasoft-name-catalog' ),
				'icon'        => 'columns',
				'attributes'  => array(
					'slots' => self::number( __( 'Names to compare', 'estasoft-name-catalog' ), 2, 3, 3 ),
				),
			),
			'wpned_sibling_generator' => array(
				'title'       => __( 'Sibling name finder', 'estasoft-name-catalog' ),
				'description' => __( 'Suggests names that go well with a chosen one.', 'estasoft-name-catalog' ),
				'icon'        => 'groups',
				'attributes'  => array( 'columns' => $columns ),
			),
			'wpned_random'           => array(
				'title'       => __( 'Random name button', 'estasoft-name-catalog' ),
				'description' => __( 'A button that shows a random name.', 'estasoft-name-catalog' ),
				'icon'        => 'randomize',
				'attributes'  => array(
					'label' => self::text( __( 'Button text', 'estasoft-name-catalog' ), __( 'Leave empty for the default wording.', 'estasoft-name-catalog' ) ),
				),
			),
			'wpned_roots'            => array(
				'title'       => __( 'Root dictionary', 'estasoft-name-catalog' ),
				'description' => __( 'Every root that names are built from, A to Z.', 'estasoft-name-catalog' ),
				'icon'        => 'book-alt',
				'attributes'  => array(
					'orderby'   => self::select( __( 'Order by', 'estasoft-name-catalog' ), array( 'name' => __( 'Name', 'estasoft-name-catalog' ), 'count' => __( 'Number of names', 'estasoft-name-catalog' ) ), 'name' ),
					'limit'     => self::number( __( 'Most roots to list', 'estasoft-name-catalog' ), 1, 2000, 500 ),
					'min_count' => self::number( __( 'Only roots used by at least this many names', 'estasoft-name-catalog' ), 1, 1000, 1 ),
				),
			),
		);
	}

	/** "wpned_ranked_list" -> "wpned/ranked-list" */
	public static function block_name( $tag ) {
		return 'wpned/' . str_replace( '_', '-', preg_replace( '/^wpned_/', '', $tag ) );
	}

	/**
	 * Cleans one option value against its definition. '' means "not set / use the default".
	 *
	 * @param array $def
	 * @param mixed $raw
	 * @return string
	 */
	public static function sanitize_value( array $def, $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		switch ( $def['type'] ) {
			case 'number':
				if ( ! is_numeric( $raw ) ) {
					return '';
				}
				return (string) max( (int) $def['min'], min( (int) $def['max'], (int) $raw ) );

			case 'select':
				return array_key_exists( $raw, $def['options'] ) ? $raw : '';

			default:
				// No quotes, brackets, backslashes, angle brackets or control characters: none can end an attribute
				// early or start a second shortcode.
				$raw = preg_replace( '/[\x00-\x1F\x7F"\[\]\\\\<>]/u', '', $raw );
				$raw = trim( (string) $raw );
				return function_exists( 'mb_substr' ) ? mb_substr( $raw, 0, self::MAX_TEXT ) : substr( $raw, 0, self::MAX_TEXT );
		}
	}

	/**
	 * The shortcode text for a tag and some option values. Unknown tags give ''. Unknown options are dropped, and
	 * options left at their default are omitted so the result is as short as it can be.
	 *
	 * @param string $tag
	 * @param array  $values option => value
	 * @return string
	 */
	public static function build_shortcode( $tag, $values ) {
		$all = self::all();
		if ( ! is_string( $tag ) || ! isset( $all[ $tag ] ) ) {
			return '';
		}
		$values = is_array( $values ) ? $values : array();

		$parts = array();
		foreach ( $all[ $tag ]['attributes'] as $key => $def ) {
			if ( ! array_key_exists( $key, $values ) ) {
				continue;
			}
			$value = self::sanitize_value( $def, $values[ $key ] );
			if ( '' === $value || (string) $def['default'] === $value ) {
				continue;
			}
			$parts[] = $key . '="' . $value . '"';
		}

		return '[' . $tag . ( $parts ? ' ' . implode( ' ', $parts ) : '' ) . ']';
	}

	/* ---------------------------------------------------------------- Blocks */

	public function register_blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		foreach ( self::all() as $tag => $def ) {
			$attributes = array();
			foreach ( $def['attributes'] as $key => $attr ) {
				$attributes[ $key ] = array( 'type' => 'string', 'default' => '' );
			}

			register_block_type(
				self::block_name( $tag ),
				array(
					'api_version'     => 2,
					'title'           => $def['title'],
					'description'     => $def['description'],
					'category'        => 'widgets',
					'icon'            => $def['icon'],
					'attributes'      => $attributes,
					'render_callback' => function ( $attrs ) use ( $tag ) {
						return do_shortcode( WPNED_Shortcode_Registry::build_shortcode( $tag, $attrs ) );
					},
				)
			);
		}
	}

	/** @return array[] The data the editor script needs to register the same blocks. */
	public static function blocks_for_js() {
		$out = array();
		foreach ( self::all() as $tag => $def ) {
			$attrs = array();
			foreach ( $def['attributes'] as $key => $attr ) {
				$options = array();
				foreach ( isset( $attr['options'] ) ? $attr['options'] : array() as $value => $label ) {
					$options[] = array( 'value' => (string) $value, 'label' => $label );
				}
				$attrs[] = array(
					'key'     => $key,
					'label'   => $attr['label'],
					'help'    => $attr['help'],
					'type'    => $attr['type'],
					'default' => $attr['default'],
					'min'     => isset( $attr['min'] ) ? $attr['min'] : null,
					'max'     => isset( $attr['max'] ) ? $attr['max'] : null,
					'options' => $options,
				);
			}
			$out[] = array(
				'tag'         => $tag,
				'name'        => self::block_name( $tag ),
				'title'       => $def['title'],
				'description' => $def['description'],
				'icon'        => $def['icon'],
				'attributes'  => $attrs,
			);
		}
		return $out;
	}

	public function enqueue_block_editor_assets() {
		wp_enqueue_script(
			'wpned-blocks',
			WPNED_PLUGIN_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components' ),
			WPNED_VERSION,
			true
		);
		wp_localize_script( 'wpned-blocks', 'WPNEDBlocks', array( 'blocks' => self::blocks_for_js() ) );
	}

	/* --------------------------------------------------------------- Builder */

	public function enqueue_builder_assets( $hook ) {
		if ( 'wpned_name_page_wpned-getting-started' !== $hook ) {
			return;
		}
		wp_enqueue_script( 'wpned-shortcode-builder', WPNED_PLUGIN_URL . 'assets/js/admin-shortcode-builder.js', array(), WPNED_VERSION, true );
		wp_localize_script(
			'wpned-shortcode-builder',
			'WPNEDBuilder',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::NONCE ),
				'shortcodes' => self::blocks_for_js(),
				'i18n'       => array(
					'choose'  => __( 'Choose a feature', 'estasoft-name-catalog' ),
					'copy'    => __( 'Copy', 'estasoft-name-catalog' ),
					'copied'  => __( 'Copied!', 'estasoft-name-catalog' ),
					'failed'  => __( 'Could not build the shortcode. Please try again.', 'estasoft-name-catalog' ),
					'noOpts'  => __( 'This one has no options - just paste it in.', 'estasoft-name-catalog' ),
				),
			)
		);
	}

	public function ajax_build_shortcode() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_send_json_error( null, 403 );
			return; // wp_send_json_error() normally ends the request; never rely on that after a permission check.
		}

		$tag    = isset( $_POST['tag'] ) ? sanitize_key( wp_unslash( $_POST['tag'] ) ) : '';
		$values = ( isset( $_POST['values'] ) && is_array( $_POST['values'] ) ) ? wp_unslash( $_POST['values'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is cleaned by build_shortcode().

		$shortcode = self::build_shortcode( $tag, $values );
		if ( '' === $shortcode ) {
			wp_send_json_error( null, 400 );
			return;
		}
		wp_send_json_success( array( 'shortcode' => $shortcode ) );
	}

	/** The builder's container; the script fills it in. */
	public static function render_builder() {
		?>
		<h2><?php esc_html_e( 'Shortcode builder', 'estasoft-name-catalog' ); ?></h2>
		<p><?php esc_html_e( 'Pick a feature, set its options, and copy the shortcode into any page or post. (In the block editor you can also add each one as a block - search for "name directory".)', 'estasoft-name-catalog' ); ?></p>
		<div id="wpned-shortcode-builder"></div>
		<?php
	}
}
