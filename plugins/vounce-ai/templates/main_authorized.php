<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<h2 class="ub-published-pages-heading">
	<?php esc_html_e( 'Published Pages', 'vounce-ai' ); ?>
</h2>

<div
	style="background:#fff; border:1px solid #ccd0d4; padding:15px; margin-bottom:20px; border-radius:4px; box-shadow:0 1px 1px rgba(0,0,0,.04);"
>
	<h3 style="margin-top:0;">
		<?php
		esc_html_e(
			'Managing Your Projects',
			'vounce-ai'
		);
		?>
	</h3>

	<p>
		<?php
		esc_html_e(
			'All projects associated with your Vounce Folder Key are listed below. Any project created in this folder in the Vounce AI dashboard will automatically appear here and be accessible on your WordPress site.',
			'vounce-ai'
		);
		?>
	</p>
</div>

<form
	method="get"
	action="<?php echo esc_url( 'https://app.vounceai.com' ); ?>"
	target="_blank"
>
	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress core function outputs safe HTML.
	echo wp_kses( get_submit_button(
		esc_html__(
			'Manage Pages In Vounce AI',
			'vounce-ai'
		),
		'primary',
		'flush-vounceai-pages',
		false,
		array(
			'style' => 'margin-top: 10px',
		)
	), VounceAI_Util::admin_button_kses_allowed_html() );
	?>
</form>

<div class="vounce-page-list">
	<?php
	$table = new VounceAI_Page_Table(
		$proxyable_url_set
	);
	?>

	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Table renderer outputs trusted admin HTML.
	$table->display();
	?>

	<p>
		<?php
		printf(
			/* translators: %s: last refresh timestamp */
			esc_html__(
				'Last refreshed %s.',
				'vounce-ai'
			),
			esc_html(
				$last_refreshed
			)
		);
		?>
	</p>

	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template renderer outputs trusted plugin admin HTML.
	echo VounceAI_Template::render(
		'authorize_button',
		array(
			'text' => esc_html__(
				'Update WordPress Enabled Domains',
				'vounce-ai'
			),

			'domain' => esc_attr(
				$domain
			),

			'wrap_in_p' => false,

			'is_primary' => false,
		)
	);
	?>
</div>
