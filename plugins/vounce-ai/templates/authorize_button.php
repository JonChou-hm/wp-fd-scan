<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<form
	method="post"
	action="<?php echo esc_url( admin_url( 'admin-post.php?action=set_vounceai_domains' ) ); ?>"
>

	<?php
	wp_nonce_field(
		'set_vounceai_domains_action',
		'set_vounceai_domains_nonce'
	);
	?>

	<input
		type="hidden"
		name="domains"
	/>

	<input
		type="hidden"
		name="user_id"
	/>

	<input
		type="hidden"
		name="domain_id"
	/>

	<input
		type="hidden"
		name="domain_uuid"
	/>

	<input
		type="hidden"
		name="client_id"
	/>

	<?php if ( isset( $outer_text ) ) : ?>

		<?php
		echo wp_kses_post(
			$outer_text
		);
		?>

	<?php endif; ?>

	<?php
	$style = isset( $outer_text )
		? 'vertical-align: baseline'
		: '';
	?>

	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress core function outputs safe HTML.
	echo wp_kses( get_submit_button(
		esc_html( $text ),
		$is_primary
			? 'primary'
			: 'secondary',
		'set-vounceai-domains',
		$wrap_in_p,
		array(
			'data-set-domains-url' => esc_url(
				admin_url(
					'admin-post.php?action=set_vounceai_domains'
				)
			),

			'data-redirect-uri' => esc_url(
				admin_url(
					'admin.php?page=' .
					VounceAI_Config::VOUNCE_AI_ADMIN_PAGE_MAIN
				)
			),

			'data-api-url' => esc_url(
				VounceAI_Config::api_url()
			),

			'data-api-client-id' => esc_attr(
				VounceAI_Config::api_client_id()
			),

			'data-wordpress-domain-name' => esc_attr(
				$domain
			),

			'style' => esc_attr(
				$style
			),
		)
	), VounceAI_Util::admin_button_kses_allowed_html() );
	?>

</form>
