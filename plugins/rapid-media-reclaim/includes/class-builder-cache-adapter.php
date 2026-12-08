<?php
/**
 * Qualified per-post native cache generation, never global cache-folder removal.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Only the APIs/versions exercised by official dependency fixtures are enabled. */
final class Builder_Cache_Adapter {
	/**
	 * Native builders keep private request caches; process one task per request.
	 *
	 * @var bool
	 */
	private static $used = false;
	/**
	 * Regenerate active published assets through the owning builder.
	 *
	 * @param array $task Internal task selected from approved writes.
	 * @return array Artifacts and bounded generated contents for evidence checks.
	 * @throws \RuntimeException Unsupported profile, unsafe mode or API failure.
	 */
	public static function run( array $task ): array {
		if ( self::$used ) {
			throw new \RuntimeException( 'cache_fresh_request_required' ); }
		self::$used = true;
		$id         = (int) $task['id'];
		if ( 'publish' !== get_post_status( $id ) || ! is_post_publicly_viewable( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			throw new \RuntimeException( 'cache_source_not_public' ); }
		if ( 'elementor' === $task['builder'] ) {
			return self::elementor( $id ); }
		if ( 'beaver' === $task['builder'] ) {
			return self::beaver( $id ); }
		throw new \RuntimeException( 'cache_builder_unsupported' );
	}

	/**
	 * Update a single Elementor post CSS file without clearing the global manager.
	 *
	 * @param int $id Public source post.
	 * @return array Result.
	 * @throws \RuntimeException Unsupported API or failed publication.
	 */
	private static function elementor( int $id ): array {
		if ( ! defined( 'ELEMENTOR_VERSION' ) || '4.3.5' !== ELEMENTOR_VERSION || ! class_exists( '\\Elementor\\Core\\Files\\CSS\\Post' ) || 'internal' === get_option( 'elementor_css_print_method' ) ) {
			throw new \RuntimeException( 'cache_elementor_profile_unsupported' ); }
		$relative = 'elementor/css/post-' . $id . '.css';
		$path     = Builder_Cache_Assets::path( $relative );
		Builder_Cache_Assets::metadata( $id, array( '_elementor_data', '_elementor_css', '_elementor_page_settings', '_elementor_edit_mode', '_elementor_template_type', '_elementor_element_cache' ) );
		$base = rtrim( \Elementor\Core\Files\Base::get_base_uploads_dir(), '/' );
		if ( wp_normalize_path( $base ) !== wp_normalize_path( dirname( dirname( $path ) ) ) ) {
			throw new \RuntimeException( 'cache_path_unsafe' ); }
		$pin_base = static function () use ( $base ) {
			return $base . '/';
		};
		add_filter( 'elementor/files/base_dir', $pin_base, PHP_INT_MAX );
		try {
			$file = new \Elementor\Core\Files\CSS\Post( $id );
			if ( wp_normalize_path( $file->get_path() ) !== wp_normalize_path( $path ) ) {
				throw new \RuntimeException( 'cache_path_unsafe' ); }
			$document = \Elementor\Plugin::$instance->documents->get( $id );
			if ( ! $document || ! is_callable( array( $document, 'delete_meta' ) ) ) {
				throw new \RuntimeException( 'cache_elementor_profile_unsupported' ); }
			$document->delete_meta( \Elementor\Core\Base\Document::CACHE_META_KEY );
			$file->update();
			$content = (string) $file->get_content();
			return array(
				'artifacts' => array( Builder_Cache_Assets::observe( $relative, $content ) ),
				'contents'  => array( $content ),
				'profile'   => 'elementor:4.3.5',
			);
		} finally {
			remove_filter( 'elementor/files/base_dir', $pin_base, PHP_INT_MAX ); }
	}

	/**
	 * Invalidate only the post's documented asset list, then render published CSS/JS.
	 *
	 * @param int $id Public source post.
	 * @return array Result.
	 * @throws \RuntimeException Unsupported API, edit mode, path or output.
	 */
	private static function beaver( int $id ): array {
		// phpcs:disable WordPress.Security.NonceVerification -- Presence only rejects editor input. Owned-job authorization is checked by the caller.
		if ( ! defined( 'FL_BUILDER_VERSION' ) || '2.11.1.2' !== FL_BUILDER_VERSION || ! is_callable( array( 'FLBuilder', 'render_css' ) ) || ! is_callable( array( 'FLBuilder', 'render_js' ) ) || ! empty( $_POST['fl_builder_data'] ) || ! empty( $_GET['fl_builder'] ) || ! empty( $_GET['fl_builder_preview'] ) ) {
			throw new \RuntimeException( 'cache_beaver_profile_unsupported' ); } // phpcs:ignore WordPress.Security.NonceVerification -- Presence only rejects editor contexts; no request data is used.
		// phpcs:enable WordPress.Security.NonceVerification
		foreach ( array( 'css', 'js' ) as $type ) {
			foreach ( array( '', '-draft', '-preview', '-partial', '-draft-partial', '-preview-partial' ) as $suffix ) {
				Builder_Cache_Assets::path( 'bb-plugin/cache/' . $id . '-layout' . $suffix . '.' . $type ); }
		}
		Builder_Cache_Assets::metadata( $id, array( '_fl_builder_data', '_fl_builder_draft', '_fl_builder_data_settings', '_fl_builder_draft_settings', '_fl_builder_enabled' ) );
		$parent   = \FLBuilderModel::get_upload_dir();
		$expected = dirname( Builder_Cache_Assets::path( 'bb-plugin/cache/' . $id . '-layout.css' ) );
		if ( wp_normalize_path( rtrim( $parent['path'], '/' ) ) !== wp_normalize_path( dirname( $expected ) ) ) {
			throw new \RuntimeException( 'cache_path_unsafe' ); }
		$directory = \FLBuilderModel::get_cache_dir();
		if ( wp_normalize_path( rtrim( $directory['path'], '/' ) ) !== wp_normalize_path( $expected ) || 'file' !== \FLBuilderModel::get_asset_enqueue_method() ) {
			throw new \RuntimeException( 'cache_beaver_profile_unsupported' ); }
		$pin_upload = static function () use ( $parent ) {
			return $parent;
		};
		$pin_cache  = static function () use ( $directory ) {
			return $directory;
		};
		add_filter( 'fl_builder_get_upload_dir', $pin_upload, PHP_INT_MAX );
		add_filter( 'fl_builder_get_cache_dir', $pin_cache, PHP_INT_MAX );
		\FLBuilderModel::set_post_id( $id );
		try {
			$info = \FLBuilderModel::get_asset_info();
			foreach ( array( 'css', 'js' ) as $type ) {
				if ( wp_normalize_path( $info[ $type ] ) !== wp_normalize_path( $expected . '/' . $id . '-layout.' . $type ) ) {
					throw new \RuntimeException( 'cache_path_unsafe' ); }
			}
			\FLBuilderModel::delete_all_asset_cache( $id );
			$css = (string) \FLBuilder::render_css( true );
			$js  = (string) \FLBuilder::render_js( true );
			return array(
				'artifacts' => array( Builder_Cache_Assets::observe( 'bb-plugin/cache/' . $id . '-layout.css', $css ), Builder_Cache_Assets::observe( 'bb-plugin/cache/' . $id . '-layout.js', $js ) ),
				'contents'  => array( $css, $js ),
				'profile'   => 'beaver:2.11.1.2',
			);
		} finally {
			\FLBuilderModel::reset_post_id();
			remove_filter( 'fl_builder_get_upload_dir', $pin_upload, PHP_INT_MAX );
			remove_filter( 'fl_builder_get_cache_dir', $pin_cache, PHP_INT_MAX ); }
	}
}
