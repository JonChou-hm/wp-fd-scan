<?php
/**
 * Import Demo: one screen that imports a demo site, for the free demo that
 * ships here and for demos other plugins add (Academica PRO adds its own
 * through the `academica_companion_demos` filter).
 *
 * A demo is two files in one folder: content.xml (a WordPress export) and
 * demo.json (widgets, Customizer settings and the settings that hold IDs).
 * The import runs in steps, each its own request, so a slow host doesn't
 * time out: plugins, start, content, widgets, settings. Everything it
 * creates is marked, so the demo can be removed again.
 *
 * @package Academica_Companion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require ACADEMICA_SCHOOL_KIT_DIR . '/includes/demo-addons.php';

/**
 * Post and term meta key that marks what a demo import created.
 */
const ACADEMICA_COMPANION_DEMO_META = '_academica_companion_demo';

/**
 * Slug of the Import Demo screen.
 */
const ACADEMICA_COMPANION_DEMOS_PAGE = 'academica-import-demo';

/**
 * The demos.
 *
 * @return array[] Demo ID => {
 *     name:        string, the demo site's name.
 *     description: string, one sentence.
 *     preview:     string, image URL (4:3), or ''.
 *     url:         string, the live demo, or ''.
 *     group:       "free" or "pro".
 *     dir:         string, folder with content.xml and demo.json, or '' when this site doesn't have the files.
 *     addons:      string[], keys from academica_companion_demo_addons() the demo suggests (ticked, can be unticked).
 *     requires:    string[], keys from academica_companion_demo_addons() the demo needs (ticked, can't be unticked).
 * }
 */
function academica_companion_demos() {
	$images = ACADEMICA_SCHOOL_KIT_URI . '/assets/images/demos/';
	$live   = 'https://demo.wpzoom.com/';

	$demos = array(
		'college' => array(
			'name'        => 'Riverside College',
			'description' => __( 'A college or school: quick links and news, admissions, events, a people directory and a contact page.', 'academica-companion' ),
			'preview'     => $images . 'college.jpg',
			'url'         => $live . 'academica/',
			'group'       => 'free',
			'dir'         => ACADEMICA_SCHOOL_KIT_DIR . '/demos/college',
		),
	);

	// The Academica PRO demos. Without Academica PRO they are a preview and a link to the live demo; Academica PRO adds their files.
	$pro = array(
		'university'       => array( 'Kingsbridge University', __( 'A large university: course search, subjects, research news and events.', 'academica-companion' ), 'university' ),
		'magazine'         => array( 'Morland University', __( 'A university with a news-led home page, story cards and serif headlines.', 'academica-companion' ), 'magazine' ),
		'institute'        => array( 'Halden Institute', __( 'A research institute with a full-width video at the top and a light header.', 'academica-companion' ), 'institute' ),
		'sixth-form'       => array( 'Northfield College', __( 'A sixth form college: courses, open evenings, policies and a noticeboard.', 'academica-companion' ), 'college' ),
		'secondary-school' => array( 'Danube International School', __( 'A secondary school in two languages, with areas for parents and students.', 'academica-companion' ), 'school' ),
		'primary'          => array( 'Meadow Lane Primary School', __( 'A primary school: term dates, notices for parents, rounded and friendly.', 'academica-companion' ), 'primary' ),
		'adult-learning'   => array( 'Northfield Adult Learning', __( 'Adult education: evening and part-time courses by subject.', 'academica-companion' ), 'adult-learning' ),
		'authority'        => array( 'Northfield Education Authority', __( 'A council or public body: tasks first, documents and plain language.', 'academica-companion' ), 'authority' ),
		'city'             => array( 'Westmere City Council', __( 'A city or town council: services, service updates, councillors, meetings and a visitor section.', 'academica-companion' ), 'city' ),
	);
	foreach ( $pro as $id => $demo ) {
		$demos[ $id ] = array(
			'name'        => $demo[0],
			'description' => $demo[1],
			'preview'     => $images . $id . '.jpg',
			'url'         => $live . 'academica-pro-' . $demo[2] . '/',
			'group'       => 'pro',
			'dir'         => '',
		);
	}

	/**
	 * Filters the demos on the Import Demo screen. A plugin that has a demo's
	 * files sets its `dir`; the demo then gets an Import button.
	 *
	 * @param array[] $demos Demo ID => { name, description, preview, url, group, dir, addons, requires }.
	 */
	$demos = (array) apply_filters( 'academica_companion_demos', $demos );

	foreach ( $demos as $id => $demo ) {
		$demos[ $id ] = wp_parse_args(
			(array) $demo,
			array(
				'name'        => $id,
				'description' => '',
				'preview'     => '',
				'url'         => '',
				'group'       => 'free',
				'dir'         => '',
				'addons'      => array(),
				'requires'    => array(),
			)
		);
	}
	return $demos;
}

/**
 * Path of one of a demo's files, or '' when the demo has no files here.
 *
 * @param string $id   Demo ID.
 * @param string $file "content.xml" or "demo.json".
 * @return string
 */
function academica_companion_demo_file( $id, $file ) {
	$demos = academica_companion_demos();
	$path  = ! empty( $demos[ $id ]['dir'] ) ? trailingslashit( $demos[ $id ]['dir'] ) . $file : '';

	/**
	 * Filters where a demo's file is read from.
	 *
	 * @param string $path Path, or ''.
	 * @param string $id   Demo ID.
	 * @param string $file File name.
	 */
	return (string) apply_filters( 'academica_companion_demo_file', $path, $id, $file );
}

/**
 * A demo's settings (demo.json), or an empty array.
 *
 * @param string $id Demo ID.
 * @return array
 */
function academica_companion_demo_settings( $id ) {
	$file = academica_companion_demo_file( $id, 'demo.json' );
	if ( ! $file || ! is_readable( $file ) ) {
		return array();
	}
	$settings = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
	return is_array( $settings ) ? $settings : array();
}

/**
 * Whether a demo's files are here.
 *
 * @param string $id Demo ID.
 * @return bool
 */
function academica_companion_demo_available( $id ) {
	$content = academica_companion_demo_file( $id, 'content.xml' );
	return $content && is_readable( $content ) && (bool) academica_companion_demo_settings( $id );
}

/**
 * Whether this site may import a demo. The plugin that adds a demo can say
 * no here (Academica PRO does without an active licence).
 *
 * @param string $id Demo ID.
 * @return true|WP_Error
 */
function academica_companion_demo_access( $id ) {
	$demos = academica_companion_demos();
	if ( ! isset( $demos[ $id ] ) || ! academica_companion_demo_available( $id ) ) {
		return new WP_Error( 'academica_companion_no_demo', __( 'This demo\'s files are missing.', 'academica-companion' ) );
	}

	/**
	 * Filters whether a demo can be imported on this site.
	 *
	 * @param true|WP_Error $access True, or why not. The message is shown on the Import Demo screen;
	 *                              an error can carry array( 'link' => URL, 'link_text' => text ) as its data.
	 * @param string        $id     Demo ID.
	 * @param array         $demo   The demo.
	 */
	$access = apply_filters( 'academica_companion_demo_access', true, $id, $demos[ $id ] );
	return is_wp_error( $access ) ? $access : true;
}

/**
 * The demo that's imported on this site, or ''.
 *
 * @return string
 */
function academica_companion_demo_imported() {
	return (string) get_option( 'academica_companion_demo_imported', '' );
}

/**
 * Parent menu of the Import Demo screen: the Academica theme's menu, or Appearance.
 *
 * @return string
 */
function academica_companion_demos_parent() {
	return 'academica' === get_template() ? 'academica' : 'themes.php';
}

/**
 * URL of the Import Demo screen.
 *
 * @return string
 */
function academica_companion_demos_url() {
	return add_query_arg( 'page', ACADEMICA_COMPANION_DEMOS_PAGE, admin_url( 'academica' === get_template() ? 'admin.php' : 'themes.php' ) );
}

/**
 * Add the Import Demo screen.
 */
function academica_companion_demos_menu() {
	add_submenu_page(
		academica_companion_demos_parent(),
		__( 'Import Demo', 'academica-companion' ),
		__( 'Import Demo', 'academica-companion' ),
		'manage_options',
		ACADEMICA_COMPANION_DEMOS_PAGE,
		'academica_companion_demos_page'
	);
}
add_action( 'admin_menu', 'academica_companion_demos_menu', 20 );

/**
 * The Academica theme 3.1 has an Import Demo page of its own (page=academica-demo),
 * which offers Inspiro Starter Sites. With Companion active there is one Import
 * Demo: the theme's item leaves the menu, its address leads here, and this
 * screen takes its place in the menu, second after the Theme Dashboard.
 */
function academica_companion_demos_replace_theme_page() {
	global $submenu;
	if ( empty( $submenu['academica'] ) ) {
		return;
	}
	$ours = null;
	foreach ( $submenu['academica'] as $key => $item ) {
		if ( 'academica-demo' === $item[2] ) {
			unset( $submenu['academica'][ $key ] );
		} elseif ( ACADEMICA_COMPANION_DEMOS_PAGE === $item[2] ) {
			$ours = $item;
			unset( $submenu['academica'][ $key ] );
		}
	}
	$items = array_values( $submenu['academica'] );
	if ( $ours ) {
		array_splice( $items, 1, 0, array( $ours ) );
	}
	$submenu['academica'] = $items; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the menu is changed on purpose.
}
add_action( 'admin_menu', 'academica_companion_demos_replace_theme_page', 1001 );

/**
 * The theme's Import Demo address leads to this screen.
 */
function academica_companion_demos_redirect_theme_page() {
	global $pagenow;
	if ( 'admin.php' !== $pagenow || ! isset( $_GET['page'] ) || 'academica-demo' !== $_GET['page'] || 'academica' !== get_template() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads which page this is.
		return;
	}
	wp_safe_redirect( academica_companion_demos_url() );
	exit;
}
// The theme's item is out of the menu, so WordPress refuses its address before any other hook.
add_action( 'wp_admin_page_not_found', 'academica_companion_demos_redirect_theme_page' ); // WordPress 7.2+.
add_action( 'admin_page_access_denied', 'academica_companion_demos_redirect_theme_page' );

/**
 * Scripts, styles and strings for the Import Demo screen.
 *
 * @param string $hook Current admin page hook.
 */
function academica_companion_demos_assets( $hook ) {
	if ( get_plugin_page_hookname( ACADEMICA_COMPANION_DEMOS_PAGE, academica_companion_demos_parent() ) !== $hook ) {
		return;
	}
	$demos = academica_companion_demos();
	wp_enqueue_style( 'academica-companion-admin', ACADEMICA_SCHOOL_KIT_URI . '/assets/admin.css', array(), ACADEMICA_SCHOOL_KIT_VERSION . '.' . filemtime( ACADEMICA_SCHOOL_KIT_DIR . '/assets/admin.css' ) );
	wp_enqueue_style( 'academica-companion-demos', ACADEMICA_SCHOOL_KIT_URI . '/assets/demos.css', array(), ACADEMICA_SCHOOL_KIT_VERSION . '.' . filemtime( ACADEMICA_SCHOOL_KIT_DIR . '/assets/demos.css' ) );
	wp_enqueue_script( 'academica-companion-demos', ACADEMICA_SCHOOL_KIT_URI . '/assets/demos.js', array(), ACADEMICA_SCHOOL_KIT_VERSION . '.' . filemtime( ACADEMICA_SCHOOL_KIT_DIR . '/assets/demos.js' ), true );
	wp_localize_script(
		'academica-companion-demos',
		'academicaCompanionDemos',
		array(
			'url'      => rest_url( 'academica-companion/v1/demos/' ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'home'     => home_url( '/' ),
			'steps'    => array(
				'plugins'  => __( 'Installing plugins.', 'academica-companion' ),
				'start'    => __( 'Getting ready.', 'academica-companion' ),
				'content'  => __( 'Importing pages, posts and images. This can take a few minutes. Keep this page open.', 'academica-companion' ),
				'widgets'  => __( 'Adding widgets.', 'academica-companion' ),
				'settings' => __( 'Applying settings.', 'academica-companion' ),
				'remove'   => __( 'Removing the demo content.', 'academica-companion' ),
			),
			'labels'   => array(
				'plugins'  => __( 'Install plugins', 'academica-companion' ),
				'start'    => __( 'Get ready', 'academica-companion' ),
				'content'  => __( 'Import pages, posts and images', 'academica-companion' ),
				'widgets'  => __( 'Add widgets', 'academica-companion' ),
				'settings' => __( 'Apply settings', 'academica-companion' ),
				'remove'   => __( 'Remove the demo content', 'academica-companion' ),
			),
			/* translators: %s: demo name. */
			'importing' => __( 'Importing %s', 'academica-companion' ),
			/* translators: %s: demo name. */
			'removing'  => __( 'Removing %s', 'academica-companion' ),
			/* translators: 1: items imported, 2: all items. */
			'items'     => __( '%1$s of %2$s items', 'academica-companion' ),
			/* translators: 1: images imported, 2: all images. */
			'images'    => __( '%1$s of %2$s images', 'academica-companion' ),
			/* translators: %s: time, for example 1:05. */
			'elapsed'   => __( 'Time: %s', 'academica-companion' ),
			'stepDone'  => __( 'done', 'academica-companion' ),
			'stepNow'   => __( 'in progress', 'academica-companion' ),
			/* translators: %s: demo name. */
			'imported' => __( '%s is imported.', 'academica-companion' ),
			'view'     => __( 'View your site', 'academica-companion' ),
			'removed'  => __( 'The demo content is removed and your earlier settings are back.', 'academica-companion' ),
			'error'    => __( 'Something went wrong. Reload the page and try again.', 'academica-companion' ),
			/* translators: %s: demo name. */
			'choose'   => __( 'Import %s', 'academica-companion' ),
			/* translators: %s: plugin names. */
			'failed'   => __( 'Not installed: %s. Add them under Plugins > Add New, or ask whoever manages your site.', 'academica-companion' ),
			/* translators: %s: file names. */
			'missing'  => __( 'These files could not be downloaded and are missing from the content: %s. Check that your site can reach demo.wpzoom.com, then remove the demo and import it again, or add your own images in their place.', 'academica-companion' ),
			'defaults' => array_map( 'academica_companion_demo_addon_defaults', array_combine( array_keys( $demos ), array_keys( $demos ) ) ),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'academica_companion_demos_assets' );

/**
 * One demo's card.
 *
 * @param string        $id       Demo ID.
 * @param array         $demo     The demo.
 * @param string        $imported The imported demo, or ''.
 * @param bool          $unfinished Whether the imported demo's import stopped part way.
 * @param true|WP_Error $access   Whether this demo can be imported.
 */
function academica_companion_demo_card( $id, $demo, $imported, $unfinished, $access ) {
	$is_imported = $imported === $id;
	$can_import  = true === $access && ! $imported;
	?>
	<li class="acd-demo<?php echo $is_imported ? ' is-imported' : ''; ?>" data-demo="<?php echo esc_attr( $id ); ?>" data-name="<?php echo esc_attr( $demo['name'] ); ?>">
		<?php if ( $demo['preview'] ) : ?>
			<img class="acd-demo__preview" src="<?php echo esc_url( $demo['preview'] ); ?>" alt="" width="640" height="480" loading="lazy" />
		<?php endif; ?>
		<h3 class="acd-demo__name"><?php echo esc_html( $demo['name'] ); ?></h3>
		<p class="acd-demo__description"><?php echo esc_html( $demo['description'] ); ?></p>
		<p class="acd-demo__actions">
			<?php if ( $is_imported ) : ?>
				<?php if ( $unfinished && true === $access ) : ?>
					<button type="button" class="button button-primary acd-demo__import"><?php esc_html_e( 'Continue import', 'academica-companion' ); ?><span class="screen-reader-text"> <?php echo esc_html( $demo['name'] ); ?></span></button>
				<?php else : ?>
					<span class="acd-demo__state"><?php echo academica_school_kit_setup_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?> <?php esc_html_e( 'Imported', 'academica-companion' ); ?></span>
				<?php endif; ?>
				<button type="button" class="button button-secondary acd-demo__remove" aria-expanded="false"><?php esc_html_e( 'Remove', 'academica-companion' ); ?><span class="screen-reader-text"> <?php echo esc_html( $demo['name'] ); ?></span></button>
			<?php elseif ( $can_import ) : ?>
				<button type="button" class="button button-primary acd-demo__import"><?php esc_html_e( 'Import', 'academica-companion' ); ?><span class="screen-reader-text"> <?php echo esc_html( $demo['name'] ); ?></span></button>
			<?php endif; ?>
			<?php if ( $demo['url'] ) : ?>
				<a class="button button-secondary" href="<?php echo esc_url( $demo['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Preview', 'academica-companion' ); ?><span class="screen-reader-text"> <?php echo esc_html( $demo['name'] ); ?> <?php esc_html_e( '(opens in a new tab)', 'academica-companion' ); ?></span></a>
			<?php endif; ?>
		</p>
		<?php if ( $is_imported ) : ?>
			<div class="acd-demo__confirm" hidden>
				<p><?php esc_html_e( 'This deletes the pages, posts, images, menus and widgets the demo added, including any of them you have edited, and puts back the settings you had before. Content you created yourself stays.', 'academica-companion' ); ?></p>
				<p>
					<button type="button" class="button button-primary acd-demo__remove-yes"><?php esc_html_e( 'Yes, remove the demo', 'academica-companion' ); ?></button>
					<button type="button" class="button button-secondary acd-demo__remove-no"><?php esc_html_e( 'Cancel', 'academica-companion' ); ?></button>
				</p>
			</div>
		<?php endif; ?>
	</li>
	<?php
}

/**
 * The message of an access error, with its link when it has one.
 *
 * @param WP_Error $error Error.
 */
function academica_companion_demo_access_note( $error ) {
	$data = $error->get_error_data();
	?>
	<p class="acd-note">
		<?php echo academica_school_kit_setup_icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
		<span>
			<?php echo esc_html( $error->get_error_message() ); ?>
			<?php if ( is_array( $data ) && ! empty( $data['link'] ) ) : ?>
				<a href="<?php echo esc_url( $data['link'] ); ?>"><?php echo esc_html( ! empty( $data['link_text'] ) ? $data['link_text'] : __( 'Details', 'academica-companion' ) ); ?></a>
			<?php endif; ?>
		</span>
	</p>
	<?php
}

/**
 * The demos, the "Which features do you need?" panel and the status line.
 */
function academica_companion_demos_screen() {
	$demos    = academica_companion_demos();
	$imported = academica_companion_demo_imported();
	$state    = get_option( 'academica_companion_demo_import_state', array() );
	// An import that stopped part way (a closed tab, a lost connection) can be carried on.
	$unfinished = $imported && is_array( $state ) && ! empty( $state['demo'] ) && $state['demo'] === $imported;

	$groups = array(
		'free' => array(),
		'pro'  => array(),
	);
	foreach ( $demos as $id => $demo ) {
		$groups[ 'pro' === $demo['group'] ? 'pro' : 'free' ][ $id ] = $demo;
	}
	// Whether a plugin has added the files of any Academica PRO demo.
	$pro_files = (bool) array_filter( wp_list_pluck( $groups['pro'], 'dir' ) );
	?>
	<div class="acd" id="academica-demos">
		<section class="ask-panel">
			<?php if ( $unfinished && isset( $demos[ $imported ] ) ) : ?>
				<p class="acd-intro">
					<?php
					/* translators: %s: demo name. */
					printf( esc_html__( 'The import of %s didn\'t finish. Continue it, or remove what was imported.', 'academica-companion' ), '<strong>' . esc_html( $demos[ $imported ]['name'] ) . '</strong>' );
					?>
				</p>
			<?php elseif ( $imported && isset( $demos[ $imported ] ) ) : ?>
				<p class="acd-intro">
					<?php
					/* translators: %s: demo name. */
					printf( esc_html__( '%s is imported. To try another demo, remove this one first.', 'academica-companion' ), '<strong>' . esc_html( $demos[ $imported ]['name'] ) . '</strong>' );
					?>
				</p>
			<?php else : ?>
				<p class="acd-intro"><?php esc_html_e( 'A demo adds its pages, posts, images, menus and widgets to your site and applies its settings. Nothing you have is deleted, and you can remove the demo again. It works best on a new site.', 'academica-companion' ); ?></p>
				<p class="acd-intro acd-intro--small"><?php esc_html_e( 'The demo\'s images are downloaded from demo.wpzoom.com while it is imported.', 'academica-companion' ); ?></p>
			<?php endif; ?>

			<p class="acd-status" role="status" tabindex="-1"></p>

			<div class="acd-progress" hidden>
				<div class="acd-progress__head">
					<span class="acd-progress__spinner" aria-hidden="true"></span>
					<strong class="acd-progress__title"></strong>
					<span class="acd-progress__percent" aria-hidden="true"></span>
				</div>
				<div class="acd-progress__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span></span></div>
				<ol class="acd-progress__steps"></ol>
				<p class="acd-progress__detail" aria-live="polite"></p>
				<p class="acd-progress__note"><?php esc_html_e( 'Keep this page open until it finishes. Large demos can take a few minutes.', 'academica-companion' ); ?></p>
			</div>

			<?php if ( ! $imported ) : ?>
				<?php academica_companion_demo_addons_panel(); ?>
			<?php endif; ?>

			<div class="acd-groups">
				<?php if ( $groups['free'] ) : ?>
					<h2 class="acd-group__title"><?php esc_html_e( 'Free demo', 'academica-companion' ); ?></h2>
					<ul class="acd-list" role="list">
						<?php
						foreach ( $groups['free'] as $id => $demo ) {
							academica_companion_demo_card( $id, $demo, $imported, $unfinished, academica_companion_demo_access( $id ) );
						}
						?>
					</ul>
				<?php endif; ?>

				<?php if ( $groups['pro'] ) : ?>
					<div class="acd-group__head">
						<h2 class="acd-group__title"><?php esc_html_e( 'Academica PRO demos', 'academica-companion' ); ?></h2>
						<?php if ( ! $pro_files ) : ?>
							<p class="acd-group__text"><?php esc_html_e( 'These demos come with Academica PRO, a premium plugin for the Academica theme. With it, each one is a complete site you can import here.', 'academica-companion' ); ?></p>
							<p class="acd-group__text"><a class="button button-secondary" href="https://www.wpzoom.com/themes/academica-pro/" target="_blank" rel="noopener"><?php esc_html_e( 'About Academica PRO', 'academica-companion' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'academica-companion' ); ?></span></a></p>
						<?php else : ?>
							<?php
							// One message for the group when the plugin that adds them says no (for example, no active licence).
							$first = academica_companion_demo_access( (string) key( array_filter( wp_list_pluck( $groups['pro'], 'dir' ) ) ) );
							if ( is_wp_error( $first ) && ! $imported ) {
								academica_companion_demo_access_note( $first );
							}
							?>
						<?php endif; ?>
					</div>
					<ul class="acd-list" role="list">
						<?php
						foreach ( $groups['pro'] as $id => $demo ) {
							academica_companion_demo_card( $id, $demo, $imported, $unfinished, $demo['dir'] ? academica_companion_demo_access( $id ) : new WP_Error( 'academica_companion_no_demo', '' ) );
						}
						?>
					</ul>
				<?php endif; ?>
			</div>
		</section>
	</div>
	<?php
}

/**
 * The Import Demo screen.
 */
function academica_companion_demos_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// With the Academica theme: inside its dashboard, with its header, tabs and footer.
	if ( function_exists( 'academica_admin_page_header' ) && function_exists( 'academica_admin_page_footer' ) ) {
		?>
		<div class="wpz-onboard_wrapper academica-demo-page">
			<div class="academica-admin-tabs">
				<?php academica_admin_page_header( 'demo' ); ?>
				<hr class="wp-header-end" />
				<div class="wpz-onboard_content-wrapper">
					<div class="wpz-onboard_content">
						<div class="wpz-onboard_content-main ask-setup ask-setup--embedded">
							<?php
							academica_school_kit_old_setup_panel();
							academica_companion_demos_screen();
							?>
						</div>
					</div>
				</div>
			</div>
			<?php academica_admin_page_footer(); ?>
		</div>
		<?php
		return;
	}
	?>
	<div class="wrap ask-setup">
		<div class="ask-setup__header">
			<h1 class="ask-setup__title">
				<?php echo academica_companion_logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG. ?>
				<?php esc_html_e( 'Import Demo', 'academica-companion' ); ?>
			</h1>
			<span class="ask-setup__version"><?php echo esc_html( 'Companion v' . ACADEMICA_SCHOOL_KIT_VERSION ); ?></span>
		</div>
		<hr class="wp-header-end" />

		<?php
		if ( 'academica' !== get_template() ) {
			academica_school_kit_theme_note();
		}
		academica_school_kit_old_setup_panel();
		academica_companion_demos_screen();
		?>
	</div>
	<?php
}

/**
 * Load the Academica theme dashboard's styles and scripts on the Import Demo screen too.
 *
 * @param string[] $slugs Submenu page slugs.
 * @return string[]
 */
function academica_companion_demos_admin_page_slug( $slugs ) {
	$slugs[] = ACADEMICA_COMPANION_DEMOS_PAGE;
	return $slugs;
}
add_filter( 'academica_admin_page_slugs', 'academica_companion_demos_admin_page_slug' );

/**
 * REST route for the import and removal steps.
 */
function academica_companion_demos_rest_route() {
	register_rest_route(
		'academica-companion/v1',
		'/demos/(?P<id>[a-z0-9-]+)',
		array(
			'methods'             => 'POST',
			'callback'            => 'academica_companion_rest_demo_step',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' ) && current_user_can( 'import' );
			},
			'args'                => array(
				'step'   => array(
					'type'     => 'string',
					'required' => true,
					'enum'     => array( 'plugins', 'start', 'content', 'widgets', 'settings', 'remove' ),
				),
				'addons' => array(
					'type'    => 'array',
					'items'   => array( 'type' => 'string' ),
					'default' => array(),
				),
				'tried'  => array(
					'type'    => 'array',
					'items'   => array( 'type' => 'string' ),
					'default' => array(),
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'academica_companion_demos_rest_route' );

/**
 * How far the content import has got: items (pages, posts, images, menu items) and images,
 * each as done and total. The totals are counted once from the demo's content file.
 *
 * @param string $id    Demo ID.
 * @param array  $state Import state.
 * @return array { done, total, images_done, images_total }
 */
function academica_companion_demo_progress( $id, $state ) {
	if ( empty( $state['totals'] ) ) {
		$xml   = (string) @file_get_contents( academica_companion_demo_file( $id, 'content.xml' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		$total = substr_count( $xml, '<item>' );
		$imgs  = preg_match_all( '#<wp:post_type>(?:<!\[CDATA\[)?attachment(?:\]\]>)?</wp:post_type>#', $xml );
		$state['totals'] = array( (int) $total, (int) $imgs );
		update_option( 'academica_companion_demo_import_state', $state, false );
	}
	global $wpdb;
	$images_done = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a count that changes every request.
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = 'attachment'",
			ACADEMICA_COMPANION_DEMO_META
		)
	);
	$done = isset( $state['importer']['mapping']['post'] ) ? count( (array) $state['importer']['mapping']['post'] ) : 0;
	return array(
		'done'         => min( $done, $state['totals'][0] ),
		'total'        => $state['totals'][0],
		'images_done'  => min( $images_done, $state['totals'][1] ),
		'images_total' => $state['totals'][1],
	);
}

/**
 * Run one step. Answers with the next step, or none when it's done.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function academica_companion_rest_demo_step( $request ) {
	$id   = (string) $request['id'];
	$step = (string) $request['step'];

	if ( 'remove' === $step ) {
		if ( academica_companion_demo_imported() !== $id ) {
			return new WP_Error( 'academica_companion_demo_not_imported', __( 'This demo isn\'t imported.', 'academica-companion' ), array( 'status' => 409 ) );
		}
		return rest_ensure_response( array( 'next' => academica_companion_demo_remove() ? '' : 'remove' ) );
	}

	$access = academica_companion_demo_access( $id );
	if ( is_wp_error( $access ) ) {
		$access->add_data( array( 'status' => 403 ) );
		return $access;
	}

	if ( 'plugins' === $step ) {
		return rest_ensure_response( academica_companion_demo_step_plugins( $id, (array) $request['addons'], (array) $request['tried'] ) );
	}

	if ( 'start' === $step ) {
		$result = academica_companion_demo_start( $id );
	} else {
		$state = get_option( 'academica_companion_demo_import_state', array() );
		if ( ! is_array( $state ) || empty( $state['demo'] ) || $state['demo'] !== $id ) {
			return new WP_Error( 'academica_companion_demo_no_import', __( 'The import was interrupted. Reload the page and start again.', 'academica-companion' ), array( 'status' => 409 ) );
		}
		$result = call_user_func( 'academica_companion_demo_step_' . $step, $id, $state );
	}
	if ( is_wp_error( $result ) ) {
		return $result;
	}
	// The last step is done: the demo's contact form comes out, this site's own goes in when WPZOOM Forms is active.
	if ( 'settings' === $step && '' === $result ) {
		academica_companion_demo_add_samples( $id );
		academica_companion_demo_strip_contact_form();
		academica_companion_demo_add_contact_form();
		$missing = array_map( 'wp_basename', academica_companion_demo_failed_media() );
		delete_option( 'academica_companion_demo_failed_media' );
		return rest_ensure_response(
			array(
				'next'    => '',
				'missing' => $missing,
			)
		);
	}
	$answer = array( 'next' => $result );
	if ( 'content' === $step || 'start' === $step ) {
		$state = get_option( 'academica_companion_demo_import_state', array() );
		if ( is_array( $state ) && ! empty( $state['demo'] ) ) {
			$answer['progress'] = academica_companion_demo_progress( $id, $state );
		}
	}
	return rest_ensure_response( $answer );
}

/**
 * Start an import: keep a copy of the settings a demo changes. The plugin
 * that adds the demo can switch things on here that its content needs (post
 * types must exist before the content arrives, in the next request).
 *
 * @param string $id Demo ID.
 * @return string|WP_Error Next step.
 */
function academica_companion_demo_start( $id ) {
	$imported = academica_companion_demo_imported();
	if ( $imported && $imported !== $id ) {
		return new WP_Error( 'academica_companion_demo_other', __( 'Another demo is imported. Remove it first.', 'academica-companion' ), array( 'status' => 409 ) );
	}
	$settings = academica_companion_demo_settings( $id );

	if ( ! $imported ) {
		$backup = array(
			'theme_mods'       => get_theme_mods(),
			'sidebars_widgets' => get_option( 'sidebars_widgets', array() ),
			'show_on_front'    => get_option( 'show_on_front' ),
			'page_on_front'    => get_option( 'page_on_front' ),
			'page_for_posts'   => get_option( 'page_for_posts' ),
		);

		/**
		 * Filters the copy of settings kept before a demo is imported. Removing
		 * the demo puts them back (core ones here, others through
		 * the `academica_companion_demo_restore` action).
		 *
		 * @param array  $backup Settings.
		 * @param string $id     Demo ID.
		 */
		update_option( 'academica_companion_demo_backup', (array) apply_filters( 'academica_companion_demo_backup', $backup, $id ), false );
		update_option( 'academica_companion_demo_imported', $id, false );
		delete_option( 'academica_companion_demo_failed_media' );
		academica_companion_demo_delete_default_posts();
	}

	/**
	 * Fires when a demo's import starts or carries on, before its content.
	 *
	 * @param string $id       Demo ID.
	 * @param array  $settings The demo's settings (demo.json).
	 */
	do_action( 'academica_companion_demo_start', $id, $settings );

	$state = get_option( 'academica_companion_demo_import_state', array() );
	if ( ! is_array( $state ) || empty( $state['demo'] ) || $state['demo'] !== $id ) {
		update_option(
			'academica_companion_demo_import_state',
			array(
				'demo'     => $id,
				'importer' => array(),
			),
			false
		);
	}
	return 'content';
}

/**
 * Delete WordPress's "Hello world!" post and "Sample Page" before a demo goes
 * in, so they don't sit among its news and pages. Only while they are the
 * untouched samples: IDs 1 and 2 are often an owner's real first post, or a
 * Sample Page turned into their About page.
 */
function academica_companion_demo_delete_default_posts() {
	$defaults = array(
		1 => array( 'post', 'hello-world' ),
		2 => array( 'page', 'sample-page' ),
	);
	foreach ( $defaults as $post_id => $default ) {
		$post = get_post( $post_id );
		if ( $post && $default[0] === $post->post_type && $default[1] === $post->post_name && $post->post_modified_gmt === $post->post_date_gmt ) {
			wp_delete_post( $post_id, true );
		}
	}
}

/**
 * The files an import couldn't download (URLs), for the message at the end.
 *
 * @return string[]
 */
function academica_companion_demo_failed_media() {
	$failed = get_option( 'academica_companion_demo_failed_media', array() );
	return is_array( $failed ) ? array_values( array_unique( array_map( 'strval', $failed ) ) ) : array();
}

/**
 * Remember a file the import couldn't download. A later request of the same
 * import leaves it out instead of waiting for it again.
 *
 * @param WP_Error|int $post_id What the importer got instead of a post ID.
 * @param array        $data    The post as it is in the demo's file.
 */
function academica_companion_demo_note_failed_media( $post_id, $data ) {
	if ( empty( $data['post_type'] ) || 'attachment' !== $data['post_type'] || empty( $data['attachment_url'] ) ) {
		return;
	}
	$failed   = academica_companion_demo_failed_media();
	$failed[] = (string) $data['attachment_url'];
	update_option( 'academica_companion_demo_failed_media', array_values( array_unique( $failed ) ), false );
}

/**
 * Mark a post the import created.
 *
 * @param int $post_id Post ID.
 */
function academica_companion_demo_mark_post( $post_id ) {
	if ( $post_id && ! is_wp_error( $post_id ) ) {
		update_post_meta( (int) $post_id, ACADEMICA_COMPANION_DEMO_META, academica_companion_demo_imported() );
	}
}

/**
 * Mark a term the import created.
 *
 * @param int $term_id Term ID.
 */
function academica_companion_demo_mark_term( $term_id ) {
	if ( $term_id && ! is_wp_error( $term_id ) ) {
		update_term_meta( (int) $term_id, ACADEMICA_COMPANION_DEMO_META, academica_companion_demo_imported() );
	}
}

/**
 * Import the content file. After about 20 seconds it stops and asks for
 * another request, which skips what's already imported.
 *
 * @param string $id    Demo ID.
 * @param array  $state Import state.
 * @return string Next step.
 */
function academica_companion_demo_step_content( $id, $state ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/post.php';
	require_once ABSPATH . 'wp-admin/includes/comment.php';
	require_once ABSPATH . 'wp-admin/includes/taxonomy.php';
	require_once ABSPATH . 'wp-admin/includes/import.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-importer.php';
	// Another plugin may have loaded the same library already.
	if ( ! class_exists( '\AwesomeMotive\WPContentImporter2\WXRImporter' ) ) {
		require_once ACADEMICA_SCHOOL_KIT_DIR . '/lib/wp-content-importer-v2/src/WPImporterLogger.php';
		require_once ACADEMICA_SCHOOL_KIT_DIR . '/lib/wp-content-importer-v2/src/WXRImporter.php';
	}
	require_once ACADEMICA_SCHOOL_KIT_DIR . '/includes/class-academica-companion-demo-importer.php';
	require_once ACADEMICA_SCHOOL_KIT_DIR . '/includes/class-academica-companion-demo-import-logger.php';

	if ( function_exists( 'set_time_limit' ) && false === strpos( (string) ini_get( 'disable_functions' ), 'set_time_limit' ) ) {
		set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- image downloads can be slow.
	}

	$importer = new Academica_Companion_Demo_Importer(
		array(
			'fetch_attachments' => true,
			'default_author'    => get_current_user_id(),
		)
	);
	$importer->set_logger( new Academica_Companion_Demo_Import_Logger() );
	$importer->set_state( isset( $state['importer'] ) ? $state['importer'] : array() );

	$started = microtime( true );
	$login   = wp_get_current_user()->user_login;

	add_filter( 'wxr_importer.pre_process.user', '__return_false' );
	// An event's dates are filled in when the event is saved, which is before the importer adds the real ones.
	remove_action( 'save_post_academica_event', 'academica_school_kit_save_event' );

	/**
	 * Fires before a demo's content is imported, in every request of the import.
	 *
	 * @param string $id Demo ID.
	 */
	do_action( 'academica_companion_demo_import_content', $id );
	// Fires for every imported post, attachments among them.
	add_action( 'wxr_importer.processed.post', 'academica_companion_demo_mark_post' );
	add_action( 'wp_import_insert_term', 'academica_companion_demo_mark_term' );
	add_action( 'wxr_importer.process_failed.post', 'academica_companion_demo_note_failed_media', 10, 2 );
	add_filter(
		'wxr_importer.pre_process.post',
		function ( $data ) use ( $importer, $started, $state, $login ) {
			if ( empty( $data ) ) {
				return $data;
			}
			// A file that couldn't be downloaded in an earlier request: don't wait for it again.
			if ( ! empty( $data['attachment_url'] ) && in_array( (string) $data['attachment_url'], academica_companion_demo_failed_media(), true ) ) {
				return array();
			}
			/**
			 * Filters how many seconds one import request may run.
			 *
			 * @param int $seconds Seconds.
			 */
			if ( microtime( true ) - $started > apply_filters( 'academica_companion_demo_request_seconds', 20 ) ) {
				$state['importer'] = $importer->get_state();
				update_option( 'academica_companion_demo_import_state', $state, false );
				while ( ob_get_level() ) {
					ob_end_clean();
				}
				wp_send_json(
					array(
						'next'     => 'content',
						'progress' => academica_companion_demo_progress( $id, $state ),
					)
				);
			}
			$data['post_author'] = $login;
			return $data;
		},
		20
	);

	ob_start();
	$importer->import( academica_companion_demo_file( $id, 'content.xml' ) );
	ob_end_clean();

	$state['importer'] = $importer->get_state();
	update_option( 'academica_companion_demo_import_state', $state, false );
	academica_companion_demo_add_missing_terms();
	return 'widgets';
}

/**
 * The demos that get Companion's sample events and people after their import.
 *
 * @return string[] Demo IDs.
 */
function academica_companion_demo_sample_demos() {
	/**
	 * Filters which demos get the sample events and people (and Events and People
	 * in their main menu) after the import. The free demo's content file has none.
	 *
	 * @param string[] $ids Demo IDs. Default 'college'.
	 */
	return (array) apply_filters( 'academica_companion_demo_sample_demos', array( 'college' ) );
}

/**
 * Add sample events, people and their categories to a demo that has none, and Events and
 * People to its main menu. Everything is marked as the demo's, so Remove deletes it. Event
 * dates count from today, so the events are always upcoming.
 *
 * @param string $id Demo ID.
 */
function academica_companion_demo_add_samples( $id ) {
	if ( ! in_array( $id, academica_companion_demo_sample_demos(), true ) || ! post_type_exists( 'academica_event' ) || ! post_type_exists( 'academica_person' ) ) {
		return;
	}

	foreach ( academica_school_kit_demo_terms() as $taxonomy => $terms ) {
		if ( 'category' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			continue;
		}
		foreach ( $terms as $slug => $name ) {
			if ( ! term_exists( $slug, $taxonomy ) ) {
				$made = wp_insert_term( $name, $taxonomy, array( 'slug' => $slug ) );
				if ( ! is_wp_error( $made ) ) {
					academica_companion_demo_mark_term( (int) $made['term_id'] );
				}
			}
		}
	}

	$today = new DateTimeImmutable( 'today', wp_timezone() );
	foreach ( academica_school_kit_demo_events() as $event ) {
		$meta = array(
			'_academica_event_start_date' => $today->modify( '+' . (int) $event['days'] . ' days' )->format( 'Y-m-d' ),
			'_academica_event_all_day'    => empty( $event['all_day'] ) ? '' : '1',
			'_academica_event_start_time' => isset( $event['start'] ) ? $event['start'] : '',
			'_academica_event_end_time'   => isset( $event['end'] ) ? $event['end'] : '',
			'_academica_event_end_date'   => isset( $event['end_days'] ) ? $today->modify( '+' . (int) $event['end_days'] . ' days' )->format( 'Y-m-d' ) : '',
			'_academica_event_location'   => isset( $event['location'] ) ? $event['location'] : '',
			'_academica_event_url'        => isset( $event['url'] ) ? $event['url'] : '',
			'_academica_event_url_label'  => isset( $event['label'] ) ? $event['label'] : '',
		);
		$post = wp_insert_post(
			array(
				'post_type'    => 'academica_event',
				'post_status'  => 'publish',
				'post_title'   => $event['title'],
				'post_excerpt' => $event['excerpt'],
				'post_content' => academica_school_kit_p( $event['excerpt'] ) . academica_school_kit_p( __( 'Everyone is welcome. If you have any accessibility needs or questions, please contact the student information centre and we will be happy to help.', 'academica-companion' ) ),
				'meta_input'   => array_filter( $meta, 'strlen' ),
			),
			true
		);
		if ( is_wp_error( $post ) ) {
			continue;
		}
		wp_set_object_terms( $post, $event['category'], 'academica_event_category' );
		academica_school_kit_sync_event_dates( $post );
		academica_companion_demo_mark_post( $post );
	}

	$order = 0;
	foreach ( academica_school_kit_demo_staff() as $person ) {
		list( $name, $role, $department, $email, $phone, $hours ) = $person;
		$post = wp_insert_post(
			array(
				'post_type'    => 'academica_person',
				'post_status'  => 'publish',
				'post_title'   => $name,
				'menu_order'   => ++$order,
				'post_content' => academica_school_kit_p(
					sprintf(
						/* translators: 1: name, 2: role. */
						__( '%1$s is our %2$s. Feel free to get in touch by email, or drop in during office hours.', 'academica-companion' ),
						$name,
						$role
					)
				),
				'meta_input'   => array(
					'_academica_staff_role'         => $role,
					'_academica_staff_email'        => $email,
					'_academica_staff_phone'        => $phone,
					'_academica_staff_office_hours' => $hours,
				),
			),
			true
		);
		if ( is_wp_error( $post ) ) {
			continue;
		}
		wp_set_object_terms( $post, $department, 'academica_department' );
		academica_companion_demo_mark_post( $post );
	}

	// Events and People at the end of the main menu, before Contact when there is one.
	$locations = get_nav_menu_locations();
	$menu      = isset( $locations['primary'] ) ? (int) $locations['primary'] : 0;
	if ( $menu ) {
		$items   = wp_get_nav_menu_items( $menu );
		$top     = array_values( array_filter( (array) $items, function ( $item ) { return 0 === (int) $item->menu_item_parent; } ) );
		$contact = 0;
		foreach ( $top as $item ) {
			if ( 'contact' === sanitize_title( $item->title ) ) {
				$contact = (int) $item->menu_order;
			}
		}
		$position = $contact ? $contact : count( (array) $items ) + 1;
		if ( $contact ) {
			foreach ( (array) $items as $item ) {
				if ( (int) $item->menu_order >= $contact ) {
					wp_update_post( array( 'ID' => $item->ID, 'menu_order' => (int) $item->menu_order + 2 ) );
				}
			}
		}
		foreach ( array(
			array( __( 'Events', 'academica-companion' ), get_post_type_archive_link( 'academica_event' ) ),
			array( __( 'People', 'academica-companion' ), get_post_type_archive_link( 'academica_person' ) ),
		) as $link ) {
			$item = wp_update_nav_menu_item(
				$menu,
				0,
				array(
					'menu-item-title'    => $link[0],
					'menu-item-url'      => $link[1],
					'menu-item-type'     => 'custom',
					'menu-item-status'   => 'publish',
					'menu-item-position' => $position++,
				)
			);
			if ( ! is_wp_error( $item ) ) {
				academica_companion_demo_mark_post( $item );
			}
		}
	}
}

/**
 * Give imported posts the terms their content file names but doesn't define.
 *
 * A content file made with `wp export --post_type__not_in=...` has no <wp:term> list, so the
 * importer can't map a post's categories, departments, groups and so on, and leaves each one in
 * a `_wxr_import_term` field. This creates those terms (marked as the demo's, so removing the
 * demo removes them) and adds them to the posts.
 */
function academica_companion_demo_add_missing_terms() {
	global $wpdb;
	$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- once, at the end of the content step.
		$wpdb->prepare(
			"SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->postmeta} d ON d.post_id = m.post_id AND d.meta_key = %s WHERE m.meta_key = '_wxr_import_term'",
			ACADEMICA_COMPANION_DEMO_META
		)
	);
	$found = array();
	foreach ( $rows as $row ) {
		$term = maybe_unserialize( $row->meta_value );
		if ( ! is_array( $term ) || empty( $term['taxonomy'] ) || empty( $term['slug'] ) || ! taxonomy_exists( $term['taxonomy'] ) ) {
			continue;
		}
		$taxonomy = $term['taxonomy'];
		$key      = $taxonomy . '|' . $term['slug'];
		if ( ! isset( $found[ $key ] ) ) {
			$exists = term_exists( $term['slug'], $taxonomy );
			if ( $exists ) {
				$found[ $key ] = (int) ( is_array( $exists ) ? $exists['term_id'] : $exists );
			} else {
				$made = wp_insert_term( isset( $term['name'] ) ? $term['name'] : $term['slug'], $taxonomy, array( 'slug' => $term['slug'] ) );
				if ( is_wp_error( $made ) ) {
					continue;
				}
				$found[ $key ] = (int) $made['term_id'];
				academica_companion_demo_mark_term( $found[ $key ] );
			}
		}
		wp_set_object_terms( (int) $row->post_id, array( $found[ $key ] ), $taxonomy, true );
	}
	if ( $rows ) {
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- clean-up of the importer's own fields.
			$wpdb->prepare(
				"DELETE m FROM {$wpdb->postmeta} m JOIN {$wpdb->postmeta} d ON d.post_id = m.post_id AND d.meta_key = %s WHERE m.meta_key = '_wxr_import_term'",
				ACADEMICA_COMPANION_DEMO_META
			)
		);
	}
}

/**
 * The new ID of an imported post or term.
 *
 * @param array  $state Import state.
 * @param string $type  "post" or "term_id".
 * @param int    $old   ID on the demo's site.
 * @return int 0 when it wasn't imported.
 */
function academica_companion_demo_new_id( $state, $type, $old ) {
	$old = (int) $old;
	return isset( $state['importer']['mapping'][ $type ][ $old ] ) ? (int) $state['importer']['mapping'][ $type ][ $old ] : 0;
}

/**
 * Add the demo's widgets. Widgets already in the same areas move to
 * Inactive widgets, also in areas the demo leaves empty.
 *
 * @param string $id    Demo ID.
 * @param array  $state Import state.
 * @return string Next step.
 */
function academica_companion_demo_step_widgets( $id, $state ) {
	$settings = academica_companion_demo_settings( $id );
	$areas    = isset( $settings['widgets'] ) && is_array( $settings['widgets'] ) ? $settings['widgets'] : array();
	$sidebars = get_option( 'sidebars_widgets', array() );
	$sidebars = is_array( $sidebars ) ? $sidebars : array();
	if ( ! isset( $sidebars['wp_inactive_widgets'] ) || ! is_array( $sidebars['wp_inactive_widgets'] ) ) {
		$sidebars['wp_inactive_widgets'] = array();
	}

	foreach ( $areas as $area => $widgets ) {
		$area = sanitize_key( $area );
		if ( ! empty( $sidebars[ $area ] ) && is_array( $sidebars[ $area ] ) ) {
			$sidebars['wp_inactive_widgets'] = array_merge( $sidebars['wp_inactive_widgets'], $sidebars[ $area ] );
		}
		$sidebars[ $area ] = array();
		foreach ( (array) $widgets as $widget ) {
			if ( empty( $widget['id_base'] ) || ! isset( $widget['instance'] ) || ! is_array( $widget['instance'] ) ) {
				continue;
			}
			$base     = sanitize_key( $widget['id_base'] );
			$instance = $widget['instance'];
			if ( isset( $instance['nav_menu'] ) ) {
				$instance['nav_menu'] = academica_companion_demo_new_id( $state, 'term_id', $instance['nav_menu'] );
			}
			$all = get_option( 'widget_' . $base, array() );
			$all = is_array( $all ) ? $all : array();
			$ids = array_filter( array_keys( $all ), 'is_int' );
			$num = $ids ? max( $ids ) + 1 : 2;

			$all[ $num ]         = $instance;
			$all['_multiwidget'] = 1;
			$sidebars[ $area ][] = $base . '-' . $num;
			$state['widgets'][]  = $base . '-' . $num;
			update_option( 'widget_' . $base, $all );
		}
	}
	update_option( 'sidebars_widgets', $sidebars );
	update_option( 'academica_companion_demo_import_state', $state, false );
	// Kept after the import, so removing the demo can delete its widgets.
	update_option( 'academica_companion_demo_widgets', isset( $state['widgets'] ) ? $state['widgets'] : array(), false );
	return 'settings';
}

/**
 * Apply the demo's settings: Customizer settings, menus, front page,
 * settings that hold IDs, and links that still point at the demo's site.
 *
 * @param string $id    Demo ID.
 * @param array  $state Import state.
 * @return string Next step: none.
 */
function academica_companion_demo_step_settings( $id, $state ) {
	global $wpdb;
	$settings = academica_companion_demo_settings( $id );

	// Customizer settings.
	if ( ! empty( $settings['theme_mods'] ) && is_array( $settings['theme_mods'] ) ) {
		foreach ( $settings['theme_mods'] as $name => $value ) {
			set_theme_mod( sanitize_key( $name ), $value );
		}
	}
	// Customizer settings that hold a post ID (the logo, the front page hero).
	if ( ! empty( $settings['post_id_mods'] ) && is_array( $settings['post_id_mods'] ) ) {
		foreach ( $settings['post_id_mods'] as $name => $old ) {
			$new = academica_companion_demo_new_id( $state, 'post', $old );
			if ( $new ) {
				set_theme_mod( sanitize_key( $name ), $new );
			}
		}
	}

	// Menus.
	if ( ! empty( $settings['menu_locations'] ) && is_array( $settings['menu_locations'] ) ) {
		$locations = get_nav_menu_locations();
		foreach ( $settings['menu_locations'] as $location => $old ) {
			$new = academica_companion_demo_new_id( $state, 'term_id', $old );
			if ( $new ) {
				$locations[ sanitize_key( $location ) ] = $new;
			}
		}
		set_theme_mod( 'nav_menu_locations', $locations );
	}

	// Front page and posts page.
	$front = academica_companion_demo_new_id( $state, 'post', isset( $settings['page_on_front'] ) ? $settings['page_on_front'] : 0 );
	if ( $front ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );
		$posts = academica_companion_demo_new_id( $state, 'post', isset( $settings['page_for_posts'] ) ? $settings['page_for_posts'] : 0 );
		if ( $posts ) {
			update_option( 'page_for_posts', $posts );
		}
	}

	$post_ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", ACADEMICA_COMPANION_DEMO_META ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one query for every post type and status.

	// Post meta that holds an attachment ID (a document's file).
	if ( $post_ids && ! empty( $settings['post_id_meta'] ) && is_array( $settings['post_id_meta'] ) ) {
		foreach ( $post_ids as $post_id ) {
			foreach ( $settings['post_id_meta'] as $key ) {
				$old = get_post_meta( $post_id, $key, true );
				$new = $old ? academica_companion_demo_new_id( $state, 'post', $old ) : 0;
				if ( $new ) {
					update_post_meta( $post_id, $key, $new );
				}
			}
		}
	}

	// Links that still point at the site the demo was built on. Files of the theme (pattern images) first: they are in this site's copy of the theme.
	$from     = isset( $settings['base_url'] ) ? untrailingslashit( (string) $settings['base_url'] ) : '';
	$to       = untrailingslashit( home_url() );
	$replaces = array();
	if ( ! empty( $settings['theme_url'] ) ) {
		$replaces[ untrailingslashit( (string) $settings['theme_url'] ) ] = untrailingslashit( get_template_directory_uri() );
	}
	if ( $from && $from !== $to ) {
		$replaces[ $from ] = $to;
	}

	// Resized images in the content (photo-1024x683.jpg). The importer only maps the full-size file.
	$resized = ( $post_ids && $from && $from !== $to ) ? academica_companion_demo_resized_image_map( $post_ids ) : array();
	if ( $resized ) {
		foreach ( $post_ids as $post_id ) {
			$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
			if ( false === strpos( $content, $from ) ) {
				continue;
			}
			$fixed = academica_companion_demo_fix_resized_images( $content, $from, $resized );
			if ( $fixed !== $content ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $fixed ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- wp_update_post() would filter the content and add a revision.
			}
		}
	}
	if ( $post_ids && $replaces ) {
		foreach ( array_chunk( $post_ids, 200 ) as $chunk ) {
			$in = implode( ',', $chunk );
			foreach ( $replaces as $old_url => $new_url ) {
				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is a list of integers.
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content = REPLACE( post_content, %s, %s ), post_excerpt = REPLACE( post_excerpt, %s, %s ) WHERE ID IN ($in)", $old_url, $new_url, $old_url, $new_url ) );
				// Fields that hold a link (menu items, a course's Apply link, an event's link). Values that start with the address are plain text, never serialized data.
				$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = REPLACE( meta_value, %s, %s ) WHERE meta_value LIKE %s AND post_id IN ($in)", $old_url, $new_url, $wpdb->esc_like( $old_url ) . '%' ) );
				// phpcs:enable
			}
		}
		foreach ( $post_ids as $post_id ) {
			clean_post_cache( $post_id );
		}
	}
	// The same links in the demo's widgets.
	if ( $replaces && ! empty( $state['widgets'] ) ) {
		foreach ( $state['widgets'] as $widget_id ) {
			if ( ! preg_match( '/^(.+)-(\d+)$/', $widget_id, $m ) ) {
				continue;
			}
			$all = get_option( 'widget_' . $m[1], array() );
			if ( isset( $all[ (int) $m[2] ] ) ) {
				$all[ (int) $m[2] ] = map_deep(
					$all[ (int) $m[2] ],
					function ( $value ) use ( $from, $replaces, $resized ) {
						if ( ! is_string( $value ) ) {
							return $value;
						}
						$value = $resized ? academica_companion_demo_fix_resized_images( $value, $from, $resized ) : $value;
						return str_replace( array_keys( $replaces ), array_values( $replaces ), $value );
					}
				);
				update_option( 'widget_' . $m[1], $all );
			}
		}
	}

	delete_option( 'academica_companion_demo_import_state' );
	delete_option( 'rewrite_rules' );

	/**
	 * Fires when a demo has been imported. The plugin that adds a demo applies
	 * its own settings here.
	 *
	 * @param string $id       Demo ID.
	 * @param array  $settings The demo's settings (demo.json).
	 * @param array  $state    Import state; academica_companion_demo_new_id() reads its old-to-new ID maps.
	 */
	do_action( 'academica_companion_demo_imported', $id, $settings, $state );
	return '';
}

/**
 * The imported images, by file name: where each one is now.
 *
 * @param int[] $post_ids Everything the import created.
 * @return array[] File name (photo.jpg) => { url, dir } of the folder it's in.
 */
function academica_companion_demo_resized_image_map( $post_ids ) {
	$map = array();
	foreach ( $post_ids as $post_id ) {
		if ( 'attachment' !== get_post_type( $post_id ) || ! wp_attachment_is_image( $post_id ) ) {
			continue;
		}
		$url  = wp_get_attachment_url( $post_id );
		$file = get_attached_file( $post_id );
		if ( $url && $file ) {
			$map[ strtolower( wp_basename( $file ) ) ] = array(
				'url' => trailingslashit( dirname( $url ) ),
				'dir' => trailingslashit( dirname( $file ) ),
			);
		}
	}
	return $map;
}

/**
 * Point resized images that are still at the demo's site to this site's
 * copies. A size this site didn't make becomes the full-size image.
 *
 * @param string  $text Content.
 * @param string  $from Address of the demo's site, without a trailing slash.
 * @param array[] $map  From academica_companion_demo_resized_image_map().
 * @return string
 */
function academica_companion_demo_fix_resized_images( $text, $from, $map ) {
	return preg_replace_callback(
		'~' . preg_quote( $from, '~' ) . '/[^"\'\s<>()]*?/([^/"\'\s<>()?]+?)-(\d+x\d+)\.(jpe?g|png|gif|webp|avif)~i',
		function ( $m ) use ( $map ) {
			$key = strtolower( $m[1] . '.' . $m[3] );
			if ( ! isset( $map[ $key ] ) ) {
				return $m[0];
			}
			$sized = $m[1] . '-' . $m[2] . '.' . $m[3];
			return $map[ $key ]['url'] . ( file_exists( $map[ $key ]['dir'] . $sized ) ? $sized : $m[1] . '.' . $m[3] );
		},
		$text
	);
}

/**
 * Remove what the import created and put back the settings from before.
 * Stops after about 20 seconds; call again until it returns true.
 *
 * @return bool Whether it's finished.
 */
function academica_companion_demo_remove() {
	global $wpdb;
	$started = microtime( true );

	// Posts of every type, attachments with their files.
	$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", ACADEMICA_COMPANION_DEMO_META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one query for every post type and status.
	foreach ( $post_ids as $post_id ) {
		if ( microtime( true ) - $started > 20 ) {
			return false;
		}
		if ( 'attachment' === get_post_type( $post_id ) ) {
			wp_delete_attachment( (int) $post_id, true );
		} else {
			wp_delete_post( (int) $post_id, true );
		}
		// A post that couldn't be deleted mustn't keep the loop going for ever.
		delete_post_meta( (int) $post_id, ACADEMICA_COMPANION_DEMO_META );
	}

	// Terms, menus among them.
	$terms = $wpdb->get_results( $wpdb->prepare( "SELECT tm.term_id, tt.taxonomy FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id WHERE tm.meta_key = %s", ACADEMICA_COMPANION_DEMO_META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- across taxonomies, registered or not.
	foreach ( $terms as $term ) {
		if ( taxonomy_exists( $term->taxonomy ) ) {
			wp_delete_term( (int) $term->term_id, $term->taxonomy );
		}
		delete_term_meta( (int) $term->term_id, ACADEMICA_COMPANION_DEMO_META );
	}

	// The demo's widgets.
	foreach ( (array) get_option( 'academica_companion_demo_widgets', array() ) as $widget_id ) {
		if ( preg_match( '/^(.+)-(\d+)$/', (string) $widget_id, $m ) ) {
			$all = get_option( 'widget_' . $m[1], array() );
			if ( is_array( $all ) && isset( $all[ (int) $m[2] ] ) ) {
				unset( $all[ (int) $m[2] ] );
				update_option( 'widget_' . $m[1], $all );
			}
		}
	}
	delete_option( 'academica_companion_demo_widgets' );

	// Settings from before the import.
	$backup = get_option( 'academica_companion_demo_backup', array() );
	if ( is_array( $backup ) && $backup ) {
		if ( isset( $backup['theme_mods'] ) ) {
			update_option( 'theme_mods_' . get_option( 'stylesheet' ), is_array( $backup['theme_mods'] ) ? $backup['theme_mods'] : array() );
		}
		foreach ( array( 'sidebars_widgets', 'show_on_front', 'page_on_front', 'page_for_posts' ) as $option ) {
			if ( isset( $backup[ $option ] ) ) {
				update_option( $option, $backup[ $option ] );
			}
		}

		/**
		 * Fires when a demo is removed, to put back settings a plugin added
		 * to the copy with the `academica_companion_demo_backup` filter.
		 *
		 * @param array $backup Settings from before the import.
		 */
		do_action( 'academica_companion_demo_restore', $backup );
	}

	delete_option( 'academica_companion_demo_backup' );
	delete_option( 'academica_companion_demo_imported' );
	delete_option( 'academica_companion_demo_import_state' );
	delete_option( 'rewrite_rules' );

	/**
	 * Fires when a demo's content has been removed.
	 */
	do_action( 'academica_companion_demo_removed' );
	return true;
}
