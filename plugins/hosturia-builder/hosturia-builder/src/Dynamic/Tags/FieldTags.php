<?php
/**
 * Dynamic tags for custom field plugins.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Dynamic\Tags;

use Hosturia\Builder\Contracts\DynamicTagInterface as Tag;
use Hosturia\Builder\Dynamic\DynamicTag;
use Hosturia\Builder\Dynamic\DynamicTagRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Shared part of the ACF and Meta Box tags: five tags per plugin (text,
 * HTML, link, image, number), each with a field list and a source (current
 * post, term, author, …). Only fields the plugin registered can be read,
 * never arbitrary meta; values are normalized to what the tag type expects.
 */
abstract class FieldTags {

	public const MAX_FIELDS = 300;

	/**
	 * Whether the plugin is active.
	 */
	abstract protected function available(): bool;

	/**
	 * Tag id prefix (acf, mb).
	 */
	abstract protected function prefix(): string;

	/**
	 * Plugin name shown in tag labels.
	 */
	abstract protected function plugin_name(): string;

	/**
	 * Fields that can be read: field id => "Group: Field".
	 *
	 * @return array<string, string>
	 */
	abstract protected function fields(): array;

	/**
	 * Raw value of a field for a source.
	 *
	 * @param string $field  Field id.
	 * @param string $source post, term, author or option.
	 * @param int    $object_id Object id (0 for option).
	 * @return mixed
	 */
	abstract protected function raw( string $field, string $source, int $object_id ): mixed;

	/**
	 * Sources this plugin supports: id => label.
	 *
	 * @return array<string, string>
	 */
	protected function sources(): array {
		return array(
			'post'   => __( 'Current post or page', 'hosturia-builder' ),
			'term'   => __( 'Current category or term (archives)', 'hosturia-builder' ),
			'author' => __( 'Author of the post', 'hosturia-builder' ),
		);
	}

	/**
	 * Capability needed to read a source's data in the editor: other users'
	 * profile fields and site-wide options are not every editor's business.
	 */
	private const SOURCE_CAPS = array(
		'author' => 'list_users',
		'option' => 'manage_options',
	);

	/**
	 * Whether the current user may pick or preview a source in the editor.
	 *
	 * @param string $source Source.
	 */
	private static function may_use( string $source ): bool {
		return ! isset( self::SOURCE_CAPS[ $source ] ) || current_user_can( self::SOURCE_CAPS[ $source ] );
	}

	/**
	 * When a document is saved: a source the saving user may not read (other
	 * users' fields, site options) is dropped, so the tag reads the current
	 * post instead and nothing private reaches the page.
	 *
	 * @param array<string, string> $options Clean tag options.
	 * @return array<string, string>
	 */
	public static function check_source( array $options ): array {
		if ( isset( $options['source'] ) && ! self::may_use( (string) $options['source'] ) ) {
			unset( $options['source'] );
		}

		return $options;
	}

	/**
	 * Whether this request is the editor's live preview of dynamic values.
	 */
	private static function in_editor_preview(): bool {
		$route = (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' );

		return wp_is_serving_rest_request() && str_starts_with( $route, '/hosturia-builder/v1/preview/' );
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'hosturia_builder/dynamic_tags/register', array( $this, 'add_tags' ) );
		add_filter( 'hosturia_builder/dynamic/tag_options', array( self::class, 'check_source' ) );
	}

	/**
	 * Add the five tags when the plugin is active.
	 *
	 * @param DynamicTagRegistry $tags Registry.
	 */
	public function add_tags( DynamicTagRegistry $tags ): void {
		if ( ! $this->available() ) {
			return;
		}

		$fields  = array_slice( $this->fields(), 0, self::MAX_FIELDS, true );
		$options = array(
			array(
				'id'      => 'field',
				'label'   => __( 'Field', 'hosturia-builder' ),
				'type'    => 'select',
				'options' => array( '' => '—' ) + $fields,
				'default' => '',
			),
			array(
				'id'      => 'source',
				'label'   => __( 'Read it from', 'hosturia-builder' ),
				'type'    => 'select',
				'options' => array_filter( $this->sources(), static fn( string $source ): bool => self::may_use( $source ), ARRAY_FILTER_USE_KEY ),
				'default' => 'post',
			),
		);

		$kinds = array(
			/* translators: %s: plugin name (ACF, Meta Box). */
			Tag::TYPE_TEXT   => __( '%s field', 'hosturia-builder' ),
			/* translators: %s: plugin name (ACF, Meta Box). */
			Tag::TYPE_HTML   => __( '%s field (formatted text)', 'hosturia-builder' ),
			/* translators: %s: plugin name (ACF, Meta Box). */
			Tag::TYPE_URL    => __( '%s link, file or URL', 'hosturia-builder' ),
			/* translators: %s: plugin name (ACF, Meta Box). */
			Tag::TYPE_IMAGE  => __( '%s image', 'hosturia-builder' ),
			/* translators: %s: plugin name (ACF, Meta Box). */
			Tag::TYPE_NUMBER => __( '%s number', 'hosturia-builder' ),
		);
		foreach ( $kinds as $type => $label ) {
			$tags->add(
				new DynamicTag(
					$this->prefix() . '_' . $type,
					'fields',
					sprintf( $label, $this->plugin_name() ),
					$type,
					fn( array $o ): string|array => $this->value( $type, (string) $o['field'], (string) $o['source'], $fields ),
					$options
				)
			);
		}
	}

	/**
	 * The value of a field as the tag type expects it.
	 *
	 * @param string                $type   Tag type.
	 * @param string                $field  Field id.
	 * @param string                $source Source.
	 * @param array<string, string> $fields Allowed fields.
	 * @return string|array<string, mixed>
	 */
	private function value( string $type, string $field, string $source, array $fields ): string|array {
		$empty = Tag::TYPE_IMAGE === $type ? array() : '';
		if ( '' === $field || ! isset( $fields[ $field ] ) || ! isset( $this->sources()[ $source ] ) ) {
			return $empty;
		}

		// The editor's live preview shows these sources only to users who may see
		// them; visitors' pages (and Load more) show what the site published.
		if ( self::in_editor_preview() && ! self::may_use( $source ) ) {
			return $empty;
		}

		$object_id = $this->object( $source );
		if ( 'option' !== $source && 0 === $object_id ) {
			return $empty;
		}

		$raw = $this->raw( $field, $source, $object_id );

		return match ( $type ) {
			Tag::TYPE_IMAGE  => $this->image( $raw ),
			Tag::TYPE_URL    => $this->url( $raw ),
			Tag::TYPE_NUMBER => is_numeric( $raw ) ? (string) ( $raw + 0 ) : '',
			Tag::TYPE_HTML   => is_scalar( $raw ) ? (string) $raw : '',
			default          => $this->text( $raw ),
		};
	}

	/**
	 * The object id of a source in the current context (0 when there is none
	 * or when its content is protected).
	 *
	 * @param string $source Source.
	 */
	private function object( string $source ): int {
		$post = get_post();

		switch ( $source ) {
			case 'term':
				$term = get_queried_object();
				return $term instanceof \WP_Term ? $term->term_id : 0;
			case 'author':
				return $post instanceof \WP_Post ? (int) $post->post_author : ( is_author() ? (int) get_queried_object_id() : 0 );
			case 'option':
				return 0;
			default:
				// Password-protected posts keep their fields private until unlocked.
				return $post instanceof \WP_Post && ! post_password_required( $post ) ? $post->ID : 0;
		}
	}

	/**
	 * Plain text of a value (lists are joined).
	 *
	 * @param mixed $raw Value.
	 */
	private function text( mixed $raw ): string {
		if ( is_array( $raw ) ) {
			$raw = implode( ', ', array_filter( array_map( static fn( $v ): string => is_scalar( $v ) ? (string) $v : (string) ( $v['label'] ?? $v['title'] ?? '' ), $raw ) ) );
		}

		return is_scalar( $raw ) ? wp_strip_all_tags( (string) $raw ) : '';
	}

	/**
	 * URL of a value: a URL, a link field ({url}), a file ({url}) or an attachment id.
	 *
	 * @param mixed $raw Value.
	 */
	private function url( mixed $raw ): string {
		if ( is_array( $raw ) ) {
			$raw = $raw['url'] ?? $raw['ID'] ?? $raw['id'] ?? ( is_array( reset( $raw ) ) ? ( reset( $raw )['url'] ?? '' ) : '' );
		}
		if ( is_numeric( $raw ) ) {
			$raw = (string) wp_get_attachment_url( (int) $raw );
		}

		return is_string( $raw ) ? esc_url_raw( $raw ) : '';
	}

	/**
	 * Image value { id, url, alt, width, height } from an id, an image array or a URL.
	 *
	 * @param mixed $raw Value.
	 * @return array<string, mixed>
	 */
	private function image( mixed $raw ): array {
		if ( is_array( $raw ) && ! isset( $raw['ID'] ) && ! isset( $raw['id'] ) && is_array( reset( $raw ) ) ) {
			$raw = reset( $raw );
		}
		$id = 0;
		if ( is_array( $raw ) ) {
			$id = (int) ( $raw['ID'] ?? $raw['id'] ?? 0 );
		} elseif ( is_numeric( $raw ) ) {
			$id = (int) $raw;
		} elseif ( is_string( $raw ) && '' !== $raw ) {
			$id = attachment_url_to_postid( $raw );
		}

		$src = $id > 0 && wp_attachment_is_image( $id ) ? wp_get_attachment_image_src( $id, 'large' ) : false;

		return is_array( $src ) ? array(
			'id'     => $id,
			'url'    => (string) $src[0],
			'alt'    => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
			'width'  => (int) $src[1],
			'height' => (int) $src[2],
		) : array();
	}
}
