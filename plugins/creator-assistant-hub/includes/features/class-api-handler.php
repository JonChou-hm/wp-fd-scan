<?php
/**
 * Api Handler.
 *
 * @package CreatorAssistantHub
 */

declare(strict_types=1);

namespace CreatorAssistantHub\Features;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public accessor for the Hub configuration.
 *
 * Design decision: this class exposes a stable, storage-agnostic way for add-ons
 * (e.g. Search Pro) to read the configured API keys. It delegates to Settings so
 * there is a single source of truth — the creator_assistant_hub_options option
 * managed by the Hub settings page. A previous REST route that wrote the settings
 * to a separate option has been removed: it was only used by an early block-editor
 * panel that the options page replaced, and it left add-ons reading an option that
 * was never populated.
 */
class Api_Handler {

	/**
	 * Retrieves the stored Hub settings.
	 *
	 * @return array The settings as an associative array (empty array if none stored).
	 */
	public static function get_settings(): array {
		return Settings::get_all();
	}
}
