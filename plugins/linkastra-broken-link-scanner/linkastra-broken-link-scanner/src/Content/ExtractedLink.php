<?php
/**
 * One link found in content.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Content;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Value object: a link as found in content, before and after resolution.
 */
final class ExtractedLink {

	/** Found in an <a href> element. */
	const SOURCE_HTML = 'html';

	/** Found in a dynamic block's attributes (no HTML saved). */
	const SOURCE_BLOCK = 'block';

	/** Found in Elementor page data (URL control or rich-text setting). */
	const SOURCE_ELEMENTOR = 'elementor';

	/**
	 * The href exactly as written in the content.
	 *
	 * @var string
	 */
	public $href;

	/**
	 * Absolute URL after resolution ('' until resolved).
	 *
	 * @var string
	 */
	public $url = '';

	/**
	 * Visible link text (or image alt / aria-label / title fallback).
	 *
	 * @var string
	 */
	public $anchor_text;

	/**
	 * Short plain-text excerpt around the link.
	 *
	 * @var string
	 */
	public $context;

	/**
	 * Where it was found: html|block|elementor.
	 *
	 * @var string
	 */
	public $source;

	/**
	 * How many times this URL appears in the post.
	 *
	 * @var int
	 */
	public $occurrences = 1;

	/**
	 * Constructor.
	 *
	 * @param string $href        Raw href.
	 * @param string $anchor_text Anchor text.
	 * @param string $context     Context excerpt.
	 * @param string $source      html|block|elementor.
	 */
	public function __construct( $href, $anchor_text = '', $context = '', $source = self::SOURCE_HTML ) {
		$this->href        = (string) $href;
		$this->anchor_text = (string) $anchor_text;
		$this->context     = (string) $context;
		$this->source      = (string) $source;
	}
}
