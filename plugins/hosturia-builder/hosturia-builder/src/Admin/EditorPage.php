<?php
/**
 * The full-screen editor page.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Admin;

use Hosturia\Builder\Components\ComponentRegistry;
use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Core\Config;
use Hosturia\Builder\Data\DocumentRepository;
use Hosturia\Builder\Data\MenuRepository;
use Hosturia\Builder\Frontend\CanvasMode;
use Hosturia\Builder\Styling\StyleTokens;
use Hosturia\Builder\ThemeBuilder\TemplatePostType;

defined( 'ABSPATH' ) || exit;

/**
 * Opened with wp-admin/admin.php?action=hosturia_builder&post={id}.
 * Prints its own minimal HTML document: no admin menu, no other plugins' UI.
 * The document is embedded in the page, so opening the editor costs no REST call.
 */
final class EditorPage {

	public const ACTION = 'hosturia_builder';

	private const HANDLE = 'hosturia-builder-editor';

	/**
	 * Constructor.
	 *
	 * @param \Closure           $registry  Factory returning the ComponentRegistry.
	 * @param DocumentRepository $documents Documents.
	 * @param StyleTokens        $tokens    Design tokens.
	 * @param CanvasMode         $canvas    Canvas mode (for the iframe URL).
	 * @param MenuRepository     $menus     Navigation menus (Nav Menu widget preview).
	 * @param \Closure           $preview_for  fn( WP_Post ): ?array — real-content preview of content templates.
	 * @param \Closure           $dynamic_tags fn(): array — dynamic tags and their groups.
	 */
	public function __construct(
		private readonly \Closure $registry,
		private readonly DocumentRepository $documents,
		private readonly StyleTokens $tokens,
		private readonly CanvasMode $canvas,
		private readonly MenuRepository $menus,
		private readonly \Closure $preview_for,
		private readonly \Closure $dynamic_tags
	) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_action_' . self::ACTION, array( $this, 'render' ) );
	}

	/**
	 * Editor URL of a post.
	 *
	 * @param int $post_id Post id.
	 */
	public static function url( int $post_id ): string {
		return add_query_arg(
			array(
				'action' => self::ACTION,
				'post'   => $post_id,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Whether the current user may open the editor for a post.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function can_edit( \WP_Post $post ): bool {
		return in_array( $post->post_type, (array) Config::get( 'post_types' ), true )
			&& current_user_can( Capabilities::EDIT_DOCUMENTS )
			&& current_user_can( 'edit_post', $post->ID )
			/** This filter is documented in src/Rest/DocumentsController.php */
			&& (bool) apply_filters( 'hosturia_builder/can_edit_document', true, $post->ID );
	}

	/**
	 * Print the editor and stop.
	 */
	public function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen; access is checked by capability.
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		$post    = get_post( $post_id );

		if ( ! $post instanceof \WP_Post || ! self::can_edit( $post ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit this page with Hosturia Builder.', 'hosturia-builder' ), '', array( 'response' => 403 ) );
		}

		// The editor prints its own page with wp_print_styles(): unhook the
		// emoji styles callback that WordPress deprecated in 6.4 (it only
		// removes it on normal admin screens), so no notice is shown.
		remove_action( 'wp_print_styles', 'print_emoji_styles' );

		$this->enqueue( $post );
		$this->output( $post );
		exit;
	}

	/**
	 * Enqueue editor assets with the boot data.
	 *
	 * @param \WP_Post $post Post.
	 */
	private function enqueue( \WP_Post $post ): void {
		$asset   = $this->asset_info();
		$build   = HOSTURIA_BUILDER_URL . 'assets/build/';
		$version = (string) $asset['version'];

		wp_enqueue_media( array( 'post' => $post->ID ) );
		wp_enqueue_style( self::HANDLE, $build . 'editor.css', array(), $version );
		wp_enqueue_script( self::HANDLE, $build . 'editor.js', array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ), $version, true );
		wp_set_script_translations( self::HANDLE, 'hosturia-builder' );
		ScriptTranslations::register();

		wp_add_inline_script(
			self::HANDLE,
			'window.hosturiaBuilderEditor = ' . wp_json_encode( $this->boot_data( $post ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ';',
			'before'
		);
	}

	/**
	 * Everything the editor needs to start.
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>
	 */
	private function boot_data( \WP_Post $post ): array {
		$record   = $this->documents->find( $post->ID );
		$document = null !== $record
			? $record->document->to_array()
			: array(
				'version' => HOSTURIA_BUILDER_SCHEMA_VERSION,
				'nodes'   => array(),
			);

		$preview = ( $this->preview_for )( $post );

		return array(
			'post'         => array(
				'id'         => $post->ID,
				'title'      => get_the_title( $post ),
				'status'     => $post->post_status,
				'viewUrl'    => set_url_scheme( TemplatePostType::name() === $post->post_type ? home_url( '/' ) : (string) get_permalink( $post ) ),
				'isTemplate' => TemplatePostType::name() === $post->post_type,
				'canvasUrl'  => null === $preview ? $this->canvas->url( $post ) : $preview['canvasUrl'],
				'backUrl'    => TemplatePostType::name() === $post->post_type ? admin_url( 'admin.php?page=' . ThemeBuilderPage::SLUG ) : (string) get_edit_post_link( $post->ID, 'raw' ),
			),
			'document'     => $document,
			'widgets'      => $this->widgets_for_user(),
			'categories'   => (object) $this->widget_categories(),
			'breakpoints'  => Config::get( 'breakpoints' ),
			'spacing'      => Config::get( 'spacing' ),
			'tokens'       => $this->tokens->all(),
			'dark'         => \Hosturia\Builder\Rest\EditorSettingsController::dark( $this->tokens ),
			'prefix'       => Config::get( 'tailwind.prefix' ),
			'restPath'     => '/' . Config::get( 'rest.namespace' ) . '/documents/' . $post->ID,
			'maxCssBytes'  => Config::get( 'limits.max_css_bytes' ),
			'isRtl'        => is_rtl(),
			'page'         => $this->page_settings( $post ),
			'canSite'      => current_user_can( Capabilities::MANAGE_SETTINGS ),
			'menus'        => (object) $this->menus->all(),
			'tzOffset'     => ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'P' ),
			'homeUrl'      => home_url( '/' ),
			'adminPostUrl' => admin_url( 'admin-post.php' ),
			'formUrl'      => rest_url( 'hosturia-builder/v1/form' ),
			'preview'      => $preview,
			'dynamic'      => ( $this->dynamic_tags )(),
		);
	}

	/**
	 * Page settings shown in the editor (not for templates).
	 *
	 * @param \WP_Post $post Post.
	 * @return array<string, mixed>|null
	 */
	private function page_settings( \WP_Post $post ): ?array {
		if ( TemplatePostType::name() === $post->post_type ) {
			return null;
		}

		$templates = array(
			array(
				'value' => '',
				'label' => __( 'Theme default', 'hosturia-builder' ),
			),
		);
		foreach ( wp_get_theme()->get_page_templates( $post ) as $file => $label ) {
			$templates[] = array(
				'value' => (string) $file,
				'label' => (string) $label,
			);
		}

		$type = get_post_type_object( $post->post_type );

		return array(
			'title'      => $post->post_title,
			'status'     => $post->post_status,
			'template'   => (string) get_page_template_slug( $post ),
			'templates'  => $templates,
			'canPublish' => current_user_can( (string) $type?->cap->publish_posts ),
		);
	}

	/**
	 * Labels of widget groups added by other plugins and themes (slug => label).
	 *
	 * @return array<string, string>
	 */
	private function widget_categories(): array {
		/**
		 * Editor labels for widget categories added by extensions, already translated.
		 *
		 * @param array<string, string> $labels Category slug => label.
		 */
		$labels = (array) apply_filters( 'hosturia_builder/widget_categories', array() );
		$clean  = array();
		foreach ( $labels as $slug => $label ) {
			if ( is_string( $slug ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{1,40}$/', $slug ) ) {
				$clean[ $slug ] = sanitize_text_field( (string) $label );
			}
		}

		return $clean;
	}

	/**
	 * Widget definitions, without raw-HTML widgets for users who may not post raw HTML.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function widgets_for_user(): array {
		$widgets = ( $this->registry )()->to_array();

		if ( current_user_can( 'unfiltered_html' ) ) {
			return $widgets;
		}

		return array_values( array_filter( $widgets, static fn( array $w ): bool => ! in_array( 'html', array_column( $w['controls'], 'type' ), true ) ) );
	}

	/**
	 * Print the minimal HTML document.
	 *
	 * @param \WP_Post $post Post.
	 */
	private function output( \WP_Post $post ): void {
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>
		<?php
		/* translators: %s: page title. */
		echo esc_html( sprintf( __( 'Hosturia Builder: %s', 'hosturia-builder' ), get_the_title( $post ) ) );
		?>
	</title>
		<?php
		wp_print_styles();
		wp_print_head_scripts();
		?>
</head>
<body class="hb-editor-body">
	<div id="hb-editor" class="hb-editor"></div>
	<noscript><?php esc_html_e( 'Hosturia Builder needs JavaScript.', 'hosturia-builder' ); ?></noscript>
		<?php
		wp_print_media_templates();
		wp_print_footer_scripts();
		?>
</body>
</html>
		<?php
	}

	/**
	 * Build version written by the build script.
	 *
	 * @return array{version: string}
	 */
	private function asset_info(): array {
		$file = HOSTURIA_BUILDER_PATH . 'assets/build/editor.asset.php';

		if ( is_readable( $file ) ) {
			$info = require $file;
			if ( is_array( $info ) && isset( $info['version'] ) ) {
				return array( 'version' => (string) $info['version'] );
			}
		}

		return array( 'version' => HOSTURIA_BUILDER_VERSION );
	}
}
