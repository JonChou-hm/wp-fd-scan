<?php
/**
 * Turns a received tree into a named preview.
 *
 * @package CreatorAssistantCategories
 */

declare( strict_types=1 );

namespace CreatorAssistantCategories\Analysis;

use CreatorAssistantCategories\Config;
use CreatorAssistantCategories\Run_State;
use CreatorAssistantHub\Plugin;
use CreatorAssistantHub\Utils\Db_Lock;
use CreatorAssistantHub\Utils\Lock_Acquire_Exception;
use Throwable;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cron job run right after a tree is received: normalizes it, names it and
 * leaves it as a preview the admin can apply.
 */
final class Naming_Job {

	public const MAX_ATTEMPTS = 3;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( Config::NAME_HOOK, array( self::class, 'run' ) );
	}

	/**
	 * Names the received tree. Under a lock, so two cron runners cannot both
	 * spend an LLM request on the same tree.
	 *
	 * @return void
	 */
	public static function run(): void {
		try {
			Db_Lock::request( Config::LOCK . '_naming', array( self::class, 'name_received_tree' ) );
		} catch ( Lock_Acquire_Exception $e ) {
			// Another runner is naming this tree: nothing to do.
			Plugin::log( '[creator-assistant-categories] Naming_Job::run: ' . $e->getMessage() );
		} catch ( Throwable $e ) {
			// The lock itself failed (the work catches its own errors): end the
			// analysis rather than retry the same error until the deadline.
			Run_State::fail( array( Run_State::RECEIVED ), 'naming_failed', array( 'message' => $e->getMessage() ) );
		}
	}

	/**
	 * The work under the lock.
	 *
	 * @return void
	 */
	public static function name_received_tree(): void {
		$state = Run_State::get();

		if ( Run_State::RECEIVED !== $state['status'] ) {
			return;
		}

		// Every write below is for this analysis only: the LLM request can
		// outlast the monitor's deadline, and by then a new analysis may have
		// received its own tree (see Run_State::transition()). A state saved
		// before run_id existed has none, and is checked by status only.
		$run_id = is_string( $state['run_id'] ?? null ) ? $state['run_id'] : null;

		try {
			self::name_tree( $state, $run_id );
		} catch ( Throwable $e ) {
			// Anything else would leave the tree received until the monitor's
			// one-hour deadline, with the same error at every retry: end the
			// analysis now and keep the message for the log and the page.
			Run_State::fail( array( Run_State::RECEIVED ), 'naming_failed', array( 'message' => $e->getMessage() ), $run_id );
		}
	}

	/**
	 * Normalizes and names the tree of one received analysis.
	 *
	 * @param array<string, mixed> $state  The received state.
	 * @param string|null          $run_id Its run_id, null for a state saved without one.
	 *
	 * @return void
	 */
	private static function name_tree( array $state, ?string $run_id ): void {
		// Counted before the work, so a run killed by the host (time or memory
		// limit) still counts: a tree that kills the naming every time fails
		// after MAX_ATTEMPTS runs instead of paying for an LLM request at every
		// check of the monitor until its deadline.
		$attempts = (int) ( $state['naming_attempts'] ?? 0 );

		if ( $attempts >= self::MAX_ATTEMPTS ) {
			Run_State::fail( array( Run_State::RECEIVED ), 'naming_failed', array( 'attempts' => $attempts ), $run_id );
			return;
		}

		if ( ! Run_State::transition( array( Run_State::RECEIVED ), array( 'naming_attempts' => $attempts + 1 ), $run_id ) ) {
			return;
		}

		$raw_tree = $state['raw_tree'] ?? null;

		// One query for every post of the tree instead of one per post, and
		// the post types read once.
		_prime_post_caches( Tree_Normalizer::member_ids( $raw_tree ), false, false );

		$tree = Tree_Normalizer::normalize( $raw_tree, Config::categorizable_post_checker() );

		if ( array() === $tree ) {
			Run_State::fail( array( Run_State::RECEIVED ), 'empty_tree', array(), $run_id );
			return;
		}

		// The categories of the last application go with the tree, so the
		// model keeps those whose meaning did not change (Current_Tree), and
		// so do the unprotected hand-made ones, which it may adopt, and the
		// protected ones, which it must not use.
		$named = ( new Tree_Namer() )->name(
			$tree,
			array( self::class, 'title_of' ),
			Current_Tree::build( array( self::class, 'title_of' ) ),
			Current_Tree::build_manual( array( self::class, 'title_of' ) ),
			Current_Tree::build_protected()
		);

		if ( $named instanceof WP_Error ) {
			$data = $named->get_error_data();

			Run_State::fail(
				array( Run_State::RECEIVED ),
				'naming_failed',
				array(
					'code'        => is_array( $data ) && is_string( $data['code'] ?? null ) ? $data['code'] : '',
					'description' => is_array( $data ) && is_string( $data['description'] ?? null ) ? $data['description'] : '',
				),
				$run_id
			);
			return;
		}

		Run_State::transition(
			array( Run_State::RECEIVED ),
			array(
				'status'          => Run_State::READY,
				'ready_at'        => time(),
				'tree'            => $named,
				'raw_tree'        => null,
				'naming_attempts' => null,
			),
			$run_id
		);
	}

	/**
	 * A post title as plain text, for the model.
	 *
	 * @param int $post_id Post ID.
	 *
	 * @return string
	 */
	public static function title_of( int $post_id ): string {
		// The raw field, not get_the_title(): no "Protected:" prefix and no
		// theme or plugin filters, only what the author wrote.
		return html_entity_decode( wp_strip_all_tags( (string) get_post_field( 'post_title', $post_id, 'raw' ) ), ENT_QUOTES, 'UTF-8' );
	}
}
