<?php

declare(strict_types=1);

namespace Tablewright\DatabaseManager\Modules;

defined( 'ABSPATH' ) || exit;

/**
 * A feature that plugs into Database Manager. Built-in features such as WooCommerce order cleaning are modules,
 * and a separate add-on plugin can register its own through the `tablewright_dm_modules` filter.
 *
 * A module only ever runs for administrators, inside the plugin's own page, so it inherits the capability check,
 * the nonce handling and the page layout. If any of its methods throws, the module is skipped and the page still loads.
 */
interface Module {
	/** A short, unique, lowercase id such as `woo-orders`. */
	public function id(): string;

	/** False when what the module needs is missing (for example WooCommerce is not active). It then adds nothing. */
	public function available(): bool;

	/** Add hooks. Called once on `init`, only when available(). */
	public function boot(): void;

	/**
	 * Rows for the summary list. Read only, and cheap.
	 *
	 * @return list<array{label:string,value:string}>
	 */
	public function stats(): array;

	/** Draws an admin section inside the Database Manager page, or null for none. Echo escaped HTML. */
	public function section(): ?callable;
}
