<?php
/**
 * Shared HTML renderer for shortcode and Gutenberg block.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Outputs dynamic form markup from stored schema.
 */
class Sobiforms_Form_Renderer {

	/**
	 * Whether front assets were enqueued this request.
	 *
	 * @var bool
	 */
	private static $assets_enqueued = false;

	/**
	 * Whether front stylesheet was enqueued this request.
	 *
	 * @var bool
	 */
	private static $styles_enqueued = false;

	/**
	 * Per-request counter for unique DOM ids when multiple forms render on one page.
	 *
	 * @var int
	 */
	private static $render_instance = 0;

	/**
	 * Register front asset handles (enqueue happens on first render).
	 */
	public static function register_assets() {
		add_action( 'init', array( __CLASS__, 'register_front_assets' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_on_singular' ), 20 );
	}

	/**
	 * Enqueue front assets early on singular posts that contain a form (avoids FOUC).
	 */
	public static function maybe_enqueue_on_singular() {
		if ( is_admin() ) {
			return;
		}

		/**
		 * Allow themes or page builders to flag pages that include a Sobi form.
		 *
		 * @param bool $has_form Whether the current page has a form.
		 */
		if ( apply_filters( 'sobiforms_page_has_form', false ) ) {
			self::maybe_enqueue_front_assets();
			return;
		}

		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		if (
			has_shortcode( $post->post_content, 'sobiforms' )
			|| has_block( 'sobiforms/contact', $post )
		) {
			self::maybe_enqueue_front_assets();
		}
	}

	/**
	 * Register stylesheet and script for conditional enqueue.
	 */
	public static function register_front_assets() {
		wp_register_style(
			'sobiforms',
			SOBIFORMS_URL . 'assets/css/form.css',
			array(),
			SOBIFORMS_VERSION
		);

		wp_register_script(
			'sobiforms-turnstile',
			Sobiforms_Turnstile::get_api_script_url(),
			array(),
			SOBIFORMS_VERSION,
			true
		);

		wp_add_inline_script(
			'sobiforms-turnstile',
			'window.sobiformsTurnstileReadyPromise=new Promise(function(r){window.sobiformsTurnstileOnLoad=function(){r();};});',
			'before'
		);

		wp_register_script(
			'sobiforms',
			SOBIFORMS_URL . 'assets/js/form.js',
			array(),
			SOBIFORMS_VERSION,
			true
		);

	}

	/**
	 * Enqueue front stylesheet once (unavailable message or full form).
	 */
	private static function maybe_enqueue_front_styles() {
		if ( self::$styles_enqueued || is_admin() ) {
			return;
		}

		/**
		 * Allow themes or integrations to skip plugin CSS/JS (e.g. custom styling).
		 *
		 * @param bool $enqueue Whether to enqueue SobiForms front assets.
		 */
		if ( ! apply_filters( 'sobiforms_enqueue_front_assets', true ) ) {
			return;
		}

		self::$styles_enqueued = true;
		wp_enqueue_style( 'sobiforms' );
	}

	/**
	 * Enqueue front CSS and JS once, when a submittable form is output.
	 */
	private static function maybe_enqueue_front_assets() {
		self::maybe_enqueue_front_styles();

		if ( self::$assets_enqueued || is_admin() ) {
			return;
		}

		if ( ! apply_filters( 'sobiforms_enqueue_front_assets', true ) ) {
			return;
		}

		self::$assets_enqueued = true;

		$localize = array(
			'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
			'captureSource' => apply_filters( 'sobiforms_capture_submission_source', true ),
			'turnstileEnabled' => Sobiforms_Turnstile::is_active(),
			'turnstileSiteKey' => Sobiforms_Turnstile::is_active() ? Sobiforms_Turnstile::get_site_key() : '',
			'i18n'          => array(
				/* translators: %d: maximum number of characters allowed in the field */
				'maxLength' => __( 'Maximum %d characters allowed.', 'sobi-forms' ),
				/* translators: %d: minimum number of characters required in the field */
				'minLength' => __( 'Minimum %d characters required.', 'sobi-forms' ),
				/* translators: %s: maximum file size (e.g. 5 MB) */
				'fileTooLarge' => __( 'File must be smaller than %s.', 'sobi-forms' ),
				'networkError' => __( 'Network error. Please try again.', 'sobi-forms' ),
				'timeoutError' => __( 'Request timed out. Please try again.', 'sobi-forms' ),
				'turnstileError' => __( 'Turnstile could not complete. Please try again.', 'sobi-forms' ),
			),
		);

		if ( Sobiforms_Turnstile::is_active() ) {
			wp_enqueue_script( 'sobiforms-turnstile' );
			wp_enqueue_script( 'sobiforms', SOBIFORMS_URL . 'assets/js/form.js', array( 'sobiforms-turnstile' ), SOBIFORMS_VERSION, true );
		} else {
			wp_enqueue_script( 'sobiforms' );
		}

		wp_localize_script(
			'sobiforms',
			'sobiformsData',
			$localize
		);

		if ( function_exists( 'wp_script_add_data' ) ) {
			wp_script_add_data( 'sobiforms-turnstile', 'strategy', 'defer' );
			wp_script_add_data( 'sobiforms', 'strategy', 'defer' );
		}
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'id'   => 0,
				'slug' => ''),
			$atts,
			'sobiforms'
		);

		if ( ! self::should_render() ) {
			return '';
		}

		$form = self::resolve_form( absint( $atts['id'] ), sanitize_title( $atts['slug'] ) );
		if ( ! $form ) {
			return '';
		}

		return self::render( $form );
	}

	/**
	 * Gutenberg block render callback.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content    Block content.
	 * @param WP_Block $block      Block instance.
	 * @return string
	 */
	public static function render_block( $attributes, $content, $block ) {
		if ( ! self::should_render() ) {
			return '';
		}

		$form_id = isset( $attributes['formId'] ) ? absint( $attributes['formId'] ) : 0;
		$form    = self::resolve_form( $form_id, '' );
		if ( ! $form ) {
			return '';
		}
		return self::render( $form );
	}

	/**
	 * Skip form output in excerpts, feeds, and post list contexts.
	 *
	 * @return bool
	 */
	private static function should_render() {
		if ( doing_filter( 'get_the_excerpt' ) || doing_filter( 'the_excerpt' ) ) {
			return false;
		}

		if ( is_feed() ) {
			return false;
		}

		// Home, archives, search: render only on the single post/page view.
		if ( in_the_loop() && ! is_singular() ) {
			return false;
		}

		return true;
	}

	/**
	 * Resolve form by ID or slug.
	 *
	 * @param int    $id   Form ID.
	 * @param string $slug Form slug.
	 * @return array|null
	 */
	public static function resolve_form( $id = 0, $slug = '' ) {
		if ( $id ) {
			return Sobiforms_Form_Repository::get_by_id( $id );
		}
		if ( $slug ) {
			return Sobiforms_Form_Repository::get_by_slug( $slug );
		}

		return null;
	}

	/**
	 * Next render instance index for this request (starts at 1).
	 *
	 * @return int
	 */
	private static function next_render_instance() {
		++self::$render_instance;
		return self::$render_instance;
	}

	/**
	 * Unique id for the form wrapper element.
	 *
	 * @param int $form_id  Form database id.
	 * @param int $instance Render instance on this page.
	 * @return string
	 */
	private static function form_dom_id( $form_id, $instance ) {
		return 'sobiforms-form-' . (int) $form_id . '-' . (int) $instance;
	}

	/**
	 * Unique id for a field or widget inside a form instance.
	 *
	 * @param int    $form_id  Form database id.
	 * @param int    $instance Render instance on this page.
	 * @param string $local    Local id suffix (field schema id, turnstile, etc.).
	 * @return string
	 */
	private static function dom_id( $form_id, $instance, $local ) {
		return 'sobiforms-' . (int) $form_id . '-' . (int) $instance . '-' . sanitize_key( $local );
	}

	/**
	 * Resolve a signed source post ID for the form embed (page / CPT context).
	 *
	 * @param array<string, mixed> $form Form row.
	 * @return array{id: int, sig: string}
	 */
	private static function resolve_source_post_embed( $form ) {
		$post_id = 0;

		if ( function_exists( 'get_queried_object_id' ) ) {
			$post_id = absint( get_queried_object_id() );
		}

		if ( $post_id <= 0 && function_exists( 'get_the_ID' ) ) {
			$post_id = absint( get_the_ID() );
		}

		/**
		 * Filter the source post ID embedded on a rendered form.
		 *
		 * Return 0 to omit the trusted post context (e.g. form in a widget with no page).
		 *
		 * @param int                  $post_id Detected post ID.
		 * @param array<string, mixed> $form    Form row.
		 */
		$post_id = absint( apply_filters( 'sobiforms_form_source_post_id', $post_id, $form ) );

		if ( $post_id <= 0 || ! class_exists( 'Sobiforms_Submission_Store' ) ) {
			return array(
				'id'  => 0,
				'sig' => '',
			);
		}

		$sig = Sobiforms_Submission_Store::sign_source_post_id( $post_id );
		if ( '' === $sig ) {
			return array(
				'id'  => 0,
				'sig' => '',
			);
		}

		return array(
			'id'  => $post_id,
			'sig' => $sig,
		);
	}

	/**
	 * Render a form from its stored definition.
	 *
	 * @param array $form Form row with fields array.
	 * @return string
	 */
	public static function render( $form ) {
		if ( empty( $form['fields'] ) || ! is_array( $form['fields'] ) ) {
			return '';
		}

		if ( ! Sobiforms_Form_Repository::is_accepting_submissions( $form ) ) {
			return self::render_unavailable( $form );
		}

		if ( Sobiforms_Form_Repository::is_login_required_blocked( $form ) ) {
			return self::render_login_required( $form );
		}

		self::maybe_enqueue_front_assets();

		$form_id     = (int) $form['id'];
		$instance    = self::next_render_instance();
		$form_dom_id = self::form_dom_id( $form_id, $instance );
		$prefill     = self::build_prefill_config( $form['fields'] );
		$has_file_fields = Sobiforms_File_Upload::form_has_file_fields( $form );
		$steps           = Sobiforms_Form_Repository::split_schema_into_steps( $form['fields'] );
		$multi_step      = count( $steps ) > 1;
		$submit_label    = Sobiforms_Form_Repository::get_submit_button_text( $form );
		$source_post     = self::resolve_source_post_embed( $form );

		ob_start();
		?>
		<form class="sobiforms-form<?php echo $multi_step ? ' sobiforms-form--multi-step' : ''; ?>" id="<?php echo esc_attr( $form_dom_id ); ?>" method="post" novalidate
			<?php if ( $has_file_fields ) : ?>
				enctype="multipart/form-data"
			<?php endif; ?>
			data-form-id="<?php echo esc_attr( $form_id ); ?>"
			data-form-instance="<?php echo esc_attr( (string) $instance ); ?>"
			<?php if ( ! empty( $source_post['id'] ) && ! empty( $source_post['sig'] ) ) : ?>
				data-source-post-id="<?php echo esc_attr( (string) $source_post['id'] ); ?>"
				data-source-post-sig="<?php echo esc_attr( $source_post['sig'] ); ?>"
			<?php endif; ?>
			<?php if ( $multi_step ) : ?>
				data-multi-step="1"
				data-step-count="<?php echo esc_attr( (string) count( $steps ) ); ?>"
				data-current-step="0"
			<?php endif; ?>
			<?php if ( ! empty( $prefill ) ) : ?>
				data-sobiforms-prefill="<?php echo esc_attr( wp_json_encode( $prefill ) ); ?>"
			<?php endif; ?>>
			<div class="sobiforms-honeypot" aria-hidden="true">
				<label><?php esc_html_e( 'Website', 'sobi-forms' ); ?></label>
				<input type="text" name="sobiforms_website" tabindex="-1" autocomplete="off" />
			</div>
			<input type="hidden" name="sobiforms_form_id" value="<?php echo esc_attr( $form_id ); ?>" />
			<input type="hidden" name="sobiforms_client_submit_token" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>" />

			<?php foreach ( $form['fields'] as $field ) : ?>
				<?php if ( Sobiforms_Form_Repository::is_hidden_field( $field['type'] ?? '' ) ) : ?>
					<?php echo self::render_hidden_field( $field ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			<?php endforeach; ?>

			<?php if ( $multi_step ) : ?>
				<?php echo self::render_step_progress( count( $steps ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<div class="sobiforms-step-status screen-reader-text" aria-live="polite"></div>
				<?php
				foreach ( $steps as $step_index => $step ) {
					$rendered_step = self::render_form_step(
						$step['fields'] ?? array(),
						absint( $form_id ),
						absint( $instance ),
						(int) $step_index,
						count( $steps ),
						(string) $submit_label
					);
					echo $rendered_step; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_form_step() returns escaped HTML.
				}
				?>
			<?php else : ?>
				<?php echo self::render_step_fields( $form['fields'], $form_id, $instance ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<p class="sobiforms-actions">
					<button type="submit" class="sobiforms-submit"><?php echo esc_html( $submit_label ); ?></button>
				</p>
			<?php endif; ?>

			<?php if ( Sobiforms_Turnstile::is_active() ) : ?>
				<div
					class="sobiforms-turnstile"
					id="<?php echo esc_attr( self::dom_id( $form_id, $instance, 'turnstile' ) ); ?>"
					aria-hidden="true"
				></div>
			<?php endif; ?>

			<div class="sobiforms-feedback" role="status" aria-live="polite" hidden></div>
		</form>
		<?php
		return ob_get_clean();
	}

	/**
	 * Segment-only progress indicator for multi-step forms.
	 *
	 * @param int $step_count Total steps.
	 * @return string
	 */
	private static function render_step_progress( $step_count ) {
		$step_count = max( 2, (int) $step_count );
		ob_start();
		?>
		<div
			class="sobiforms-progress"
			role="progressbar"
			aria-valuemin="1"
			aria-valuemax="<?php echo esc_attr( (string) $step_count ); ?>"
			aria-valuenow="1"
			aria-label="<?php echo esc_attr__( 'Form progress', 'sobi-forms' ); ?>"
		>
			<?php for ( $i = 0; $i < $step_count; $i++ ) : ?>
				<span class="sobiforms-progress__segment<?php echo 0 === $i ? ' is-active' : ''; ?>" aria-hidden="true"></span>
			<?php endfor; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render one multi-step page wrapper with fields and navigation.
	 *
	 * @param array<int, array<string, mixed>> $fields       Step field schema.
	 * @param int                              $form_id      Form id.
	 * @param int                              $instance     Render instance.
	 * @param int                              $step_index   Zero-based step index.
	 * @param int                              $step_count   Total steps.
	 * @param string                           $submit_label Submit button label.
	 * @return string
	 */
	private static function render_form_step( $fields, $form_id, $instance, $step_index, $step_count, $submit_label ) {
		$is_first = 0 === $step_index;
		$is_last  = ( $step_count - 1 ) === $step_index;
		ob_start();
		?>
		<div
			class="sobiforms-step"
			data-step-index="<?php echo esc_attr( (string) $step_index ); ?>"
			<?php echo $is_first ? '' : ' hidden'; ?>
			aria-hidden="<?php echo $is_first ? 'false' : 'true'; ?>"
		>
			<?php echo self::render_step_fields( $fields, $form_id, $instance ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div class="sobiforms-step-nav">
				<button type="button" class="sobiforms-step-back"<?php echo $is_first ? ' hidden' : ''; ?>>
					<?php esc_html_e( 'Back', 'sobi-forms' ); ?>
				</button>
				<?php if ( ! $is_last ) : ?>
					<button type="button" class="sobiforms-step-next">
						<?php esc_html_e( 'Next', 'sobi-forms' ); ?>
					</button>
				<?php else : ?>
					<button type="submit" class="sobiforms-submit"><?php echo esc_html( $submit_label ); ?></button>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render visible fields grouped into rows (single step or flat form).
	 *
	 * @param array<int, array<string, mixed>> $fields   Field schema subset.
	 * @param int                              $form_id  Form id.
	 * @param int                              $instance Render instance.
	 * @return string
	 */
	private static function render_step_fields( $fields, $form_id, $instance ) {
		ob_start();
		foreach ( Sobiforms_Form_Repository::group_fields_into_rows( $fields ) as $row ) :
			$row_fields = $row['fields'] ?? array();
			if ( empty( $row_fields ) ) {
				continue;
			}
			if ( count( $row_fields ) > 1 ) {
				echo self::render_field_row( $row_fields, $form_id, $instance ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				continue;
			}
			echo self::render_field( $row_fields[0], $form_id, $instance ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		endforeach;
		return ob_get_clean();
	}

	/**
	 * Build client-side URL prefill mapping for scalar fields.
	 *
	 * @param array $fields Form field schema.
	 * @return array<int, array{keys: string[], name: string}>
	 */
	private static function build_prefill_config( $fields ) {
		/**
		 * Allow themes or integrations to disable URL query prefill.
		 *
		 * @param bool $allow Whether URL prefill is enabled.
		 */
		$allow_prefill = apply_filters( 'sobiforms_allow_url_prefill', true );
		/**
		 * Allow themes or integrations to disable hidden metadata fields.
		 *
		 * @param bool $allow Whether hidden fields are enabled.
		 */
		$allow_hidden = apply_filters( 'sobiforms_allow_hidden_fields', true );

		if ( ! $allow_prefill && ! $allow_hidden ) {
			return array();
		}

		if ( ! is_array( $fields ) ) {
			return array();
		}

		$config = array();

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$type = $field['type'] ?? '';
			$id   = isset( $field['id'] ) ? sanitize_key( $field['id'] ) : '';
			if ( '' === $id ) {
				continue;
			}

			if ( Sobiforms_Form_Repository::is_hidden_field( $type ) ) {
				if ( ! $allow_hidden ) {
					continue;
				}

				$keys = array( $id );
				if ( ! empty( $field['prefillKey'] ) ) {
					array_unshift( $keys, sanitize_key( $field['prefillKey'] ) );
				}

				$keys = array_values( array_unique( array_filter( $keys ) ) );

				$entry = array(
					'keys'   => $keys,
					'name'   => 'sobiforms_field_' . $id,
					'hidden' => true,
				);

				if ( ! empty( $field['defaultValue'] ) ) {
					$entry['default'] = $field['defaultValue'];
				}

				$config[] = $entry;
				continue;
			}

			if ( ! $allow_prefill || ! Sobiforms_Form_Repository::is_prefill_scalar_field( $type ) ) {
				continue;
			}

			$prefill_enabled = ! empty( $field['urlPrefill'] ) || ! empty( $field['prefillKey'] );
			if ( ! $prefill_enabled ) {
				continue;
			}

			$keys = array( $id );
			if ( ! empty( $field['prefillKey'] ) ) {
				array_unshift( $keys, sanitize_key( $field['prefillKey'] ) );
			}

			$keys = array_values( array_unique( array_filter( $keys ) ) );

			$config[] = array(
				'keys' => $keys,
				'name' => 'sobiforms_field_' . $id,
			);
		}

		return $config;
	}

	/**
	 * Render a hidden metadata field (always submitted, value set client-side).
	 *
	 * @param array $field Field definition.
	 * @return string
	 */
	private static function render_hidden_field( $field ) {
		$field_id = sanitize_key( $field['id'] );
		$name     = 'sobiforms_field_' . $field_id;

		ob_start();
		?>
		<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="" />
		<?php
		return ob_get_clean();
	}

	/**
	 * Output visitor message when the form is paused or past its close time.
	 *
	 * @param array $form Form row.
	 * @return string
	 */
	private static function render_unavailable( $form ) {
		return self::render_status_message(
			Sobiforms_Form_Repository::get_unavailable_message( $form )
		);
	}

	/**
	 * Output visitor message when require-login is on and the visitor is a guest (#085).
	 *
	 * @param array $form Form row.
	 * @return string
	 */
	private static function render_login_required( $form ) {
		return self::render_status_message(
			Sobiforms_Form_Repository::get_login_required_message( $form ),
			'sobiforms-login-required'
		);
	}

	/**
	 * Shared status-only markup (unavailable / login-required).
	 *
	 * @param string $message Visitor-facing message.
	 * @param string $extra_class Optional extra class on the wrapper.
	 * @return string
	 */
	private static function render_status_message( $message, $extra_class = '' ) {
		self::maybe_enqueue_front_styles();

		$classes = 'sobiforms sobiforms-unavailable';
		if ( '' !== $extra_class ) {
			$classes .= ' ' . sanitize_html_class( $extra_class );
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" role="status">
			<p class="sobiforms-unavailable-message"><?php echo esc_html( $message ); ?></p>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render a row of fields side by side.
	 *
	 * @param array<int, array<string, mixed>> $fields   Field definitions sharing a row_id.
	 * @param int                                $form_id  Form database id.
	 * @param int                                $instance Render instance on this page.
	 * @return string
	 */
	private static function render_field_row( $fields, $form_id, $instance ) {
		if ( ! is_array( $fields ) || count( $fields ) < 2 ) {
			return '';
		}

		$ratios = array();
		foreach ( $fields as $field ) {
			$ratios[] = isset( $field['width_ratio'] ) && is_numeric( $field['width_ratio'] )
				? (float) $field['width_ratio']
				: 0.0;
		}

		$sum = array_sum( $ratios );
		if ( $sum <= 0 ) {
			$equal = 1.0 / count( $fields );
			$ratios = array_fill( 0, count( $fields ), $equal );
		} else {
			foreach ( $ratios as $index => $ratio ) {
				$ratios[ $index ] = $ratio / $sum;
			}
		}

		$columns = array();
		foreach ( $ratios as $ratio ) {
			$columns[] = $ratio . 'fr';
		}

		ob_start();
		?>
		<div class="sobiforms-row" style="<?php echo esc_attr( 'grid-template-columns:' . implode( ' ', $columns ) ); ?>">
			<?php
			foreach ( $fields as $field ) {
				echo self::render_field( $field, $form_id, $instance ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render a single field from schema.
	 *
	 * @param array $field    Field definition.
	 * @param int   $form_id  Form database id.
	 * @param int   $instance Render instance on this page.
	 * @return string
	 */
	private static function render_field( $field, $form_id, $instance ) {
		$field_id     = sanitize_key( $field['id'] );
		$dom_field_id = self::dom_id( $form_id, $instance, $field_id );
		$label        = $field['label'];
		$required     = ! empty( $field['required'] );
		$name         = 'sobiforms_field_' . $field_id;
		$placeholder = $field['placeholder'] ?? '';
		$shows_label = self::field_shows_label( $field );

		ob_start();

		if ( Sobiforms_Form_Repository::is_layout_field( $field['type'] ) ) {
			if ( 'page_break' === $field['type'] ) {
				return '';
			}

			if ( 'title' === $field['type'] ) {
				?>
				<div class="sobiforms-layout-block">
					<h2 class="sobiforms-title"><?php echo esc_html( $field['label'] ?? '' ); ?></h2>
				</div>
				<?php
				return self::finalize_conditional_field_markup( $field, ob_get_clean() );
			}

			if ( 'paragraph' === $field['type'] ) {
				?>
				<div class="sobiforms-layout-block">
					<p class="sobiforms-paragraph"><?php self::render_linked_text( $field['content'] ?? '' ); ?></p>
				</div>
				<?php
				return self::finalize_conditional_field_markup( $field, ob_get_clean() );
			}
		}

		if ( 'checkbox' === $field['type'] ) {
			$field = Sobiforms_Form_Repository::normalize_checkbox_fields( array( $field ) )[0];
			$options                      = $field['options'];
			$single_option_field          = 1 === count( $options );
			$uses_per_option_required     = Sobiforms_Form_Repository::field_has_checkbox_option_required( $field );
			$legend_shows_required_marker = $required && ( $single_option_field || ! $uses_per_option_required );
			?>
			<fieldset class="<?php echo esc_attr( self::field_wrapper_classes( $field, array( 'sobiforms-checkbox-group' ) ) ); ?>"
				<?php if ( ! $shows_label && ! $single_option_field ) : ?>
					aria-label="<?php echo esc_attr( self::field_accessible_name( $field ) ); ?>"
				<?php endif; ?>
				<?php self::render_aria_required_attr( $required && ! $single_option_field && ! $uses_per_option_required ); ?>>
				<?php if ( $shows_label ) : ?>
					<legend>
						<?php echo esc_html( $label ); ?>
						<?php if ( $legend_shows_required_marker ) : ?>
							<span class="sobiforms-required">*</span>
						<?php endif; ?>
					</legend>
				<?php endif; ?>
				<?php foreach ( $options as $i => $option ) : ?>
					<?php
					$option_id        = self::dom_id( $form_id, $instance, $field_id . '_opt_' . $i );
					$plain_value      = Sobiforms_Form_Repository::strip_linked_text_plain( $option );
					$option_required  = Sobiforms_Form_Repository::checkbox_option_is_required( $field, $i );
					?>
					<div class="sobiforms-checkbox-option" data-sobiforms-checkbox-row>
						<input
							type="checkbox"
							id="<?php echo esc_attr( $option_id ); ?>"
							name="<?php echo esc_attr( $name ); ?>[]"
							value="<?php echo esc_attr( $plain_value ); ?>"
							aria-labelledby="<?php echo esc_attr( $option_id . '_label' ); ?>"
							<?php self::render_required_attr( $option_required ); ?>
						/>
						<span class="sobiforms-checkbox-option__label" id="<?php echo esc_attr( $option_id . '_label' ); ?>"><?php self::render_linked_text( $option ); ?></span>
						<?php if ( $option_required ) : ?>
							<span class="sobiforms-required">*</span>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</fieldset>
			<?php
			return self::finalize_conditional_field_markup( $field, ob_get_clean() );
		}

		if ( 'select' === $field['type'] ) {
			$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
			?>
			<p class="<?php echo esc_attr( self::field_wrapper_classes( $field ) ); ?>">
				<?php if ( $shows_label ) : ?>
					<?php self::render_field_label( $dom_field_id, $label, $required ); ?>
				<?php endif; ?>
				<select id="<?php echo esc_attr( $dom_field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
					<?php self::render_aria_label_attr( $field ); ?>
					<?php self::render_aria_required_attr( $required ); ?>
					<?php self::render_required_attr( $required ); ?>>
					<?php if ( ! $required ) : ?>
						<option value="">
							<?php
							echo '' !== $placeholder
								? esc_html( $placeholder )
								: esc_html__( 'Please select an option', 'sobi-forms' );
							?>
						</option>
					<?php endif; ?>
					<?php foreach ( $options as $option ) : ?>
						<option value="<?php echo esc_attr( $option ); ?>"><?php echo esc_html( $option ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<?php
			return self::finalize_conditional_field_markup( $field, ob_get_clean() );
		}

		if ( 'radio' === $field['type'] ) {
			$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
			?>
			<fieldset class="<?php echo esc_attr( self::field_wrapper_classes( $field, array( 'sobiforms-choice-group' ) ) ); ?>"
				<?php if ( ! $shows_label ) : ?>
					aria-label="<?php echo esc_attr( self::field_accessible_name( $field ) ); ?>"
				<?php endif; ?>
				<?php self::render_aria_required_attr( $required ); ?>>
				<?php if ( $shows_label ) : ?>
					<legend>
						<?php echo esc_html( $label ); ?>
						<?php if ( $required ) : ?>
							<span class="sobiforms-required">*</span>
						<?php endif; ?>
					</legend>
				<?php endif; ?>
				<div class="sobiforms-choice-list">
					<?php foreach ( $options as $i => $option ) : ?>
						<label class="sobiforms-radio-option">
							<input
								type="radio"
								name="<?php echo esc_attr( $name ); ?>"
								value="<?php echo esc_attr( $option ); ?>"
								<?php self::render_required_attr( 0 === $i && $required ); ?>
							/>
							<span class="sobiforms-radio-option__label"><?php echo esc_html( $option ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
			</fieldset>
			<?php
			return self::finalize_conditional_field_markup( $field, ob_get_clean() );
		}

		?>
		<p class="<?php echo esc_attr( self::field_wrapper_classes( $field ) ); ?>">
			<?php if ( $shows_label ) : ?>
				<?php self::render_field_label( $dom_field_id, $label, $required ); ?>
			<?php endif; ?>
			<?php if ( 'textarea' === $field['type'] ) : ?>
				<?php
				$resizable      = ! isset( $field['resizable'] ) || $field['resizable'];
				$textarea_class = 'sobiforms-textarea' . ( $resizable ? '' : ' sobiforms-textarea--no-resize' );
				$max_length     = isset( $field['maxLength'] ) ? (int) $field['maxLength'] : 0;
				?>
				<textarea id="<?php echo esc_attr( $dom_field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
					class="<?php echo esc_attr( $textarea_class ); ?>"
					rows="5" placeholder="<?php echo esc_attr( $placeholder ); ?>"
					<?php if ( $max_length > 0 ) : ?>
						maxlength="<?php echo esc_attr( (string) $max_length ); ?>"
						data-sobiforms-maxlength="<?php echo esc_attr( (string) $max_length ); ?>"
					<?php endif; ?>
					<?php self::render_aria_label_attr( $field ); ?>
					<?php self::render_aria_required_attr( $required ); ?>
					<?php self::render_required_attr( $required ); ?>></textarea>
				<span class="sobiforms-field-error" role="alert" hidden></span>
			<?php elseif ( 'email' === $field['type'] ) : ?>
				<input type="email" id="<?php echo esc_attr( $dom_field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
					placeholder="<?php echo esc_attr( $placeholder ); ?>" maxlength="255"
					<?php self::render_aria_label_attr( $field ); ?>
					<?php self::render_aria_required_attr( $required ); ?>
					<?php self::render_required_attr( $required ); ?> />
			<?php elseif ( 'phone' === $field['type'] ) : ?>
				<input type="tel" id="<?php echo esc_attr( $dom_field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
					inputmode="tel" autocomplete="tel" placeholder="<?php echo esc_attr( $placeholder ); ?>" maxlength="32"
					<?php self::render_aria_label_attr( $field ); ?>
					<?php self::render_aria_required_attr( $required ); ?>
					<?php self::render_required_attr( $required ); ?> />
				<span class="sobiforms-field-error" role="alert" hidden></span>
			<?php elseif ( 'url' === $field['type'] ) : ?>
				<input type="url" id="<?php echo esc_attr( $dom_field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
					inputmode="url" autocomplete="url" placeholder="<?php echo esc_attr( $placeholder ); ?>"
					maxlength="<?php echo esc_attr( (string) Sobiforms_Form_Repository::MAX_URL_LENGTH ); ?>"
					<?php self::render_aria_label_attr( $field ); ?>
					<?php self::render_aria_required_attr( $required ); ?>
					<?php self::render_required_attr( $required ); ?> />
				<span class="sobiforms-field-error" role="alert" hidden></span>
			<?php elseif ( 'number' === $field['type'] ) : ?>
				<input type="number" id="<?php echo esc_attr( $dom_field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					<?php echo isset( $field['min'] ) ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : ''; ?>
					<?php echo isset( $field['max'] ) ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : ''; ?>
					<?php self::render_aria_label_attr( $field ); ?>
					<?php self::render_aria_required_attr( $required ); ?>
					<?php self::render_required_attr( $required ); ?> />
			<?php elseif ( 'date' === $field['type'] ) : ?>
				<input type="date" id="<?php echo esc_attr( $dom_field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
					<?php echo ! empty( $field['minDate'] ) ? ' min="' . esc_attr( (string) $field['minDate'] ) . '"' : ''; ?>
					<?php echo ! empty( $field['maxDate'] ) ? ' max="' . esc_attr( (string) $field['maxDate'] ) . '"' : ''; ?>
					<?php self::render_aria_label_attr( $field ); ?>
					<?php self::render_aria_required_attr( $required ); ?>
					<?php self::render_required_attr( $required ); ?> />
				<span class="sobiforms-field-error" role="alert" hidden></span>
			<?php elseif ( Sobiforms_Form_Repository::is_file_field( $field['type'] ?? '' ) ) : ?>
				<?php
				$extensions  = Sobiforms_File_Upload::get_field_allowed_extensions( $field );
				$accept      = Sobiforms_File_Upload::get_accept_attribute_for_extensions( $extensions );
				$max_bytes   = Sobiforms_File_Upload::get_field_max_bytes( $field );
				$max_mb      = max( 1, (int) round( $max_bytes / 1048576 ) );
				$formats     = Sobiforms_File_Upload::get_accepted_formats_label( $extensions );
				$helper_text = sprintf(
					/* translators: 1: maximum file size in megabytes, 2: accepted format list */
					__( 'Maximum file size: %1$d MB. Accepted: %2$s.', 'sobi-forms' ),
					$max_mb,
					$formats
				);
				?>
				<input
					type="file"
					id="<?php echo esc_attr( $dom_field_id ); ?>"
					name="<?php echo esc_attr( $name ); ?>"
					class="sobiforms-file-input"
					<?php if ( $accept ) : ?>
						accept="<?php echo esc_attr( $accept ); ?>"
					<?php endif; ?>
					data-sobiforms-max-file-bytes="<?php echo esc_attr( (string) $max_bytes ); ?>"
					<?php self::render_aria_label_attr( $field ); ?>
					<?php self::render_aria_required_attr( $required ); ?>
					<?php self::render_required_attr( $required ); ?>
				/>
				<span class="sobiforms-field-hint"><?php echo esc_html( $helper_text ); ?></span>
				<span class="sobiforms-field-error" role="alert" hidden></span>
			<?php else : ?>
				<input type="text" id="<?php echo esc_attr( $dom_field_id ); ?>" name="<?php echo esc_attr( $name ); ?>"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					<?php self::render_length_attrs( $field ); ?>
					<?php self::render_aria_label_attr( $field ); ?>
					<?php self::render_aria_required_attr( $required ); ?>
					<?php self::render_required_attr( $required ); ?> />
				<span class="sobiforms-field-error" role="alert" hidden></span>
			<?php endif; ?>
		</p>
		<?php
		return self::finalize_conditional_field_markup( $field, ob_get_clean() );
	}

	/**
	 * Wrap field markup when conditional visibility rules are configured.
	 *
	 * @param array  $field Field definition.
	 * @param string $html  Rendered field HTML.
	 * @return string
	 */
	private static function finalize_conditional_field_markup( $field, $html ) {
		$visibility = $field['visibility'] ?? null;
		if ( ! is_array( $visibility ) || empty( $visibility['rules'] ) || ! is_array( $visibility['rules'] ) ) {
			return $html;
		}

		$field_id = sanitize_key( (string) ( $field['id'] ?? '' ) );
		if ( '' === $field_id ) {
			return $html;
		}

		$visible = Sobiforms_Conditional_Logic::is_block_visible( $field, array() );

		$attrs  = ' class="sobiforms-conditional-block"';
		$attrs .= ' data-sobiforms-field-id="' . esc_attr( $field_id ) . '"';
		$attrs .= ' data-sobiforms-visibility="' . esc_attr( wp_json_encode( $visibility ) ) . '"';
		if ( ! $visible ) {
			$attrs .= ' hidden aria-hidden="true"';
		}

		return '<div' . $attrs . '>' . $html . '</div>';
	}

	/**
	 * Whether the field label is shown above the control on the front-end.
	 *
	 * @param array $field Field definition.
	 * @return bool
	 */
	private static function field_shows_label( $field ) {
		if ( 'checkbox' === ( $field['type'] ?? '' ) ) {
			$options = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : array();
			if ( count( $options ) < 2 ) {
				return false;
			}

			$label = trim( (string) ( $field['label'] ?? '' ) );
			if ( '' === $label ) {
				return false;
			}
		}

		return ! isset( $field['showLabel'] ) || $field['showLabel'];
	}

	/**
	 * Output min/max length attributes for text fields.
	 *
	 * @param array $field Field definition.
	 */
	private static function render_length_attrs( $field ) {
		if ( 'text' !== ( $field['type'] ?? '' ) ) {
			return;
		}

		$max = Sobiforms_Form_Repository::field_effective_max_length( $field );
		if ( $max > 0 ) {
			echo ' maxlength="' . esc_attr( (string) $max ) . '"';
			echo ' data-sobiforms-maxlength="' . esc_attr( (string) $max ) . '"';
		}

		if ( isset( $field['minLength'] ) && is_numeric( $field['minLength'] ) ) {
			$min = (int) $field['minLength'];
			if ( $min > 0 ) {
				echo ' minlength="' . esc_attr( (string) $min ) . '"';
				echo ' data-sobiforms-minlength="' . esc_attr( (string) $min ) . '"';
			}
		}
	}

	/**
	 * Accessible name when the visible label is hidden (placeholder first, then stored label).
	 *
	 * @param array $field Field definition.
	 * @return string
	 */
	private static function field_accessible_name( $field ) {
		$placeholder = isset( $field['placeholder'] ) ? trim( (string) $field['placeholder'] ) : '';
		if ( '' !== $placeholder ) {
			return $placeholder;
		}

		return isset( $field['label'] ) ? trim( (string) $field['label'] ) : '';
	}

	/**
	 * Output aria-label when the visible label is hidden.
	 *
	 * @param array $field Field definition.
	 */
	private static function render_aria_label_attr( $field ) {
		if ( self::field_shows_label( $field ) ) {
			return;
		}

		$name = self::field_accessible_name( $field );
		if ( '' === $name ) {
			return;
		}

		echo ' aria-label="' . esc_attr( $name ) . '"';
	}

	/**
	 * Output aria-required for assistive tech when label may be hidden.
	 *
	 * @param bool $required Whether the field is required.
	 */
	private static function render_aria_required_attr( $required ) {
		if ( $required ) {
			echo ' aria-required="true"';
		}
	}

	/**
	 * Output a boolean HTML5 required attribute.
	 *
	 * @param bool $required Whether the field is required.
	 */
	private static function render_required_attr( $required ) {
		if ( $required ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static boolean HTML5 attribute.
			echo ' required';
		}
	}

	/**
	 * Echo sanitized inline-link HTML (wp_kses + URL validation).
	 *
	 * @param string $raw Stored copy.
	 * @return void
	 */
	private static function render_linked_text( $raw ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitized in sanitize_linked_text().
		echo Sobiforms_Form_Repository::sanitize_linked_text( $raw );
	}

	/**
	 * Class attribute value for a `.sobiforms-field` wrapper (plus optional modifiers / custom classes).
	 *
	 * @param array    $field     Field definition.
	 * @param string[] $modifiers Extra classes (e.g. sobiforms-checkbox-group).
	 * @return string Space-separated class list (not escaped).
	 */
	private static function field_wrapper_classes( $field, $modifiers = array() ) {
		$classes = array( 'sobiforms-field' );

		foreach ( (array) $modifiers as $modifier ) {
			$modifier = sanitize_html_class( (string) $modifier );
			if ( '' !== $modifier ) {
				$classes[] = $modifier;
			}
		}

		$custom = Sobiforms_Form_Repository::sanitize_css_class_list( $field['cssClass'] ?? '' );
		if ( '' !== $custom ) {
			foreach ( preg_split( '/\s+/', $custom ) as $part ) {
				if ( '' !== $part ) {
					$classes[] = $part;
				}
			}
		}

		return implode( ' ', array_unique( $classes ) );
	}

	/**
	 * Output a field label with optional required marker.
	 *
	 * @param string $dom_field_id Unique field element id for this form instance.
	 * @param string $label        Field label text.
	 * @param bool   $required     Whether the field is required.
	 */
	private static function render_field_label( $dom_field_id, $label, $required ) {
		?>
		<label for="<?php echo esc_attr( $dom_field_id ); ?>">
			<?php echo esc_html( $label ); ?>
			<?php if ( $required ) : ?>
				<span class="sobiforms-required">*</span>
			<?php endif; ?>
		</label>
		<?php
	}
}
