<?php
/**
 * AI Shopping Assistant — catalog synchronisation engine.
 *
 * The assistant is only ever as truthful as the catalog snapshot behind it, so
 * this class exists to make that snapshot COMPLETE and FRESH without the shop
 * owner having to think about it.
 *
 * Three mechanisms, in order of importance:
 *
 *   1. BACKGROUND FULL SYNC. The whole catalog is pushed in batches by
 *      server-side scheduled jobs (Action Scheduler, which ships with
 *      WooCommerce; WP-Cron as a fallback). Nothing depends on an admin
 *      keeping a browser tab open: a run survives a closed tab, a logged-out
 *      admin and a fatal error mid-way, and RESUMES from its cursor instead of
 *      restarting. This is the difference between a sync that works on a demo
 *      store and one that works on a 40,000-product store.
 *
 *   2. INCREMENTAL DELTAS. Every product save, stock change, status change and
 *      deletion marks that product dirty; a debounced background job pushes just
 *      those products. Without this, the assistant quotes the price and stock
 *      from whenever the owner last pressed a button — and a shopper who is told
 *      "199 lei, in stock" and then meets 249 lei in the cart does not blame the
 *      catalog, they stop trusting the shop.
 *
 *   3. SELF-HEALING MAINTENANCE. An hourly job resumes stalled runs, retries
 *      failed ones, flushes deltas that were left behind and re-syncs the whole
 *      catalog daily. Anything that can go wrong in a distributed sync is
 *      recoverable WITHOUT the owner noticing it went wrong.
 *
 * SAFETY INVARIANT: a run only ever sends `final: true` when it genuinely
 * reached the end of the catalog, because the server treats that flag as
 * permission to delete every product it did not see in this generation. A run
 * that dies half-way leaves the previous snapshot live — stale, but never
 * truncated, and never silently so: the state machine records `failed` and the
 * admin screen says exactly that.
 *
 * @package TryVue
 */

defined( 'ABSPATH' ) || exit;

class TryVue_Chat_Sync {

	/** @var TryVue */
	private $plugin;

	/* ── Options ─────────────────────────────────────────────────────────── */

	/** Full-run state machine (its own row: must survive an object-cache flush). */
	const OPT_STATE = 'tryvue_chat_sync_state';

	/** Pending incremental changes: { upsert: int[], delete: int[] }. */
	const OPT_DELTA = 'tryvue_chat_delta';

	/** Set when a delta was too large (or impossible) to apply incrementally. */
	const OPT_NEEDS_FULL = 'tryvue_chat_needs_full';

	/** Mutual exclusion for run_batch() — one batch at a time, site-wide. */
	const OPT_BATCH_LOCK = 'tryvue_chat_batch_lock';

	/**
	 * How long the batch lock may be held before it is treated as abandoned.
	 * Must exceed the worst case a healthy batch can legitimately take: its
	 * build budget (MAX_BATCH_SECONDS) plus the ingest request timeout, with
	 * room to spare. Reclaiming too eagerly would reintroduce exactly the
	 * double run the lock exists to prevent.
	 */
	const BATCH_LOCK_TTL = 300;

	/* ── Scheduled hooks ─────────────────────────────────────────────────── */

	const HOOK_BATCH       = 'tryvue_chat_sync_batch';
	const HOOK_DELTA       = 'tryvue_chat_delta_flush';
	const HOOK_MAINTENANCE = 'tryvue_chat_maintenance';

	/** Action Scheduler group, so a host can see/queue TryVue jobs on their own. */
	const AS_GROUP = 'tryvue';

	/* ── Tuning ──────────────────────────────────────────────────────────── */

	/**
	 * DEFAULT products per upstream batch. Comfortably below the server's
	 * per-request ceiling (2000) — the limit that matters here is not the
	 * server's, it is how much work one PHP request can do on entry-level
	 * hosting. Override with the `tryvue_chat_sync_batch_size` filter.
	 */
	const BATCH_SIZE = 100;

	/**
	 * DEFAULT soft time budget for building one batch. Variable products with
	 * large variation matrices are expensive to read, so a batch stops early and
	 * re-queues rather than risking a worker timeout. THIS is what makes the
	 * engine safe on shared hosting, where max_execution_time is often 30s.
	 * Override with the `tryvue_chat_sync_batch_seconds` filter.
	 */
	const BATCH_SECONDS = 15;

	/** Hard bounds for the batch size, whatever a filter asks for. */
	const MIN_BATCH_SIZE = 1;
	const MAX_BATCH_SIZE = 500;

	/** Hard bounds for the per-batch time budget, in seconds. */
	const MIN_BATCH_SECONDS = 1;
	const MAX_BATCH_SECONDS = 120;

	/** Consecutive upstream failures at one cursor before the run is failed. */
	const MAX_ATTEMPTS = 4;

	/** Backoff (seconds) per attempt — index is the attempt number. */
	const BACKOFF = array( 30, 60, 180, 600 );

	/** No heartbeat for this long while running ⇒ the run is stalled, resume it. */
	const STALL_SECONDS = 300;

	/** A completed sync older than this is refreshed automatically. */
	const FULL_SYNC_INTERVAL = DAY_IN_SECONDS;

	/** Debounce window for incremental pushes — coalesces a burst of edits. */
	const DELTA_DEBOUNCE = 60;

	/** Products per incremental push. */
	const DELTA_BATCH = 50;

	/** Queue ceiling: beyond this a full re-sync is cheaper and more correct. */
	const MAX_DELTA_QUEUE = 300;

	/** Dirty products in ONE request beyond which we assume a bulk operation. */
	const MAX_DELTA_PER_REQUEST = 100;

	/**
	 * Abuse safety-valve, NOT a business limit — every store syncs its FULL
	 * catalog, whatever its size. Mirrors the server's own ceiling; the admin
	 * screen surfaces a clear warning in the extreme case a store exceeds it.
	 */
	const CATALOG_LIMIT = 50000;

	/* ── Request-scoped delta buffer ─────────────────────────────────────── */

	/** @var array<int,bool> Product ids changed during THIS request. */
	private $dirty = array();

	/** @var array<int,bool> Product ids removed during THIS request. */
	private $removed = array();

	/** @var bool Whether the shutdown flush has been registered. */
	private $shutdown_hooked = false;

	/** @var bool Guard against a delta hook firing while we are ingesting. */
	private $syncing = false;


	public function __construct( TryVue $plugin ) {
		$this->plugin = $plugin;

		// Background workers.
		add_action( self::HOOK_BATCH, array( $this, 'run_batch' ), 10, 1 );
		add_action( self::HOOK_DELTA, array( $this, 'flush_delta' ) );
		add_action( self::HOOK_MAINTENANCE, array( $this, 'maintenance' ) );

		// Keep the maintenance job alive even if an optimiser plugin clears it.
		add_action( 'init', array( $this, 'ensure_scheduled' ) );

		$this->register_change_hooks();
	}

	/**
	 * Watch everything that can change what a shopper would be told.
	 *
	 * Deliberately broad: a price edited through a bulk-edit plugin, a stock
	 * level moved by an order, a product unpublished — all of them change the
	 * answer the assistant should give, and none of them go through the same
	 * WooCommerce code path. Each handler does nothing but note an id; the
	 * actual work happens once per request, in the shutdown flush.
	 */
	private function register_change_hooks(): void {
		// Product created / saved (covers the REST API, importers, bulk edit).
		add_action( 'woocommerce_new_product', array( $this, 'on_product_changed' ), 10, 1 );
		add_action( 'woocommerce_update_product', array( $this, 'on_product_changed' ), 10, 1 );

		// Variations: the PARENT is what the assistant recommends, so a changed
		// variation dirties its parent.
		add_action( 'woocommerce_new_product_variation', array( $this, 'on_variation_changed' ), 10, 1 );
		add_action( 'woocommerce_update_product_variation', array( $this, 'on_variation_changed' ), 10, 1 );

		// Stock movements (an order can silently take the last item).
		add_action( 'woocommerce_product_set_stock', array( $this, 'on_stock_changed' ), 10, 1 );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'on_stock_changed' ), 10, 1 );
		add_action( 'woocommerce_product_set_stock_status', array( $this, 'on_product_changed' ), 10, 1 );
		add_action( 'woocommerce_variation_set_stock_status', array( $this, 'on_variation_changed' ), 10, 1 );

		// Publish ⇄ draft/private/pending, and trashing.
		add_action( 'transition_post_status', array( $this, 'on_status_transition' ), 10, 3 );
		add_action( 'before_delete_post', array( $this, 'on_post_deleted' ), 10, 1 );
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  CHANGE TRACKING (cheap: never more than an array write)
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * Note a product as needing a push.
	 *
	 * @param int $id Product id.
	 */
	private function mark_dirty( int $id ): void {
		if ( $id <= 0 || $this->syncing ) {
			return;
		}
		$this->hook_shutdown();
		$this->dirty[ $id ] = true;
	}

	/**
	 * Note a product as needing removal from the snapshot.
	 *
	 * @param int $id Product id.
	 */
	private function mark_removed( int $id ): void {
		if ( $id <= 0 || $this->syncing ) {
			return;
		}
		$this->hook_shutdown();
		$this->removed[ $id ] = true;
		unset( $this->dirty[ $id ] );
	}

	/** @param int|WC_Product $product Product id or object. */
	public function on_product_changed( $product ): void {
		$this->mark_dirty( $product instanceof WC_Product ? (int) $product->get_id() : absint( $product ) );
	}

	/** A variation changed — its PARENT is the thing the assistant knows about. */
	public function on_variation_changed( $variation ): void {
		if ( $this->syncing ) {
			return;
		}
		$object = $variation instanceof WC_Product ? $variation : wc_get_product( absint( $variation ) );
		if ( ! $object ) {
			return;
		}
		$parent = (int) $object->get_parent_id();
		$this->mark_dirty( $parent > 0 ? $parent : (int) $object->get_id() );
	}

	/** Stock hooks pass the product object whose level moved. */
	public function on_stock_changed( $product ): void {
		if ( ! $product instanceof WC_Product ) {
			$this->on_product_changed( $product );
			return;
		}
		if ( $product->is_type( 'variation' ) ) {
			$this->on_variation_changed( $product );
			return;
		}
		$this->on_product_changed( $product );
	}

	/**
	 * A product moving out of `publish` must be REMOVED from the snapshot, not
	 * merely refreshed: the assistant may only ever recommend what a shopper can
	 * actually buy right now.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Previous post status.
	 * @param WP_Post $post       The post.
	 */
	public function on_status_transition( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof WP_Post || 'product' !== $post->post_type || $new_status === $old_status ) {
			return;
		}
		if ( 'publish' === $new_status ) {
			$this->mark_dirty( (int) $post->ID );
		} elseif ( 'publish' === $old_status ) {
			$this->mark_removed( (int) $post->ID );
		}
	}

	/** Hard deletion (including "empty trash"). */
	public function on_post_deleted( $post_id ): void {
		$post_id = absint( $post_id );
		if ( $post_id && 'product' === get_post_type( $post_id ) ) {
			$this->mark_removed( $post_id );
		}
	}

	/** Register the once-per-request flush. */
	private function hook_shutdown(): void {
		if ( $this->shutdown_hooked ) {
			return;
		}
		$this->shutdown_hooked = true;
		add_action( 'shutdown', array( $this, 'persist_changes' ), 5 );
	}

	/**
	 * Persist this request's dirty set — ONE option write, whatever happened.
	 *
	 * Writing per hook would mean a 5,000-product CSV import performs 5,000
	 * option writes; batching to shutdown makes the tracking free in practice.
	 * A request that touched an implausible number of products is treated as a
	 * bulk operation and escalated to a full re-sync, which is both cheaper and
	 * more correct than replaying thousands of individual upserts.
	 */
	public function persist_changes(): void {
		if ( empty( $this->dirty ) && empty( $this->removed ) ) {
			return;
		}
		$dirty         = array_keys( $this->dirty );
		$removed       = array_keys( $this->removed );
		$this->dirty   = array();
		$this->removed = array();

		// Nothing to keep in sync until the store has synced once.
		if ( ! $this->has_snapshot() ) {
			return;
		}

		if ( count( $dirty ) + count( $removed ) > self::MAX_DELTA_PER_REQUEST ) {
			$this->request_full_sync();
			return;
		}

		$delta   = $this->delta_queue();
		$upserts = array_values( array_unique( array_merge( $delta['upsert'], $dirty ) ) );
		$deletes = array_values( array_unique( array_merge( $delta['delete'], $removed ) ) );

		// A product can legitimately land in BOTH lists within one request, and
		// working out which one is right from here is a trap. Unpublishing fires
		// the status transition (remove) AND the product-save hook (refresh);
		// which arrives first is WooCommerce's business, not ours.
		//
		// So we do not decide here at all. A conflicted id stays an upsert, and
		// the flush — the only place that reads the product's LIVE state at the
		// moment it pushes — turns it into a removal if it is no longer
		// published, or gone entirely. That resolution is correct in both
		// directions (unpublished then republished, or the reverse) and is
		// immune to hook ordering.
		//
		// The previous version applied two opposing rules in sequence: drop
		// conflicts from upserts because a removal wins, then drop them from
		// deletes because an edit wins. Applied one after the other they cancel
		// out, and the id fell out of BOTH lists — a deletion silently lost.
		$conflicts = array_intersect( $upserts, $deletes );
		if ( ! empty( $conflicts ) ) {
			$deletes = array_values( array_diff( $deletes, $conflicts ) );
		}

		if ( count( $upserts ) + count( $deletes ) > self::MAX_DELTA_QUEUE ) {
			$this->request_full_sync();
			return;
		}

		if ( empty( $upserts ) && empty( $deletes ) ) {
			return;
		}

		update_option(
			self::OPT_DELTA,
			array(
				'upsert' => $upserts,
				'delete' => $deletes,
			),
			false
		);

		$this->schedule_delta_flush();
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  FULL SYNC — state machine
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * How many products one batch reads.
	 *
	 * The right number is a property of the HOST and the CATALOG, not of the
	 * plugin: a store of simple products on dedicated infrastructure can take
	 * far more per pass than one whose products carry forty variations each on
	 * entry-level shared hosting. Clamped rather than trusted — a filter
	 * returning 0 would make the run read nothing and never advance its cursor,
	 * which is an infinite loop, and one returning 50,000 would build a payload
	 * the server rejects outright.
	 */
	public function batch_size(): int {
		/**
		 * Filter how many products one catalog-sync batch processes.
		 *
		 * @param int $size Default batch size.
		 */
		$size = (int) apply_filters( 'tryvue_chat_sync_batch_size', self::BATCH_SIZE );
		return max( self::MIN_BATCH_SIZE, min( self::MAX_BATCH_SIZE, $size ) );
	}

	/**
	 * Seconds one batch may spend building its payload before it stops early
	 * and re-queues. Lower it on a host with a short max_execution_time.
	 */
	public function batch_seconds(): int {
		/**
		 * Filter the soft time budget for one catalog-sync batch.
		 *
		 * @param int $seconds Default time budget.
		 */
		$seconds = (int) apply_filters( 'tryvue_chat_sync_batch_seconds', self::BATCH_SECONDS );
		return max( self::MIN_BATCH_SECONDS, min( self::MAX_BATCH_SECONDS, $seconds ) );
	}

	/** Default (idle) run state. */
	private static function blank_state(): array {
		return array(
			'status'      => 'idle', // idle | queued | running | complete | failed
			'run_id'      => '',
			'cursor'      => 0,      // last product id successfully ingested
			'processed'   => 0,
			'total'       => 0,
			'batches'     => 0,
			'started_at'  => 0,
			'heartbeat'   => 0,
			'finished_at' => 0,
			'attempts'    => 0,
			'capped'      => false,
			'error'       => '',
			'source'      => '',
		);
	}

	/** Current run state (never a partial array — always the full shape). */
	public function state(): array {
		$state = get_option( self::OPT_STATE, array() );
		return array_merge( self::blank_state(), is_array( $state ) ? $state : array() );
	}

	/**
	 * Write the run state.
	 *
	 * @param array $changes Fields to merge into the current state.
	 */
	private function set_state( array $changes ): array {
		$state = array_merge( $this->state(), $changes );
		update_option( self::OPT_STATE, $state, false );
		return $state;
	}

	/** Whether a run is currently queued or executing. */
	public function is_running(): bool {
		$state = $this->state();
		return in_array( $state['status'], array( 'queued', 'running' ), true );
	}

	/** Whether a run has gone quiet long enough to be considered stalled. */
	private function is_stalled( array $state ): bool {
		return in_array( $state['status'], array( 'queued', 'running' ), true )
			&& ( time() - (int) $state['heartbeat'] ) > self::STALL_SECONDS;
	}

	/**
	 * Start a full catalog sync in the background.
	 *
	 * Idempotent by design: a run already in flight is left alone (and reported
	 * back) unless it has stalled, in which case this call takes over. That makes
	 * the admin "Sync" button safe to press twice, and makes the maintenance job
	 * safe to run while a manual sync is live.
	 *
	 * @param string $source Who asked: 'manual' | 'cron' | 'auto'.
	 * @return array The (possibly pre-existing) run state.
	 */
	public function start( string $source = 'manual' ): array {
		if ( ! $this->plugin->chat->is_available() ) {
			return $this->set_state(
				array(
					'status' => 'failed',
					'error'  => __( 'The AI Shopping Assistant is not available on this plan.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				)
			);
		}

		$state = $this->state();
		if ( $this->is_running() && ! $this->is_stalled( $state ) ) {
			return $state;
		}

		delete_option( self::OPT_NEEDS_FULL );

		$state = $this->set_state(
			array(
				'status'      => 'queued',
				'run_id'      => wp_generate_uuid4(),
				'cursor'      => 0,
				'processed'   => 0,
				'total'       => $this->count_products(),
				'batches'     => 0,
				'started_at'  => time(),
				'heartbeat'   => time(),
				'finished_at' => 0,
				'attempts'    => 0,
				'capped'      => false,
				'error'       => '',
				'source'      => $source,
			)
		);

		$this->enqueue_batch( $state['run_id'], 0 );
		return $state;
	}

	/**
	 * Process one batch: read products after the cursor, ship them upstream,
	 * then queue the next batch. This is the ONLY place the catalog is written.
	 *
	 * MUTUALLY EXCLUSIVE. The fence below makes a REDELIVERED job harmless, but
	 * it cannot make two batches running AT THE SAME TIME harmless, because both
	 * read the same cursor before either has moved it — so both pass the fence,
	 * both ship the same products, and `processed` is advanced twice for work
	 * done once, which is a progress bar that lies. That is not hypothetical:
	 * nudge() starts a batch inline when a run has gone quiet for 45 seconds,
	 * while a healthy batch is allowed to spend its build budget plus a 60-second
	 * ingest — comfortably longer than the silence that triggers the nudge. The
	 * lock is what makes the two safe to have at once.
	 *
	 * @param array $payload { run: string, cursor: int } — the fence + position.
	 */
	public function run_batch( $payload ): void {
		$payload = is_array( $payload ) ? $payload : array();
		$run_id  = isset( $payload['run'] ) ? (string) $payload['run'] : '';

		$state = $this->state();

		// FENCE. Two independent checks, because two different jobs can be wrong:
		//   - run id: a job left over from a superseded run (the admin restarted
		//     the sync, or a stalled run was taken over) must never write into
		//     the new run's generation;
		//   - cursor: a duplicate job for a position already processed (a
		//     watchdog resume that raced the original, or a WP-Cron replay) must
		//     be a no-op rather than double-counting progress.
		// Together they make the worker safely idempotent under redelivery,
		// which every real queue does sooner or later.
		if ( '' === $run_id || $run_id !== $state['run_id'] ) {
			return;
		}
		if ( isset( $payload['cursor'] ) && (int) $payload['cursor'] !== (int) $state['cursor'] ) {
			return;
		}
		if ( ! in_array( $state['status'], array( 'queued', 'running' ), true ) ) {
			return;
		}
		if ( ! $this->plugin->chat->is_available() ) {
			$this->set_state(
				array(
					'status' => 'failed',
					'error'  => __( 'The AI Shopping Assistant is not available on this plan.', 'mirrolo-virtual-try-on-for-woocommerce' ),
				)
			);
			return;
		}

		// Exactly one batch at a time — see the note on this method.
		if ( ! $this->lock_batch() ) {
			return;
		}
		$next = null;
		try {
			$next = $this->process_batch( $state );
		} finally {
			$this->unlock_batch();
		}

		// Queueing the SUCCESSOR happens outside the lock, and that ordering is
		// the point. A scheduler free to pick the job up the instant it is
		// queued could otherwise reach lock_batch() while this request still
		// held it, be turned away, and leave the run waiting on a watchdog for
		// no reason at all. The window is small; leaving it open buys nothing.
		if ( null !== $next ) {
			$this->enqueue_batch( $run_id, $next );
		}
	}

	/**
	 * The body of one batch, running under the batch lock.
	 *
	 * @param array $state Run state as read by run_batch(), fence already passed.
	 * @return int|null Cursor the NEXT batch should resume from, or null when
	 *                  there is nothing to queue (the run finished, or failed
	 *                  and scheduled its own retry).
	 */
	private function process_batch( array $state ): ?int {
		$cursor = (int) $state['cursor'];
		$state  = $this->set_state(
			array(
				'status'    => 'running',
				'heartbeat' => time(),
			)
		);

		// Read one page of ids by ID cursor rather than by OFFSET: a deep offset
		// degrades badly on large catalogs, and a cursor is stable even when
		// products are created or deleted while the run is in flight.
		$ids = $this->product_ids_after( $cursor, $this->batch_size() );

		$items    = array();
		$deadline = microtime( true ) + $this->batch_seconds();
		$last_id  = $cursor;
		$stopped  = false;
		$last_idx = count( $ids ) - 1;

		foreach ( $ids as $index => $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$items[] = TryVue_Chat_Catalog::item( $product );
			}
			$last_id = $id;

			// Stop early rather than risk a worker timeout; the next batch picks
			// up exactly where this one stopped.
			if ( $index < $last_idx && microtime( true ) > $deadline ) {
				$stopped = true;
				break;
			}
		}

		$is_first  = 0 === $cursor;
		$processed = (int) $state['processed'] + count( $items );

		// A look-ahead of ONE id is what makes `final` trustworthy: we only ever
		// tell the server "sweep everything you did not see" once we have proof
		// there is nothing left to read.
		$has_more = $stopped ? true : ! empty( $this->product_ids_after( $last_id, 1 ) );

		// The abuse safety-valve. Reaching it is not an error — the run ends
		// cleanly and the admin screen says which products were left out.
		if ( $processed >= self::CATALOG_LIMIT ) {
			$has_more = false;
		}

		$is_final = ! $has_more;
		$capped   = (int) $state['total'] > self::CATALOG_LIMIT;

		// The final call must ALWAYS reach the server — even with no items (an
		// all-draft tail, or a catalog that was emptied). That call is what
		// authorises the delete sweep; skipping it would leave products the shop
		// no longer sells live in the assistant forever.
		if ( ! empty( $items ) || $is_final || $is_first ) {
			$result = $this->ingest(
				array(
					'products' => $items,
					'replace'  => $is_first,
					'final'    => $is_final,
				)
			);

			if ( is_wp_error( $result ) ) {
				// fail_batch() schedules its own retry (with backoff) or ends the
				// run, so there is no successor for the caller to queue.
				$this->fail_batch( $state, $result );
				return null;
			}
		}

		$state = $this->set_state(
			array(
				'cursor'    => $last_id,
				'processed' => $processed,
				'batches'   => (int) $state['batches'] + 1,
				'attempts'  => 0,
				'heartbeat' => time(),
				'capped'    => $capped || ! empty( $state['capped'] ),
				'error'     => '',
			)
		);

		if ( $is_final ) {
			$this->complete_run();
			return null;
		}

		return $last_id;
	}

	/**
	 * Take the batch lock, or report that someone else holds it.
	 *
	 * TryVue_Chat_Limits::claim_row() is an atomic test-and-set on the UNIQUE
	 * index over `option_name` — the same primitive the concurrency slots are
	 * built on, and for the same reason: add_option() looks like one and is not
	 * (see the note on that method). The stored value is a timestamp so a lock
	 * left behind by a worker that was killed mid-batch (a fatal error, a host
	 * that reaps long requests) can be reclaimed instead of stopping the sync
	 * forever: a lock nobody can release is worse than the double run it was
	 * meant to prevent.
	 */
	private function lock_batch(): bool {
		$now = time();
		if ( TryVue_Chat_Limits::claim_row( self::OPT_BATCH_LOCK, (string) $now ) ) {
			return true;
		}
		$held = (int) get_option( self::OPT_BATCH_LOCK, 0 );
		if ( $held && ( $now - $held ) > self::BATCH_LOCK_TTL ) {
			update_option( self::OPT_BATCH_LOCK, (string) $now, false );
			return true;
		}
		return false;
	}

	/** Release the batch lock. */
	private function unlock_batch(): void {
		delete_option( self::OPT_BATCH_LOCK );
	}

	/**
	 * An upstream failure: retry with backoff, and only give up after several
	 * attempts. Transient 5xx/network errors are the common case and must not
	 * cost the store its catalog.
	 *
	 * @param array    $state Current state.
	 * @param WP_Error $error The upstream error.
	 */
	private function fail_batch( array $state, WP_Error $error ): void {
		$attempt = (int) $state['attempts'] + 1;

		if ( $attempt < self::MAX_ATTEMPTS ) {
			$this->set_state(
				array(
					'attempts'  => $attempt,
					'heartbeat' => time(),
					'error'     => $error->get_error_message(),
				)
			);
			$delay = self::BACKOFF[ min( $attempt, count( self::BACKOFF ) - 1 ) ];
			$this->enqueue_batch( $state['run_id'], (int) $state['cursor'], $delay );
			return;
		}

		// Out of attempts. The previous snapshot stays live and INTACT — we
		// never sent `final`, so nothing was swept.
		$this->set_state(
			array(
				'status'      => 'failed',
				'finished_at' => time(),
				'heartbeat'   => time(),
				'error'       => $error->get_error_message(),
			)
		);
	}

	/** Mark the run complete and record the freshness stamp. */
	private function complete_run(): void {
		$this->plugin->update_setting( TryVue_Chat::OPT_LAST_SYNC, gmdate( 'c' ) );
		delete_option( self::OPT_NEEDS_FULL );

		// This is usually the step that opens the go-live gate (see
		// TryVue_Chat::is_ready()). The widget's capability snapshot is cached
		// for five minutes, so without this the owner finishes the sync, looks
		// at their shop, sees no assistant, and concludes the sync failed.
		if ( isset( $this->plugin->chat ) ) {
			$this->plugin->chat->flush_config_cache();
			// A run that just walked the whole catalog knows its size better
			// than a cache filled minutes ago.
			$this->plugin->chat->flush_count_cache();
		}

		// The pending delta is deliberately KEPT. It is tempting to clear it —
		// a full run just rewrote everything — but a run walks the catalog in
		// id order over several minutes, so a product edited AFTER the cursor
		// passed it was shipped at its old price and its change is sitting in
		// this queue. Clearing it here would drop that edit on the floor and
		// leave the assistant quoting a stale price until tomorrow's refresh.
		// Re-pushing a handful of already-current products costs nothing; the
		// upserts are idempotent.
		if ( $this->pending_delta_count() > 0 ) {
			$this->schedule_delta_flush( 10 );
		}

		$this->set_state(
			array(
				'status'      => 'complete',
				'finished_at' => time(),
				'heartbeat'   => time(),
				'attempts'    => 0,
				'error'       => '',
			)
		);

		/**
		 * Fires after a full catalog sync completes successfully.
		 *
		 * @param array $state The final run state.
		 */
		do_action( 'tryvue_chat_sync_complete', $this->state() );
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  INCREMENTAL DELTAS
	 * ─────────────────────────────────────────────────────────────────── */

	/** The pending change queue, always in its full shape. */
	private function delta_queue(): array {
		$delta = get_option( self::OPT_DELTA, array() );
		return array(
			'upsert' => isset( $delta['upsert'] ) ? array_map( 'absint', (array) $delta['upsert'] ) : array(),
			'delete' => isset( $delta['delete'] ) ? array_map( 'absint', (array) $delta['delete'] ) : array(),
		);
	}

	/** How many products are waiting to be pushed (admin visibility). */
	public function pending_delta_count(): int {
		$delta = $this->delta_queue();
		return count( $delta['upsert'] ) + count( $delta['delete'] );
	}

	/**
	 * Push the pending incremental changes.
	 *
	 * Runs as a background job so a shopper's page load, an order, or a bulk
	 * edit never waits on an API round-trip.
	 */
	public function flush_delta(): void {
		if ( ! $this->plugin->chat->is_available() || ! $this->has_snapshot() ) {
			return;
		}
		// A full run is rewriting the catalog right now. Stand down and come
		// back after it lands: pushing into a run in flight is wasted work, and
		// the queue must survive so edits made mid-run are not lost.
		if ( $this->is_running() ) {
			$this->schedule_delta_flush( 5 * MINUTE_IN_SECONDS );
			return;
		}
		if ( get_option( self::OPT_NEEDS_FULL ) ) {
			$this->start( 'auto' );
			return;
		}

		$delta = $this->delta_queue();
		if ( empty( $delta['upsert'] ) && empty( $delta['delete'] ) ) {
			return;
		}

		$upserts = array_slice( $delta['upsert'], 0, self::DELTA_BATCH );
		$deletes = array_slice( $delta['delete'], 0, self::DELTA_BATCH );

		$items    = array();
		$vanished = array();
		foreach ( $upserts as $id ) {
			$product = wc_get_product( $id );
			// Defence in depth: the assistant only ever knows parents, so a
			// variation id that slipped into the queue is resolved rather than
			// pushed as a product nobody can find.
			if ( $product && $product->is_type( 'variation' ) ) {
				$parent  = (int) $product->get_parent_id();
				$product = $parent ? wc_get_product( $parent ) : null;
			}
			// Unpublished or deleted between the edit and this flush: the correct
			// incremental action is removal, not an upsert of a hidden product.
			if ( ! $product || 'publish' !== $product->get_status() ) {
				$vanished[] = $id;
				continue;
			}
			$items[] = TryVue_Chat_Catalog::item( $product );
		}

		$removed = array_values( array_unique( array_merge( $deletes, $vanished ) ) );

		$payload = array(
			'products' => $items,
			'replace'  => false,
			'final'    => false,
		);
		// Only sent when there is something to remove. The server validates
		// request bodies strictly, so an empty key is not free: a build that
		// does not know this field would reject the whole push over a list that
		// says nothing.
		if ( ! empty( $removed ) ) {
			$payload['deleted'] = array_map( 'strval', $removed );
		}

		$result = $this->ingest( $payload );

		if ( is_wp_error( $result ) ) {
			// A server that predates incremental deletion rejects the unknown
			// `deleted` key outright, and says so with a 400. Degrade honestly:
			// push the upserts (which it does understand) and escalate to a full
			// re-sync, since on that build only the generation sweep can express
			// a removal. Retrying is safe — an ingest is idempotent.
			if ( 400 === self::error_status( $result ) && isset( $payload['deleted'] ) ) {
				unset( $payload['deleted'] );
				$retry = $this->ingest( $payload );
				if ( ! is_wp_error( $retry ) ) {
					$this->consume_delta( $upserts, $deletes );
					$this->request_full_sync();
					return;
				}
			}

			// Leave the queue intact: maintenance retries it within the hour.
			return;
		}

		$this->consume_delta( $upserts, $deletes );

		// More waiting than one batch could carry — come straight back.
		if ( $this->pending_delta_count() > 0 ) {
			$this->schedule_delta_flush( 10 );
		}
	}

	/**
	 * Drop the ids this flush handled, keeping anything queued since.
	 *
	 * @param int[] $upserts Ids pushed as upserts.
	 * @param int[] $deletes Ids pushed as deletions.
	 */
	private function consume_delta( array $upserts, array $deletes ): void {
		$delta = $this->delta_queue();
		$left  = array(
			'upsert' => array_values( array_diff( $delta['upsert'], $upserts ) ),
			'delete' => array_values( array_diff( $delta['delete'], $deletes ) ),
		);
		if ( empty( $left['upsert'] ) && empty( $left['delete'] ) ) {
			delete_option( self::OPT_DELTA );
			return;
		}
		update_option( self::OPT_DELTA, $left, false );
	}

	/**
	 * Escalate to a full re-sync: the incremental path cannot express what
	 * happened (a bulk import, a mass deletion, an unsupported server).
	 */
	private function request_full_sync(): void {
		update_option( self::OPT_NEEDS_FULL, time(), false );
		delete_option( self::OPT_DELTA );

		// Don't stampede a bulk import with a sync per save: the maintenance job
		// picks this up, and a burst of edits collapses into ONE run.
		$this->schedule_delta_flush( self::DELTA_DEBOUNCE * 5 );
	}

	/** Whether the store has ever completed a sync (nothing to update before). */
	private function has_snapshot(): bool {
		return '' !== (string) $this->plugin->get_setting( TryVue_Chat::OPT_LAST_SYNC, '' );
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  MAINTENANCE — everything recovers without the owner noticing
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * Hourly self-heal:
	 *   - resume a run whose scheduled job was lost (crashed worker, cleared
	 *     cron, a host that killed the queue mid-run);
	 *   - retry a run that failed on a transient upstream error;
	 *   - flush deltas whose own job went missing;
	 *   - refresh the whole catalog once a day so drift can never accumulate;
	 *   - tidy abandoned concurrency slots.
	 */
	public function maintenance(): void {
		TryVue_Chat_Limits::sweep_slots();

		if ( ! $this->plugin->chat->is_available() ) {
			return;
		}

		$state = $this->state();

		// 1. Stalled run → resume from its cursor (NOT from the beginning).
		if ( $this->is_stalled( $state ) ) {
			$this->set_state( array( 'heartbeat' => time() ) );
			$this->enqueue_batch( $state['run_id'], (int) $state['cursor'] );
			return;
		}
		if ( $this->is_running() ) {
			return; // healthy and in flight — leave it alone
		}

		// 2. A failed run is worth one automatic retry per hour: the usual cause
		//    is a transient upstream outage that has since passed.
		if ( 'failed' === $state['status'] && $this->has_snapshot() ) {
			$this->start( 'auto' );
			return;
		}

		// 3. A pending escalation, or deltas whose job was lost.
		if ( get_option( self::OPT_NEEDS_FULL ) ) {
			$this->start( 'auto' );
			return;
		}
		if ( $this->pending_delta_count() > 0 ) {
			$this->flush_delta();
			return;
		}

		// 4. Scheduled freshness. Only for stores that have synced at least once
		//    — an owner who has not onboarded yet is not waiting for this.
		if ( $this->is_stale() ) {
			$this->start( 'cron' );
		}
	}

	/** Whether the snapshot is older than the automatic refresh interval. */
	public function is_stale(): bool {
		$last = (string) $this->plugin->get_setting( TryVue_Chat::OPT_LAST_SYNC, '' );
		if ( '' === $last ) {
			return false;
		}
		$ts = strtotime( $last );
		return $ts && ( time() - $ts ) > self::FULL_SYNC_INTERVAL;
	}

	/**
	 * Nudge a stalled run forward from an admin request.
	 *
	 * Some hosts disable WP-Cron entirely (DISABLE_WP_CRON without a real cron
	 * entry) and never install Action Scheduler's runner correctly. On those
	 * sites a background job would sit forever. Because the admin polls this
	 * module's status endpoint while the sync screen is open, we can run one
	 * batch inline there — bounded by the same time budget, so the request stays
	 * responsive — and the sync completes anyway, just more slowly. A broken
	 * cron becomes a performance characteristic instead of a broken feature.
	 *
	 * The 45-second wait below is politeness, not safety: it keeps this out of
	 * the way on a site where cron works fine. Safety is the batch lock in
	 * run_batch(), which is what guarantees this can never run alongside a
	 * background worker that is simply taking longer than the wait.
	 */
	public function nudge(): void {
		$state = $this->state();
		if ( ! in_array( $state['status'], array( 'queued', 'running' ), true ) ) {
			return;
		}
		// 45s is far longer than a healthy batch takes to hand over, so this
		// never races the background worker on a site where cron is fine.
		if ( ( time() - (int) $state['heartbeat'] ) < 45 ) {
			return;
		}
		$this->run_batch(
			array(
				'run'    => $state['run_id'],
				'cursor' => (int) $state['cursor'],
			)
		);
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  STATUS (admin UI)
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * A complete, UI-ready picture of catalog health.
	 *
	 * Deliberately honest: `partial` is true whenever the snapshot on the server
	 * is not known to be whole, so the screen can never imply "synced" when the
	 * last run died half-way.
	 */
	public function status(): array {
		$state     = $this->state();
		$last_sync = (string) $this->plugin->get_setting( TryVue_Chat::OPT_LAST_SYNC, '' );
		$running   = $this->is_running();
		$total     = (int) $state['total'];
		$processed = (int) $state['processed'];

		$percent = 0;
		if ( $running || 'complete' === $state['status'] ) {
			$percent = $total > 0
				? min( 100, (int) round( ( $processed / $total ) * 100 ) )
				: ( 'complete' === $state['status'] ? 100 : 5 );
		}

		return array(
			'status'       => $state['status'],
			'running'      => $running,
			'stalled'      => $this->is_stalled( $state ),
			'processed'    => $processed,
			'total'        => $total,
			'percent'      => $percent,
			'batches'      => (int) $state['batches'],
			'startedAt'    => (int) $state['started_at'] ? gmdate( 'c', (int) $state['started_at'] ) : '',
			'finishedAt'   => (int) $state['finished_at'] ? gmdate( 'c', (int) $state['finished_at'] ) : '',
			'error'        => (string) $state['error'],
			'source'       => (string) $state['source'],
			'capped'       => ! empty( $state['capped'] ),
			'catalogLimit' => self::CATALOG_LIMIT,
			'lastSync'     => $last_sync,
			'stale'        => $this->is_stale(),
			// True whenever the snapshot on the server is not KNOWN to be whole:
			// a failed run, or changes we could not apply incrementally. The
			// screen must never imply "synced" in either case.
			'partial'      => 'failed' === $state['status'] || (bool) get_option( self::OPT_NEEDS_FULL ),
			'neverSynced'  => '' === $last_sync,
			'pendingDelta' => $this->pending_delta_count(),
			'needsFull'    => (bool) get_option( self::OPT_NEEDS_FULL ),
			'productCount' => $this->count_products(),
			'cronReady'    => $this->scheduler_available(),
			// The EFFECTIVE batch size after filtering and clamping. Reported so
			// a host that tuned it can confirm the value actually in force,
			// rather than the one they believe they set.
			'batchSize'    => $this->batch_size(),
		);
	}

	/* ─────────────────────────────────────────────────────────────────────
	 *  PLUMBING
	 * ─────────────────────────────────────────────────────────────────── */

	/**
	 * Published product ids after a cursor.
	 *
	 * A direct, index-backed query on purpose: WP_Query would hydrate posts and
	 * run meta joins we do not need, and its OFFSET pagination degrades sharply
	 * past a few thousand rows. Products are always posts (HPOS moves ORDERS,
	 * not products), so this stays correct on HPOS stores.
	 *
	 * @param int $after Cursor: return ids strictly greater than this.
	 * @param int $limit How many ids to read.
	 * @return int[]
	 */
	private function product_ids_after( int $after, int $limit ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- id-only sweep over the whole catalog; WP_Query would hydrate every post, and a cached answer would ship a stale catalog.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_type = 'product' AND post_status = 'publish' AND ID > %d
				 ORDER BY ID ASC LIMIT %d",
				$after,
				$limit
			)
		);
		return array_map( 'absint', (array) $ids );
	}

	/** Published product count — what a full run will actually ship. */
	public function count_products(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- id-only sweep over the whole catalog; WP_Query would hydrate every post, and a cached answer would ship a stale catalog.
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'"
		);
	}

	/**
	 * Send one ingest request, with the delta hooks muted.
	 *
	 * Reading a product can lazily initialise WooCommerce data stores and, with
	 * some extensions, trigger a save — which would mark the product dirty from
	 * inside the sync itself and queue infinite work. The guard makes ingestion
	 * a strictly one-way operation.
	 *
	 * @param array $body Ingest payload.
	 * @return array|WP_Error
	 */
	private function ingest( array $body ) {
		$this->syncing = true;
		$result        = $this->plugin->api->post( '/chat/ingest', $body, 60 );
		$this->syncing = false;

		return $result;
	}

	/**
	 * HTTP status carried by an upstream error, or 0 when it was a transport
	 * failure (DNS, timeout) that never reached the server.
	 *
	 * @param WP_Error $error Upstream error.
	 */
	private static function error_status( WP_Error $error ): int {
		$data = $error->get_error_data();
		return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
	}

	/** Whether a real background scheduler is available on this site. */
	private function scheduler_available(): bool {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			return true;
		}
		return ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );
	}

	/**
	 * Queue the next batch.
	 *
	 * Action Scheduler (bundled with WooCommerce) is preferred: it has a real
	 * queue, retries, an admin UI and it does not depend on a visitor arriving
	 * at the right moment. WP-Cron is the fallback for the rare install where
	 * it is unavailable.
	 *
	 * @param string $run_id Run fence.
	 * @param int    $cursor Position to resume from.
	 * @param int    $delay  Seconds to wait.
	 */
	private function enqueue_batch( string $run_id, int $cursor, int $delay = 0 ): void {
		$this->enqueue(
			self::HOOK_BATCH,
			array(
				array(
					'run'    => $run_id,
					'cursor' => $cursor,
					// Makes each scheduled job's arguments unique. WP-Cron
					// silently DROPS a duplicate event with identical arguments
					// inside a ten-minute window — which is exactly what a retry
					// or a watchdog resume looks like, so without this the
					// fallback scheduler would quietly refuse to reschedule the
					// very jobs that exist to recover from failure.
					'at'     => time(),
				),
			),
			$delay
		);
	}

	/**
	 * Queue an incremental flush, unless one is already waiting.
	 *
	 * @param int|null $delay Seconds to wait (defaults to the debounce window).
	 */
	private function schedule_delta_flush( ?int $delay = null ): void {
		$delay = null === $delay ? self::DELTA_DEBOUNCE : $delay;

		if ( function_exists( 'as_has_scheduled_action' ) ) {
			if ( as_has_scheduled_action( self::HOOK_DELTA, null, self::AS_GROUP ) ) {
				return;
			}
		} elseif ( wp_next_scheduled( self::HOOK_DELTA ) ) {
			return;
		}

		$this->enqueue( self::HOOK_DELTA, array(), $delay );
	}

	/**
	 * Schedule a one-off background job.
	 *
	 * @param string $hook  Hook name.
	 * @param array  $args  Positional callback arguments.
	 * @param int    $delay Seconds from now.
	 */
	private function enqueue( string $hook, array $args, int $delay = 0 ): void {
		$when = time() + max( 0, $delay );

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( $when, $hook, $args, self::AS_GROUP );
			return;
		}

		wp_schedule_single_event( $when, $hook, $args );
		// WP-Cron only fires on a page load; ask for one now so an immediate
		// job does not wait for the next visitor.
		if ( 0 === $delay && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			spawn_cron();
		}
	}

	/**
	 * Keep the hourly maintenance job scheduled (self-heal).
	 *
	 * Deliberately cheap to CALL: the check itself is a database query, and this
	 * runs on `init`. Storefront requests skip it entirely — a shopper's page
	 * load has no business paying for our cron bookkeeping — and even in
	 * admin/cron contexts a transient limits it to roughly once an hour. The
	 * maintenance job is the module's self-healing backstop, so it must be
	 * re-created when an optimiser plugin clears the cron table; it just does
	 * not need to be verified on every single request to do that.
	 */
	public function ensure_scheduled(): void {
		if ( ! is_admin() && ! wp_doing_cron() ) {
			return;
		}
		if ( get_transient( 'tryvue_chat_sched_ok' ) ) {
			return;
		}
		set_transient( 'tryvue_chat_sched_ok', 1, HOUR_IN_SECONDS );

		if ( function_exists( 'as_has_scheduled_action' ) ) {
			if ( ! as_has_scheduled_action( self::HOOK_MAINTENANCE, null, self::AS_GROUP ) ) {
				as_schedule_recurring_action( time() + HOUR_IN_SECONDS, HOUR_IN_SECONDS, self::HOOK_MAINTENANCE, array(), self::AS_GROUP );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::HOOK_MAINTENANCE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK_MAINTENANCE );
		}
	}

	/**
	 * Cancel every scheduled job this module owns (deactivation / uninstall).
	 *
	 * wp_unschedule_hook(), NOT wp_clear_scheduled_hook(). The latter only
	 * removes events whose arguments MATCH the ones it is given, and defaults to
	 * an empty set — while every batch job carries `{ run, cursor, at }` (see
	 * enqueue_batch(), where those arguments are what make a retry schedulable
	 * at all). So the call meant to clean the cron table walked straight past
	 * the only jobs this engine ever queues, and a deactivated plugin left its
	 * batches sitting there. They were harmless — the run-id fence turns an
	 * orphan into a no-op, and after uninstall there is no state left to match —
	 * but "harmless rows nobody can account for" is not what a clean uninstall
	 * means to the person reading their cron table.
	 */
	public static function unschedule_all(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			// Action Scheduler treats an empty args array as "no filter", so
			// this already cancelled every batch regardless of its arguments.
			as_unschedule_all_actions( self::HOOK_BATCH, array(), self::AS_GROUP );
			as_unschedule_all_actions( self::HOOK_DELTA, array(), self::AS_GROUP );
			as_unschedule_all_actions( self::HOOK_MAINTENANCE, array(), self::AS_GROUP );
		}
		wp_unschedule_hook( self::HOOK_BATCH );
		wp_unschedule_hook( self::HOOK_DELTA );
		wp_unschedule_hook( self::HOOK_MAINTENANCE );
	}
}
