<?php
/**
 * Services shared by the dispatcher, uploader, poller and queue manager.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Api\Client;
use TagDuck\Api\RateLimiter;
use TagDuck\Connection\ConnectionTester;
use TagDuck\Db\JobRepository;
use TagDuck\Scheduler;
use TagDuck\Security\KeyStore;

defined( 'ABSPATH' ) || exit;

/**
 * Plain service holder (no container). Tests replace the parts they need.
 */
class Runtime {

	/**
	 * Key store.
	 *
	 * @var KeyStore
	 */
	public KeyStore $keys;

	/**
	 * Attachment post meta.
	 *
	 * @var AttachmentStore
	 */
	public AttachmentStore $attachments;

	/**
	 * Job table.
	 *
	 * @var JobRepository
	 */
	public JobRepository $jobs;

	/**
	 * Action Scheduler wrapper.
	 *
	 * @var Scheduler
	 */
	public Scheduler $scheduler;

	/**
	 * Pause state.
	 *
	 * @var Pause
	 */
	public Pause $pause;

	/**
	 * Global gates.
	 *
	 * @var Gates
	 */
	public Gates $gates;

	/**
	 * Dispatcher lock.
	 *
	 * @var Lock
	 */
	public Lock $lock;

	/**
	 * Engine bookkeeping.
	 *
	 * @var EngineState
	 */
	public EngineState $engine;

	/**
	 * `/me` reader.
	 *
	 * @var ConnectionTester
	 */
	public ConnectionTester $tester;

	/**
	 * Rate-limit pacing.
	 *
	 * @var RateLimiter
	 */
	public RateLimiter $limiter;

	/**
	 * File selection.
	 *
	 * @var FileSelector
	 */
	public FileSelector $files;

	/**
	 * Builds the client (tests).
	 *
	 * @var (callable(string):Client)|null
	 */
	private $client_factory;

	/**
	 * Returns the current time (tests).
	 *
	 * @var (callable():int)|null
	 */
	private $clock;

	/**
	 * Constructor; every service can be replaced (tests).
	 *
	 * @param KeyStore|null                  $keys           Key store.
	 * @param AttachmentStore|null           $attachments    Attachment store.
	 * @param JobRepository|null             $jobs           Job table.
	 * @param Scheduler|null                 $scheduler      Scheduler.
	 * @param Pause|null                     $pause          Pause state.
	 * @param Lock|null                      $lock           Dispatcher lock.
	 * @param EngineState|null               $engine         Engine bookkeeping.
	 * @param ConnectionTester|null          $tester         `/me` reader.
	 * @param RateLimiter|null               $limiter        Pacing.
	 * @param FileSelector|null              $files          File selection.
	 * @param (callable(string):Client)|null $client_factory Client factory taking the key.
	 * @param (callable():int)|null          $clock          Clock.
	 */
	public function __construct(
		?KeyStore $keys = null,
		?AttachmentStore $attachments = null,
		?JobRepository $jobs = null,
		?Scheduler $scheduler = null,
		?Pause $pause = null,
		?Lock $lock = null,
		?EngineState $engine = null,
		?ConnectionTester $tester = null,
		?RateLimiter $limiter = null,
		?FileSelector $files = null,
		?callable $client_factory = null,
		?callable $clock = null
	) {
		$this->keys           = $keys ?? new KeyStore();
		$this->attachments    = $attachments ?? new AttachmentStore();
		$this->jobs           = $jobs ?? new JobRepository();
		$this->scheduler      = $scheduler ?? new Scheduler();
		$this->pause          = $pause ?? new Pause();
		$this->gates          = new Gates( $this->keys );
		$this->lock           = $lock ?? new Lock();
		$this->engine         = $engine ?? new EngineState();
		$this->tester         = $tester ?? new ConnectionTester( $this->keys );
		$this->limiter        = $limiter ?? new RateLimiter();
		$this->files          = $files ?? new FileSelector();
		$this->client_factory = $client_factory;
		$this->clock          = $clock;
	}

	/**
	 * API client for the stored key, null when there is no readable key.
	 *
	 * @return Client|null
	 */
	public function client(): ?Client {
		$key = $this->keys->get();
		if ( null === $key ) {
			return null;
		}

		return null !== $this->client_factory ? ( $this->client_factory )( $key ) : new Client( $key );
	}

	/**
	 * Current Unix time.
	 *
	 * @return int
	 */
	public function now(): int {
		return null !== $this->clock ? ( $this->clock )() : time();
	}
}
