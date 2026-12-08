<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template renderer outputs trusted plugin admin HTML.
echo VounceAI_Template::render( 'title' );
?>

<?php if ( $authorization === 'success' && $is_authorized ) : ?>

	<div class="updated">
		<p>
			<?php
			esc_html_e(
				'Authorized with Vounce AI and WordPress domain successfully enabled.',
				'vounce-ai'
			);
			?>
		</p>
	</div>

<?php elseif ( $authorization === 'success' ) : ?>

	<div class="updated">
		<p>
			<?php
			esc_html_e(
				'Successfully authorized with Vounce AI.',
				'vounce-ai'
			);
			?>
		</p>
	</div>

<?php elseif ( $authorization === 'failure' ) : ?>

	<div class="error">
		<p>
			<?php
			esc_html_e(
				'Sorry, there was an error authorizing with Vounce AI. Please try again.',
				'vounce-ai'
			);
			?>
		</p>
	</div>

<?php elseif ( $authorization === 'unlinked' ) : ?>

	<div class="updated">
		<p>
			<?php
			esc_html_e(
				'Domain has been unlinked successfully.',
				'vounce-ai'
			);
			?>
		</p>
	</div>

<?php endif; ?>

<?php
// Only show error if they've never authorized.
if ( $show_warning ) :
?>

	<div class="error">
		<p>
			<?php
			esc_html_e(
				'We identified a configuration issue with this Vounce AI Pages plugin and your WordPress configuration. Please',
				'vounce-ai'
			);
			?>

			<a
				href="<?php echo esc_url( admin_url( 'admin.php?page=' . VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_DIAGNOSTICS ) ); ?>"
			>
				<?php
				esc_html_e(
					'click here',
					'vounce-ai'
				);
				?>
			</a>

			<?php
			esc_html_e(
				'for more details.',
				'vounce-ai'
			);
			?>
		</p>
	</div>

<?php endif; ?>