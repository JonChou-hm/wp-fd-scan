<?php
/**
 * Renders settings fields and provides default sanitization per type.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Settings;

use WordTenance\AllInOneUtilities\Emails\Email;
use WordTenance\AllInOneUtilities\Emails\EmailRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field HTML rendering and default sanitization, kept separate from
 * SettingsRegistry so new field types can be added (by Pro/Woo/custom code)
 * without touching the registry itself.
 */
final class FieldRenderer {

	/**
	 * Render a field's control markup.
	 *
	 * @param Field       $field       Field definition.
	 * @param mixed       $value       Current value.
	 * @param string      $name_prefix The option name fields are nested under, e.g. 'aiou_settings_users[username_updater]'.
	 * @param string|null $id          HTML id override; defaults to `aiou-field-{$field->id}` (callers rendering fields from more than one section should pass a section-qualified id to avoid duplicate HTML ids).
	 * @return void
	 */
	public static function render( Field $field, $value, string $name_prefix, ?string $id = null ): void {

		$name = $name_prefix . '[' . $field->id . ']';
		if ( null === $id ) {
			$id = 'aiou-field-' . $field->id;
		}

		/**
		 * Allows custom field types to be rendered.
		 *
		 * A callback should echo its markup and return true to mark the
		 * field as handled, short-circuiting the built-in renderers.
		 *
		 * @since 2.0.0
		 *
		 * @param bool   $handled Whether the field has been rendered.
		 * @param Field  $field   Field definition.
		 * @param mixed  $value   Current value.
		 * @param string $name    Input name attribute.
		 * @param string $id      Input id attribute.
		 */
		$handled = apply_filters( 'aiou_settings_render_field', false, $field, $value, $name, $id );

		if ( $handled ) {
			return;
		}

		switch ( $field->type ) {
			case 'checkbox':
				self::render_checkbox( $field, $value, $name, $id );
				break;
			case 'text':
				self::render_text( $field, $value, $name, $id );
				break;
			case 'password':
				self::render_password( $field, $value, $name, $id );
				break;
			case 'number':
				self::render_number( $field, $value, $name, $id );
				break;
			case 'textarea':
				self::render_textarea( $field, $value, $name, $id );
				break;
			case 'code':
				self::render_code( $field, $value, $name, $id );
				break;
			case 'html':
				self::render_html( $field, $value, $name, $id );
				break;
			case 'color':
				self::render_color( $field, $value, $name, $id );
				break;
			case 'button_link':
				self::render_button_link( $field, $id );
				break;
			case 'select':
				self::render_select( $field, $value, $name, $id );
				break;
			case 'radio':
				self::render_radio( $field, $value, $name, $id );
				break;
			case 'media':
				self::render_media( $field, $value, $name, $id );
				break;
			case 'page':
				PagePicker::render( $field, $value, $name, $id );
				break;
			case 'post_types':
			case 'checklist':
				self::render_post_types( $field, $value, $name, $id );
				break;
			case 'email':
				if ( ( $field->args['email'] ?? null ) instanceof Email ) {
					EmailRenderer::render( $field->args['email'], $value, $name, $id );
				}
				break;
			default:
				/**
				 * Fires for unrecognized field types so extensions can render them.
				 *
				 * @since 2.0.0
				 */
				do_action( 'aiou_settings_render_field_' . $field->type, $field, $value, $name, $id );
		}
	}

	/**
	 * Default sanitization for a value by field type.
	 *
	 * @param string $type  Field type.
	 * @param mixed  $value Raw value.
	 * @param array  $args  Field args (e.g. 'choices').
	 * @return mixed
	 */
	public static function default_sanitize( string $type, $value, array $args = array() ) {

		$args['choices'] = self::choices( $args );

		switch ( $type ) {

			case 'checkbox':
				return empty( $value ) ? 0 : 1;

			case 'number':
				return is_numeric( $value ) ? $value + 0 : 0;

			case 'select':
			case 'radio':
				// array_keys() casts purely-numeric string keys (e.g. '0', '7', '30')
				// to int, which would make the strict in_array() below reject every
				// submitted value -- $value from $_POST is always a string. Casting
				// every choice key to string first keeps the comparison correct
				// regardless of whether a caller's choices use numeric-looking keys.
				$choices = array_map( 'strval', array_keys( $args['choices'] ) );
				$value   = (string) $value;
				return in_array( $value, $choices, true ) ? $value : ( $choices[0] ?? '' );

			case 'media':
				$id = absint( $value );
				return ( $id && wp_attachment_is_image( $id ) ) ? $id : 0;

			case 'page':
				return PagePicker::sanitize( $value, (string) ( $args['post_type'] ?? 'page' ) );

			case 'post_types':
				$choices = array_keys( $args['choices'] );
				$value   = is_array( $value ) ? $value : array();
				return array_values( array_intersect( $choices, array_map( 'sanitize_key', $value ) ) );

			case 'checklist':
				// Matched against the choices as-is (ids such as dashboard
				// widget ids are not always valid sanitize_key() output).
				$choices = array_map( 'strval', array_keys( $args['choices'] ) );
				$value   = is_array( $value ) ? array_map( 'strval', $value ) : array();
				return array_values( array_intersect( $choices, $value ) );

			case 'textarea':
				return sanitize_textarea_field( (string) $value );

			case 'code':
				// Code is stored as typed; a field that outputs it must check
				// `unfiltered_html` in its own sanitizer (see Custom Code).
				return current_user_can( 'unfiltered_html' ) ? (string) $value : sanitize_textarea_field( (string) $value );

			case 'html':
				return wp_kses_post( (string) $value );

			case 'color':
				return (string) sanitize_hex_color( (string) $value );

			case 'button_link':
				return '';

			case 'text':
			case 'password':
			default:
				return sanitize_text_field( (string) $value );
		}
	}

	/**
	 * Accessible toggle switch (a real checkbox, restyled).
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_checkbox( Field $field, $value, string $name, string $id ): void {
		?>
		<label class="aiou-toggle" for="<?php echo esc_attr( $id ); ?>">
			<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( (bool) $value ); ?> />
			<span class="aiou-toggle-track" aria-hidden="true"><span class="aiou-toggle-thumb"></span></span>
			<?php if ( ! empty( $field->args['toggle_label'] ) ) : ?>
				<span class="aiou-toggle-label"><?php echo esc_html( $field->args['toggle_label'] ); ?></span>
			<?php endif; ?>
		</label>
		<?php
	}

	/**
	 * Text input.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_text( Field $field, $value, string $name, string $id ): void {
		?>
		<input
			type="text"
			id="<?php echo esc_attr( $id ); ?>"
			name="<?php echo esc_attr( $name ); ?>"
			value="<?php echo esc_attr( (string) $value ); ?>"
			class="regular-text"
			<?php echo ! empty( $field->args['placeholder'] ) ? 'placeholder="' . esc_attr( $field->args['placeholder'] ) . '"' : ''; ?>
		/>
		<?php
		self::render_description( $field );
	}

	/**
	 * Password input -- same as text, but masked, for secrets/API keys.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_password( Field $field, $value, string $name, string $id ): void {
		?>
		<input
			type="password"
			id="<?php echo esc_attr( $id ); ?>"
			name="<?php echo esc_attr( $name ); ?>"
			value="<?php echo esc_attr( (string) $value ); ?>"
			class="regular-text"
			autocomplete="off"
		/>
		<?php
		self::render_description( $field );
	}

	/**
	 * Number input.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_number( Field $field, $value, string $name, string $id ): void {
		?>
		<input
			type="number"
			id="<?php echo esc_attr( $id ); ?>"
			name="<?php echo esc_attr( $name ); ?>"
			value="<?php echo esc_attr( (string) $value ); ?>"
			class="small-text"
			<?php echo isset( $field->args['min'] ) ? 'min="' . esc_attr( (string) $field->args['min'] ) . '"' : ''; ?>
			<?php echo isset( $field->args['max'] ) ? 'max="' . esc_attr( (string) $field->args['max'] ) . '"' : ''; ?>
			<?php echo isset( $field->args['step'] ) ? 'step="' . esc_attr( (string) $field->args['step'] ) . '"' : ''; ?>
		/>
		<?php
		self::render_description( $field );
	}

	/**
	 * Textarea.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_textarea( Field $field, $value, string $name, string $id ): void {
		$rows = isset( $field->args['rows'] ) ? (int) $field->args['rows'] : 4;
		?>
		<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="large-text" rows="<?php echo esc_attr( (string) $rows ); ?>"><?php echo esc_textarea( (string) $value ); ?></textarea>
		<?php
		self::render_description( $field );
	}

	/**
	 * Code editor: a textarea that `admin-settings.js` turns into
	 * WordPress's own CodeMirror editor (line numbers, auto-indent,
	 * bracket matching, and CSSLint / JSHint / HTMLHint error markers).
	 * `args['language']` is css (default), javascript or html. Stays a
	 * plain monospace textarea when the user turned off syntax
	 * highlighting in their profile.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_code( Field $field, $value, string $name, string $id ): void {

		$types    = array(
			'css'        => 'text/css',
			'javascript' => 'text/javascript',
			'html'       => 'text/html',
		);
		$language = (string) ( $field->args['language'] ?? 'css' );
		$language = isset( $types[ $language ] ) ? $language : 'css';
		$rows     = isset( $field->args['rows'] ) ? (int) $field->args['rows'] : 12;
		$settings = function_exists( 'wp_enqueue_code_editor' ) ? wp_enqueue_code_editor( array( 'type' => $types[ $language ] ) ) : false;
		?>
		<div class="aiou-code-field" data-language="<?php echo esc_attr( $language ); ?>">
			<textarea
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( $name ); ?>"
				class="large-text code aiou-code-field__input"
				rows="<?php echo esc_attr( (string) $rows ); ?>"
				spellcheck="false"
				autocapitalize="off"
				<?php echo ! empty( $field->args['placeholder'] ) ? 'placeholder="' . esc_attr( $field->args['placeholder'] ) . '"' : ''; ?>
				<?php echo $settings ? 'data-aiou-code-settings="' . esc_attr( (string) wp_json_encode( $settings ) ) . '"' : ''; ?>
			><?php echo esc_textarea( (string) $value ); ?></textarea>
			<div class="aiou-code-field__errors" role="status" aria-live="polite" hidden></div>
		</div>
		<?php
		self::render_description( $field );
	}

	/**
	 * HTML editor: WordPress's own editor (Visual + Code tabs) over a
	 * textarea, initialized on page load by `admin-settings.js`. Stores real
	 * `<p>` tags (no wpautop), since the markup -- e.g. an email header or
	 * footer -- is used as-is. Optional `args['variables']` (tag =>
	 * description) renders click-to-insert variable chips underneath.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_html( Field $field, $value, string $name, string $id ): void {

		if ( function_exists( 'wp_enqueue_editor' ) ) {
			wp_enqueue_editor();
		}

		$variables = (array) ( $field->args['variables'] ?? array() );
		?>
		<div class="aiou-html-field" data-aiou-email>
			<textarea id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" class="large-text aiou-email__body aiou-html-field__editor" rows="<?php echo esc_attr( (string) ( $field->args['rows'] ?? 8 ) ); ?>" data-aiou-wpautop="0"><?php echo esc_textarea( (string) $value ); ?></textarea>
			<?php if ( $variables ) : ?>
				<p class="aiou-html-field__vars">
					<span><?php esc_html_e( 'Insert:', 'all-in-one-utilities' ); ?></span>
					<?php foreach ( $variables as $tag => $description ) : ?>
						<button type="button" class="aiou-email__var aiou-html-field__var" data-aiou-var="<?php echo esc_attr( '{' . $tag . '}' ); ?>" title="<?php echo esc_attr( (string) $description ); ?>"><?php echo esc_html( '{' . $tag . '}' ); ?></button>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
		self::render_description( $field );
	}

	/**
	 * Color picker (WordPress's own Iris-based `wp-color-picker`, set up by
	 * `admin-settings.js`). Empty means "use the default", noted by
	 * `args['placeholder']` if given.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_color( Field $field, $value, string $name, string $id ): void {

		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker' );
		?>
		<input type="text" class="aiou-color-field" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" data-default-color="<?php echo esc_attr( (string) ( $field->args['default_color'] ?? '' ) ); ?>" />
		<?php
		self::render_description( $field );
	}

	/**
	 * A button-styled link (stores nothing), e.g. "Open preview".
	 * `args`: 'url', 'button_label', 'new_tab'.
	 *
	 * @param Field  $field Field.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_button_link( Field $field, string $id ): void {

		$new_tab = ! empty( $field->args['new_tab'] );
		?>
		<a class="button" id="<?php echo esc_attr( $id ); ?>" href="<?php echo esc_url( (string) ( $field->args['url'] ?? '' ) ); ?>"<?php echo $new_tab ? ' target="_blank" rel="noopener"' : ''; ?>>
			<?php echo esc_html( (string) ( $field->args['button_label'] ?? $field->label ) ); ?>
			<?php if ( $new_tab ) : ?>
				<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'all-in-one-utilities' ); ?></span>
				<span aria-hidden="true" class="dashicons dashicons-external" style="font-size:16px;line-height:1.7;"></span>
			<?php endif; ?>
		</a>
		<?php
		self::render_description( $field );
	}

	/**
	 * Select dropdown.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_select( Field $field, $value, string $name, string $id ): void {
		$choices = self::choices( $field->args );
		?>
		<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
			<?php foreach ( $choices as $choice_value => $label ) : ?>
				<option value="<?php echo esc_attr( (string) $choice_value ); ?>" <?php selected( $value, $choice_value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
		self::render_description( $field );
	}

	/**
	 * Radio choices, one per line, as cards. `args['choices']` maps each
	 * value to its label, or to `array( label, description )`. The group
	 * carries the field id (and `data-aiou-radio`), so a `depends_on`
	 * pointing at this field follows the chosen value.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value.
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_radio( Field $field, $value, string $name, string $id ): void {
		$choices = self::choices( $field->args );
		$current = (string) $value;

		if ( ! isset( $choices[ $current ] ) ) {
			$current = (string) ( array_keys( $choices )[0] ?? null );
		}
		?>
		<div class="aiou-radio-cards" id="<?php echo esc_attr( $id ); ?>" role="radiogroup" data-aiou-radio>
			<?php foreach ( $choices as $choice_value => $choice ) : ?>
				<?php
				$label = is_array( $choice ) ? (string) ( $choice[0] ?? '' ) : (string) $choice;
				$hint  = is_array( $choice ) ? (string) ( $choice[1] ?? '' ) : '';
				?>
				<label class="aiou-radio-card">
					<input type="radio" id="<?php echo esc_attr( $id . '-' . sanitize_key( (string) $choice_value ) ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $choice_value ); ?>" <?php checked( $current, (string) $choice_value ); ?> />
					<span class="aiou-radio-card__text">
						<span class="aiou-radio-card__label"><?php echo esc_html( $label ); ?></span>
						<?php if ( '' !== $hint ) : ?>
							<span class="aiou-radio-card__hint"><?php echo esc_html( $hint ); ?></span>
						<?php endif; ?>
					</span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php
		self::render_description( $field );
	}

	/**
	 * Media library picker (single image).
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value (attachment id).
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_media( Field $field, $value, string $name, string $id ): void {
		$image_id = absint( $value );
		?>
		<div class="aiou-media-field">
			<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $image_id ); ?>" />
			<div class="aiou-media-preview">
				<?php if ( $image_id ) : ?>
					<?php echo wp_get_attachment_image( $image_id, 'medium', true ); // Uncropped: a square thumbnail cuts wide logos. ?>
				<?php endif; ?>
			</div>
			<p>
				<button type="button" class="button aiou-media-select"><?php esc_html_e( 'Select Image', 'all-in-one-utilities' ); ?></button>
				<button type="button" class="button aiou-media-remove" <?php echo $image_id ? '' : 'style="display:none;"'; ?>><?php esc_html_e( 'Remove', 'all-in-one-utilities' ); ?></button>
			</p>
		</div>
		<?php
		self::render_description( $field );
	}

	/**
	 * Checklist: post types (`post_types`), or any `args['choices']`
	 * (`checklist`). `args['empty']` overrides the "nothing to choose"
	 * message.
	 *
	 * @param Field  $field Field.
	 * @param mixed  $value Value (array of post type slugs).
	 * @param string $name  Name attr.
	 * @param string $id    Id attr.
	 * @return void
	 */
	private static function render_post_types( Field $field, $value, string $name, string $id ): void {
		$choices  = self::choices( $field->args );
		$selected = is_array( $value ) ? $value : array();
		?>
		<fieldset id="<?php echo esc_attr( $id ); ?>"<?php echo 'checklist' === $field->type ? ' class="aiou-checklist"' : ''; ?>>
			<legend class="screen-reader-text"><?php echo esc_html( $field->label ); ?></legend>
			<?php if ( empty( $choices ) ) : ?>
				<p class="description"><?php echo esc_html( (string) ( $field->args['empty'] ?? __( 'No eligible post types were found.', 'all-in-one-utilities' ) ) ); ?></p>
			<?php endif; ?>
			<?php foreach ( $choices as $post_type => $label ) : ?>
				<label class="aiou-checkbox-row">
					<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo esc_attr( $post_type ); ?>" <?php checked( in_array( $post_type, $selected, true ) ); ?> />
					<?php echo esc_html( $label ); ?>
				</label>
			<?php endforeach; ?>
		</fieldset>
		<?php
		self::render_description( $field );
	}

	/**
	 * A field's choices. `args['choices']` may be a Closure returning them,
	 * for lists that are only complete later than modules register their
	 * settings (e.g. post types other plugins register on `init`).
	 *
	 * @param array<string,mixed> $args Field args.
	 * @return array<int|string,string|array<int,string>> A label, or (radio) array( label, hint ).
	 */
	public static function choices( array $args ): array {
		$choices = $args['choices'] ?? array();
		return (array) ( $choices instanceof \Closure ? $choices() : $choices );
	}

	/**
	 * Shared inline description output.
	 *
	 * @param Field $field Field.
	 * @return void
	 */
	private static function render_description( Field $field ): void {
		if ( ! empty( $field->args['description'] ) ) {
			?>
			<p class="description"><?php echo esc_html( $field->args['description'] ); ?></p>
			<?php
		}
	}
}
