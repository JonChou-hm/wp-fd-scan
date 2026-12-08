<?php
/**
 * Lightweight floating launcher markup (lazy-load mode).
 *
 * The main chat script hydrates this button into the full floating panel on first open.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

$kinedio_open_label = isset( $kinedio_open_label ) ? (string) $kinedio_open_label : __( 'Open chat', 'kinedio-personal-shopper' );
?>
<div class="kinedio-floating-portal" data-kinedio-floating-portal>
	<button type="button" class="kinedio-chat__launcher" data-kinedio-lazy-launcher aria-expanded="false" aria-label="<?php echo esc_attr( $kinedio_open_label ); ?>">
		<span class="kinedio-chat__launcher-icon" aria-hidden="true">
			<?php // Icon: "message-circle" from Feather Icons (https://feathericons.com/), licensed under MIT. ?>
			<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
				<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>
			</svg>
		</span>
	</button>
</div>
