<?php
/**
 * Dashboard and script configuration.
 *
 * @package GuidedTasks
 */

namespace VexMedia\GuidedTasks;

defined( 'ABSPATH' ) || exit;

/** Point administrators with an older commercial add-on to its compatible update. */
function pro_upgrade_notice() {
	if ( defined( 'VGTP_VERSION' ) && version_compare( VGTP_VERSION, '1.8.5', '<' ) && current_user_can( 'update_plugins' ) ) {
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Update Clientleaf Guided Tasks Pro to 1.8.5 or later to use its features with this version of Lite. Your guides and licence are preserved.', 'guided-tasks' ) . '</p></div>';
	}
}

/**
 * Register the client library in the admin menu.
 *
 * @return void
 */
function menu() {
	add_menu_page( __( 'My Guides', 'guided-tasks' ), __( 'My Guides', 'guided-tasks' ), 'read', 'guided-tasks', __NAMESPACE__ . '\library_page', 'dashicons-welcome-learn-more', 58 );
}
/**
 * Render the React mount for the guide library.
 *
 * @return void
 */
function library_page() {
	do_action( 'guided_tasks_library_header' );
	echo '<div class="wrap vgt-app" id="vgt-app"><p role="status">' . esc_html__( 'Opening My Guides…', 'guided-tasks' ) . '</p></div>';
}

/** Register the site's curated guide shortcuts on the native dashboard. */
function dashboard_setup() {
	if ( current_user_can( 'read' ) ) {
		wp_add_dashboard_widget( 'guided-tasks-pins', __( 'Pinned guides', 'guided-tasks' ), __NAMESPACE__ . '\pinned_widget', null, null, 'side', 'high' );
	}
}

/** Render published pins visible to this account. */
function pinned_widget() {
	$cards   = library( false, '', true );
	$run     = run_state();
	$manager = current_user_can( 'manage_options' );
	?>
	<div class="vgt-pin-body" data-vgt-private>
		<?php if ( $cards ) : ?>
			<ul class="vgt-pins">
				<?php
				foreach ( $cards as $card ) :
					$resume = $run && (int) $run['guide'] === $card['id'] && 'completed' !== $run['status'];
					/* translators: %s is the number of guide steps. */
					$steps = sprintf( _n( '%s step', '%s steps', $card['count'], 'guided-tasks' ), number_format_i18n( $card['count'] ) );
					?>
					<li>
						<button type="button" class="vgt-pin" data-guide="<?php echo esc_attr( (string) $card['id'] ); ?>">
							<span class="vgt-pin-icon dashicons dashicons-controls-play" aria-hidden="true"></span>
							<span class="vgt-pin-label">
								<strong><?php echo esc_html( $card['title'] ); ?></strong>
								<small><?php echo esc_html( implode( ' · ', array_filter( array( $resume ? __( 'Resume guide', 'guided-tasks' ) : $card['category'], $steps ) ) ) ); ?></small>
							</span>
							<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span>
						</button>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<div class="vgt-pin-empty">
				<span class="vgt-pin-icon dashicons dashicons-sticky" aria-hidden="true"></span>
				<div>
					<strong><?php esc_html_e( 'No pinned guides yet', 'guided-tasks' ); ?></strong>
					<p><?php echo esc_html( $manager ? __( 'Pin a published guide in My Guides to show it here.', 'guided-tasks' ) : __( 'Open the library to see the guides available to you.', 'guided-tasks' ) ); ?></p>
				</div>
			</div>
		<?php endif; ?>
		<div class="vgt-pin-actions">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=guided-tasks' ) ); ?>"><span class="dashicons dashicons-book-alt" aria-hidden="true"></span><?php esc_html_e( 'All guides', 'guided-tasks' ); ?></a>
			<?php if ( $manager ) : ?>
				<button type="button" class="vgt-pin-record hide-if-no-js"><span class="dashicons dashicons-marker" aria-hidden="true"></span><?php esc_html_e( 'Record a guide', 'guided-tasks' ); ?></button>
			<?php endif; ?>
		</div>
		<p role="status"></p>
	</div>
	<?php
}

/**
 * Resolve the current WordPress screen to a portable key.
 *
 * @return string
 */
function context() {
	$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $s ) {
		return '';
	}
	$key = 'dashboard' === $s->base ? 'dashboard' : '';
	if ( in_array( $s->post_type, array( 'post', 'page' ), true ) ) {
		if ( 'post' === $s->base ) {
			$key = $s->post_type . ( 'add' === $s->action ? '-new' : '-edit' );
		} elseif ( 'edit' === $s->base ) {
			$key = $s->post_type . '-list';
		}
	}
	if ( 'upload' === $s->base ) {
		$key = 'media';
	} elseif ( 'media' === $s->base ) {
		$key = 'upload';
	} elseif ( in_array( $s->base, array( 'edit-tags', 'term' ), true ) && in_array( $s->taxonomy, array( 'category', 'post_tag' ), true ) ) {
		$key = $s->taxonomy;
	}
	return apply_filters( 'guided_tasks_screen_context', $key, $s );
}

/**
 * Offer recording in the native toolbar on supported administration screens.
 *
 * @param \WP_Admin_Bar $bar WordPress toolbar.
 */
function recorder_toolbar( $bar ) {
	if ( is_network_admin() || is_user_admin() || ! current_user_can( 'read' ) ) {
		return;
	}
	$bar->add_node(
		array(
			'id'    => 'guided-tasks-guides',
			'title' => '<span class="ab-icon dashicons dashicons-book-alt" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Guides', 'guided-tasks' ) . '</span>',
			'href'  => admin_url( 'admin.php?page=guided-tasks' ),
		)
	);
}

/**
 * Return an HTTPS link supplied by the publisher, or an empty string.
 *
 * @param mixed $url Publisher destination.
 * @return string
 */
function commercial_url( $url ) {
	return is_string( $url ) && 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && wp_parse_url( $url, PHP_URL_HOST ) ? esc_url_raw( $url, array( 'https' ) ) : '';
}

/**
 * Let registered integrations depend on older Lite handle names. WordPress
 * resolves the canonical dependency without registering a short global handle.
 *
 * @param \WP_Dependencies $assets WordPress scripts or styles.
 * @param string[]         $suffixes Known Lite dependency names.
 */
function update_adapter_dependencies( $assets, $suffixes ) {
	foreach ( $assets->registered as $asset ) {
		foreach ( $asset->deps as $index => $dependency ) {
			if ( str_starts_with( $dependency, 'vgt-' ) && ! isset( $assets->registered[ $dependency ] ) && in_array( substr( $dependency, 4 ), $suffixes, true ) ) {
				$asset->deps[ $index ] = 'guided-tasks-' . substr( $dependency, 4 );
			}
		}
	}
}

/** Administrator destinations for comparing editions and installing the Pro add-on. */
function upgrade_links() {
	$purchase = apply_filters( 'guided_tasks_pro_purchase_url', defined( 'GUIDED_TASKS_PRO_PURCHASE_URL' ) ? GUIDED_TASKS_PRO_PURCHASE_URL : ( defined( 'VGT_PRO_PURCHASE_URL' ) ? VGT_PRO_PURCHASE_URL : '' ) );
	$portal   = apply_filters( 'guided_tasks_pro_account_url', defined( 'GUIDED_TASKS_PRO_ACCOUNT_URL' ) ? GUIDED_TASKS_PRO_ACCOUNT_URL : ( defined( 'VGT_PRO_ACCOUNT_URL' ) ? VGT_PRO_ACCOUNT_URL : '' ) );
	$links    = array(
		'purchase' => commercial_url( $purchase ),
		'portal'   => commercial_url( $portal ),
	);
	if ( file_exists( WP_PLUGIN_DIR . '/clientleaf-guided-tasks-pro/guided-tasks-pro.php' ) || file_exists( WP_PLUGIN_DIR . '/guided-tasks-pro/guided-tasks-pro.php' ) ) {
		if ( current_user_can( 'activate_plugins' ) ) {
			$links['plugins'] = self_admin_url( 'plugins.php' );
		}
	} else {
		if ( '' === $links['purchase'] && current_user_can( 'manage_options' ) ) {
			$links['plans'] = add_query_arg( '_wpnonce', wp_create_nonce( 'guided_tasks_pro_plans' ), admin_url( 'admin-post.php?action=guided_tasks_pro_plans' ) );
		}
		if ( current_user_can( 'install_plugins' ) && current_user_can( 'upload_plugins' ) ) {
			$links['upload'] = network_admin_url( 'plugin-install.php?tab=upload' );
		}
	}
	return $links;
}

/**
 * Load the dashboard runtime and approved destinations.
 *
 * @return void
 */
function assets() {
	if ( ! current_user_can( 'read' ) || is_network_admin() || is_user_admin() ) {
		return;
	}
	$url     = plugin_dir_url( GUIDED_TASKS_FILE ) . 'assets/';
	$front   = ! is_admin() && ! doing_action( 'elementor/editor/after_enqueue_scripts' );
	$library = ! $front && function_exists( 'get_current_screen' ) && 'toplevel_page_guided-tasks' === get_current_screen()?->id;
	$all     = array();
	foreach ( screens() as $key => $definition ) {
		list( $label, $path, $cap ) = $definition;
		if ( current_user_can( $cap ) ) {
			$all[ $key ] = array(
				'label' => $label,
				'url'   => admin_url( $path ),
			) + ( $definition[3] ?? array() );
		}
	}
	$context = context();
	$editor  = '';
	if ( $front && is_singular() ) {
		$id = get_queried_object_id();
		if ( current_user_can( 'edit_post', $id ) && isset( $all[ get_post_type( $id ) . '-edit' ] ) ) {
			$context = get_post_type( $id ) . '-edit';
			$editor  = get_edit_post_link( $id, 'raw' );
		}
	} elseif ( $front && is_home() && isset( $all['post-list'] ) ) {
		$context = 'post-list';
		$editor  = $all['post-list']['url'];
	} elseif ( $front && is_post_type_archive() ) {
		$archive = get_queried_object();
		if ( $archive instanceof \WP_Post_Type && isset( $all[ $archive->name . '-list' ] ) ) {
			$context = $archive->name . '-list';
			$editor  = $all[ $context ]['url'];
		}
	}
	if ( $front ) {
		$public_screen = apply_filters( 'guided_tasks_public_screen', $context );
		if ( is_string( $public_screen ) && isset( $all[ $public_screen ] ) && $public_screen !== $context ) {
			$context = $public_screen;
			$editor  = $all[ $context ]['url'];
		}
	}
	// Other admin screens retain the normal toolbar link to My Guides.
	if ( ! $library && ( ! $context || ! isset( $all[ $context ] ) ) ) {
		return;
	}
	wp_enqueue_style( 'guided-tasks-ui', $url . 'ui.css', array( 'dashicons' ), GUIDED_TASKS_VERSION );
	if ( $library ) {
		wp_enqueue_style( 'guided-tasks-library', $url . 'library.css', array( 'guided-tasks-ui' ), GUIDED_TASKS_VERSION );
	} elseif ( ! $front && 'dashboard' === $context ) {
		wp_enqueue_style( 'guided-tasks-dashboard', $url . 'dashboard.css', array( 'guided-tasks-ui' ), GUIDED_TASKS_VERSION );
	}
	do_action( 'guided_tasks_enqueue_ui', $library );
	if ( has_action( 'guided_tasks_enqueue_ui' ) ) {
		update_adapter_dependencies( wp_styles(), array( 'ui' ) );
	}
	// On a recording page the first field can become usable before footer scripts load.
	$footer = $front || ! $context || ! current_user_can( 'manage_options' );
	wp_enqueue_script( 'guided-tasks-api', $url . 'api.js', array(), GUIDED_TASKS_VERSION, $footer );
	wp_localize_script(
		'guided-tasks-api',
		'guidedTasksConfig',
		array(
			'root'          => esc_url_raw( rest_url( 'guided-tasks/v1/' ) ),
			'nonce'         => wp_create_nonce( 'wp_rest' ),
			'account'       => substr( wp_hash( home_url() . '|' . get_current_blog_id() . '|' . get_current_user_id() ), 0, 20 ),
			'scope'         => get_current_blog_id() . '-' . get_current_user_id() . '-' . substr( wp_hash( wp_get_session_token() ), 0, 10 ),
			'library'       => admin_url( 'admin.php?page=guided-tasks' ),
			'manager'       => current_user_can( 'manage_options' ),
			'edition'       => current_user_can( 'manage_options' ) ? ( did_action( 'guided_tasks_pro_ready' ) ? 'Pro' : 'Lite' ) : '',
			'upgrade'       => $library && current_user_can( 'manage_options' ) ? upgrade_links() : null,
			'object'        => absint( apply_filters( 'guided_tasks_document_id', 0 ) ),
			'context'       => $context,
			'front'         => $front,
			'editor'        => $editor,
			'screens'       => $all,
			'outcomes'      => outcomes(),
			'labels'        => labels(),
			'controlLabels' => apply_filters( 'guided_tasks_control_labels', array(), $context, ! $front ),
			'days'          => retention(),
			'erase'         => (bool) get_option( 'guided_tasks_delete', false ),
			'writing'       => current_user_can( 'manage_options' ) && apply_filters( 'guided_tasks_writing_available', false ),
			'brandLogo'     => apply_filters( 'guided_tasks_brand_image', '' ),
			'brand'         => apply_filters( 'guided_tasks_brand', 'Clientleaf Guided Tasks' ),
			'caps'          => array_values( array_filter( array( 'publish_posts', 'edit_pages', 'upload_files', 'manage_options', 'manage_categories', 'edit_posts', 'publish_pages' ), 'current_user_can' ) ),
		)
	);
	wp_enqueue_script( 'guided-tasks-controls', $url . 'controls.js', array( 'guided-tasks-api' ), GUIDED_TASKS_VERSION, true );
	wp_enqueue_script( 'guided-tasks-launcher', $url . 'launcher.js', array( 'guided-tasks-controls' ), GUIDED_TASKS_VERSION, true );
	if ( $front && ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_enqueue_script( 'guided-tasks-targets', $url . 'targets.js', array( 'guided-tasks-api' ), GUIDED_TASKS_VERSION, $footer );
	wp_enqueue_script( 'guided-tasks-cues', $url . 'cues.js', array( 'guided-tasks-api' ), GUIDED_TASKS_VERSION, true );
	wp_enqueue_script( 'guided-tasks-panel', $url . 'panel.js', array( 'guided-tasks-controls' ), GUIDED_TASKS_VERSION, true );
	if ( ! $front ) {
		do_action( 'guided_tasks_enqueue_adapters', $library );
	}
	if ( has_action( 'guided_tasks_enqueue_adapters' ) || has_action( 'guided_tasks_enqueue_ui' ) ) {
		update_adapter_dependencies( wp_scripts(), array( 'api', 'targets', 'panel', 'cues', 'runtime', 'studio', 'library', 'controls', 'launcher', 'automatic', 'workflow' ) );
	}
	wp_enqueue_script( 'guided-tasks-workflow', $url . 'workflow.js', array(), GUIDED_TASKS_VERSION, true );
	wp_enqueue_script( 'guided-tasks-automatic', $url . 'automatic.js', array( 'guided-tasks-targets' ), GUIDED_TASKS_VERSION, $footer );
	wp_enqueue_script( 'guided-tasks-runtime', $url . 'runtime.js', array( 'guided-tasks-automatic', 'guided-tasks-panel', 'guided-tasks-workflow' ), GUIDED_TASKS_VERSION, true );
	if ( $library ) {
		wp_enqueue_script( 'guided-tasks-studio', $url . 'studio.js', array( 'wp-element', 'wp-components', 'guided-tasks-runtime' ), GUIDED_TASKS_VERSION, true );
		wp_enqueue_style( 'wp-components' );
		wp_enqueue_script( 'guided-tasks-library', $url . 'library.js', array( 'guided-tasks-studio' ), GUIDED_TASKS_VERSION, true );
	}
}
