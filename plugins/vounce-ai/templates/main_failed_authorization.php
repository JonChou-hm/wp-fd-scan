<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="error">
	<p>
		<?php
			printf(
				wp_kses(
					/* translators: %s: domain name */
					__(
						'It looks like %s has not been added as a WordPress domain in your Vounce AI account.',
						'vounce-ai'
				),
				array(
					'strong' => array(),
				)
			),
			'<strong>' . esc_html( $domain ) . '</strong>'
		);
		?>
	</p>
</div>

<form
	method="get"
	action="<?php echo esc_url( 'https://app.vounceai.com/add_wordpress_domain' ); ?>"
	target="_blank"
>
	<input
		type="hidden"
		name="domain_name"
		value="<?php echo esc_attr( $domain ); ?>"
	/>

	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress core function outputs safe HTML.
	echo wp_kses( get_submit_button(
		esc_html__(
			'Add My Domain in Vounce AI',
			'vounce-ai'
		),
		'primary',
		null,
		true,
		array(
			'id'      => 'add-domain',
			'onclick' => 'swap_primary_buttons("add-domain", "set-vounceai-domains");',
		)
	), VounceAI_Util::admin_button_kses_allowed_html() );
	?>
</form>

<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template renderer outputs trusted plugin admin HTML.
echo VounceAI_Template::render(
	'authorize_button',
	array(
		'text' => esc_html__(
			'Update WordPress Enabled Domains',
			'vounce-ai'
		),

		'domain' => esc_attr( $domain ),

		'wrap_in_p' => false,

		'is_primary' => false,

		'outer_text' => esc_html__(
			'After adding your domain in Vounce AI, come back here and',
			'vounce-ai'
		) . ' ',
	)
);
?>
