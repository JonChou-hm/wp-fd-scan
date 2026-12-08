<?php
/**
 * Public-facing functionality: shortcode and form rendering
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class StaticForm_Public {

    public function __construct() {
        add_shortcode( 'staticform-app', [ $this, 'shortcode' ] );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
    }

    public function enqueue_assets() {
        wp_register_style(
            'staticform-public',
            STATICFORM_PLUGIN_URL . 'public/css/staticform-public.css',
            [],
            STATICFORM_VERSION
        );
    }

    // ── Shortcode ────────────────────────────────────────────────────

    public function shortcode( $atts ) {
        $atts    = shortcode_atts( [ 'id' => '' ], $atts );
        $id      = sanitize_text_field( $atts['id'] );
        if ( empty( $id ) ) {
            return '';
        }

        // Resolve WP-side form config first; fall back to direct StaticForm form ID.
        $config = StaticForm_Forms_Storage::get( $id );

        if ( $config ) {
            $options = [
                'accentColor'        => $config['accent_color']         ?? '',
                'buttonTextColor'    => $config['button_text_color']    ?? '',
                'borderRadius'       => $config['border_radius']        ?? '',
                'fieldSpacing'       => $config['field_spacing']        ?? '',
                'buttonWidth'        => $config['button_width']         ?? '',
                'buttonAlign'        => $config['button_align']         ?? 'left',
                'buttonBorderRadius' => $config['button_border_radius'] ?? '',
                'submitLoadingText'  => $config['submit_loading_text']  ?? '',
                'successStyle'       => $config['success_style']        ?? 'button',
                'successMessage'     => $config['success_message']      ?? 'Thank you! Your message has been sent.',
                'successButtonText'  => $config['success_button_text']  ?? '✓',
                'successDuration'    => (int) ( $config['success_duration'] ?? 3 ),
                'textColor'          => $config['text_color']          ?? '',
                'labelColor'         => $config['label_color']         ?? '',
                'helpColor'          => $config['help_color']          ?? '',
                'inputBgColor'       => $config['input_bg_color']      ?? '',
                'borderColor'        => $config['border_color']        ?? '',
                'errorColor'         => $config['error_color']         ?? '',
                'captchaSiteKey'     => $config['captcha_site_key']     ?? '',
            ];
            $submit_label = $config['submit_label'] ?? 'Submit';

            // Use stored fields (with label/placeholder customisations) if available.
            if ( ! empty( $config['fields'] ) ) {
                $auth = new StaticForm_API_Key_Auth();
                if ( ! $auth->is_authenticated() ) {
                    return current_user_can( 'manage_options' )
                        ? '<p class="sf-form-error">' . esc_html__( 'StaticForm: not connected. Add your API key in Settings.', 'staticform-app' ) . '</p>'
                        : '';
                }
                $options['captchaType']    = self::normalize_captcha_type_static( $config['captcha_type'] ?? 0 );
                $options['captchaKeyType'] = $config['captcha_key_type'] ?? '';
                if ( '' === $options['captchaKeyType'] && 5 === $options['captchaType'] ) {
                    $form = ( new StaticForm_API() )->get_form_cached( $config['sf_form_id'] );
                    if ( ! is_wp_error( $form ) ) {
                        $options['captchaKeyType'] = $form['captchaKeyType'] ?? '';
                    }
                }
                return $this->render_from_attributes( $config['sf_form_id'], $config['fields'], $submit_label, $options );
            }

            return $this->render_form_embed( $config['sf_form_id'], $submit_label, $options );
        }

        // Direct StaticForm form ID.
        return $this->render_form_embed( $id );
    }

    // ── Render from API (shortcode / fallback) ───────────────────────

    public function render_form_embed( $form_id, $submit_label = 'Submit', $options = [] ) {
        $auth = new StaticForm_API_Key_Auth();

        if ( ! $auth->is_authenticated() ) {
            if ( current_user_can( 'manage_options' ) ) {
                return '<p class="sf-form-error">' . esc_html__( 'StaticForm: not connected. Add your API key in Settings.', 'staticform-app' ) . '</p>';
            }
            return '';
        }

        $api  = new StaticForm_API();
        $form = $api->get_form_cached( $form_id );

        if ( is_wp_error( $form ) ) {
            if ( current_user_can( 'manage_options' ) ) {
                return '<p class="sf-form-error">' . esc_html__( 'StaticForm error: ', 'staticform-app' ) . esc_html( $form->get_error_message() ) . '</p>';
            }
            return '';
        }

        $fields = StaticForm_API::api_fields_to_block_fields( $form['fields'] ?? [] );

        $options['captchaType']    = self::normalize_captcha_type_static( $form['captchaType'] ?? 0 );
        $options['captchaKeyType'] = $form['captchaKeyType'] ?? '';

        return $this->render_from_attributes( $form_id, $fields, $submit_label, $options );
    }

    // ── Render from Gutenberg block attributes ───────────────────────

    public function render_from_attributes( $form_id, $fields, $submit_label = 'Submit', $options = [] ) {
        $endpoint = 'https://api.staticform.app/api/v1/forms/' . rawurlencode( $form_id );
        $html_id  = wp_unique_id( 'sf-' . preg_replace( '/[^a-zA-Z0-9_-]/', '', $form_id ) . '-' );

        // Build inline CSS variable overrides
        $accent          = sanitize_hex_color( $options['accentColor']     ?? '' );
        $btn_text_color  = sanitize_hex_color( $options['buttonTextColor'] ?? '' );
        $text_color      = sanitize_hex_color( $options['textColor']       ?? '' );
        $label_color     = sanitize_hex_color( $options['labelColor']      ?? '' );
        $help_color      = sanitize_hex_color( $options['helpColor']       ?? '' );
        $input_bg_color  = sanitize_hex_color( $options['inputBgColor']    ?? '' );
        $border_color    = sanitize_hex_color( $options['borderColor']     ?? '' );
        $error_color     = sanitize_hex_color( $options['errorColor']      ?? '' );
        $allowed_radii   = [ '', '0px', '4px', '8px', '12px', '9999px' ];
        $radius          = in_array( $options['borderRadius'] ?? '', $allowed_radii, true ) ? ( $options['borderRadius'] ?? '' ) : '';
        $allowed_spacing = [ '', '12px', '16px', '28px', '36px' ];
        $spacing         = in_array( $options['fieldSpacing'] ?? '', $allowed_spacing, true ) ? ( $options['fieldSpacing'] ?? '' ) : '';
        $raw_width       = $options['buttonWidth'] ?? '';
        $btn_full        = $raw_width === 'full' || ! empty( $options['buttonFullWidth'] );
        $btn_width       = preg_match( '/^[\d.]+(px|%|em|rem|vw)$/', $raw_width ) ? $raw_width : '';
        $allowed_aligns  = [ 'left', 'center', 'right' ];
        $align           = in_array( $options['buttonAlign'] ?? 'left', $allowed_aligns, true ) ? ( $options['buttonAlign'] ?? 'left' ) : 'left';

        $inline = '';
        $allowed_btn_radii  = [ '', '0px', '4px', '6px', '8px', '12px', '9999px' ];
        $btn_radius         = in_array( $options['buttonBorderRadius'] ?? '', $allowed_btn_radii, true ) ? ( $options['buttonBorderRadius'] ?? '' ) : '';
        $loading_text       = sanitize_text_field( $options['submitLoadingText'] ?? '' );
        $native_validation  = ! empty( $options['nativeValidation'] );

        // Captcha
        $captcha_type_int  = (int) ( $options['captchaType'] ?? 0 );
        $provider_slug_map = [ 1 => 'recaptcha-v2', 2 => 'hcaptcha', 3 => 'turnstile', 4 => 'recaptcha-v3', 5 => 'recaptcha-enterprise' ];
        $div_class_map     = [ 'recaptcha-v2' => 'g-recaptcha', 'hcaptcha' => 'h-captcha', 'turnstile' => 'cf-turnstile', 'recaptcha-v3' => '', 'recaptcha-enterprise' => 'g-recaptcha' ];
        $form_provider     = $provider_slug_map[ $captcha_type_int ] ?? 'none';
        $score_key         = 'Score' === self::normalize_captcha_key_type_static( $captcha_type_int, $options['captchaKeyType'] ?? '' );
        $configured_key    = trim( $options['captchaSiteKey'] ?? '' );
        $captcha_active    = $form_provider !== 'none' && $configured_key !== '';
        $captcha_js_type   = $captcha_active ? $form_provider : '';
        $captcha_div_class = $captcha_active && ! $score_key ? $div_class_map[ $form_provider ] : '';
        $captcha_site_key  = $captcha_active ? $configured_key                  : '';

        if ( $accent ) {
            $inline .= '--sf-accent:' . $accent . ';';
            $inline .= '--sf-accent-hover:' . $this->darken_hex( $accent ) . ';';
        }
        if ( $btn_text_color ) $inline .= '--sf-submit-color:' . $btn_text_color . ';';
        if ( $radius )         $inline .= '--sf-radius:' . $radius . ';';
        if ( $btn_radius )     $inline .= '--sf-button-radius:' . $btn_radius . ';';
        if ( $spacing )        $inline .= '--sf-field-spacing:' . $spacing . ';';
        if ( $text_color )     $inline .= '--sf-text:' . $text_color . ';';
        if ( $label_color )    $inline .= '--sf-label:' . $label_color . ';';
        if ( $help_color )     $inline .= '--sf-muted:' . $help_color . ';';
        if ( $input_bg_color ) $inline .= '--sf-bg:' . $input_bg_color . ';';
        if ( $border_color )   $inline .= '--sf-border:' . $border_color . ';';
        if ( $error_color )    $inline .= '--sf-error:' . $error_color . ';';
        $style_attr = $inline ? ' style="' . esc_attr( $inline ) . '"' : '';

        $align_map     = [ 'left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end' ];
        $justify       = $align_map[ $align ] ?? 'flex-start';

        ob_start();
        $novalidate = $native_validation ? '' : ' novalidate';
        echo '<div class="sf-form-embed">';
        echo '<form id="' . esc_attr( $html_id ) . '" class="sf-form" action="' . esc_url( $endpoint ) . '" method="POST"' . $novalidate . $style_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        foreach ( $fields as $field ) {
            echo $this->render_field_from_attrs( $field, $html_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }

        echo '<p data-sf-general-error></p>';

        // Admin notice when captcha is enabled in StaticForm but no site key saved in this form config
        if ( $form_provider !== 'none' && ! $captcha_active && current_user_can( 'manage_options' ) ) {
            $provider_names = [ 'recaptcha-v2' => 'reCAPTCHA v2', 'recaptcha-v3' => 'reCAPTCHA v3', 'recaptcha-enterprise' => 'reCAPTCHA Enterprise', 'hcaptcha' => 'hCaptcha', 'turnstile' => 'Cloudflare Turnstile' ];
            $provider_label = $provider_names[ $form_provider ] ?? 'Captcha';
            echo '<p class="sf-form-error">' . sprintf(
                /* translators: %s is the captcha provider name (e.g. reCAPTCHA v2) */
                esc_html__( 'StaticForm: %s is enabled but no site key is saved. Edit this form config and add the site key in the Captcha section.', 'staticform-app' ),
                esc_html( $provider_label )
            ) . '</p>';
        }

        // Captcha widget (v3 and score-based Enterprise keys are invisible, so no widget div is needed)
        if ( $captcha_active && $captcha_div_class !== '' ) {
            echo '<div class="sf-field">';
            echo '<div class="' . esc_attr( $captcha_div_class ) . '" data-sitekey="' . esc_attr( $captcha_site_key ) . '"></div>';
            echo '</div>';
        }

        if ( $btn_width ) {
            echo '<div style="display:flex;justify-content:' . esc_attr( $justify ) . '">';
            echo '<button type="submit" class="sf-submit" style="width:' . esc_attr( $btn_width ) . '">' . esc_html( $submit_label ?: 'Submit' ) . '</button>';
            echo '</div>';
        } elseif ( $btn_full ) {
            echo '<button type="submit" class="sf-submit sf-submit--full">' . esc_html( $submit_label ?: 'Submit' ) . '</button>';
        } else {
            echo '<div style="display:flex;justify-content:' . esc_attr( $justify ) . '">';
            echo '<button type="submit" class="sf-submit">' . esc_html( $submit_label ?: 'Submit' ) . '</button>';
            echo '</div>';
        }
        echo '</form>';

        // Success behaviour
        $allowed_styles  = [ 'replace', 'button', 'banner' ];
        $success_style   = in_array( $options['successStyle'] ?? 'button', $allowed_styles, true ) ? ( $options['successStyle'] ?? 'button' ) : 'button';
        $success_message = sanitize_text_field( $options['successMessage']    ?? 'Thank you! Your message has been sent.' );
        $success_btn_txt = sanitize_text_field( $options['successButtonText'] ?? '✓' );
        $success_dur     = max( 0, (int) ( $options['successDuration'] ?? 3 ) );

        if ( $success_style === 'replace' || $success_style === 'banner' ) {
            echo '<div id="' . esc_attr( $html_id . '-success' ) . '" class="sf-form-success" data-sf-success style="display:none">';
            echo esc_html( $success_message );
            echo '</div>';
        }

        echo '</div>';

        wp_enqueue_style( 'staticform-public' );
        wp_enqueue_script( 'staticform-js', 'https://staticform.app/scripts/staticform.js', [], STATICFORM_VERSION, [ 'strategy' => 'defer', 'in_footer' => true ] );

        // Each render binds its own form and success panel.
        // Appended to the deferred staticform-js handle; each form on the page adds its own attach call.
        $attach_config = [
            'endpoint' => $endpoint,
            'success'  => [
                'type'       => $success_style,
                'message'    => $success_message,
                'buttonText' => $success_btn_txt,
                'duration'   => (int) $success_dur,
            ],
            'loading'  => $loading_text ? [ 'buttonText' => $loading_text ] : new stdClass(),
        ];
        if ( $captcha_active ) {
            $attach_config['captcha'] = [ 'type' => $captcha_js_type, 'siteKey' => $captcha_site_key ];
            if ( $score_key ) {
                $attach_config['captcha']['action'] = 'submit';
            }
        }
        $inline_js = 'document.addEventListener("DOMContentLoaded",function(){'
            . 'if(typeof StaticForm==="undefined")return;'
            . 'var form=document.getElementById(' . wp_json_encode( $html_id ) . ');'
            . 'if(!form)return;'
            . 'StaticForm.attach(form,' . wp_json_encode( $attach_config ) . ');'
            . '});';
        wp_add_inline_script( 'staticform-js', $inline_js );

        return ob_get_clean();
    }

    // ── Captcha helpers ──────────────────────────────────────────────

    public static function normalize_captcha_type_static( $raw ) {
        if ( is_numeric( $raw ) ) return in_array( (int) $raw, range( 0, 5 ), true ) ? (int) $raw : 0;
        $map = [ 'none' => 0, 'recaptcha' => 1, 'recaptchav2' => 1, 'hcaptcha' => 2, 'turnstile' => 3, 'recaptchav3' => 4, 'recaptchaenterprise' => 5 ];
        return $map[ strtolower( (string) $raw ) ] ?? 0;
    }

    public static function normalize_captcha_key_type_static( $captcha_type, $raw ) {
        if ( 4 === (int) $captcha_type ) return 'Score';
        if ( 5 !== (int) $captcha_type ) return 'Challenge';
        return is_string( $raw ) && 0 === strcasecmp( $raw, 'Challenge' ) ? 'Challenge' : 'Score';
    }

    // ── Colour helper ────────────────────────────────────────────────

    private function darken_hex( $hex, $factor = 0.85 ) {
        $hex = ltrim( $hex, '#' );
        if ( strlen( $hex ) !== 6 ) {
            return '#' . $hex;
        }
        $r = max( 0, (int) floor( hexdec( substr( $hex, 0, 2 ) ) * $factor ) );
        $g = max( 0, (int) floor( hexdec( substr( $hex, 2, 2 ) ) * $factor ) );
        $b = max( 0, (int) floor( hexdec( substr( $hex, 4, 2 ) ) * $factor ) );
        return '#' . str_pad( dechex( $r ), 2, '0', STR_PAD_LEFT )
                   . str_pad( dechex( $g ), 2, '0', STR_PAD_LEFT )
                   . str_pad( dechex( $b ), 2, '0', STR_PAD_LEFT );
    }

    // ── Single field renderer ────────────────────────────────────────

    private function render_field_from_attrs( $field, $form_id ) {
        $ui_type     = $field['uiType']      ?? 'text';
        $name        = $field['name']        ?? '';
        $label       = $field['label']       ?? ucwords( str_replace( '_', ' ', $name ) );
        $placeholder = $field['placeholder'] ?? '';
        $help        = $field['helpText']    ?? '';
        $required    = ! empty( $field['required'] );
        $options_raw = $field['options']     ?? '';

        // Validation attributes
        $min_val    = trim( $field['minVal']    ?? '' );
        $max_val    = trim( $field['maxVal']    ?? '' );
        $step       = trim( $field['step']      ?? '' );
        $min_length = trim( $field['minLength'] ?? '' );
        $max_length = trim( $field['maxLength'] ?? '' );
        $pattern    = trim( $field['pattern']   ?? '' );
        $multiple   = ! empty( $field['multiple'] );
        $accept     = trim( $field['accept']    ?? '' );

        $num_attrs  = ( $min_val    !== '' ? ' min="'       . esc_attr( $min_val )    . '"' : '' )
                    . ( $max_val    !== '' ? ' max="'       . esc_attr( $max_val )    . '"' : '' )
                    . ( $step       !== '' ? ' step="'      . esc_attr( $step )       . '"' : '' );
        $text_attrs = ( $min_length !== '' ? ' minlength="' . esc_attr( $min_length ) . '"' : '' )
                    . ( $max_length !== '' ? ' maxlength="' . esc_attr( $max_length ) . '"' : '' )
                    . ( $pattern    !== '' ? ' pattern="'   . esc_attr( $pattern )    . '"' : '' );
        $file_attrs = ( $multiple ? ' multiple' : '' )
                    . ( $accept !== '' ? ' accept="' . esc_attr( $accept ) . '"' : '' );

        if ( empty( $name ) ) {
            return '';
        }

        $req_attr  = $required ? ' required' : '';
        $req_label = $required ? '<span class="sf-required" aria-hidden="true"> *</span>' : '';
        $field_id  = esc_attr( $form_id . '-' . $name );

        ob_start();
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped

        if ( $ui_type === 'checkbox' ) {
            ?>
<div class="sf-field sf-field--checkbox">
    <label class="sf-checkbox-label">
        <input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="true"<?php echo $req_attr; ?>>
        <?php echo esc_html( $label ); ?><?php echo $req_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </label>
    <?php if ( $help ) : ?><p class="sf-help"><?php echo esc_html( $help ); ?></p><?php endif; ?>
    <p data-sf-error="<?php echo esc_attr( $name ); ?>"></p>
</div>
            <?php
        } else {
            ?>
<div class="sf-field">
    <label class="sf-label" for="<?php echo $field_id; ?>"><?php echo esc_html( $label ); ?><?php echo $req_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
    <?php if ( $ui_type === 'textarea' ) : ?>
    <textarea id="<?php echo $field_id; ?>" name="<?php echo esc_attr( $name ); ?>" class="sf-input" placeholder="<?php echo esc_attr( $placeholder ); ?>"<?php echo $req_attr . $text_attrs; ?> rows="4"></textarea>
    <?php elseif ( $ui_type === 'select' ) :
        $options = array_filter( array_map( 'trim', explode( "\n", $options_raw ) ) );
    ?>
    <select id="<?php echo $field_id; ?>" name="<?php echo esc_attr( $name ); ?>" class="sf-input"<?php echo $req_attr; ?>>
        <option value="" disabled selected><?php esc_html_e( 'Select', 'staticform-app' ); ?></option>
        <?php foreach ( $options as $opt ) : ?>
        <option value="<?php echo esc_attr( $opt ); ?>"><?php echo esc_html( $opt ); ?></option>
        <?php endforeach; ?>
    </select>
    <?php elseif ( $ui_type === 'file' ) : ?>
    <input type="file" id="<?php echo $field_id; ?>" name="<?php echo esc_attr( $name ); ?>" class="sf-input"<?php echo $req_attr . $file_attrs; ?>>
    <?php elseif ( $ui_type === 'number' ) : ?>
    <input type="number" id="<?php echo $field_id; ?>" name="<?php echo esc_attr( $name ); ?>" class="sf-input" placeholder="<?php echo esc_attr( $placeholder ); ?>"<?php echo $req_attr . $num_attrs; ?>>
    <?php elseif ( $ui_type === 'email' ) : ?>
    <input type="email" id="<?php echo $field_id; ?>" name="<?php echo esc_attr( $name ); ?>" class="sf-input" placeholder="<?php echo esc_attr( $placeholder ); ?>"<?php echo $req_attr . $text_attrs; ?>>
    <?php elseif ( $ui_type === 'date' ) : ?>
    <input type="date" id="<?php echo $field_id; ?>" name="<?php echo esc_attr( $name ); ?>" class="sf-input"<?php echo $req_attr; ?>>
    <?php elseif ( $ui_type === 'datetime' ) : ?>
    <input type="datetime-local" id="<?php echo $field_id; ?>" name="<?php echo esc_attr( $name ); ?>" class="sf-input"<?php echo $req_attr; ?>>
    <?php else : ?>
    <input type="text" id="<?php echo $field_id; ?>" name="<?php echo esc_attr( $name ); ?>" class="sf-input" placeholder="<?php echo esc_attr( $placeholder ); ?>"<?php echo $req_attr . $text_attrs; ?>>
    <?php endif; ?>
    <?php if ( $help ) : ?><p class="sf-help"><?php echo esc_html( $help ); ?></p><?php endif; ?>
    <p data-sf-error="<?php echo esc_attr( $name ); ?>"></p>
</div>
            <?php
        }

        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
        return ob_get_clean();
    }
}
