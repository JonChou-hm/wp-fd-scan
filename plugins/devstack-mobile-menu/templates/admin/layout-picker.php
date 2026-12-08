<?php
/**
 * Template: Admin Layout Picker
 *
 * @var string                                 $active_layout Active layout slug.
 * @var array<string, array<string, string>>   $layouts       All available layouts.
 *
 * @package DSMobileMenu
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-scoped variables, not globals.

if ( ! function_exists( 'dsmm_get_layout_preview_svg' ) ) {
	/**
	 * Output an SVG preview illustration for the given layout.
	 *
	 * @param string $slug Layout slug.
	 * @return string SVG markup.
	 */
	function dsmm_get_layout_preview_svg( string $slug ): string {
		$previews = array(
			'minimal'       => '<svg viewBox="0 0 200 48" xmlns="http://www.w3.org/2000/svg" class="dsmm-layout-preview-svg"><rect width="200" height="48" fill="rgba(255,255,255,0.15)" rx="0"/><g fill="rgba(255,255,255,0.9)" font-family="sans-serif"><rect x="20" y="10" width="20" height="20" rx="4" opacity="0.8"/><rect x="90" y="10" width="20" height="20" rx="4" opacity="0.5"/><rect x="160" y="10" width="20" height="20" rx="4" opacity="0.5"/><rect x="20" y="34" width="20" height="3" rx="1.5" opacity="0.6"/><rect x="90" y="34" width="20" height="3" rx="1.5" opacity="0.3"/><rect x="160" y="34" width="20" height="3" rx="1.5" opacity="0.3"/></g><rect x="14" y="44" width="32" height="2" rx="1" fill="rgba(255,255,255,0.95)"/></svg>',
			'modern'        => '<svg viewBox="0 0 200 56" xmlns="http://www.w3.org/2000/svg" class="dsmm-layout-preview-svg"><rect width="200" height="56" fill="rgba(255,255,255,0.18)" rx="12"/><g fill="rgba(255,255,255,0.9)"><rect x="18" y="12" width="22" height="22" rx="5" opacity="0.9"/><rect x="89" y="12" width="22" height="22" rx="5" opacity="0.45"/><rect x="160" y="12" width="22" height="22" rx="5" opacity="0.45"/><rect x="18" y="38" width="22" height="3" rx="1.5" opacity="0.6"/><rect x="89" y="38" width="22" height="3" rx="1.5" opacity="0.25"/><rect x="160" y="38" width="22" height="3" rx="1.5" opacity="0.25"/></g><rect x="16" y="50" width="26" height="3" rx="1.5" fill="rgba(255,255,255,0.95)"/></svg>',
			'glassmorphism' => '<svg viewBox="0 0 200 56" xmlns="http://www.w3.org/2000/svg" class="dsmm-layout-preview-svg"><rect width="200" height="56" fill="rgba(255,255,255,0.08)" rx="0"/><rect width="200" height="56" fill="url(#glass-grad)" rx="0"/><defs><linearGradient id="glass-grad" x1="0" y1="0" x2="0" y2="56"><stop stop-color="rgba(255,255,255,0.25)"/><stop offset="1" stop-color="rgba(255,255,255,0.05)"/></linearGradient></defs><g fill="rgba(255,255,255,0.85)"><circle cx="29" cy="22" r="11" opacity="0.8"/><circle cx="100" cy="22" r="11" opacity="0.4"/><circle cx="171" cy="22" r="11" opacity="0.4"/></g><rect x="0" y="0" width="200" height="1" fill="rgba(255,255,255,0.4)"/></svg>',
			'floating'      => '<svg viewBox="0 0 200 72" xmlns="http://www.w3.org/2000/svg" class="dsmm-layout-preview-svg"><rect x="10" y="12" width="180" height="48" fill="rgba(255,255,255,0.18)" rx="24"/><g fill="rgba(255,255,255,0.9)"><rect x="28" y="26" width="20" height="20" rx="4" opacity="0.85"/><rect x="90" y="26" width="20" height="20" rx="4" opacity="0.4"/><rect x="152" y="26" width="20" height="20" rx="4" opacity="0.4"/></g></svg>',
			'center-fab'    => '<svg viewBox="0 0 200 72" xmlns="http://www.w3.org/2000/svg" class="dsmm-layout-preview-svg"><rect x="0" y="24" width="200" height="48" fill="rgba(255,255,255,0.18)" rx="0"/><g fill="rgba(255,255,255,0.85)"><rect x="15" y="36" width="20" height="20" rx="4" opacity="0.7"/><rect x="50" y="36" width="20" height="20" rx="4" opacity="0.7"/><rect x="115" y="36" width="20" height="20" rx="4" opacity="0.7"/><rect x="150" y="36" width="20" height="20" rx="4" opacity="0.7"/></g><circle cx="100" cy="24" r="22" fill="rgba(255,255,255,0.95)"/><text x="100" y="30" text-anchor="middle" font-size="16" fill="#4F46E5" font-weight="700">+</text></svg>',
			'premium-app'   => '<svg viewBox="0 0 200 56" xmlns="http://www.w3.org/2000/svg" class="dsmm-layout-preview-svg"><rect width="200" height="56" fill="rgba(255,255,255,0.15)" rx="0"/><g fill="rgba(255,255,255,0.9)"><rect x="15" y="10" width="20" height="20" rx="5" opacity="0.9"/><rect x="75" y="10" width="20" height="20" rx="5" opacity="0.4"/><rect x="135" y="10" width="20" height="20" rx="5" opacity="0.4"/><rect x="15" y="34" width="20" height="3" rx="1.5"/><rect x="75" y="34" width="20" height="3" rx="1.5" opacity="0.25"/></g><rect x="10" y="6" width="30" height="40" rx="6" fill="rgba(255,255,255,0.12)"/><rect x="12" y="50" width="26" height="3" rx="1.5" fill="rgba(255,255,255,0.95)"/></svg>',
		);

		return $previews[ $slug ] ?? '';
	}
}
?>
<div class="dsmm-wrap">

	<div class="dsmm-header">
		<div class="dsmm-header__brand">
			<h1 class="dsmm-header__title"><?php esc_html_e( 'Layouts', 'devstack-mobile-menu' ); ?></h1>
			<p class="dsmm-header__subtitle"><?php esc_html_e( 'Choose a layout preset. Your colour and style settings apply to all layouts.', 'devstack-mobile-menu' ); ?></p>
		</div>
	</div>

	<div class="dsmm-layout-grid">
		<?php foreach ( $layouts as $slug => $layout ) :
			$is_active = $slug === $active_layout;
			?>
			<div class="dsmm-layout-card <?php echo $is_active ? 'dsmm-layout-card--active' : ''; ?>"
				data-layout="<?php echo esc_attr( $slug ); ?>"
				role="button"
				tabindex="0"
				aria-pressed="<?php echo $is_active ? 'true' : 'false'; ?>"
				aria-label="<?php
					/* translators: %s: layout name */
					printf( esc_attr__( 'Select %s layout', 'devstack-mobile-menu' ), esc_attr( $layout['label'] ) );
				?>"
			>
				<!-- Preview -->
				<div class="dsmm-layout-card__preview" style="background:<?php echo esc_attr( $layout['gradient'] ); ?>;">
					<?php echo dsmm_get_layout_preview_svg( $slug ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built internally. ?>
				</div>

				<!-- Info -->
				<div class="dsmm-layout-card__body">
					<div class="dsmm-layout-card__title-row">
						<span class="dsmm-layout-card__title"><?php echo esc_html( $layout['label'] ); ?></span>
						<?php if ( ! empty( $layout['badge'] ) ) : ?>
							<span class="dsmm-layout-card__badge"><?php echo esc_html( $layout['badge'] ); ?></span>
						<?php endif; ?>
					</div>
					<p class="dsmm-layout-card__desc"><?php echo esc_html( $layout['description'] ); ?></p>
				</div>

				<!-- Select button -->
				<div class="dsmm-layout-card__footer">
					<?php if ( $is_active ) : ?>
						<span class="dsmm-layout-card__active-label">
							<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
							<?php esc_html_e( 'Active', 'devstack-mobile-menu' ); ?>
						</span>
					<?php else : ?>
						<button type="button"
							class="dsmm-btn dsmm-btn--outline dsmm-btn--sm dsmm-select-layout"
							data-layout="<?php echo esc_attr( $slug ); ?>"
						>
							<?php esc_html_e( 'Activate', 'devstack-mobile-menu' ); ?>
						</button>
					<?php endif; ?>
					<span class="dsmm-save-status" aria-live="polite"></span>
				</div>
			</div>
		<?php endforeach; ?>
	</div>

</div><!-- .dsmm-wrap -->

