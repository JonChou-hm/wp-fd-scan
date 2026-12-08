<?php
/**
 * Documentation entry for a settings field or section.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content rendered in the settings page's right-hand documentation panel
 * when a field or section's "i" control is activated.
 */
final class Doc {

	/**
	 * Panel title.
	 *
	 * @var string
	 */
	public $title;

	/**
	 * One-line summary.
	 *
	 * @var string
	 */
	public $short;

	/**
	 * Longer explanation.
	 *
	 * @var string
	 */
	public $detailed;

	/**
	 * Example lines.
	 *
	 * @var string[]
	 */
	public $examples;

	/**
	 * Warning lines.
	 *
	 * @var string[]
	 */
	public $warnings;

	/**
	 * Link to full online documentation.
	 *
	 * @var string
	 */
	public $link;

	/**
	 * Constructor.
	 *
	 * @param string   $title    Panel heading.
	 * @param string   $short    One-line summary.
	 * @param string   $detailed Longer explanation.
	 * @param string[] $examples Example lines, if useful.
	 * @param string[] $warnings Warning lines, if useful.
	 * @param string   $link     Optional link to full online documentation.
	 */
	public function __construct(
		string $title,
		string $short = '',
		string $detailed = '',
		array $examples = array(),
		array $warnings = array(),
		string $link = ''
	) {
		$this->title    = $title;
		$this->short    = $short;
		$this->detailed = $detailed;
		$this->examples = $examples;
		$this->warnings = $warnings;
		$this->link     = $link;
	}
}
