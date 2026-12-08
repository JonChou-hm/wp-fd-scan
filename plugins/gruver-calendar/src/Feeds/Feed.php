<?php
/**
 * A configured GruVer calendar.
 *
 * @package GruVer\Calendar
 */

namespace GruVer\Calendar\Feeds;

/**
 * Shortcode, widget and block refer to a feed by its key only. The URL is a secret: whoever has it can read the
 * calendar, so it never appears in the front end.
 */
final class Feed {

	/**
	 * Create a feed.
	 *
	 * @param string $key       Key used by shortcode, widget and block.
	 * @param string $label     Name shown in the admin.
	 * @param string $url       Feed URL (secret).
	 * @param bool   $birthdays Whether birthdays from the feed are shown.
	 */
	public function __construct(
		public readonly string $key,
		public readonly string $label,
		public readonly string $url,
		public readonly bool $birthdays = true,
	) {
	}

	/**
	 * Row for the option.
	 *
	 * @return array{key: string, label: string, url: string, birthdays: bool}
	 */
	public function to_array(): array {
		return array(
			'key'       => $this->key,
			'label'     => $this->label,
			'url'       => $this->url,
			'birthdays' => $this->birthdays,
		);
	}
}
