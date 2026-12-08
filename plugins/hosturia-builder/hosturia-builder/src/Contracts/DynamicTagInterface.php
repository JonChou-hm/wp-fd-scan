<?php
/**
 * Dynamic tag contract.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * A dynamic tag fills a widget field at render time (post title, featured
 * image, a custom field...). Tags are registered by add-ons with the
 * hosturia_builder/dynamic_tags/register action and read the current
 * WordPress query, so they work on pages, templates and (later) loop items.
 */
interface DynamicTagInterface {

	public const TYPE_TEXT   = 'text';
	public const TYPE_HTML   = 'html';
	public const TYPE_URL    = 'url';
	public const TYPE_IMAGE  = 'image';
	public const TYPE_NUMBER = 'number';

	/**
	 * Unique id (a-z, 0-9, _).
	 */
	public function id(): string;

	/**
	 * Translated name shown in the editor.
	 */
	public function label(): string;

	/**
	 * Group id: site, post, archive, author, user, search, fields, ...
	 */
	public function group(): string;

	/**
	 * Value type (one of the TYPE_* constants). Fields accept only matching tags.
	 */
	public function type(): string;

	/**
	 * Option fields shown under the tag in the editor:
	 * [ { id, label, type: text|select, options?: { value: label }, default? } ].
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function options(): array;

	/**
	 * The value for the current query: a string for text, html, url and
	 * number tags; { id, url, alt, width, height } for image tags; '' or an
	 * empty array when there is no value.
	 *
	 * @param array<string, string> $options Option values (already sanitized).
	 * @return mixed
	 */
	public function resolve( array $options ): mixed;

	/**
	 * Data for the editor.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array;
}
