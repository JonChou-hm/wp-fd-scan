<?php
/**
 * Front-end form renderer.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Renderer
 */
class Fillnova_Renderer {

	/**
	 * Instance counter (multiple forms on one page).
	 *
	 * @var int
	 */
	protected static $count = 0;

	/**
	 * Enqueue front assets.
	 */
	public static function enqueue() {
		if ( 'no' !== fillnova_get_setting( 'load_css', 'yes' ) ) {
			wp_enqueue_style( 'fillnova', FILLNOVA_URL . 'assets/css/fillnova.css', array(), fillnova_asset_ver( 'assets/css/fillnova.css' ) );
		}
		wp_enqueue_script( 'fillnova', FILLNOVA_URL . 'assets/js/fillnova.js', array(), fillnova_asset_ver( 'assets/js/fillnova.js' ), true );
		wp_localize_script(
			'fillnova',
			'FillnovaFront',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'required'   => fillnova_message( 'required', array( 'label' => '{label}' ) ),
					'consent'    => fillnova_message( 'consent', array( 'label' => '{label}' ) ),
					'email'      => fillnova_message( 'email', array( 'label' => '{label}' ) ),
					'url'        => fillnova_message( 'url', array( 'label' => '{label}' ) ),
					'phone'      => fillnova_message( 'phone', array( 'label' => '{label}' ) ),
					'number'     => fillnova_message( 'number', array( 'label' => '{label}' ) ),
					'min'        => fillnova_message( 'min', array( 'label' => '{label}', 'limit' => '{limit}' ) ),
					'max'        => fillnova_message( 'max', array( 'label' => '{label}', 'limit' => '{limit}' ) ),
					'minlength'  => fillnova_message( 'minlength', array( 'label' => '{label}', 'limit' => '{limit}' ) ),
					'maxlength'  => fillnova_message( 'maxlength', array( 'label' => '{label}', 'limit' => '{limit}' ) ),
					'fileSize'   => fillnova_message( 'file_size', array( 'label' => '{label}', 'file' => '' ) ),
					'fileType'   => fillnova_message( 'file_type', array( 'label' => '{label}', 'file' => '' ) ),
					'sending'    => __( 'Sending…', 'fillnova' ),
					'error'      => __( 'Something went wrong. Please try again.', 'fillnova' ),
					'pressEnter' => __( 'press Enter ↵', 'fillnova' ),
					/* translators: 1: current step number, 2: total number of steps */
					'stepOf'     => __( 'Step %1$s of %2$s', 'fillnova' ),
				),
			)
		);
		do_action( 'fillnova_enqueue_front' );
	}

	/**
	 * Render a form by ID.
	 *
	 * @param int   $form_id Form ID.
	 * @param array $args    Extra args (title => bool).
	 * @return string
	 */
	public static function render( $form_id, $args = array() ) {
		$form = Fillnova_Forms::get( $form_id );
		if ( ! $form || ( 'publish' !== $form['status'] && empty( $args['preview'] ) ) ) {
			return current_user_can( 'manage_options' ) ? '<p class="fillnova-notice">' . esc_html__( 'Fillnova: form not found or not published.', 'fillnova' ) . '</p>' : '';
		}

		$s = $form['settings'];

		if ( ! empty( $s['require_login'] ) && ! is_user_logged_in() ) {
			return '<div class="fillnova-closed">' . esc_html__( 'Please log in to fill in this form.', 'fillnova' ) . '</div>';
		}
		if ( ! empty( $s['entry_limit'] ) && Fillnova_Entries::count( $form['id'] ) >= (int) $s['entry_limit'] ) {
			return '<div class="fillnova-closed">' . esc_html( $s['limit_message'] ) . '</div>';
		}

		self::enqueue();
		Fillnova_Captcha::enqueue( $s['captcha'] );
		++self::$count;

		$uid    = 'fillnova-' . $form['id'] . '-' . self::$count;
		$steps  = self::build_steps( $form['fields'], $s['mode'] );
		$config = self::front_config( $form );

		$style = sprintf(
			'--fy-primary:%1$s;--fy-radius:%2$dpx;',
			esc_attr( $s['primary_color'] ),
			(int) $s['radius']
		);

		$classes = array(
			'fillnova',
			'fillnova-theme-' . $s['theme'],
			'fillnova-mode-' . $s['mode'],
			'fillnova-labels-' . $s['label_position'],
			'fillnova-bg-' . $s['form_bg'],
			'fillnova-size-' . $s['field_size'],
			'fillnova-btnw-' . $s['button_width'],
		);
		if ( ! empty( $s['button_align'] ) && 'left' !== $s['button_align'] ) {
			$classes[] = 'fillnova-align-' . $s['button_align'];
		}
		if ( ! empty( $s['button_size'] ) && 'auto' !== $s['button_size'] ) {
			$classes[] = 'fillnova-btns-' . $s['button_size'];
		}
		/**
		 * Extra design: Pro adds CSS variables and classes here.
		 */
		$style   = (string) apply_filters( 'fillnova_form_style', $style, $s, $form );
		$classes = (array) apply_filters( 'fillnova_form_classes', $classes, $s, $form );

		ob_start();
		do_action( 'fillnova_before_form', $uid, $s, $form );
		?>
		<div id="<?php echo esc_attr( $uid ); ?>" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" style="<?php echo esc_attr( $style ); ?>" data-fillnova="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<?php if ( ! empty( $args['title'] ) ) : ?>
				<h2 class="fillnova-title"><?php echo esc_html( $form['title'] ); ?></h2>
			<?php endif; ?>
			<?php if ( ! empty( $s['description'] ) ) : ?>
				<div class="fillnova-description"><?php echo wp_kses_post( wpautop( $s['description'] ) ); ?></div>
			<?php endif; ?>

			<form class="fillnova-form" method="post" enctype="multipart/form-data" novalidate>
				<input type="hidden" name="action" value="fillnova_submit" />
				<input type="hidden" name="fillnova_form_id" value="<?php echo esc_attr( $form['id'] ); ?>" />
				<input type="hidden" name="fillnova_ts" value="<?php echo esc_attr( time() ); ?>" />
				<input type="hidden" name="fillnova_source" value="" />
				<?php if ( ! empty( $s['honeypot'] ) && fillnova_get_setting( 'honeypot_enabled', 1 ) ) : ?>
					<div class="fillnova-hp" aria-hidden="true">
						<label><?php esc_html_e( 'Leave this field empty', 'fillnova' ); ?><input type="text" name="fillnova_hp" tabindex="-1" autocomplete="off" /></label>
					</div>
				<?php endif; ?>

				<?php if ( 'conversational' === $s['mode'] && ! empty( $s['welcome_title'] ) ) : ?>
					<div class="fillnova-welcome">
						<h2><?php echo esc_html( $s['welcome_title'] ); ?></h2>
						<?php if ( $s['welcome_text'] ) : ?>
							<div class="fillnova-welcome-text"><?php echo wp_kses_post( wpautop( $s['welcome_text'] ) ); ?></div>
						<?php endif; ?>
						<button type="button" class="fillnova-btn fillnova-start"><?php echo esc_html( $s['welcome_button'] ); ?></button>
					</div>
				<?php endif; ?>

				<?php if ( count( $steps ) > 1 && ! empty( $s['show_progress'] ) ) : ?>
					<div class="fillnova-progress" aria-hidden="true">
						<div class="fillnova-progress-bar"><span></span></div>
						<div class="fillnova-progress-text"></div>
					</div>
				<?php endif; ?>

				<div class="fillnova-steps">
					<?php foreach ( $steps as $i => $step ) : ?>
						<div class="fillnova-step<?php echo 0 === $i ? ' is-active' : ''; ?>" data-step="<?php echo esc_attr( $i ); ?>"<?php echo ! empty( $step['break'] ) ? ' data-break="' . esc_attr( $step['break'] ) . '"' : ''; ?>>
							<div class="fillnova-row">
								<?php
								foreach ( $step['fields'] as $field ) {
									echo self::render_field( $field, $form ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
								}
								?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<?php echo Fillnova_Captcha::render( $s['captcha'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

				<?php do_action( 'fillnova_before_submit_button', $form ); ?>

				<div class="fillnova-nav">
					<button type="button" class="fillnova-btn fillnova-btn-ghost fillnova-prev" hidden><?php echo esc_html( $s['prev_text'] ); ?></button>
					<button type="button" class="fillnova-btn fillnova-next" hidden><?php echo esc_html( $s['next_text'] ); ?></button>
					<button type="submit" class="fillnova-btn fillnova-submit"><?php echo esc_html( $s['submit_text'] ); ?></button>
				</div>
				<div class="fillnova-message" role="alert" aria-live="polite"></div>
			</form>
			<?php
			// Off by default. Shown only if the admin explicitly opts in under Settings.
			$fillnova_show_credit = ! fillnova_is_pro() && (bool) fillnova_get_setting( 'show_branding', 0 );
			if ( apply_filters( 'fillnova_show_branding', $fillnova_show_credit, $form ) ) :
			?>
				<div class="fillnova-credit" style="text-align:center;margin-top:10px;font-size:12px;opacity:.6">
					<a href="<?php echo esc_url( fillnova_upgrade_url() ); ?>" target="_blank" rel="noopener nofollow" style="color:inherit;text-decoration:none">
						<?php echo esc_html( sprintf( /* translators: %s: brand name. */ __( 'Powered by %s', 'fillnova' ), fillnova_brand_name() ) ); ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) apply_filters( 'fillnova_form_html', ob_get_clean(), $form );
	}

	/**
	 * Split fields into steps.
	 *
	 * @param array  $fields Fields.
	 * @param string $mode   Mode.
	 * @return array
	 */
	public static function build_steps( $fields, $mode ) {
		$steps   = array();
		$current = array( 'fields' => array() );

		if ( 'conversational' === $mode ) {
			$pending = array();
			foreach ( $fields as $f ) {
				if ( 'pagebreak' === $f['type'] || 'divider' === $f['type'] ) {
					continue;
				}
				if ( in_array( $f['type'], array( 'heading', 'html' ), true ) || 'hidden' === $f['type'] ) {
					$pending[] = $f;
					continue;
				}
				$steps[] = array( 'fields' => array_merge( $pending, array( $f ) ) );
				$pending = array();
			}
			if ( $pending ) {
				if ( $steps ) {
					$steps[ count( $steps ) - 1 ]['fields'] = array_merge( $steps[ count( $steps ) - 1 ]['fields'], $pending );
				} else {
					$steps[] = array( 'fields' => $pending );
				}
			}
			return $steps ? $steps : array( array( 'fields' => array() ) );
		}

		foreach ( $fields as $f ) {
			if ( 'pagebreak' === $f['type'] && 'multistep' === $mode ) {
				$current['break'] = isset( $f['label'] ) ? $f['label'] : '';
				$steps[]          = $current;
				$current          = array( 'fields' => array() );
				continue;
			}
			if ( 'pagebreak' === $f['type'] ) {
				continue;
			}
			$current['fields'][] = $f;
		}
		$steps[] = $current;
		return array_values(
			array_filter(
				$steps,
				function ( $s ) {
					return ! empty( $s['fields'] );
				}
			)
		);
	}

	/**
	 * Config for the front-end JS.
	 *
	 * @param array $form Form.
	 * @return array
	 */
	public static function front_config( $form ) {
		$fields = array();
		foreach ( $form['fields'] as $f ) {
			$fields[] = self::field_config( $f );
		}
		$s = $form['settings'];
		return apply_filters(
			'fillnova_front_config',
			array(
				'id'          => $form['id'],
				'mode'        => $s['mode'],
				'successType' => $s['success_type'],
				'fields'      => $fields,
			),
			$form
		);
	}

	/**
	 * Minimal config for a field.
	 *
	 * @param array $f Field.
	 * @return array
	 */
	public static function field_config( $f ) {
		$keep = array( 'id', 'type', 'required', 'conditions', 'label', 'max_size', 'accept', 'max_files', 'min', 'max', 'mask', 'minlength', 'maxlength', 'error_message' );
		$out  = array_intersect_key( $f, array_flip( $keep ) );
		if ( isset( $out['conditions'] ) && empty( $out['conditions']['enabled'] ) ) {
			unset( $out['conditions'] );
		}
		return apply_filters( 'fillnova_field_front_config', $out, $f );
	}

	/**
	 * Render a field.
	 *
	 * @param array $field Field.
	 * @param array $form  Form.
	 * @return string
	 */
	public static function render_field( $field, $form ) {
		$type    = $field['type'];
		$id      = $field['id'];
		$dom_id  = 'fy-' . $form['id'] . '-' . $id . '-' . self::$count;
		$name    = 'fillnova[' . $id . ']';
		$label   = isset( $field['label'] ) ? $field['label'] : '';
		$req     = ! empty( $field['required'] );
		$width   = ! empty( $field['width'] ) ? $field['width'] : 'full';
		$classes = array( 'fillnova-field', 'fillnova-type-' . $type, 'fillnova-w-' . $width );
		if ( ! empty( $field['css_class'] ) ) {
			$classes[] = $field['css_class'];
		}
		if ( $req ) {
			$classes[] = 'is-required';
		}

		$attrs = sprintf(
			' class="%1$s" data-field-id="%2$s" data-type="%3$s"',
			esc_attr( implode( ' ', $classes ) ),
			esc_attr( $id ),
			esc_attr( $type )
		);
		if ( ! empty( $field['conditions']['enabled'] ) ) {
			$attrs .= ' data-conditional="1"';
		}

		if ( Fillnova_Fields::locked( $type ) ) {
			return ''; // Pro field while Fillnova Pro is inactive.
		}

		// Layout elements.
		if ( 'heading' === $type ) {
			$tag = in_array( fillnova_arr( $field, 'level', 'h3' ), array( 'h2', 'h3', 'h4' ), true ) ? $field['level'] : 'h3';
			$out = '<div' . $attrs . '><' . $tag . ' class="fillnova-heading">' . esc_html( $label ) . '</' . $tag . '>';
			if ( ! empty( $field['help'] ) ) {
				$out .= '<p class="fillnova-help">' . esc_html( $field['help'] ) . '</p>';
			}
			return $out . '</div>';
		}
		if ( 'html' === $type ) {
			return '<div' . $attrs . '><div class="fillnova-html">' . wp_kses_post( fillnova_arr( $field, 'content', '' ) ) . '</div></div>';
		}
		if ( 'divider' === $type ) {
			return '<div' . $attrs . '><hr class="fillnova-divider" /></div>';
		}
		if ( 'hidden' === $type ) {
			$value = self::dynamic_default( fillnova_arr( $field, 'default', '' ) );
			return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" data-field-id="' . esc_attr( $id ) . '" data-type="hidden" class="fillnova-hidden-field" />';
		}

		$custom = apply_filters( 'fillnova_render_field_' . $type, null, $field, $form, $dom_id, $name );
		if ( null !== $custom ) {
			$input = $custom;
		} else {
			$input = self::render_input( $field, $dom_id, $name );
		}

		$label_html = '';
		$fieldset   = in_array( $type, array( 'radio', 'checkbox', 'yesno', 'rating', 'name', 'address' ), true ) || apply_filters( 'fillnova_field_is_group', false, $type );
		if ( 'consent' !== $type ) {
			$label_class = 'fillnova-label' . ( ! empty( $field['hide_label'] ) ? ' screen-reader-text' : '' );
			$req_html    = $req ? ' <span class="fillnova-req" aria-hidden="true">*</span>' : '';
			$label_html  = $fieldset
				? '<legend class="' . esc_attr( $label_class ) . '">' . esc_html( $label ) . $req_html . '</legend>'
				: '<label class="' . esc_attr( $label_class ) . '" for="' . esc_attr( $dom_id ) . '">' . esc_html( $label ) . $req_html . '</label>';
		}

		$help = ! empty( $field['help'] ) ? '<p class="fillnova-help" id="' . esc_attr( $dom_id ) . '-help">' . esc_html( $field['help'] ) . '</p>' : '';
		$err  = '<div class="fillnova-error" id="' . esc_attr( $dom_id ) . '-error" role="alert"></div>';

		$open  = $fieldset ? '<fieldset class="fillnova-fieldset">' : '';
		$close = $fieldset ? '</fieldset>' : '';

		return '<div' . $attrs . '>' . $open . $label_html . '<div class="fillnova-input">' . $input . '</div>' . $help . $err . $close . '</div>';
	}

	/**
	 * Render the input control of a field.
	 *
	 * @param array  $f      Field.
	 * @param string $dom_id DOM id.
	 * @param string $name   Input name.
	 * @return string
	 */
	public static function render_input( $f, $dom_id, $name ) {
		$type        = $f['type'];
		$req         = ! empty( $f['required'] ) ? ' required aria-required="true"' : '';
		$placeholder = ! empty( $f['placeholder'] ) ? ' placeholder="' . esc_attr( $f['placeholder'] ) . '"' : '';
		$default     = self::dynamic_default( fillnova_arr( $f, 'default', '' ) );
		$describe    = ' aria-describedby="' . esc_attr( $dom_id ) . '-error' . ( ! empty( $f['help'] ) ? ' ' . esc_attr( $dom_id ) . '-help' : '' ) . '"';
		$common      = ' id="' . esc_attr( $dom_id ) . '" name="' . esc_attr( $name ) . '"' . $req . $placeholder . $describe;

		switch ( $type ) {
			case 'text':
			case 'email':
			case 'url':
			case 'phone':
			case 'number':
				$html_type = array(
					'text'   => 'text',
					'email'  => 'email',
					'url'    => 'url',
					'phone'  => 'tel',
					'number' => 'number',
				)[ $type ];
				$extra = '';
				foreach ( array( 'min', 'max', 'step' ) as $k ) {
					if ( 'number' === $type && isset( $f[ $k ] ) && '' !== $f[ $k ] ) {
						$extra .= ' ' . $k . '="' . esc_attr( $f[ $k ] ) . '"';
					}
				}
				if ( ! empty( $f['maxlength'] ) && 'number' !== $type ) {
					$extra .= ' maxlength="' . esc_attr( $f['maxlength'] ) . '"';
				}
				if ( ! empty( $f['mask'] ) ) {
					$extra .= ' data-mask="' . esc_attr( $f['mask'] ) . '"';
				}
				$auto = array(
					'email' => 'email',
					'phone' => 'tel',
					'url'   => 'url',
				);
				if ( isset( $auto[ $type ] ) ) {
					$extra .= ' autocomplete="' . $auto[ $type ] . '"';
				}
				$input = '<input type="' . $html_type . '"' . $common . ' value="' . esc_attr( $default ) . '"' . $extra . ' />';
				if ( ! empty( $f['prefix'] ) || ! empty( $f['suffix'] ) ) {
					$input = '<div class="fillnova-affix">' . ( ! empty( $f['prefix'] ) ? '<span>' . esc_html( $f['prefix'] ) . '</span>' : '' ) . $input . ( ! empty( $f['suffix'] ) ? '<span>' . esc_html( $f['suffix'] ) . '</span>' : '' ) . '</div>';
				}
				return $input;

			case 'textarea':
				$rows  = ! empty( $f['rows'] ) ? (int) $f['rows'] : 5;
				$extra = ! empty( $f['maxlength'] ) ? ' maxlength="' . esc_attr( $f['maxlength'] ) . '"' : '';
				return '<textarea' . $common . ' rows="' . esc_attr( $rows ) . '"' . $extra . '>' . esc_textarea( $default ) . '</textarea>';

			case 'select':
				$multi = ! empty( $f['multiple'] );
				$out   = '<select' . str_replace( 'name="' . esc_attr( $name ) . '"', 'name="' . esc_attr( $name . ( $multi ? '[]' : '' ) ) . '"', $common ) . ( $multi ? ' multiple' : '' ) . '>';
				if ( ! $multi ) {
					$out .= '<option value="">' . esc_html( ! empty( $f['placeholder'] ) ? $f['placeholder'] : __( '— Select —', 'fillnova' ) ) . '</option>';
				}
				foreach ( (array) fillnova_arr( $f, 'options', array() ) as $o ) {
					$out .= '<option value="' . esc_attr( $o['value'] ) . '"' . selected( $default, $o['value'], false ) . '>' . esc_html( $o['label'] ) . '</option>';
				}
				return $out . '</select>';

			case 'radio':
			case 'checkbox':
				$is_cb  = 'checkbox' === $type;
				$layout = fillnova_arr( $f, 'layout', 'stack' );
				$out    = '<div class="fillnova-choices fillnova-layout-' . esc_attr( $layout ) . '">';
				foreach ( (array) fillnova_arr( $f, 'options', array() ) as $i => $o ) {
					$oid  = $dom_id . '-' . $i;
					$out .= '<label class="fillnova-choice" for="' . esc_attr( $oid ) . '"><input type="' . ( $is_cb ? 'checkbox' : 'radio' ) . '" id="' . esc_attr( $oid ) . '" name="' . esc_attr( $name . ( $is_cb ? '[]' : '' ) ) . '" value="' . esc_attr( $o['value'] ) . '"' . checked( $default, $o['value'], false ) . ( ! $is_cb && $req ? ' required' : '' ) . ' /><span class="fillnova-choice-ui"></span><span class="fillnova-choice-label">' . esc_html( $o['label'] ) . '</span></label>';
				}
				return $out . '</div>';

			case 'yesno':
				$out = '<div class="fillnova-choices fillnova-layout-inline fillnova-yesno">';
				foreach ( array( 'Yes' => __( 'Yes', 'fillnova' ), 'No' => __( 'No', 'fillnova' ) ) as $val => $lab ) {
					$oid  = $dom_id . '-' . strtolower( $val );
					$out .= '<label class="fillnova-choice fillnova-pill" for="' . esc_attr( $oid ) . '"><input type="radio" id="' . esc_attr( $oid ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $val ) . '"' . checked( $default, $val, false ) . ' /><span class="fillnova-choice-label">' . esc_html( $lab ) . '</span></label>';
				}
				return $out . '</div>';

			case 'rating':
				$stars = ! empty( $f['stars'] ) ? min( 10, max( 3, (int) $f['stars'] ) ) : 5;
				$out   = '<div class="fillnova-rating" role="radiogroup">';
				for ( $i = $stars; $i >= 1; $i-- ) {
					$oid = $dom_id . '-' . $i;
					/* translators: %d: number of stars */
					$out .= '<input type="radio" id="' . esc_attr( $oid ) . '" name="' . esc_attr( $name ) . '" value="' . $i . '" /><label for="' . esc_attr( $oid ) . '" title="' . esc_attr( sprintf( _n( '%d star', '%d stars', $i, 'fillnova' ), $i ) ) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6L2.5 9.4l6.6-.8z"/></svg></label>';
				}
				return $out . '</div>';

			case 'range':
				$min  = isset( $f['min'] ) && '' !== $f['min'] ? $f['min'] : 0;
				$max  = isset( $f['max'] ) && '' !== $f['max'] ? $f['max'] : 100;
				$step = isset( $f['step'] ) && '' !== $f['step'] ? $f['step'] : 1;
				$val  = '' !== $default ? $default : $min;
				return '<div class="fillnova-range"><input type="range"' . $common . ' min="' . esc_attr( $min ) . '" max="' . esc_attr( $max ) . '" step="' . esc_attr( $step ) . '" value="' . esc_attr( $val ) . '" /><output>' . esc_html( ( ! empty( $f['prefix'] ) ? $f['prefix'] : '' ) . $val . ( ! empty( $f['suffix'] ) ? $f['suffix'] : '' ) ) . '</output></div>';

			case 'consent':
				$text = ! empty( $f['consent_text'] ) ? $f['consent_text'] : $f['label'];
				return '<label class="fillnova-choice fillnova-consent" for="' . esc_attr( $dom_id ) . '"><input type="checkbox"' . $common . ' value="1" /><span class="fillnova-choice-ui"></span><span class="fillnova-choice-label">' . wp_kses_post( $text ) . ( $req ? ' <span class="fillnova-req">*</span>' : '' ) . '</span></label>';

			case 'date':
				$extra = '';
				if ( isset( $f['min'] ) && '' !== $f['min'] ) {
					$extra .= ' data-min-days="' . esc_attr( (int) $f['min'] ) . '"';
				}
				return '<input type="date"' . $common . ' value="' . esc_attr( $default ) . '"' . $extra . ' />';

			case 'time':
				return '<input type="time"' . $common . ' value="' . esc_attr( $default ) . '" />';

			case 'file':
				$accept  = array_filter( array_map( 'trim', explode( ',', (string) fillnova_arr( $f, 'accept', '' ) ) ) );
				$acc_str = $accept ? ' accept="' . esc_attr( '.' . implode( ',.', $accept ) ) . '"' : '';
				$max     = max( 1, (int) fillnova_arr( $f, 'max_files', 1 ) );
				$multi   = $max > 1 ? ' multiple' : '';
				/* translators: 1: allowed types, 2: max size */
				$hint = sprintf( __( 'Allowed: %1$s · Max %2$s MB', 'fillnova' ), $accept ? implode( ', ', $accept ) : __( 'any', 'fillnova' ), fillnova_arr( $f, 'max_size', 5 ) );
				return '<div class="fillnova-dropzone"><input type="file" id="' . esc_attr( $dom_id ) . '" name="fillnova_files_' . esc_attr( $f['id'] ) . '[]"' . $acc_str . $multi . $req . ' /><div class="fillnova-dropzone-ui"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg><strong>' . esc_html__( 'Click to upload or drag & drop', 'fillnova' ) . '</strong><span>' . esc_html( $hint ) . '</span></div><ul class="fillnova-file-list"></ul></div>';

			case 'name':
			case 'address':
				$subs = Fillnova_Fields::subfields( $f );
				$out  = '<div class="fillnova-sub fillnova-sub-' . esc_attr( $type ) . '">';
				foreach ( $subs as $sub ) {
					$sid  = $dom_id . '-' . $sub;
					$auto = array(
						'first'   => 'given-name',
						'last'    => 'family-name',
						'middle'  => 'additional-name',
						'prefix'  => 'honorific-prefix',
						'line1'   => 'address-line1',
						'line2'   => 'address-line2',
						'city'    => 'address-level2',
						'state'   => 'address-level1',
						'zip'     => 'postal-code',
						'country' => 'country-name',
					);
					$sreq = ( $req && in_array( $sub, array( 'first', 'last', 'line1', 'city', 'zip', 'country' ), true ) ) ? ' required' : '';
					$out .= '<div class="fillnova-subfield fillnova-sub-' . esc_attr( $sub ) . '"><input type="text" id="' . esc_attr( $sid ) . '" name="' . esc_attr( $name . '[' . $sub . ']' ) . '" autocomplete="' . esc_attr( $auto[ $sub ] ) . '"' . $sreq . ' /><label for="' . esc_attr( $sid ) . '">' . esc_html( Fillnova_Fields::subfield_label( $sub ) ) . '</label></div>';
				}
				return $out . '</div>';
		}

		return '';
	}

	/**
	 * Resolve dynamic default values like {user_email}, {get:param}.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function dynamic_default( $value ) {
		if ( ! is_string( $value ) || false === strpos( $value, '{' ) ) {
			return (string) $value;
		}
		$user = wp_get_current_user();
		$map  = array(
			'{user_email}'   => $user && $user->exists() ? $user->user_email : '',
			'{user_name}'    => $user && $user->exists() ? $user->display_name : '',
			'{user_id}'      => $user && $user->exists() ? (string) $user->ID : '',
			'{page_title}'   => get_the_title(),
			'{page_url}'     => get_permalink() ? get_permalink() : '',
			'{date}'         => wp_date( 'Y-m-d' ),
		);
		$value = strtr( $value, $map );
		$value = preg_replace_callback(
			'/\{get:([a-z0-9_\-]+)\}/i',
			function ( $m ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				return isset( $_GET[ $m[1] ] ) ? sanitize_text_field( wp_unslash( $_GET[ $m[1] ] ) ) : '';
			},
			$value
		);
		return (string) $value;
	}
}
