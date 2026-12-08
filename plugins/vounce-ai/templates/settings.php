<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if (
	isset( $_GET['settings-updated'] ) &&
	count(
		get_settings_errors(
			VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS
		)
	) === 0
) {
	// Add settings saved message with updated class.
	add_settings_error(
		VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS,
		'vounceai-pages-settings-updated',
		esc_html__(
			'Settings Saved.',
			'vounce-ai'
		),
		'updated'
	);
}
?>

<div class="wrap">

	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal template renderer outputs trusted plugin admin HTML.
	echo VounceAI_Template::render(
		'title'
	);
	?>

	<?php
	settings_errors(
		VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS
	);
	?>

	<form
		action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>"
		method="post"
	>
		<?php
		settings_fields(
			VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS
		);

		do_settings_sections(
			VounceAI_Config::VounceAI_ADMIN_PAGE_SETTINGS
		);
		?>

		<p class="submit">

			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress core function outputs safe HTML.
				echo wp_kses( get_submit_button(
					esc_html__(
						'Save Changes',
						'vounce-ai'
				),
					'primary',
					'submit',
					false
				), VounceAI_Util::admin_button_kses_allowed_html() );
			?>

			<button
				type="button"
				class="button"
				onclick="resetInputs()"
			>
				<?php
				esc_html_e(
					'Reset Defaults',
					'vounce-ai'
				);
				?>
			</button>

		</p>
	</form>

</div>
