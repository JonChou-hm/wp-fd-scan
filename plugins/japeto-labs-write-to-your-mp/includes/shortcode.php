<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wtym_shortcode_init() {
	add_shortcode( 'wtym_write_to_mp', 'wtym_render_shortcode' );
}

function wtym_render_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'slug' => '', 'id' => 0 ), $atts, 'wtym_write_to_mp' );

	$post = wtym_resolve_campaign( $atts['slug'], (int) $atts['id'] );
	if ( ! $post ) {
		if ( current_user_can( 'edit_posts' ) ) {
			return '<p>' . esc_html__( 'Write to Your MP: no matching campaign found. Check the slug or id in the shortcode.', 'japeto-labs-write-to-your-mp' ) . '</p>';
		}
		return '';
	}

	$notice = '';
	if ( current_user_can( 'edit_posts' ) ) {
		if ( 'publish' !== $post->post_status ) {
			$notice .= '<p><em>' . esc_html__( 'This campaign is not published yet, so visitors cannot see it. You are viewing a preview. Publish it to go live.', 'japeto-labs-write-to-your-mp' ) . '</em></p>';
		}
		if ( ! $atts['slug'] && ! $atts['id'] ) {
			$notice .= '<p><em>' . esc_html__( 'No campaign was specified, so the most recent one is shown. Add slug="…" to choose one.', 'japeto-labs-write-to-your-mp' ) . '</em></p>';
		}
	}

	$intro = wtym_get_meta( $post->ID, '_wtym_intro', wtym_default_intro() );

	wtym_enqueue_assets();

	ob_start();
	?>
	<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_html__ above. ?>
	<div class="wtym"
	     data-campaign-endpoint="<?php echo esc_attr( esc_url_raw( rest_url( 'wtym/v1/campaign' ) ) ); ?>"
	     data-mp-endpoint="<?php echo esc_attr( esc_url_raw( rest_url( 'wtym/v1/mp' ) ) ); ?>"
	     data-slug="<?php echo esc_attr( $post->post_name ); ?>"
	     data-id="<?php echo esc_attr( $post->ID ); ?>">

		<p class="wtym__intro"><?php echo esc_html( $intro ); ?></p>

		<div class="wtym__lookup">
			<label class="wtym__label" for="wtym-postcode-<?php echo esc_attr( $post->ID ); ?>"><?php esc_html_e( 'Your postcode', 'japeto-labs-write-to-your-mp' ); ?></label>
			<div class="wtym__row">
				<input type="text" id="wtym-postcode-<?php echo esc_attr( $post->ID ); ?>" class="wtym__input wtym__postcode"
				       autocomplete="postal-code" placeholder="<?php esc_attr_e( 'e.g. SW1A 1AA', 'japeto-labs-write-to-your-mp' ); ?>" />
				<button type="button" class="wtym__btn wtym__find"><?php esc_html_e( 'Find my MP', 'japeto-labs-write-to-your-mp' ); ?></button>
			</div>
			<p class="wtym__error" role="alert" hidden></p>
		</div>

		<div class="wtym__result" hidden>
			<div class="wtym__mp">
				<p class="wtym__mp-name"></p>
				<p class="wtym__mp-meta"></p>
				<p class="wtym__mp-email" hidden></p>
			</div>

			<div class="wtym__fields"></div>

			<label class="wtym__label" for="wtym-subject-<?php echo esc_attr( $post->ID ); ?>"><?php esc_html_e( 'Subject', 'japeto-labs-write-to-your-mp' ); ?></label>
			<input type="text" id="wtym-subject-<?php echo esc_attr( $post->ID ); ?>" class="wtym__input wtym__subject" />

			<label class="wtym__label" for="wtym-body-<?php echo esc_attr( $post->ID ); ?>"><?php esc_html_e( 'Your message', 'japeto-labs-write-to-your-mp' ); ?></label>
			<textarea id="wtym-body-<?php echo esc_attr( $post->ID ); ?>" class="wtym__textarea wtym__body" rows="14"></textarea>

			<button type="button" class="wtym__btn wtym__send" disabled><?php esc_html_e( 'Open in my email app', 'japeto-labs-write-to-your-mp' ); ?></button>
			<p class="wtym__hint"></p>
		</div>
	</div>
	<?php
	return ob_get_clean();
}
