<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="ub-authorize-message">
	<?php
	esc_html_e(
		'Before you can publish your pages to WordPress, you must authorize your Vounce AI account.',
		'vounce-ai'
	);
	?>
</div>

<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template renderer outputs trusted plugin admin HTML.
echo VounceAI_Template::render(
	'authorize_button',
	array(
		'text' => esc_html__(
			'Authorize With Vounce AI',
			'vounce-ai'
		),
		'domain' => esc_attr( $domain ),
		'wrap_in_p' => true,
		'is_primary' => true,
	)
);
?>

<form
	method="get"
	action="<?php echo esc_url( 'https://vounceai.com/' ); ?>"
	target="_blank"
>
	<input
		type="hidden"
		name="utm_medium"
		value="product"
	/>

	<input
		type="hidden"
		name="utm_source"
		value="wordpress-plugin"
	/>

	<input
		type="hidden"
		name="utm_campaign"
		value="product-launch-wordpress"
	/>

	<p>
		<?php
		esc_html_e(
			'Not a Vounce AI customer?',
			'vounce-ai'
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress core function outputs safe HTML.
			echo wp_kses( get_submit_button(
				esc_html__(
					'Try Vounce AI For Free',
					'vounce-ai'
			),
				'secondary',
				null,
				false
			), VounceAI_Util::admin_button_kses_allowed_html() );
		?>
	</p>
</form>
