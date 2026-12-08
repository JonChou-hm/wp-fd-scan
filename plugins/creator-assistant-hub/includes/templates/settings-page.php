<?php
/**
 * Settings page template.
 *
 * @package CreatorAssistantHub
 *
 * @var bool     $tos_accepted Whether TOS has been accepted.
 * @var array    $tabs         Tab definitions from get_settings_tabs().
 * @var string   $option_group Settings option group name.
 * @var string   $page         Settings page slug.
 * @var callable $render_tabs  Callback to render sections grouped by tab.
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables injected by the caller.
?>
<div class="wrap">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

	<?php
	if ( $tos_accepted ) {
		CreatorAssistantHub\Utils\Settings_Tabs::render_nav( $tabs, $page );
	}
	?>

	<form action="options.php" method="post">
		<?php
		settings_fields( $option_group );

		if ( $tos_accepted ) {
			$render_tabs( $page, $tabs );
		} else {
			do_settings_sections( $page );
		}

		submit_button( __( 'Save Settings', 'creator-assistant-hub' ) );
		?>
	</form>
</div>
