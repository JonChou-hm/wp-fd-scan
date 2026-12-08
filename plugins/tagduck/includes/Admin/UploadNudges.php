<?php
/**
 * "Add images with TagDuck" nudges on the WordPress media screens.
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

use TagDuck\Access;
use TagDuck\Options;
use TagDuck\Queue\FileSelector;

defined( 'ABSPATH' ) || exit;

/**
 * Three of the six nudges live outside the plugin's own pages (the rest are in the React views):
 * the button next to "Add New Media File" on the Media Library (grid and list; added by script),
 * a dismissible tip on Add New Media File (media-new.php), and one muted line under the drop zone
 * of the uploader (classic form and the media modal, which prints the same hook).
 *
 * Shown only to people who may use TagDuck and upload files, and only on those screens. Native
 * WordPress uploads are never intercepted. Dismissals are stored per user.
 */
class UploadNudges {

	public const KEY_TIP    = 'upload_tip';
	public const KEY_CAMERA = 'camera_banner';

	/**
	 * Hooks. Everything checks the screen and the capabilities when it runs.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'print_tip' ) );
		add_action( 'post-plupload-upload-ui', array( $this, 'print_modal_line' ) ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Core hook name.
	}

	/**
	 * Keys of the nudges a person dismissed.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array( self::KEY_TIP, self::KEY_CAMERA );
	}

	/**
	 * Dismissed nudges of a user.
	 *
	 * @param int $user_id User.
	 * @return string[]
	 */
	public static function dismissed( int $user_id ): array {
		$stored = get_user_meta( $user_id, Options::DISMISSED_NUDGES, true );

		return is_array( $stored ) ? array_values( array_intersect( self::keys(), array_map( 'strval', $stored ) ) ) : array();
	}

	/**
	 * Remembers a dismissal (unknown keys are ignored).
	 *
	 * @param int    $user_id User.
	 * @param string $key     One of keys().
	 * @return string[] All dismissed keys of the user.
	 */
	public static function dismiss( int $user_id, string $key ): array {
		$all = self::dismissed( $user_id );
		if ( in_array( $key, self::keys(), true ) && ! in_array( $key, $all, true ) ) {
			$all[] = $key;
			update_user_meta( $user_id, Options::DISMISSED_NUDGES, $all );
		}

		return $all;
	}

	/**
	 * Whether the current person may see the nudges at all.
	 *
	 * @return bool
	 */
	private function allowed(): bool {
		return is_admin() && current_user_can( Access::CAP ) && current_user_can( 'upload_files' );
	}

	/**
	 * Whether the current screen is Add New Media File (media-new.php).
	 *
	 * @return bool
	 */
	private function on_media_new(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return is_object( $screen ) && 'media' === $screen->id;
	}

	/**
	 * Whether the current screen is the Edit Media page of an attachment (post.php).
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return bool
	 */
	private function on_edit_media( string $hook_suffix ): bool {
		if ( 'post.php' !== $hook_suffix ) {
			return false;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return is_object( $screen ) && 'attachment' === $screen->id;
	}

	/**
	 * Loads the script on the Media Library and Edit Media (button) and on Add New Media File (tip dismissal).
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( ! $this->allowed() ) {
			return;
		}
		$button = 'upload.php' === $hook_suffix || $this->on_edit_media( $hook_suffix );
		$tip    = 'media-new.php' === $hook_suffix && ! $this->tip_dismissed();
		if ( ( ! $button && ! $tip ) || ! Assets::enqueue( 'nudges' ) ) {
			// No script here, but the media modal (post editors, ...) can still show the line under the drop zone.
			$this->enqueue_line_style();
			return;
		}
		$data = array(
			'importUrl' => ImportPage::url(),
			'button'    => $button,
		);
		if ( 'upload.php' === $hook_suffix && ! $this->camera_dismissed() ) {
			// The banner on the Media Library: JS counts (one regex). List view: the rows of this page; grid: JS reads wp.media.
			$data['camera'] = array(
				'files' => $this->list_files(),
				'mimes' => FileSelector::ALLOWED_MIME,
			);
		}
		wp_add_inline_script( 'tagduck-nudges', 'window.tagduckNudges = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * File names of the attachments in the rows shown on the CURRENT page of the list view (never
	 * the rest of the library). Empty in the grid view, where the items are loaded by script.
	 *
	 * @return array<int,array{filename:string,supported:bool}> `supported` is false for formats TagDuck does not process.
	 */
	public function list_files(): array {
		global $wp_query, $mode;
		$list = 'list' === $mode;
		if ( ! $list || ! is_object( $wp_query ) || ! is_array( $wp_query->posts ?? null ) ) {
			return array();
		}
		$files = array();
		foreach ( $wp_query->posts as $post ) {
			$id   = (int) ( $post->ID ?? 0 );
			$path = $id > 0 ? get_attached_file( $id ) : '';
			if ( ! is_string( $path ) || '' === $path ) {
				continue;
			}
			$files[] = array(
				'filename'  => wp_basename( $path ),
				'supported' => in_array( (string) get_post_mime_type( $id ), FileSelector::ALLOWED_MIME, true ),
			);
		}

		return $files;
	}

	/**
	 * Stylesheet of the line in the media modal (the same file the media screens load with the script).
	 *
	 * @return void
	 */
	private function enqueue_line_style(): void {
		if ( is_readable( TAGDUCK_DIR . 'build/nudges.css' ) ) {
			wp_enqueue_style( 'tagduck-nudges-line', TAGDUCK_URL . 'build/nudges.css', array(), TAGDUCK_VERSION );
		}
	}

	/**
	 * Dismissible tip on Add New Media File. WordPress moves `.is-dismissible` notices under the
	 * heading and adds the ✕; the script stores the dismissal when it is clicked.
	 *
	 * @return void
	 */
	public function print_tip(): void {
		if ( ! $this->allowed() || ! $this->on_media_new() || $this->tip_dismissed() ) {
			return;
		}
		?>
		<div id="tagduck-upload-tip" class="notice notice-info is-dismissible">
			<p>
				<strong><?php esc_html_e( 'Tip:', 'tagduck' ); ?></strong>
				<?php
				echo wp_kses(
					sprintf(
						/* translators: 1: example of a good file name, 2: example of a camera file name. */
						__( 'Add images with TagDuck to get SEO-friendly file names like %1$s instead of %2$s — plus alt text and location.', 'tagduck' ),
						'<code>handmade-blue-ceramic-mug.jpg</code>',
						'<code>IMG_4021.jpg</code>'
					),
					array( 'code' => array() )
				);
				?>
				<a class="tagduck-notice-link" href="<?php echo esc_url( ImportPage::url() ); ?>"><?php echo esc_html( ImportPage::label() . ' →' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * One muted line under the drop zone: the classic uploader and the media modal (its template
	 * prints this hook too). Not on Add New Media File, where the tip is. Opens in a new tab so
	 * an editor with unsaved work is not left.
	 *
	 * @return void
	 */
	public function print_modal_line(): void {
		if ( ! $this->allowed() || $this->on_media_new() ) {
			return;
		}
		?>
		<p class="tagduck-upload-line">
			<?php esc_html_e( 'Want SEO file names?', 'tagduck' ); ?>
			<a href="<?php echo esc_url( ImportPage::url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( ImportPage::label() . ' →' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Whether the current person dismissed the camera-name banner.
	 *
	 * @return bool
	 */
	private function camera_dismissed(): bool {
		return in_array( self::KEY_CAMERA, self::dismissed( get_current_user_id() ), true );
	}

	/**
	 * Whether the current person dismissed the tip.
	 *
	 * @return bool
	 */
	private function tip_dismissed(): bool {
		return in_array( self::KEY_TIP, self::dismissed( get_current_user_id() ), true );
	}
}
