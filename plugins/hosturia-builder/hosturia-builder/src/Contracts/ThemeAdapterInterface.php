<?php
/**
 * Theme adapter contract.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Connects builder headers and footers to a kind of theme. Themes render
 * differently, so each kind has its own adapter.
 */
interface ThemeAdapterInterface {

	/**
	 * Short id (marhaba, block, ...).
	 */
	public function id(): string;

	/**
	 * Whether this adapter handles the active theme.
	 */
	public function supports_current_theme(): bool;

	/**
	 * Hook into the theme (called on "wp").
	 */
	public function register(): void;
}
