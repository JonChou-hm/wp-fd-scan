<?php
/**
 * Contract for form plugin adapters.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Bridges one host form plugin into the Oddeven Lead Routing pipeline.
 *
 * An adapter knows exactly one form plugin and nothing about Salesforce. Its only
 * responsibility is to hook into the host plugin, convert raw submitted input into a
 * {@see \OddevenLeadRouting\DTO\Submission} value object, and hand that object to the
 * pipeline. Adapters must not contain field mapping logic, transport logic, API
 * version knowledge, or any Salesforce vocabulary.
 *
 * Adapters must never perform an outbound HTTP call. The pipeline persists the
 * submission with status `pending` and dispatches through Action Scheduler.
 */
interface FormAdapterInterface {

	/**
	 * Stable machine identifier for this source.
	 *
	 * Persisted in the `source` column of the feeds and submissions tables, so it
	 * must never change once released. Lowercase, no spaces, for example `cf7`.
	 *
	 * @return string
	 */
	public function get_source_id(): string;

	/**
	 * Human readable, translated name of the host form plugin.
	 *
	 * Displayed in the feed editor. For example `Contact Form 7`.
	 *
	 * @return string
	 */
	public function get_label(): string;

	/**
	 * Hook into the host form plugin.
	 *
	 * Called once during plugin boot, and only when the host plugin is active. The
	 * adapter registers whatever submission hook the host plugin exposes.
	 *
	 * @return void
	 */
	public function register(): void;

	/**
	 * List the fields available on a given form of the host plugin.
	 *
	 * Used to populate the source side of the mapping UI. Implementations must
	 * return an empty array for an unknown form rather than throwing.
	 *
	 * Keys are whatever the host plugin uses to identify a field, so a plugin whose
	 * ids are numeric yields integer keys once PHP has normalised them. Consumers cast
	 * to string before comparing.
	 *
	 * @param string $form_id Host plugin identifier for the form.
	 * @return array<int|string, string> Map of field key to human readable label.
	 */
	public function get_available_fields( string $form_id ): array;

	/**
	 * The title of one form, as its author named it.
	 *
	 * The administrator recognises "Contact us", not feed 4 or form 42. Every screen
	 * that names a form uses this, which is why it belongs on the contract rather than
	 * being looked up per screen.
	 *
	 * @param string $form_id Host plugin form identifier.
	 * @return string Empty when the form no longer exists.
	 */
	public function get_form_title( string $form_id ): string;
}
