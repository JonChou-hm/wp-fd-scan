<?php
/**
 * Import Demo: "Which features do you need?". Before a demo is imported, the
 * person chooses what else the site needs (forms, more than one language and
 * so on), and the import installs and activates the free plugin from
 * WordPress.org for each choice.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What a site can need, and the free plugin from WordPress.org for each.
 *
 * @return array[] Key => { label, description, plugin (name), slug (folder on WordPress.org) }.
 */
function academica_companion_demo_addons() {
	$addons = array(
		'forms'     => array(
			'label'       => __( 'Contact and enquiry forms', 'academica-companion' ),
			'description' => __( 'Adds a form to the demo\'s Contact page. Messages arrive by email and are kept in the dashboard.', 'academica-companion' ),
			'plugin'      => 'WPZOOM Forms',
			'slug'        => 'wpzoom-forms',
		),
		'languages' => array(
			'label'       => __( 'More than one language', 'academica-companion' ),
			'description' => __( 'Translate the site from the front end, page by page.', 'academica-companion' ),
			'plugin'      => 'TranslatePress',
			'slug'        => 'translatepress-multilingual',
		),
		'social'    => array(
			'label'       => __( 'Social icons and share buttons', 'academica-companion' ),
			'description' => __( 'Links to your social media pages as a widget or a block, and share buttons for news posts.', 'academica-companion' ),
			'plugin'      => 'Social Icons Widget & Block by WPZOOM',
			'slug'        => 'social-icons-widget-by-wpzoom',
		),
		'instagram' => array(
			'label'       => __( 'An Instagram feed', 'academica-companion' ),
			'description' => __( 'Show the latest photos from your Instagram account.', 'academica-companion' ),
			'plugin'      => 'WPZOOM Social Feed Widget & Block',
			'slug'        => 'instagram-widget-by-wpzoom',
		),
		'spam'      => array(
			'label'       => __( 'Spam protection', 'academica-companion' ),
			'description' => __( 'Stops spam in forms, comments and the log in page without a CAPTCHA.', 'academica-companion' ),
			'plugin'      => 'WPBruiser',
			'slug'        => 'goodbye-captcha',
		),
		'ai'        => array(
			'label'       => __( 'Manage the site with AI', 'academica-companion' ),
			'description' => __( 'Connect Claude or ChatGPT to the site to write and update content by asking.', 'academica-companion' ),
			'plugin'      => 'WPZOOM AI Connect',
			'slug'        => 'wpzoom-ai-connect',
		),
	);

	/**
	 * Filters what the "Which features do you need?" step of a demo import offers.
	 *
	 * @param array[] $addons Key => array( label, description, plugin, slug ).
	 */
	return (array) apply_filters( 'academica_companion_demo_addons', $addons );
}

/**
 * The choices a demo starts with: what it needs (can't be unticked) and what
 * it suggests (ticked, can be unticked): the demo's `requires` and `addons`.
 *
 * @param string $id Demo ID.
 * @return array { required: string[], suggested: string[] } Add-on keys.
 */
function academica_companion_demo_addon_defaults( $id ) {
	$demos = academica_companion_demos();
	$demo  = isset( $demos[ $id ] ) ? $demos[ $id ] : array();
	return array(
		'required'  => array_values( array_map( 'sanitize_key', isset( $demo['requires'] ) ? (array) $demo['requires'] : array() ) ),
		'suggested' => array_values( array_unique( array_merge( array( 'forms' ), array_map( 'sanitize_key', isset( $demo['addons'] ) ? (array) $demo['addons'] : array() ) ) ) ),
	);
}

/**
 * The main file of an installed plugin, or ''.
 *
 * @param string $slug Plugin folder.
 * @return string
 */
function academica_companion_plugin_file( $slug ) {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	foreach ( array_keys( get_plugins() ) as $file ) {
		if ( 0 === strpos( $file, $slug . '/' ) ) {
			return $file;
		}
	}
	return '';
}

/**
 * Whether an add-on's plugin is active.
 *
 * @param string $slug Plugin folder.
 * @return bool
 */
function academica_companion_addon_active( $slug ) {
	$file = academica_companion_plugin_file( $slug );
	return $file && is_plugin_active( $file );
}

/**
 * Whether this site lets the current user install plugins from the dashboard.
 *
 * @return bool
 */
function academica_companion_can_install_plugins() {
	if ( ! current_user_can( 'install_plugins' ) || ! current_user_can( 'activate_plugins' ) ) {
		return false;
	}
	return ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
}

/**
 * Install (from WordPress.org) and activate a plugin.
 *
 * @param string $slug Plugin folder on WordPress.org.
 * @return true|WP_Error
 */
function academica_companion_install_plugin( $slug ) {
	if ( ! academica_companion_can_install_plugins() ) {
		return new WP_Error( 'academica_companion_no_install', __( 'This site doesn\'t allow installing plugins from the dashboard.', 'academica-companion' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$file = academica_companion_plugin_file( $slug );

	if ( ! $file ) {
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';

		$api = plugins_api(
			'plugin_information',
			array(
				'slug'   => $slug,
				'fields' => array( 'sections' => false ),
			)
		);
		if ( is_wp_error( $api ) ) {
			return $api;
		}

		// Translations would be fetched after the install and print into the answer.
		remove_action( 'upgrader_process_complete', array( 'Language_Pack_Upgrader', 'async_upgrade' ), 20 );

		$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
		$result   = $upgrader->install( $api->download_link );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( true !== $result ) {
			return new WP_Error( 'academica_companion_install_failed', __( 'The plugin could not be installed.', 'academica-companion' ) );
		}
		wp_clean_plugins_cache();
		$file = academica_companion_plugin_file( $slug );
		if ( ! $file ) {
			return new WP_Error( 'academica_companion_install_failed', __( 'The plugin could not be installed.', 'academica-companion' ) );
		}
	}

	if ( is_plugin_active( $file ) ) {
		return true;
	}

	/*
	 * Buffered: a plugin that prints something while it is activated would
	 * break the answer. No redirects either: some plugins send whoever
	 * activated them to a welcome screen there and then.
	 */
	add_filter( 'wp_redirect', '__return_false', PHP_INT_MAX );
	ob_start();
	$activated = activate_plugin( $file );
	ob_end_clean();
	remove_filter( 'wp_redirect', '__return_false', PHP_INT_MAX );
	if ( is_wp_error( $activated ) ) {
		return $activated;
	}

	/*
	 * Some plugins send whoever activated them to a welcome screen on the next
	 * admin page. Here that page is this import, so those reminders are removed.
	 */
	$welcomes = (array) apply_filters( 'academica_companion_demo_addon_welcome_transients', array( 'wpzoom_ai_connect_activated' ) );
	foreach ( $welcomes as $transient ) {
		delete_transient( $transient );
	}
	return true;
}

/**
 * The icons of the add-ons' plugins, as the WordPress.org plugin directory
 * gives them (the same source as Plugins > Add New). Asked for once a week.
 *
 * @return string[] Plugin slug => icon URL.
 */
function academica_companion_demo_addon_icons() {
	$icons = get_transient( 'academica_companion_addon_icons' );
	if ( is_array( $icons ) ) {
		return $icons;
	}
	require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
	$icons = array();
	foreach ( academica_companion_demo_addons() as $addon ) {
		$info = plugins_api(
			'plugin_information',
			array(
				'slug'   => $addon['slug'],
				'fields' => array(
					'icons'    => true,
					'sections' => false,
				),
			)
		);
		if ( is_wp_error( $info ) || empty( $info->icons ) ) {
			continue;
		}
		$set = (array) $info->icons;
		foreach ( array( 'svg', '2x', '1x', 'default' ) as $size ) {
			if ( ! empty( $set[ $size ] ) ) {
				$icons[ $addon['slug'] ] = (string) $set[ $size ];
				break;
			}
		}
	}
	set_transient( 'academica_companion_addon_icons', $icons, WEEK_IN_SECONDS );
	return $icons;
}

/**
 * The icon of an add-on's plugin. The picture is only loaded when the panel
 * opens (the script sets its address), and a drawn icon stands in until it
 * arrives or when there is none.
 *
 * @param array $addon One add-on.
 * @return string HTML.
 */
function academica_companion_demo_addon_icon( $addon ) {
	$icons = academica_companion_demo_addon_icons();
	$html  = '<span class="acd-addon__icon" aria-hidden="true">' . academica_school_kit_setup_icon( 'plugin' );
	if ( ! empty( $icons[ $addon['slug'] ] ) ) {
		$html .= sprintf( '<img alt="" width="40" height="40" decoding="async" data-src="%s" hidden />', esc_url( $icons[ $addon['slug'] ] ) );
	}
	return $html . '</span>';
}

/**
 * The "Which features do you need?" panel of the Import Demo screen. Shown
 * when Import is chosen on a demo; assets/demos.js fills in the ticks.
 */
function academica_companion_demo_addons_panel() {
	$can = academica_companion_can_install_plugins();
	?>
	<div class="acd-addons" hidden>
		<h4 class="acd-addons__title" tabindex="-1"></h4>
		<fieldset class="acd-addons__fields">
			<legend><?php esc_html_e( 'Which features do you need?', 'academica-companion' ); ?></legend>
			<p class="acd-addons__intro"><?php esc_html_e( 'Each one is a free plugin, installed and switched on for you. You can add or remove them later under Plugins.', 'academica-companion' ); ?></p>
			<ul class="acd-addons__list" role="list">
				<?php foreach ( academica_companion_demo_addons() as $key => $addon ) : ?>
					<?php
					$installed = (bool) academica_companion_plugin_file( $addon['slug'] );
					$active    = academica_companion_addon_active( $addon['slug'] );
					$id        = 'acd-addon-' . $key;
					?>
					<li class="acd-addon">
						<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $key ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>-feature <?php echo esc_attr( $id ); ?>-about" data-active="<?php echo $active ? '1' : '0'; ?>" data-available="<?php echo ( $active || $installed || $can ) ? '1' : '0'; ?>" />
						<?php echo academica_companion_demo_addon_icon( $addon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts. ?>
						<span class="acd-addon__head">
							<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $addon['plugin'] ); ?></label>
							<span class="acd-addon__feature" id="<?php echo esc_attr( $id ); ?>-feature"><?php echo esc_html( $addon['label'] ); ?></span>
						</span>
						<span class="acd-addon__about" id="<?php echo esc_attr( $id ); ?>-about">
							<?php echo esc_html( $addon['description'] ); ?>
							<?php if ( $active ) : ?>
								<span class="acd-addon__plugin"><?php esc_html_e( 'Already active.', 'academica-companion' ); ?></span>
							<?php endif; ?>
							<span class="acd-addon__needed" hidden><?php esc_html_e( 'This demo needs it.', 'academica-companion' ); ?></span>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! $can ) : ?>
				<p class="acd-addons__note"><?php esc_html_e( 'This site doesn\'t let you install plugins from the dashboard, so only the ones already installed can be chosen. Ask whoever manages your site for the others.', 'academica-companion' ); ?></p>
			<?php endif; ?>
		</fieldset>
		<p class="acd-addons__actions">
			<button type="button" class="button button-primary acd-addons__go"><?php esc_html_e( 'Import demo', 'academica-companion' ); ?></button>
			<button type="button" class="button button-secondary acd-addons__cancel"><?php esc_html_e( 'Cancel', 'academica-companion' ); ?></button>
		</p>
	</div>
	<?php
}

/**
 * The add-on keys sent with an import step, made safe.
 *
 * @param mixed  $chosen Keys as sent.
 * @param string $id     Demo ID.
 * @return string[]
 */
function academica_companion_demo_chosen_addons( $chosen, $id ) {
	$addons   = academica_companion_demo_addons();
	$chosen   = array_map( 'sanitize_key', is_array( $chosen ) ? $chosen : array() );
	$defaults = academica_companion_demo_addon_defaults( $id );
	$chosen   = array_merge( $defaults['required'], $chosen );
	return array_values( array_unique( array_intersect( $chosen, array_keys( $addons ) ) ) );
}

/**
 * The "plugins" step of an import: install and activate one chosen plugin
 * per request, so no request runs long. A plugin that can't be installed
 * doesn't stop the import; its name goes in the answer.
 *
 * @param string   $id     Demo ID.
 * @param string[] $chosen Add-on keys.
 * @param string[] $tried  Add-on keys already tried in earlier requests.
 * @return array { next: "plugins" or "start", tried: string[], failed: string (plugin name) or '' }.
 */
function academica_companion_demo_step_plugins( $id, $chosen, $tried ) {
	$addons = academica_companion_demo_addons();
	$tried  = array_map( 'sanitize_key', (array) $tried );
	$failed = '';

	foreach ( academica_companion_demo_chosen_addons( $chosen, $id ) as $key ) {
		if ( in_array( $key, $tried, true ) || academica_companion_addon_active( $addons[ $key ]['slug'] ) ) {
			continue;
		}
		$tried[] = $key;
		$answer  = array(
			'next'   => 'plugins',
			'tried'  => $tried,
			'failed' => '',
		);

		/*
		 * A plugin can end the request while it is activated (a redirect to
		 * its welcome screen, then exit). The plugin is active by then, so
		 * the answer is still sent, and the import carries on.
		 */
		$guard = static function () use ( &$answer ) {
			if ( null === $answer ) {
				return;
			}
			while ( ob_get_level() ) {
				ob_end_clean();
			}
			if ( ! headers_sent() ) {
				header_remove( 'Location' );
				status_header( 200 );
				header( 'Content-Type: application/json; charset=' . get_option( 'blog_charset' ) );
			}
			echo wp_json_encode( $answer );
		};
		register_shutdown_function( $guard );

		$result = academica_companion_install_plugin( $addons[ $key ]['slug'] );
		if ( is_wp_error( $result ) ) {
			$failed = $addons[ $key ]['plugin'];
		}
		$answer = null;
		return array(
			'next'   => 'plugins',
			'tried'  => $tried,
			'failed' => $failed,
		);
	}
	return array(
		'next'   => 'start',
		'tried'  => $tried,
		'failed' => '',
	);
}

/**
 * The demo sites show a form on their Contact page, so an exported demo has
 * one in its content. It points at a form on the demo's site, so the import
 * takes it out; academica_companion_demo_add_contact_form() then adds this site's
 * own form when "Contact and enquiry forms" was chosen.
 */
function academica_companion_demo_strip_contact_form() {
	$pages = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'any',
			'name'        => 'contact',
			'numberposts' => 1,
			'meta_key'    => ACADEMICA_COMPANION_DEMO_META, // phpcs:ignore WordPress.DB.SlowDBQuery -- one page, once per import.
		)
	);
	if ( ! $pages || false === strpos( $pages[0]->post_content, 'wp:wpzoom-forms/form-block' ) ) {
		return;
	}
	$content = preg_replace( '~\s*<!-- wp:heading -->\s*<h2[^>]*>[^<]*</h2>\s*<!-- /wp:heading -->\s*<!-- wp:wpzoom-forms/form-block [^>]*/-->~', '', $pages[0]->post_content );
	$content = preg_replace( '~\s*<!-- wp:wpzoom-forms/form-block [^>]*/-->~', '', (string) $content );
	wp_update_post(
		array(
			'ID'           => $pages[0]->ID,
			'post_content' => wp_slash( $content ),
		)
	);
}

/**
 * After an import with "Contact and enquiry forms" chosen: put a form on the
 * demo's Contact page. Uses the first form WPZOOM Forms has (it makes an
 * example form when it is first activated).
 *
 * @param bool $imported_only Only a Contact page the import made. False on a demo's own site.
 * @return bool Whether a form was added.
 */
function academica_companion_demo_add_contact_form( $imported_only = true ) {
	if ( ! post_type_exists( 'wpzf-form' ) ) {
		return false;
	}
	$forms = get_posts(
		array(
			'post_type'   => 'wpzf-form',
			'post_status' => 'publish',
			'numberposts' => 1,
			'orderby'     => 'ID',
			'order'       => 'ASC',
			'fields'      => 'ids',
		)
	);
	$pages = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'name'        => 'contact',
			'numberposts' => 1,
		) + ( $imported_only ? array( 'meta_key' => ACADEMICA_COMPANION_DEMO_META ) : array() ) // phpcs:ignore WordPress.DB.SlowDBQuery -- one page, once per import.
	);
	if ( ! $forms || ! $pages || false !== strpos( $pages[0]->post_content, 'wp:wpzoom-forms/form-block' ) ) {
		return false;
	}
	$block = "\n\n<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html__( 'Send us a message', 'academica-companion' ) . "</h2>\n<!-- /wp:heading -->\n\n<!-- wp:wpzoom-forms/form-block {\"formId\":\"" . (int) $forms[0] . "\"} /-->";
	return (bool) wp_update_post(
		array(
			'ID'           => $pages[0]->ID,
			'post_content' => wp_slash( $pages[0]->post_content . $block ),
		)
	);
}
