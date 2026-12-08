<?php
/**
 * N2H Nice to Have module.
 *
 * @package N2hWpPlugins
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'ZOUINC_NICE_TO_HAVE_LOADED' ) ) {
	return;
}

define( 'ZOUINC_NICE_TO_HAVE_LOADED', true );

add_action( 'admin_init', 'zouinc_nice_to_have_register_setting' );
add_action( 'admin_menu', 'zouinc_nice_to_have_register_settings_page' );
add_action( 'admin_enqueue_scripts', 'zouinc_nice_to_have_enqueue_settings_assets' );
add_action( 'admin_notices', 'zouinc_nice_to_have_render_legacy_plugin_notices' );

/**
 * Get module ids without evaluating translated admin labels.
 *
 * @return array<int, string>
 */
function zouinc_nice_to_have_get_module_ids() {
	return array(
		'n2h-current-version',
		'n2h-media-new-window',
		'n2h-category-order-keeper',
		'n2h-category-single-selector',
		'n2h-category-parent-lock',
		'n2h-primary-category',
	);
}

/**
 * Get the registry of modules managed by the suite.
 *
 * @return array<string, array<string, string>>
 */
function zouinc_nice_to_have_get_module_registry() {
	return array(
		'n2h-current-version'            => array(
			'label'             => 'N2H Current Version',
			'description'       => __( 'Shows the installed WordPress version above the admin update link.', 'n2h-nice-to-have' ),
			'legacy_plugins'    => array(
				'n2h-current-version/n2h-current-version.php',
			),
		),
		'n2h-media-new-window'         => array(
			'label'             => 'N2H Media New Window',
			'description'       => __( 'Opens the "Media" menu in a new window.', 'n2h-nice-to-have' ),
			'legacy_plugins'    => array(
				'n2h-media-new-window/n2h-media-new-window.php',
				'media-new-window/media-new-window.php',
			),
		),
		'n2h-category-order-keeper'    => array(
			'label'             => 'N2H Category Order Keeper',
			'description'       => __( 'Keeps selected categories from jumping to the top of the category list on the post editor.', 'n2h-nice-to-have' ),
			'legacy_plugins'    => array(
				'n2h-category-order-keeper/n2h-category-order-keeper.php',
				'category-order-keeper/category-order-keeper.php',
			),
		),
		'n2h-category-single-selector' => array(
			'label'             => 'N2H Category Single Selector',
			'description'       => __( 'Limits category selection on the post editor to a single category.', 'n2h-nice-to-have' ),
			'legacy_plugins'    => array(
				'n2h-category-single-selector/n2h-category-single-selector.php',
				'category-single-selector/category-single-selector.php',
			),
		),
		'n2h-category-parent-lock'     => array(
			'label'             => 'N2H Category Parent Lock',
			'description'       => __( 'Prevents selecting a parent category and its descendant categories at the same time. Sibling categories can still be selected together.', 'n2h-nice-to-have' ),
			'legacy_plugins'    => array(
				'n2h-category-parent-lock/n2h-category-parent-lock.php',
				'category-parent-lock/category-parent-lock.php',
			),
		),
		'n2h-primary-category'         => array(
			'label'             => 'N2H Primary Category',
			// translators: %category% is a literal WordPress permalink structure tag, not a placeholder; keep it unchanged.
			'description'       => __( 'Selects a primary category per post and reflects it in Breadcrumb NavXT breadcrumbs and the %category% permalink. Requires the Breadcrumb NavXT plugin.', 'n2h-nice-to-have' ),
			'legacy_plugins'    => array(
				'n2h-primary-category/n2h-primary-category.php',
				'primary-category/primary-category.php',
			),
		),
	);
}

/**
 * Get the module ids that must stay off while Category Single Selector is
 * enabled, since only one category can ever be selected in that mode.
 *
 * Category Order Keeper is not included here: it only changes the display
 * order of the category checklist and does not conflict with a single
 * selectable category, so it can stay on alongside Category Single Selector.
 *
 * @return array<int, string>
 */
function zouinc_nice_to_have_get_single_selector_locked_module_ids() {
	return array( 'n2h-category-parent-lock', 'n2h-primary-category' );
}

/**
 * Get the normalized, fully-keyed option values.
 *
 * @return array<string, bool>
 */
function zouinc_nice_to_have_get_options() {
	return zouinc_nice_to_have_sanitize_options( get_option( 'zouinc_nice_to_have_options', array() ) );
}

/**
 * Register the zouinc_nice_to_have_options setting.
 */
function zouinc_nice_to_have_register_setting() {
	$defaults = array_fill_keys( zouinc_nice_to_have_get_module_ids(), false );

	register_setting(
		'zouinc_nice_to_have_options_group',
		'zouinc_nice_to_have_options',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'zouinc_nice_to_have_sanitize_options',
			'default'           => $defaults,
		)
	);
}

/**
 * Sanitize the submitted options.
 *
 * @param mixed $input Raw submitted value.
 * @return array<string, bool>
 */
function zouinc_nice_to_have_sanitize_options( $input ) {
	$sanitized = array();
	$input     = is_array( $input ) ? $input : array();

	foreach ( zouinc_nice_to_have_get_module_ids() as $module_id ) {
		$sanitized[ $module_id ] = ! empty( $input[ $module_id ] );
	}

	if ( $sanitized['n2h-category-single-selector'] ) {
		foreach ( zouinc_nice_to_have_get_single_selector_locked_module_ids() as $locked_module_id ) {
			$sanitized[ $locked_module_id ] = false;
		}
	}

	return $sanitized;
}

/**
 * Add a settings link to the plugin's row on the Plugins screen.
 *
 * @param array<int, string> $links Existing action links.
 * @return array<int, string>
 */
function zouinc_nice_to_have_add_settings_link( $links ) {
	$settings_link = '<a href="' . esc_url( admin_url( 'options-general.php?page=zouinc-nice-to-have' ) ) . '">' . esc_html__( 'Settings', 'n2h-nice-to-have' ) . '</a>';
	array_unshift( $links, $settings_link );

	return $links;
}

/**
 * Register the settings page under the Settings menu.
 */
function zouinc_nice_to_have_register_settings_page() {
	add_options_page(
		'N2H Nice to Have',
		'N2H Nice to Have',
		'manage_options',
		'zouinc-nice-to-have',
		'zouinc_nice_to_have_render_settings_page'
	);
}

/**
 * Enqueue JavaScript used by the plugin settings page.
 *
 * @param string $hook_suffix Current admin page.
 */
function zouinc_nice_to_have_enqueue_settings_assets( $hook_suffix ) {
	if ( 'settings_page_zouinc-nice-to-have' !== $hook_suffix ) {
		return;
	}

	wp_register_script( 'zouinc-nice-to-have-settings', false, array(), '1.1.4', true );
	wp_enqueue_script( 'zouinc-nice-to-have-settings' );
	wp_add_inline_script(
		'zouinc-nice-to-have-settings',
		'window.zouincNiceToHaveData = ' . wp_json_encode(
			array(
				'lockedIds' => zouinc_nice_to_have_get_single_selector_locked_module_ids(),
			)
		) . ';',
		'before'
	);
	wp_add_inline_script( 'zouinc-nice-to-have-settings', zouinc_nice_to_have_get_settings_script() );
}

/**
 * Get the settings-page dependency script.
 *
 * @return string
 */
function zouinc_nice_to_have_get_settings_script() {
	return <<<'JS'
(function () {
	'use strict';

	var config    = window.zouincNiceToHaveData || {};
	var lockedIds = Array.isArray(config.lockedIds) ? config.lockedIds : [];
	var trigger   = document.getElementById('n2h-nice-to-have-n2h-category-single-selector');

	if (!trigger) {
		return;
	}

	function applyLockState() {
		var locked = trigger.checked;

		lockedIds.forEach(function (moduleId) {
			var input = document.getElementById('n2h-nice-to-have-' + moduleId);
			var note  = document.getElementById('n2h-nice-to-have-locked-note-' + moduleId);

			if (input) {
				input.disabled = locked;

				if (locked) {
					input.checked = false;
				}
			}

			if (note) {
				note.style.display = locked ? 'block' : 'none';
			}
		});
	}

	trigger.addEventListener('change', applyLockState);
}());
JS;
}

/**
 * Render the settings page.
 */
function zouinc_nice_to_have_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$options    = zouinc_nice_to_have_get_options();
	$registry   = zouinc_nice_to_have_get_module_registry();
	$locked_ids = zouinc_nice_to_have_get_single_selector_locked_module_ids();
	?>
	<div class="wrap">
		<h1>N2H Nice to Have</h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'zouinc_nice_to_have_options_group' ); ?>
			<table class="form-table" role="presentation">
				<?php foreach ( $registry as $module_id => $module ) : ?>
					<?php $is_locked = in_array( $module_id, $locked_ids, true ); ?>
					<tr>
						<th scope="row">
							<label for="n2h-nice-to-have-<?php echo esc_attr( $module_id ); ?>"><?php echo esc_html( $module['label'] ); ?></label>
						</th>
						<td>
							<label>
								<input
									type="checkbox"
									id="n2h-nice-to-have-<?php echo esc_attr( $module_id ); ?>"
									name="zouinc_nice_to_have_options[<?php echo esc_attr( $module_id ); ?>]"
									value="1"
									<?php checked( $options[ $module_id ] ); ?>
									<?php disabled( $is_locked && $options['n2h-category-single-selector'] ); ?>
								/>
								<?php echo esc_html( $module['description'] ); ?>
								<?php if ( $is_locked ) : ?>
									<span class="n2h-nice-to-have-locked-note" id="n2h-nice-to-have-locked-note-<?php echo esc_attr( $module_id ); ?>" style="display:<?php echo $options['n2h-category-single-selector'] ? 'block' : 'none'; ?>;">
										<br />
										<span style="color:#d63638;"><?php esc_html_e( 'Not available while N2H Category Single Selector is enabled.', 'n2h-nice-to-have' ); ?></span>
									</span>
								<?php endif; ?>
							</label>
						</td>
					</tr>
					<?php if ( 'n2h-media-new-window' === $module_id ) : ?>
						<tr>
							<td colspan="2"><hr /></td>
						</tr>
					<?php endif; ?>
				<?php endforeach; ?>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

/**
 * Resolve the file path for a module, preferring a bundled dist copy.
 *
 * @param string $plugin_dir Directory of the requesting plugin entry file.
 * @param string $module_id  Module id.
 * @return string Module file path, or an empty string if it cannot be found.
 */
function zouinc_nice_to_have_get_module_file_path( $plugin_dir, $module_id ) {
	$local = $plugin_dir . '/modules/' . $module_id . '/module.php';

	if ( file_exists( $local ) ) {
		return $local;
	}

	$fallback = dirname( $plugin_dir, 2 ) . '/modules/' . $module_id . '/module.php';

	return file_exists( $fallback ) ? $fallback : '';
}

/**
 * Warn the admin when a legacy individual plugin is still active.
 */
function zouinc_nice_to_have_render_legacy_plugin_notices() {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$options   = zouinc_nice_to_have_get_options();
	$registry  = zouinc_nice_to_have_get_module_registry();
	$conflicts = array();

	foreach ( $registry as $module_id => $module ) {
		if ( empty( $options[ $module_id ] ) ) {
			continue;
		}

		foreach ( $module['legacy_plugins'] as $legacy_plugin ) {
			if ( is_plugin_active( $legacy_plugin ) ) {
				$conflicts[] = $module['label'];
				break;
			}
		}
	}

	if ( empty( $conflicts ) ) {
		return;
	}
	?>
	<div class="notice notice-warning">
		<p>
			<?php
			printf(
				/* translators: %s: comma-separated list of features enabled both in N2H Nice to Have and legacy individual plugins. */
				esc_html__( 'The following features are also active as legacy individual plugins: %s. Please deactivate the legacy plugins to avoid conflicts.', 'n2h-nice-to-have' ),
				esc_html( implode( ', ', $conflicts ) )
			);
			?>
		</p>
	</div>
	<?php
}
