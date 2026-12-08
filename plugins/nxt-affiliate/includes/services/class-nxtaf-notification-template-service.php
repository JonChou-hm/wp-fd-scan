<?php
/**
 * Notification template rendering helpers.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Notification_Template_Service
 */
class NXTAF_Notification_Template_Service {


	/**
	 * Render one notification template set.
	 *
	 * @param  array $definition      Event definition.
	 * @param  array $event_settings  Event-level settings.
	 * @param  array $global_settings Global email settings.
	 * @param  array $tokens          Placeholder values.
	 * @return array<string, string>
	 */
	public function render_email_content( $definition, $event_settings, $global_settings, $tokens ) {
		$definition      = is_array( $definition ) ? $definition : array();
		$event_settings  = is_array( $event_settings ) ? $event_settings : array();
		$global_settings = is_array( $global_settings ) ? $global_settings : array();
		$tokens          = $this->normalize_tokens( $tokens );

		$subject    = $this->replace_tokens( isset( $event_settings['subject_template'] ) ? $event_settings['subject_template'] : '', $tokens );
		$heading    = $this->replace_tokens( isset( $event_settings['heading_template'] ) ? $event_settings['heading_template'] : '', $tokens );
		$body       = $this->replace_tokens( isset( $event_settings['body_template'] ) ? $event_settings['body_template'] : '', $tokens );
		$additional = $this->replace_tokens( isset( $event_settings['additional_content'] ) ? $event_settings['additional_content'] : '', $tokens );
		$html       = $this->build_email_html( $heading, $body, $additional, $global_settings );
		$text       = $this->build_email_text( $heading, $body, $additional, $global_settings );

		return array(
			'subject'      => sanitize_text_field( $subject ),
			'heading'      => sanitize_text_field( $heading ),
			'body'         => $body,
			'additional'   => $additional,
			'content_type' => isset( $global_settings['content_type'] ) ? sanitize_text_field( (string) $global_settings['content_type'] ) : ( isset( $definition['content_type'] ) ? sanitize_text_field( (string) $definition['content_type'] ) : 'text/html' ),
			'message_html' => $html,
			'message_text' => $text,
		);
	}

	/**
	 * Replace tokens in a template string.
	 *
	 * @param  string $template Template string.
	 * @param  array  $tokens   Placeholder values.
	 * @return string
	 */
	public function replace_tokens( $template, $tokens ) {
		$template     = is_scalar( $template ) ? (string) $template : '';
		$replacements = array();

		foreach ( $this->normalize_tokens( $tokens ) as $token_key => $token_value ) {
			$replacements[ '{' . $token_key . '}' ] = $token_value;
		}

		return strtr( $template, $replacements );
	}

	/**
	 * Build the final HTML email wrapper.
	 *
	 * @param  string $heading         Heading text.
	 * @param  string $body            Body template content.
	 * @param  string $additional      Additional content.
	 * @param  array  $global_settings Global settings.
	 * @return string
	 */
	protected function build_email_html( $heading, $body, $additional, $global_settings ) {
		$global_settings = is_array( $global_settings ) ? $global_settings : array();
		$heading         = sanitize_text_field( (string) $heading );
		$body            = wp_kses_post( (string) $body );
		$additional      = wp_kses_post( (string) $additional );
		$logo_url        = esc_url_raw( isset( $global_settings['logo_url'] ) ? (string) $global_settings['logo_url'] : '' );
		$logo_width      = max( 40, absint( isset( $global_settings['logo_width'] ) ? $global_settings['logo_width'] : 180 ) );
		$footer_text     = wp_kses_post( (string) ( isset( $global_settings['footer_text'] ) ? $global_settings['footer_text'] : '' ) );
		$accent_color    = sanitize_hex_color( isset( $global_settings['accent_color'] ) ? $global_settings['accent_color'] : '#2271b1' );
		$bg_color        = sanitize_hex_color( isset( $global_settings['background_color'] ) ? $global_settings['background_color'] : '#f6f7f7' );
		$body_bg_color   = sanitize_hex_color( isset( $global_settings['body_background_color'] ) ? $global_settings['body_background_color'] : '#ffffff' );
		$text_color      = sanitize_hex_color( isset( $global_settings['text_color'] ) ? $global_settings['text_color'] : '#1d2327' );
		$header_align    = $this->get_header_alignment( isset( $global_settings['header_alignment'] ) ? $global_settings['header_alignment'] : 'left' );
		$font_family     = $this->get_font_family_stack( isset( $global_settings['font_family'] ) ? $global_settings['font_family'] : 'helvetica' );

		ob_start();
		?>
		<!doctype html>
		<html>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>" />
			<title><?php echo esc_html( $heading ); ?></title>
		</head>
		<body style="margin:0;padding:24px;background:<?php echo esc_attr( $bg_color ? $bg_color : '#f6f7f7' ); ?>;color:<?php echo esc_attr( $text_color ? $text_color : '#1d2327' ); ?>;font-family:<?php echo esc_attr( $font_family ); ?>;">
			<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;">
				<tr>
					<td align="center">
						<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;border-collapse:collapse;background:<?php echo esc_attr( $body_bg_color ? $body_bg_color : '#ffffff' ); ?>;border-radius:12px;overflow:hidden;">
							<tr>
								<td style="padding:24px 24px 12px 24px;border-top:4px solid <?php echo esc_attr( $accent_color ? $accent_color : '#2271b1' ); ?>;text-align:<?php echo esc_attr( $header_align ); ?>;">
									<?php if ( '' !== $logo_url ) : ?>
										<p style="margin:0 0 16px 0;">
											<img src="<?php echo esc_url( $logo_url ); ?>" alt="" style="width:<?php echo esc_attr( (string) $logo_width ); ?>px;max-width:100%;height:auto;" />
										</p>
									<?php endif; ?>
									<h1 style="margin:0;font-size:24px;line-height:1.3;color:<?php echo esc_attr( $text_color ? $text_color : '#1d2327' ); ?>;"><?php echo esc_html( $heading ); ?></h1>
								</td>
							</tr>
							<tr>
								<td style="padding:12px 24px 8px 24px;font-size:15px;line-height:1.6;color:<?php echo esc_attr( $text_color ? $text_color : '#1d2327' ); ?>;">
									<?php echo wp_kses_post( wpautop( $body ) ); ?>
									<?php if ( '' !== trim( wp_strip_all_tags( $additional ) ) ) : ?>
										<hr style="border:none;border-top:1px solid #dcdcde;margin:24px 0;" />
										<?php echo wp_kses_post( wpautop( $additional ) ); ?>
									<?php endif; ?>
								</td>
							</tr>
		<?php if ( '' !== trim( wp_strip_all_tags( $footer_text ) ) ) : ?>
								<tr>
									<td style="padding:16px 24px 24px 24px;font-size:13px;line-height:1.6;color:#646970;text-align:center;">
			<?php echo wp_kses_post( $this->format_footer_html( $footer_text ) ); ?>
									</td>
								</tr>
		<?php endif; ?>
						</table>
					</td>
				</tr>
			</table>
		</body>
		</html>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Build the plain-text snapshot for one rendered notification.
	 *
	 * @param  string $heading         Heading text.
	 * @param  string $body            Body text.
	 * @param  string $additional      Additional content.
	 * @param  array  $global_settings Global settings.
	 * @return string
	 */
	protected function build_email_text( $heading, $body, $additional, $global_settings ) {
		$footer_text = isset( $global_settings['footer_text'] ) ? wp_strip_all_tags( (string) $global_settings['footer_text'] ) : '';
		$parts       = array_filter(
			array(
				trim( wp_strip_all_tags( (string) $heading ) ),
				trim( wp_strip_all_tags( (string) $body ) ),
				trim( wp_strip_all_tags( (string) $additional ) ),
				trim( $footer_text ),
			)
		);

		return implode( "\n\n", $parts );
	}

	/**
	 * Format footer HTML with enforced centered paragraphs.
	 *
	 * @param  string $footer_text Footer template content.
	 * @return string
	 */
	protected function format_footer_html( $footer_text ) {
		$footer_html = wpautop( wp_kses_post( (string) $footer_text ) );

		return str_replace(
			'<p>',
			'<p style="margin:0 0 8px 0;text-align:center;">',
			$footer_html
		);
	}

	/**
	 * Normalize placeholder values into plain strings.
	 *
	 * @param  array $tokens Raw tokens.
	 * @return array<string, string>
	 */
	protected function normalize_tokens( $tokens ) {
		$tokens     = is_array( $tokens ) ? $tokens : array();
		$normalized = array();

		foreach ( $tokens as $token_key => $token_value ) {
			$token_key                = sanitize_key( (string) $token_key );
			$normalized[ $token_key ] = is_scalar( $token_value ) ? (string) $token_value : '';
		}

		return $normalized;
	}

	/**
	 * Map a stored alignment key to a safe CSS alignment value.
	 *
	 * @param  string $alignment Alignment key.
	 * @return string
	 */
	protected function get_header_alignment( $alignment ) {
		$alignment = sanitize_key( (string) $alignment );
		$options   = NXTAF_Config::get_notification_email_header_alignments();

		return isset( $options[ $alignment ] ) ? $alignment : 'left';
	}

	/**
	 * Map a stored font family key to a CSS font-family stack.
	 *
	 * @param  string $font_family Font family key.
	 * @return string
	 */
	protected function get_font_family_stack( $font_family ) {
		$font_family = sanitize_key( (string) $font_family );

		switch ( $font_family ) {
			case 'arial':
				return 'Arial, Helvetica, sans-serif';
			case 'georgia':
				return 'Georgia, "Times New Roman", serif';
			case 'verdana':
				return 'Verdana, Geneva, sans-serif';
			case 'tahoma':
				return 'Tahoma, Geneva, sans-serif';
			case 'helvetica':
			default:
				return 'Helvetica, Arial, sans-serif';
		}
	}
}
