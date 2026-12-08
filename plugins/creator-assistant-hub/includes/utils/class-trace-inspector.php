<?php
/**
 * Call stack inspection.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

/**
 * Walks a backtrace from the most recent frame to the least recent one.
 *
 * Use it only when a public API gives no other way to know the context code
 * runs in: the call stack is an implementation detail of WordPress and can
 * change between versions without notice. The API mirrors
 * WP_HTML_Tag_Processor: next_frame() moves on, the getters read the
 * current frame.
 *
 * Adapted from a utility the author wrote for another project, without the
 * parts nothing here needs (traces of exceptions, file of top-level code).
 *
 * Closures cannot be told apart in a trace: their callable is never
 * available, and a Closure cannot be passed to next_frame().
 */
final class Trace_Inspector {

	public const FUNCTION_CALL        = 1;
	public const INSTANCE_METHOD_CALL = 2;
	public const STATIC_METHOD_CALL   = 3;
	public const STATEMENT_CALL       = 4;

	/**
	 * Frames not visited yet.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $trace;

	/**
	 * Current frame, null before the first next_frame() and after the last.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $frame = null;

	/**
	 * Type of the current frame, one of the *_CALL constants, 0 without a frame.
	 *
	 * @var int
	 */
	private int $type = 0;

	/**
	 * Whether the current frame has everything get_callable() needs.
	 *
	 * @var bool
	 */
	private bool $callable_available = false;

	/**
	 * Captures the call stack of the caller.
	 *
	 * @param int $limit Optional. Frames to keep, 0 for all. Default 0.
	 *
	 * @return self
	 */
	public static function from_backtrace( int $limit = 0 ): self {
		// Design decision: a limit keeps the cost low on hooks that run many
		// times per page (the_content in an archive), where only the first
		// frames matter. One more frame for this method, removed below.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Reading the caller of a hook is the purpose of this class.
		$trace = debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, $limit > 0 ? $limit + 1 : 0 );

		array_shift( $trace );

		return new self( $trace );
	}

	/**
	 * Keeps the frames to visit.
	 *
	 * @param array<int, array<string, mixed>> $trace Frames, most recent first.
	 */
	private function __construct( array $trace ) {
		$this->trace = array_values( $trace );
	}

	/**
	 * Moves to the next frame, or to the next frame of $query.
	 *
	 * $query may name a function not declared yet, or a private method: it
	 * is compared, never called.
	 *
	 * An instance-method frame matches only array( $same_object, 'method' ): to find one by class, walk the frames and test get_callable()[0] with instanceof.
	 *
	 * @param string|array|null $query Optional. Callable to look for, null for the next frame. Default null.
	 *
	 * @return bool Whether a frame was found; false at the end of the trace.
	 */
	public function next_frame( $query = null ): bool {
		$this->step();

		if ( null === $query ) {
			return null !== $this->frame;
		}

		while ( null !== $this->frame ) {
			if ( $this->get_callable() === $query ) {
				return true;
			}

			$this->step();
		}

		return false;
	}

	/**
	 * Callable of the current frame: a function name, array( object, method )
	 * or array( class, method ).
	 *
	 * @return string|array|null Null without a frame, for a closure and for include/eval.
	 */
	public function get_callable() {
		if ( null === $this->frame || ! $this->callable_available ) {
			return null;
		}

		$function = $this->frame['function'];

		if ( isset( $this->frame['object'] ) ) {
			return array( $this->frame['object'], $function );
		}

		if ( isset( $this->frame['class'] ) ) {
			return array( $this->frame['class'], $function );
		}

		return $function;
	}

	/**
	 * Type of the current frame.
	 *
	 * @return int|null One of the *_CALL constants, null without a frame.
	 */
	public function get_type(): ?int {
		return null === $this->frame ? null : $this->type;
	}

	/**
	 * Arguments of the current call.
	 *
	 * @return array|null Null without a frame or when PHP did not record them (eval).
	 */
	public function get_arguments(): ?array {
		if ( null === $this->frame ) {
			return null;
		}

		return $this->frame['args'] ?? null;
	}

	/**
	 * Advances to the next frame and classifies it.
	 *
	 * @return void
	 */
	private function step(): void {
		$frame = array_shift( $this->trace );

		if ( null === $frame ) {
			$this->frame              = null;
			$this->type               = 0;
			$this->callable_available = false;

			return;
		}

		$this->frame = $frame;
		$function    = (string) $frame['function'];
		$type        = $frame['type'] ?? null;

		// Closures first: a closure declared in a class also has a "type".
		// "{closure" covers "{closure}" and "Namespace\{closure}" before PHP
		// 8.4 and "{closure:function():12}" from 8.4 on; no other function
		// name can contain a curly brace.
		if ( false !== strpos( $function, '{closure' ) ) {
			$this->type               = self::FUNCTION_CALL;
			$this->callable_available = false;
		} elseif ( '->' === $type ) {
			$this->type               = self::INSTANCE_METHOD_CALL;
			$this->callable_available = isset( $frame['object'] );
		} elseif ( '::' === $type ) {
			$this->type               = self::STATIC_METHOD_CALL;
			$this->callable_available = true;
		} elseif ( in_array( $function, array( 'eval', 'include', 'include_once', 'require', 'require_once' ), true ) ) {
			$this->type               = self::STATEMENT_CALL;
			$this->callable_available = false;
		} else {
			$this->type               = self::FUNCTION_CALL;
			$this->callable_available = true;
		}
	}
}
