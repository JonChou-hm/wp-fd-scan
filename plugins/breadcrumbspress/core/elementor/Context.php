<?php

namespace Dev4Press\Plugin\BreadcrumbsPress\Elementor;

use Elementor\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Context {
	public static function is_editor() : bool {
		$elementor = Plugin::$instance;

		return $elementor->editor->is_edit_mode() || $elementor->preview->is_preview_mode();
	}

	/**
	 * Zero means the current request; null means no usable editor context.
	 */
	public static function single_post_id() : ?int {
		if ( ! self::is_editor() ) {
			return 0;
		}

		// Elementor establishes the preview query before rendering its elements.
		if ( is_singular() && self::is_content_post( get_queried_object_id() ) ) {
			return get_queried_object_id();
		}

		if ( is_archive() || is_search() || is_home() || is_404() ) {
			return 0;
		}

		$document = Plugin::$instance->documents->get_current();
		$post_id  = $document ? $document->get_main_id() : 0;

		if ( self::is_content_post( $post_id ) ) {
			return $post_id;
		}

		// The legacy PHP refresh queries the template itself. Honor an explicitly
		// selected singular Theme Builder preview without using the template ID.
		$preview_id = $document ? absint( $document->get_settings( 'preview_id' ) ) : 0;

		return self::is_content_post( $preview_id ) && current_user_can( 'read_post', $preview_id ) ? $preview_id : null;
	}

	/**
	 * Multi breadcrumbs can only be generated for a concrete content post.
	 * Unlike Single, they must never fall back to the current archive request.
	 */
	public static function multi_post_id() : ?int {
		if ( is_singular() && self::is_content_post( get_queried_object_id() ) ) {
			return get_queried_object_id();
		}

		if ( ! self::is_editor() ) {
			return null;
		}

		$document = Plugin::$instance->documents->get_current();
		$post_id  = $document ? $document->get_main_id() : 0;

		if ( self::is_content_post( $post_id ) ) {
			return $post_id;
		}

		$preview_id = $document ? absint( $document->get_settings( 'preview_id' ) ) : 0;

		return self::is_content_post( $preview_id ) && current_user_can( 'read_post', $preview_id ) ? $preview_id : null;
	}

	private static function is_content_post( int $post_id ) : bool {
		if ( $post_id <= 0 ) {
			return false;
		}

		$post_type = get_post_type( $post_id );

		if ( ! $post_type || in_array( $post_type, array( 'elementor_library', 'wp_template', 'wp_template_part' ), true ) ) {
			return false;
		}

		$type = get_post_type_object( $post_type );

		return $type && $type->public;
	}
}
