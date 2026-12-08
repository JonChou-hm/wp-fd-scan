<?php
/**
 * Settings page built from one array.
 *
 * To add a setting, add one entry to fields(). It is then registered,
 * sanitised, shown on the page and readable with Api::get_setting( 'key' ).
 * All values are stored together in one option (Api::OPTION).
 *
 * Field keys: type, label, default, and optionally description, options
 * (select/radio), min/max/step (number), placeholder, vars (placeholders
 * shown under email fields).
 *
 * Types: text, textarea, editor, number, checkbox, select, radio, email,
 * url, color, time, password.
 *
 * @package HelloSatya\EEATPostTemplate
 */

namespace HelloSatya\EEATPostTemplate\Admin;

use HelloSatya\EEATPostTemplate\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
class Settings extends Api {

	/**
	 * Page slug (Settings → <plugin name>) and settings group.
	 */
	const PAGE = 'eeat_pt_settings';

	/**
	 * Register the page and its settings.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * The settings, grouped in sections. Edit this to add your own.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function fields() {
		$sections = array(
			'layout'   => array(
				'title'       => __( 'Post layout', 'hs-eeat-single-post-template' ),
				'description' => __( 'Where the E-E-A-T parts appear on single posts, and which ones show.', 'hs-eeat-single-post-template' ),
				'fields'      => array(
					'placement'         => array(
						'type'        => 'select',
						'label'       => __( 'Placement', 'hs-eeat-single-post-template' ),
						'default'     => 'template',
						'options'     => array(
							'template' => __( 'Replace the single post template', 'hs-eeat-single-post-template' ),
							'auto'     => __( 'Inside the post content (keeps the theme\'s layout)', 'hs-eeat-single-post-template' ),
							'manual'   => __( 'Only where I add the E-E-A-T section block', 'hs-eeat-single-post-template' ),
						),
						'description' => __( 'Replace the single post template uses the plugin\'s two-column layout: the post on the left, and a sticky table of contents, share buttons and related posts on the right. Inside the post content keeps your theme\'s layout and adds the parts before and after the text.', 'hs-eeat-single-post-template' ),
					),
					'image_position'    => array(
						'type'        => 'select',
						'label'       => __( 'Featured image', 'hs-eeat-single-post-template' ),
						'default'     => 'below',
						'options'     => array(
							'below' => __( 'Below the title, summary and author', 'hs-eeat-single-post-template' ),
							'above' => __( 'Above the title', 'hs-eeat-single-post-template' ),
							'none'  => __( 'Don\'t show it', 'hs-eeat-single-post-template' ),
						),
						'description' => __( 'Used by "Replace the single post template".', 'hs-eeat-single-post-template' ),
					),
					'show_summary'      => array(
						'type'        => 'checkbox',
						'label'       => __( 'Summary', 'hs-eeat-single-post-template' ),
						'description' => __( 'Show a summary under the title: the post\'s own summary, or else its excerpt.', 'hs-eeat-single-post-template' ),
						'default'     => 1,
					),
					'show_byline'       => array(
						'type'        => 'checkbox',
						'label'       => __( 'Author and dates', 'hs-eeat-single-post-template' ),
						'description' => __( 'Show the author, their job title, the dates and who reviewed the post.', 'hs-eeat-single-post-template' ),
						'default'     => 1,
					),
					'show_reading_time' => array(
						'type'        => 'checkbox',
						'label'       => __( 'Reading time', 'hs-eeat-single-post-template' ),
						'description' => __( 'Show an estimated reading time next to the dates.', 'hs-eeat-single-post-template' ),
						'default'     => 1,
					),
					'show_updated'      => array(
						'type'        => 'checkbox',
						'label'       => __( 'Updated date', 'hs-eeat-single-post-template' ),
						'description' => __( 'Show when the post was last updated, if that was at least a day after it was published.', 'hs-eeat-single-post-template' ),
						'default'     => 1,
					),
					'show_author_box'   => array(
						'type'        => 'checkbox',
						'label'       => __( 'Author box', 'hs-eeat-single-post-template' ),
						'description' => __( 'Show the author\'s bio, expertise and social icons after the post.', 'hs-eeat-single-post-template' ),
						'default'     => 1,
					),
					'accent_color'      => array(
						'type'    => 'color',
						'label'   => __( 'Accent colour', 'hs-eeat-single-post-template' ),
						'default' => '#1d4ed8',
					),
				),
			),
			'sidebar'  => array(
				'title'       => __( 'Sidebar', 'hs-eeat-single-post-template' ),
				'description' => __( 'The right-hand column of the single post template. On small screens the table of contents moves to the top of the post and the rest below it. With "Inside the post content", these show before and after the text instead.', 'hs-eeat-single-post-template' ),
				'fields'      => array(
					'show_toc'      => array(
						'type'        => 'checkbox',
						'label'       => __( 'Table of contents', 'hs-eeat-single-post-template' ),
						'description' => __( 'Built from the headings in the post. It stays in view while readers scroll.', 'hs-eeat-single-post-template' ),
						'default'     => 1,
					),
					'toc_levels'    => array(
						'type'    => 'select',
						'label'   => __( 'Headings in the table of contents', 'hs-eeat-single-post-template' ),
						'default' => '3',
						'options' => array(
							'2' => __( 'Main headings (H2)', 'hs-eeat-single-post-template' ),
							'3' => __( 'Main headings and subheadings (H2 and H3)', 'hs-eeat-single-post-template' ),
						),
					),
					'toc_min'       => array(
						'type'        => 'number',
						'label'       => __( 'Minimum headings', 'hs-eeat-single-post-template' ),
						'description' => __( 'Posts with fewer headings get no table of contents.', 'hs-eeat-single-post-template' ),
						'default'     => 2,
						'min'         => 1,
						'max'         => 10,
					),
					'show_share'    => array(
						'type'        => 'checkbox',
						'label'       => __( 'Share buttons', 'hs-eeat-single-post-template' ),
						'description' => __( 'X, LinkedIn, Facebook, WhatsApp, email and copy link. Plain links: no tracking scripts.', 'hs-eeat-single-post-template' ),
						'default'     => 1,
					),
					'show_related'  => array(
						'type'        => 'checkbox',
						'label'       => __( 'Related posts', 'hs-eeat-single-post-template' ),
						'description' => __( 'Recent posts from the same categories.', 'hs-eeat-single-post-template' ),
						'default'     => 1,
					),
					'related_count' => array(
						'type'    => 'number',
						'label'   => __( 'Number of related posts', 'hs-eeat-single-post-template' ),
						'default' => 3,
						'min'     => 1,
						'max'     => 8,
					),
				),
			),
			'trust'    => array(
				'title'       => __( 'Trust', 'hs-eeat-single-post-template' ),
				'description' => __( 'Site-wide details that tell readers how you work.', 'hs-eeat-single-post-template' ),
				'fields'      => array(
					'editorial_url'      => array(
						'type'        => 'url',
						'label'       => __( 'Editorial policy page', 'hs-eeat-single-post-template' ),
						'description' => __( 'Link to a page that explains how you research, write and update posts. Leave empty to hide the link.', 'hs-eeat-single-post-template' ),
						'default'     => '',
						'placeholder' => 'https://',
					),
					'editorial_label'    => array(
						'type'    => 'text',
						'label'   => __( 'Editorial policy link text', 'hs-eeat-single-post-template' ),
						'default' => __( 'How we write and review posts', 'hs-eeat-single-post-template' ),
					),
					'default_disclosure' => array(
						'type'        => 'textarea',
						'label'       => __( 'Default disclosure', 'hs-eeat-single-post-template' ),
						'description' => __( 'Shown on every post that has no disclosure of its own, for example an affiliate notice. Leave empty to show none.', 'hs-eeat-single-post-template' ),
						'default'     => '',
					),
				),
			),
			'schema'   => array(
				'title'       => __( 'Schema', 'hs-eeat-single-post-template' ),
				'description' => __( 'Structured data (JSON-LD) that tells search engines who wrote the post: BlogPosting, Person and, when the post has an FAQ, FAQPage.', 'hs-eeat-single-post-template' ),
				'fields'      => array(
					'schema'         => array(
						'type'    => 'select',
						'label'   => __( 'Output schema', 'hs-eeat-single-post-template' ),
						'default' => 'auto',
						'options' => array(
							'auto' => __( 'Automatic: skip when an SEO plugin already adds schema', 'hs-eeat-single-post-template' ),
							'on'   => __( 'Always', 'hs-eeat-single-post-template' ),
							'off'  => __( 'Never', 'hs-eeat-single-post-template' ),
						),
					),
					'publisher_type' => array(
						'type'    => 'select',
						'label'   => __( 'Publisher', 'hs-eeat-single-post-template' ),
						'default' => 'Organization',
						'options' => array(
							'Organization' => __( 'A business or organisation', 'hs-eeat-single-post-template' ),
							'Person'       => __( 'A person', 'hs-eeat-single-post-template' ),
						),
					),
					'publisher_name' => array(
						'type'        => 'text',
						'label'       => __( 'Publisher name', 'hs-eeat-single-post-template' ),
						'description' => __( 'Leave empty to use the site title. The site icon is used as the logo.', 'hs-eeat-single-post-template' ),
						'default'     => '',
					),
				),
			),
			'advanced' => array(
				'title'  => __( 'Advanced', 'hs-eeat-single-post-template' ),
				'fields' => array(
					'delete_data' => array(
						'type'        => 'checkbox',
						'label'       => __( 'Delete data on uninstall', 'hs-eeat-single-post-template' ),
						'description' => __( 'When the plugin is deleted, also delete its settings, the E-E-A-T details of every post and the author profile fields.', 'hs-eeat-single-post-template' ),
						'default'     => 0,
					),
				),
			),
		);

		/**
		 * Filters the settings sections and fields, e.g. to add a field from an add-on.
		 *
		 * @param array $sections Sections with their fields.
		 */
		return apply_filters( 'eeat_pt_settings_fields', $sections );
	}

	/**
	 * Every field, keyed by field key, without the sections.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function flat_fields() {
		$fields = array();
		foreach ( self::fields() as $section ) {
			foreach ( $section['fields'] as $key => $field ) {
				$fields[ $key ] = $field;
			}
		}
		return $fields;
	}

	/**
	 * Default value of every field.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array_map(
			static function ( $field ) {
				return isset( $field['default'] ) ? $field['default'] : '';
			},
			self::flat_fields()
		);
	}

	/**
	 * Add Settings → <plugin name>.
	 *
	 * @return void
	 */
	public function add_page() {
		add_options_page(
			__( 'HS EEAT Single Post Template', 'hs-eeat-single-post-template' ),
			__( 'HS EEAT Single Post Template', 'hs-eeat-single-post-template' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the option, the sections and the fields from fields().
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		foreach ( self::fields() as $section_id => $section ) {
			add_settings_section(
				'eeat_pt_' . $section_id,
				$section['title'],
				static function () use ( $section ) {
					if ( ! empty( $section['description'] ) ) {
						echo '<p>' . esc_html( $section['description'] ) . '</p>';
					}
				},
				self::PAGE
			);

			foreach ( $section['fields'] as $key => $field ) {
				$field['key'] = $key;
				add_settings_field(
					'eeat_pt_' . $key,
					esc_html( $field['label'] ),
					array( $this, 'render_field' ),
					self::PAGE,
					'eeat_pt_' . $section_id,
					array(
						'field'     => $field,
						'label_for' => in_array( $field['type'], array( 'radio', 'editor' ), true ) ? '' : 'eeat_pt_' . $key,
					)
				);
			}
		}
	}

	/**
	 * Sanitise the whole settings array before it is saved.
	 * A field missing from the input keeps its saved value.
	 *
	 * @param mixed $input Submitted values.
	 * @return array<string, mixed>
	 */
	public function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = self::get_settings();
		$clean   = array();

		foreach ( self::flat_fields() as $key => $field ) {
			$clean[ $key ] = array_key_exists( $key, $input )
				? self::sanitize_value( $field, $input[ $key ] ) // options.php has already unslashed the input.
				: $current[ $key ];
		}

		return $clean;
	}

	/**
	 * Sanitise one value by its field type. Invalid values fall back to the default.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Submitted value.
	 * @return mixed
	 */
	public static function sanitize_value( array $field, $value ) {
		$default = isset( $field['default'] ) ? $field['default'] : '';
		$value   = is_scalar( $value ) ? (string) $value : '';

		switch ( $field['type'] ) {
			case 'checkbox':
				return '1' === $value ? 1 : 0;

			case 'number':
				if ( ! is_numeric( $value ) ) {
					return $default;
				}
				$number = ( isset( $field['step'] ) && floor( $field['step'] ) !== (float) $field['step'] ) ? (float) $value : (int) $value;
				if ( isset( $field['min'] ) ) {
					$number = max( $field['min'], $number );
				}
				if ( isset( $field['max'] ) ) {
					$number = min( $field['max'], $number );
				}
				return $number;

			case 'select':
			case 'radio':
				return isset( $field['options'][ $value ] ) ? $value : $default;

			case 'email':
				return '' === $value ? '' : sanitize_email( $value );

			case 'url':
				return esc_url_raw( $value );

			case 'color':
				$color = sanitize_hex_color( $value );
				return $color ? $color : $default;

			case 'time':
				return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : $default;

			case 'textarea':
				return sanitize_textarea_field( $value );

			case 'editor':
				return wp_kses_post( $value );

			default: // text, password.
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Output the settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap eeat-pt-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form method="post" action="options.php">
				<?php
				settings_fields( self::PAGE );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Output one field. Called by add_settings_field() with array( 'field' => ... ).
	 *
	 * @param array<string, mixed> $args Field arguments.
	 * @return void
	 */
	public function render_field( $args ) {
		$field = $args['field'];
		$key   = $field['key'];
		$id    = 'eeat_pt_' . $key;
		$name  = self::OPTION . '[' . $key . ']';
		$value = self::get_setting( $key );
		$ph    = isset( $field['placeholder'] ) ? $field['placeholder'] : '';

		switch ( $field['type'] ) {
			case 'checkbox':
				printf( '<input type="hidden" name="%s" value="0">', esc_attr( $name ) );
				printf(
					'<label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s> %4$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( 1, (int) $value, false ),
					isset( $field['description'] ) ? esc_html( $field['description'] ) : ''
				);
				unset( $field['description'] ); // Already shown next to the box.
				break;

			case 'select':
				printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $field['options'] as $option => $label ) {
					printf( '<option value="%s" %s>%s</option>', esc_attr( $option ), selected( $value, $option, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;

			case 'radio':
				echo '<fieldset>';
				foreach ( $field['options'] as $option => $label ) {
					printf(
						'<label><input type="radio" name="%s" value="%s" %s> %s</label><br>',
						esc_attr( $name ),
						esc_attr( $option ),
						checked( $value, $option, false ),
						esc_html( $label )
					);
				}
				echo '</fieldset>';
				break;

			case 'textarea':
				printf(
					'<textarea id="%s" name="%s" rows="5" class="large-text" placeholder="%s">%s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $ph ),
					esc_textarea( (string) $value )
				);
				break;

			case 'editor':
				wp_editor(
					(string) $value,
					$id,
					array(
						'textarea_name' => $name,
						'textarea_rows' => 8,
						'media_buttons' => false,
					)
				);
				break;

			case 'number':
				printf(
					'<input type="number" id="%s" name="%s" value="%s" class="small-text" %s %s %s>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					isset( $field['min'] ) ? 'min="' . esc_attr( $field['min'] ) . '"' : '',
					isset( $field['max'] ) ? 'max="' . esc_attr( $field['max'] ) . '"' : '',
					isset( $field['step'] ) ? 'step="' . esc_attr( $field['step'] ) . '"' : ''
				);
				break;

			case 'color':
				printf(
					'<input type="text" id="%s" name="%s" value="%s" class="eeat-pt-color-field" data-default-color="%s">',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( (string) $field['default'] )
				);
				break;

			default: // text, email, url, time, password.
				printf(
					'<input type="%s" id="%s" name="%s" value="%s" class="%s" placeholder="%s">',
					esc_attr( $field['type'] ),
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					'time' === $field['type'] ? '' : 'regular-text',
					esc_attr( $ph )
				);
		}

		if ( ! empty( $field['description'] ) ) {
			echo '<p class="description">' . esc_html( $field['description'] ) . '</p>';
		}

		if ( ! empty( $field['vars'] ) ) {
			echo '<p class="description">' . esc_html__( 'You can use:', 'hs-eeat-single-post-template' ) . ' <code>' . implode( '</code> <code>', array_map( 'esc_html', $field['vars'] ) ) . '</code></p>';
		}
	}
}
