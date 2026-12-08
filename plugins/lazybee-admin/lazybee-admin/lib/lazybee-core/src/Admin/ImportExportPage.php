<?php
/**
 * Family screens: the Import & Export screen.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

namespace Lazybee\Core\Admin;

use Lazybee\Core\Registry;
use Lazybee\Core\Settings\PageRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Exports and imports the settings of the family plugins as one file.
 *
 * Permission applies per plugin: both directions are limited to the
 * plugins the current user may act on, and further to the plugins selected
 * on the form. Imported data is untrusted and passes through each plugin's
 * own sanitize callback before it is written. A site-bound key is neither
 * exported nor imported.
 *
 * @since 2.17.0
 */
final class ImportExportPage {

	/**
	 * Name of the admin-post action and nonce of the export.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const EXPORT_ACTION = 'lazybee_export';

	/**
	 * Name of the admin-post action and nonce of the import.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const IMPORT_ACTION = 'lazybee_import';

	/**
	 * Format marker written into every export.
	 *
	 * @since 2.17.0
	 * @var string
	 */
	const FORMAT = 'lazybee-bundle-1';

	/**
	 * Largest file an import reads, in bytes.
	 *
	 * @since 2.45.0
	 * @var int
	 */
	const MAX_BYTES = 1048576;

	/**
	 * Whether boot() has run.
	 *
	 * @since 2.17.0
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Registers the form handlers, once per request.
	 *
	 * @since 2.17.0
	 */
	public static function boot() {

		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_action( 'admin_post_' . self::EXPORT_ACTION, array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_' . self::IMPORT_ACTION, array( __CLASS__, 'handle_import' ) );
	}

	/**
	 * Sends the settings of the selected plugins as a JSON download.
	 *
	 * @since 2.17.0
	 */
	public static function handle_export() {

		check_admin_referer( self::EXPORT_ACTION );

		$permitted = Registry::permitted();

		if ( ! $permitted ) {
			wp_die( esc_html( Strings::all()['no_permission'] ), 403 );
		}

		$chosen = self::chosen( $permitted );

		if ( ! $chosen ) {
			self::back( array( 'lazybee-error' => 'scope' ) );
		}

		$bundle = array(
			'_meta'   => array(
				'format'    => self::FORMAT,
				'generated' => gmdate( 'c' ),
				'site'      => home_url(),
				// States whether the file holds every permitted plugin or a selection.
				'scope'     => count( $chosen ) === count( $permitted ) ? 'all' : 'selection',
			),
			'plugins' => array(),
		);

		$bundle['plugins'] = self::bundle( $chosen );

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'lazybee-settings-' . gmdate( 'Y-m-d' ) . '.json' ) . '"' );

		echo wp_json_encode( $bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}

	/**
	 * Imports the selected plugins from an uploaded settings file.
	 *
	 * @since 2.17.0
	 */
	public static function handle_import() {

		check_admin_referer( self::IMPORT_ACTION );

		$permitted = Registry::permitted();

		if ( ! $permitted ) {
			wp_die( esc_html( Strings::all()['no_permission'] ), 403 );
		}

		$chosen = self::chosen( $permitted );

		if ( ! $chosen ) {
			self::back( array( 'lazybee-error' => 'scope' ) );
		}

		// The upload is checked before it is read: the error code, that the
		// path is this request's upload, and the size.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only the scalar members are read, each cast or checked below.
		$upload = isset( $_FILES['lazybee_import_file'] ) && is_array( $_FILES['lazybee_import_file'] ) ? $_FILES['lazybee_import_file'] : array();
		$code   = isset( $upload['error'] ) && is_scalar( $upload['error'] ) ? (int) $upload['error'] : UPLOAD_ERR_NO_FILE;
		$file   = isset( $upload['tmp_name'] ) && is_string( $upload['tmp_name'] ) ? $upload['tmp_name'] : '';

		if ( UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code ) {
			self::back( array( 'lazybee-error' => 'size' ) );
		}

		if ( UPLOAD_ERR_OK !== $code || '' === $file || ! is_uploaded_file( $file ) ) {
			self::back( array( 'lazybee-error' => 'upload' ) );
		}

		// Check the size on disk, not the size the request states.
		if ( (int) filesize( $file ) > self::MAX_BYTES ) {
			self::back( array( 'lazybee-error' => 'size' ) );
		}

		$data = json_decode( (string) file_get_contents( $file ), true );

		// Only the selected plugins are written, even where the file holds
		// more and the user could write them.
		$imported = is_array( $data ) ? self::apply( $data, $chosen ) : 0;

		self::back(
			array(
				'lazybee-imported' => $imported,
				'lazybee-chosen'   => count( $chosen ),
			)
		);
	}

	/**
	 * Returns the settings an export holds for the given plugins.
	 *
	 * Each plugin's options row, without its site-bound key.
	 *
	 * @since 2.45.0
	 *
	 * @param array $chosen Registrations keyed by plugin slug, a subset of Registry::permitted().
	 * @return array<string,mixed> Settings keyed by plugin slug.
	 */
	private static function bundle( array $chosen ) {

		$out = array();

		foreach ( $chosen as $slug => $plugin ) {

			$settings = get_option( $plugin['option'], array() );
			$path     = self::site_key_path( $plugin );

			if ( $path && is_array( $settings ) && isset( $settings[ $path[0] ] ) && is_array( $settings[ $path[0] ] ) ) {
				unset( $settings[ $path[0] ][ $path[1] ] );
			}

			$out[ $slug ] = $settings;
		}

		return $out;
	}

	/**
	 * Writes the sections of an uploaded file that belong to the given plugins.
	 *
	 * Every section passes through its plugin's sanitize callback. A site-bound
	 * key is not taken from the file: the key stored on this site is set
	 * before and after sanitizing, and a site without a key stays without one.
	 *
	 * @since 2.45.0
	 *
	 * @param array $data   Decoded file.
	 * @param array $chosen Registrations keyed by plugin slug, a subset of Registry::permitted().
	 * @return int Number of plugins written.
	 */
	private static function apply( array $data, array $chosen ) {

		$imported = 0;

		foreach ( self::sections( $data, $chosen ) as $slug => $settings ) {

			$plugin = $chosen[ $slug ];
			$path   = self::site_key_path( $plugin );
			$own    = null;

			if ( $path ) {

				$stored = get_option( $plugin['option'], array() );
				$own    = is_array( $stored ) && isset( $stored[ $path[0] ][ $path[1] ] ) ? $stored[ $path[0] ][ $path[1] ] : '';

				if ( is_array( $settings ) ) {
					if ( ! isset( $settings[ $path[0] ] ) || ! is_array( $settings[ $path[0] ] ) ) {
						$settings[ $path[0] ] = array();
					}
					$settings[ $path[0] ][ $path[1] ] = $own;
				}
			}

			if ( is_callable( $plugin['sanitize'] ) ) {
				$settings = call_user_func( $plugin['sanitize'], $settings );
			}

			// Restore the site's own key where it has one or where the callback
			// kept a key. Otherwise no empty entry is added.
			if ( $path && is_array( $settings ) && isset( $settings[ $path[0] ] ) && is_array( $settings[ $path[0] ] )
				&& ( '' !== $own || array_key_exists( $path[1], $settings[ $path[0] ] ) )
			) {
				$settings[ $path[0] ][ $path[1] ] = $own;
			}

			update_option( $plugin['option'], $settings );
			$imported++;
		}

		return $imported;
	}

	/**
	 * Returns where a plugin's options row holds a site-bound key.
	 *
	 * @since 2.45.0
	 *
	 * @param array $plugin Registration as stored.
	 * @return string[] Group and key, or an empty array for a plugin that holds no such key.
	 */
	private static function site_key_path( array $plugin ) {

		/**
		 * Filters where a plugin's options row holds a key bound to the site.
		 *
		 * Such a key is left out of an export.
		 *
		 * @since 0.3.5
		 *
		 * @param string[] $path   Group and key, empty for a plugin that holds no such key.
		 * @param array    $plugin Registration as stored.
		 */
		return (array) apply_filters( 'lazybee_site_key_path', array(), $plugin );
	}

	/**
	 * Returns the plugins selected on the submitted form.
	 *
	 * The posted slugs are intersected with the permitted plugins, so the
	 * selection can only narrow what permission allows. An empty selection is
	 * reported as an error by the callers.
	 *
	 * @since 2.24.1
	 *
	 * @param array $permitted Registrations the user may act on, keyed by plugin slug.
	 * @return array<string,array> Subset of $permitted, in its order.
	 */
	private static function chosen( array $permitted ) {

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- both callers run check_admin_referer() first.
		$raw = isset( $_POST['lazybee_plugins'] ) ? array_filter( array_map( 'sanitize_key', (array) wp_unslash( $_POST['lazybee_plugins'] ) ) ) : array();

		return array_intersect_key( $permitted, array_flip( $raw ) );
	}

	/**
	 * Redirects back to the screen with a message and ends the request.
	 *
	 * @since 2.24.1
	 *
	 * @param array $args Query arguments to add.
	 */
	private static function back( array $args ) {

		wp_safe_redirect(
			add_query_arg(
				array_merge( array( 'page' => Screens::IMPORT_EXPORT_SLUG ), $args ),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Returns the plugin sections of an uploaded file the user may write.
	 *
	 * Accepts the bundle written by this screen, with `_meta` and `plugins`,
	 * and the older single-plugin export, which is a bare options row without
	 * `_meta`. Such a file carries no slug and is applied only when the user
	 * may write exactly one plugin.
	 *
	 * @since 2.17.0
	 *
	 * @param array $data      Decoded file.
	 * @param array $permitted Registrations keyed by plugin slug.
	 * @return array<string,array> Settings keyed by plugin slug.
	 */
	private static function sections( array $data, array $permitted ) {

		if ( isset( $data['plugins'] ) && is_array( $data['plugins'] ) ) {
			return array_intersect_key( $data['plugins'], $permitted );
		}

		if ( isset( $data['_meta'] ) ) {
			return array();
		}

		if ( 1 === count( $permitted ) ) {
			return array( key( $permitted ) => $data );
		}

		return array();
	}

	/**
	 * Renders the Export card and the Import card.
	 *
	 * @since 2.17.0
	 */
	public static function render_cards() {

		$strings   = Strings::all();
		$permitted = Registry::permitted();

		self::render_notice( $strings, $permitted );
		?>
		<?php
		// The icons are seen from the site: export points up, import points down.
		?>
		<?php
		// Both cards share one card group at six columns each. The Design System
		// stacks them on narrow screens.
		?>
		<div class="lbee-card-group">
		<section class="lbee-card lbee-col-6">
			<div class="lbee-card__header">
				<?php PageRenderer::icon( 'heroicons:outline:arrow-up-tray', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php echo esc_html( $strings['export'] ); ?></h2>
			</div>
			<div class="lbee-card__body">
				<div class="lbee-stack">
					<p><?php echo esc_html( $strings['export_intro'] ); ?></p>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" style="display:contents" id="lazybee-export-form">
						<?php wp_nonce_field( self::EXPORT_ACTION ); ?>
						<input type="hidden" name="action" value="<?php echo esc_attr( self::EXPORT_ACTION ); ?>" />
						<?php self::render_scope_choices( $strings, $permitted, 'export' ); ?>
					</form>
				</div>
			</div>
			<div class="lbee-card__footer">
				<button type="submit" form="lazybee-export-form" class="lbee-button"><?php echo esc_html( $strings['export_button'] ); ?></button>
			</div>
		</section>

		<section class="lbee-card lbee-col-6">
			<div class="lbee-card__header">
				<?php PageRenderer::icon( 'heroicons:outline:arrow-down-tray', 'lbee-card__icon' ); ?>
				<h2 class="lbee-card__title"><?php echo esc_html( $strings['import'] ); ?></h2>
			</div>
			<div class="lbee-card__body">
				<div class="lbee-stack">
					<p><?php echo esc_html( $strings['import_intro'] ); ?></p>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" enctype="multipart/form-data" style="display:contents" id="lazybee-import-form">
						<?php wp_nonce_field( self::IMPORT_ACTION ); ?>
						<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_ACTION ); ?>" />
						<?php
						// The file field with its label and a hint naming the accepted format.
						?>
						<div class="lbee-field">
							<label class="lbee-field__label" for="lazybee-import-file"><?php echo esc_html( $strings['import_file'] ); ?></label>
							<input type="file" name="lazybee_import_file" id="lazybee-import-file"
								accept="application/json,.json"
								class="lbee-input lbee-file-input"
								aria-describedby="lazybee-import-file-hint" required />
							<p class="lbee-field__hint" id="lazybee-import-file-hint"><?php echo esc_html( $strings['import_hint'] ); ?></p>
						</div>
						<?php
						// On import the scope follows the file, because it narrows
						// what is taken from the file.
						self::render_scope_choices( $strings, $permitted, 'import' );
						?>
					</form>
				</div>
			</div>
			<div class="lbee-card__footer">
				<button type="submit" form="lazybee-import-form" class="lbee-button"><?php echo esc_html( $strings['import_button'] ); ?></button>
			</div>
		</section>
		</div>
		<?php
	}

	/**
	 * Renders the checkboxes that select the plugins an action covers.
	 *
	 * Every plugin starts selected. With a single permitted plugin no chooser
	 * is rendered and a hidden field carries the slug, so the handlers receive
	 * the same data either way.
	 *
	 * @since 2.24.1
	 *
	 * @param array<string,string> $strings   Labels of the family screens.
	 * @param array                $permitted Registrations keyed by plugin slug.
	 * @param string               $context   Either 'export' or 'import'.
	 */
	private static function render_scope_choices( array $strings, array $permitted, $context ) {

		if ( 1 === count( $permitted ) ) {
			printf(
				'<input type="hidden" name="lazybee_plugins[]" value="%s" />',
				esc_attr( (string) key( $permitted ) )
			);
			return;
		}

		$all_id = 'lazybee-scope-all-' . $context;
		$hint   = 'export' === $context ? $strings['export_scope_hint'] : $strings['import_scope_hint'];
		?>
		<fieldset class="lbee-fieldset" data-lazybee-scope>
			<legend><?php echo esc_html( $strings['scope'] ); ?></legend>
			<div class="lbee-choice-group lbee-choice-group--vertical">
				<?php
				// The "all" checkbox has no name and is never submitted. The
				// server reads the individual slugs only.
				?>
				<label class="lbee-choice">
					<input type="checkbox" class="lbee-checkbox" id="<?php echo esc_attr( $all_id ); ?>" data-lazybee-scope-all checked />
					<strong><?php echo esc_html( $strings['scope_all'] ); ?></strong>
				</label>
				<?php foreach ( $permitted as $slug => $plugin ) : ?>
					<label class="lbee-choice">
						<input type="checkbox" class="lbee-checkbox" name="lazybee_plugins[]"
							value="<?php echo esc_attr( (string) $slug ); ?>" data-lazybee-scope-one checked />
						<?php echo esc_html( $plugin['name'] ); ?>
					</label>
				<?php endforeach; ?>
			</div>
			<p class="lbee-field__hint"><?php echo esc_html( $hint ); ?></p>
		</fieldset>
		<?php
	}

	/**
	 * Renders the result of the last action, which is carried in the URL.
	 *
	 * @since 2.24.1
	 *
	 * @param array<string,string> $strings   Labels of the family screens.
	 * @param array                $permitted Registrations keyed by plugin slug.
	 */
	private static function render_notice( array $strings, array $permitted ) {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice
		$error = isset( $_GET['lazybee-error'] ) ? sanitize_key( wp_unslash( $_GET['lazybee-error'] ) ) : '';

		if ( 'scope' === $error ) {
			printf(
				'<div class="lbee-alert lbee-alert--warning" role="status"><p>%s</p></div>',
				esc_html( $strings['scope_empty'] )
			);
			return;
		}

		// Messages for a refused upload, with defaults where no plugin supplied a label.
		$refused = array(
			'upload' => isset( $strings['import_error_upload'] ) ? $strings['import_error_upload'] : __( 'No file was uploaded, or the upload failed.', 'lazybee-admin' ),
			'size'   => isset( $strings['import_error_size'] ) ? $strings['import_error_size'] : __( 'The file is too large. A settings file is at most 1 MB.', 'lazybee-admin' ),
		);

		if ( isset( $refused[ $error ] ) ) {
			printf(
				'<div class="lbee-alert lbee-alert--danger" role="alert"><p>%s</p></div>',
				esc_html( $refused[ $error ] )
			);
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice
		if ( ! isset( $_GET['lazybee-imported'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice
		$imported = absint( wp_unslash( $_GET['lazybee-imported'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice
		$chosen = isset( $_GET['lazybee-chosen'] ) ? absint( wp_unslash( $_GET['lazybee-chosen'] ) ) : count( $permitted );

		// Zero imported plugins is a warning: the file held none of the selected plugins.
		printf(
			'<div class="lbee-alert lbee-alert--%s" role="status"><p>%s</p></div>',
			$imported > 0 ? 'success' : 'warning',
			esc_html(
				$imported > 0
					? sprintf( $strings['imported_some'], number_format_i18n( $imported ), number_format_i18n( $chosen ) )
					: $strings['imported_none']
			)
		);
	}
}
