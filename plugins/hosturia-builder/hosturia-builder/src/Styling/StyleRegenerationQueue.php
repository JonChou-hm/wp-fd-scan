<?php
/**
 * Background regeneration of page styles after an update.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Styling;

defined( 'ABSPATH' ) || exit;

/**
 * When the utility index changes (a plugin update), pages keep their stored
 * CSS until it is regenerated here: a WP-Cron job regenerates 50 pages per
 * run until none are left, then remembers the index version. Safe to run
 * late or twice.
 */
final class StyleRegenerationQueue {

	public const HOOK = 'hosturia_builder_regenerate_styles';

	public const OPTION = 'hosturia_builder_styles_version';

	// Plugin version whose index was last compared (see maybe_schedule()).
	public const OPTION_CHECKED = 'hosturia_builder_styles_checked';

	private const BATCH = 50;

	/**
	 * Constructor.
	 *
	 * @param \Closure     $writer Returns the DocumentStyleWriter.
	 * @param UtilityIndex $index  Utility index (its version).
	 */
	public function __construct(
		private readonly \Closure $writer,
		private readonly UtilityIndex $index
	) {}

	/**
	 * Hook the job and its scheduling (in the admin, so visitors never pay).
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'admin_init', array( $this, 'maybe_schedule' ) );
	}

	/**
	 * Schedule the job when the stored styles were made with another index.
	 */
	public function maybe_schedule(): void {
		// The index changes only with a plugin update: check it once per version,
		// so admin screens do not load it on every request.
		if ( get_option( self::OPTION_CHECKED ) === HOSTURIA_BUILDER_VERSION ) {
			return;
		}
		if ( get_option( self::OPTION ) !== $this->index->version() && false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 10, self::HOOK );
			return;
		}
		update_option( self::OPTION_CHECKED, HOSTURIA_BUILDER_VERSION, false );
	}

	/**
	 * Regenerate one batch; schedule the next one, or record that all are done.
	 */
	public function run(): void {
		/** Writer. @var DocumentStyleWriter $writer */
		$writer = ( $this->writer )();
		$ids    = $writer->stale_ids();

		$done = 0;
		foreach ( array_slice( $ids, 0, self::BATCH ) as $post_id ) {
			$done += $writer->regenerate( (int) $post_id ) ? 1 : 0;
		}

		// More to do, and this batch moved forward (documents that cannot be
		// regenerated must not keep the job running for ever).
		if ( count( $ids ) > self::BATCH && $done > 0 ) {
			wp_schedule_single_event( time() + 30, self::HOOK );
			return;
		}

		update_option( self::OPTION, $this->index->version(), false );
	}
}
