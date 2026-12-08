<?php
/**
 * Chat container template (minimal v1).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

$kinedio_atts             = isset( $kinedio_atts ) && is_array( $kinedio_atts ) ? $kinedio_atts : array();
$kinedio_position         = isset( $kinedio_atts['position'] ) ? (string) $kinedio_atts['position'] : 'inline';
$kinedio_title            = isset( $kinedio_atts['title'] ) ? (string) $kinedio_atts['title'] : '';
$kinedio_title_fullscreen = isset( $kinedio_atts['title_fullscreen'] ) ? (string) $kinedio_atts['title_fullscreen'] : '';
$kinedio_show_title       = ! empty( $kinedio_atts['show_title'] );
$kinedio_title_heading    = isset( $kinedio_atts['title_heading'] ) ? max( 1, min( 6, absint( $kinedio_atts['title_heading'] ) ) ) : 3;
$kinedio_button_text      = isset( $kinedio_atts['button_text'] ) ? (string) $kinedio_atts['button_text'] : '';
$kinedio_welcome_message  = isset( $kinedio_atts['welcome_message'] ) ? (string) $kinedio_atts['welcome_message'] : '';
$kinedio_placeholder      = isset( $kinedio_atts['placeholder'] ) ? (string) $kinedio_atts['placeholder'] : '';
$kinedio_title_tag        = 'h' . $kinedio_title_heading;
?>
<?php if ( 'inline' === $kinedio_position && $kinedio_show_title ) : ?>
<section class="kinedio-chat-wrap">
	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tag name is constrained to h1–h6.
	echo '<' . $kinedio_title_tag . ' class="kinedio-chat__inline-title">' . esc_html( $kinedio_title ) . '</' . $kinedio_title_tag . '>';
	?>
<?php endif; ?>
<div class="kinedio-chat kinedio-chat--<?php echo esc_attr( $kinedio_position ); ?>" data-kinedio-root data-position="<?php echo esc_attr( $kinedio_position ); ?>" data-title="<?php echo esc_attr( $kinedio_title ); ?>" data-title-fullscreen="<?php echo esc_attr( $kinedio_title_fullscreen ); ?>" data-welcome-message="<?php echo esc_attr( $kinedio_welcome_message ); ?>">
	<?php if ( 'inline' === $kinedio_position ) : ?>
		<div class="kinedio-chat__toolbar">
			<button type="button" class="kinedio-chat__expand-btn" data-kinedio-expand aria-expanded="false" aria-label="<?php echo esc_attr__( 'Expand chat to fullscreen', 'kinedio-personal-shopper' ); ?>">
				<span class="kinedio-chat__expand-open" aria-hidden="true">&#x2922;</span>
				<span class="kinedio-chat__expand-close" aria-hidden="true">&#x2921;</span>
			</button>
		</div>
	<?php endif; ?>
	<div class="kinedio-chat__messages" data-kinedio-messages aria-live="polite"></div>
	<form class="kinedio-chat__form" data-kinedio-form><label class="kinedio-chat__input-label"><span class="kinedio-visually-hidden screen-reader-text"><?php esc_html_e( 'Message', 'kinedio-personal-shopper' ); ?></span><span class="kinedio-chat__input-wrap"><input type="text" name="message" data-kinedio-input autocomplete="off" placeholder="<?php echo esc_attr( $kinedio_placeholder ? $kinedio_placeholder : __( 'Write a message…', 'kinedio-personal-shopper' ) ); ?>"/><button type="button" class="kinedio-chat__voice-btn" data-kinedio-voice hidden aria-pressed="false" aria-label="<?php echo esc_attr__( 'Dictate message', 'kinedio-personal-shopper' ); ?>"><?php // Icon: "mic" from Feather Icons (https://feathericons.com/), licensed under MIT. ?><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg></button></span></label><span class="kinedio-visually-hidden" data-kinedio-voice-status role="status" aria-live="polite"></span><button type="submit"><?php echo esc_html( $kinedio_button_text ? $kinedio_button_text : __( 'Send', 'kinedio-personal-shopper' ) ); ?></button></form>
</div>
<?php if ( 'inline' === $kinedio_position && $kinedio_show_title ) : ?>
</section>
<?php endif; ?>
