<?php
/**
 * State shared while one document renders.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Rendering;

use Hosturia\Builder\Widgets\TemplateEngine;

defined( 'ABSPATH' ) || exit;

/**
 * Created per render. Tracks things like "is this the first image" so the
 * likely LCP image loads eagerly with high priority and the rest lazily.
 */
final class RenderContext {

	/**
	 * Images rendered so far.
	 *
	 * @var int
	 */
	private int $image_count = 0;

	/**
	 * Constructor.
	 *
	 * @param TemplateEngine $engine  Template engine.
	 * @param int            $post_id Post being rendered.
	 */
	public function __construct(
		private readonly TemplateEngine $engine,
		private readonly int $post_id
	) {}

	/**
	 * Template engine.
	 */
	public function engine(): TemplateEngine {
		return $this->engine;
	}

	/**
	 * Post being rendered.
	 */
	public function post_id(): int {
		return $this->post_id;
	}

	/**
	 * Register an image and say whether it is the first one on the page.
	 */
	public function claim_image(): bool {
		++$this->image_count;

		return 1 === $this->image_count;
	}
}
