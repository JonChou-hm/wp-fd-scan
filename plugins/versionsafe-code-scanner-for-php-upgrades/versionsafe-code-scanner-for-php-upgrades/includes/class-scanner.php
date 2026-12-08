<?php
/**
 * Static PHP compatibility scanner (tokenizer based — never executes scanned code).
 *
 * Runs on PHP 7.4 → 8.x. Uses token_get_all() and normalizes the token differences between
 * versions (PHP 8 emits namespaced names as single tokens, PHP 7 as T_STRING/T_NS_SEPARATOR runs).
 *
 * @package Versionsafe
 */

namespace Versionsafe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Scanner {

	const SEVERITY_ERROR   = 'error';   // Breaks (fatal / parse error) on the target version.
	const SEVERITY_WARNING = 'warning'; // Deprecated on the target version: still works, logs notices.

	/** @var array Rules (see rules.php). */
	private $rules;

	public function __construct( array $rules ) {
		$this->rules = $rules + array(
			'functions'         => array(),
			'classes'           => array(),
			'constants'         => array(),
			'class_constants'   => array(),
			'ini'               => array(),
			'function_prefixes' => array(),
			'new_functions'     => array(),
			'casts'             => array(),
			'syntax'            => array(),
		);
	}

	/**
	 * Scan one file's source.
	 *
	 * @param string $code           PHP source.
	 * @param string $target_version e.g. '8.4'.
	 * @param array  $context        'declared_functions' => [lowercase global function names the component defines (polyfills)].
	 * @return array[] Findings: line, rule, kind, symbol, severity, since, guarded, replacement.
	 */
	public function scan_code( $code, $target_version, array $context = array() ) {
		$declared = isset( $context['declared_functions'] ) ? $context['declared_functions'] : array();
		$tokens   = self::tokenize( $code );
		$findings = array();
		$count    = count( $tokens );
		$ctx      = array(
			'guards'    => self::name_guards( $tokens ),
			'versioned' => self::version_guarded_ranges( $tokens ),
			'namespace' => '',
			'imports'   => array(),
		);
		$string = ''; // '' | '"' | 'heredoc' | '`' — where we are lexically.

		for ( $i = 0; $i < $count; $i++ ) {
			$t = $tokens[ $i ];

			// Track string context so a ` inside "..." or a heredoc is not mistaken for shell execution.
			if ( '"' === $t[0] && '`' !== $string && 'heredoc' !== $string ) {
				$string = '"' === $string ? '' : '"';
				continue;
			}
			if ( 'T_START_HEREDOC' === $t[0] ) {
				$string = 'heredoc';
				continue;
			}
			if ( 'T_END_HEREDOC' === $t[0] ) {
				$string = '';
				continue;
			}
			if ( '`' === $t[0] && '"' !== $string && 'heredoc' !== $string ) {
				if ( '' === $string ) {
					$this->add( $findings, 'syntax', 'backtick_operator', '`...` shell execution', $t[2], $target_version );
				}
				$string = '`' === $string ? '' : '`';
				continue;
			}

			if ( 'T_NAMESPACE' === $t[0] ) {
				$n                = self::next_index( $tokens, $i );
				$ctx['namespace'] = ( null !== $n && 'NAME' === $tokens[ $n ][0] ) ? ltrim( $tokens[ $n ][1], '\\' ) : '';
				$ctx['imports']   = array();
				continue;
			}
			if ( 'T_USE' === $t[0] ) {
				self::read_import( $tokens, $i, $ctx['imports'] );
				continue;
			}
			if ( 'NAME' === $t[0] ) {
				$this->check_name( $tokens, $i, $target_version, $declared, $ctx, $findings );
				continue;
			}
			if ( 'T_DOLLAR_OPEN_CURLY_BRACES' === $t[0] ) {
				$this->add( $findings, 'syntax', 'dollar_brace_interpolation', '"${...}" string interpolation', $t[2], $target_version );
			} elseif ( self::is_cast( $t ) ) {
				$cast = strtolower( preg_replace( '/[\s()]/', '', $t[1] ) );
				$this->add( $findings, 'casts', $cast, '(' . $cast . ') cast', $t[2], $target_version );
			} elseif ( in_array( $t[0], array( 'T_FUNCTION', 'T_FN' ), true ) ) {
				$this->check_parameters( $tokens, $i, $target_version, $findings );
			}
		}

		// "Cannot redeclare": a global function whose name PHP later added as a built-in.
		foreach ( self::global_function_declarations( $tokens ) as $lower => $decl ) {
			$this->add( $findings, 'new_functions', $lower, 'function ' . $decl['name'] . '()', $decl['line'], $target_version, self::in_ranges( $ctx['versioned'], $decl['index'] ), isset( $ctx['guards']['function'][ $lower ] ) );
		}
		return $findings;
	}

	/**
	 * Global (non-namespaced, non-method) function names a file declares — used so a component's own
	 * polyfills (e.g. `function each() {}`) don't get reported as calls to removed functions.
	 */
	public static function declared_functions( $code ) {
		return array_map(
			static function () {
				return true;
			},
			self::global_function_declarations( self::tokenize( $code ) )
		);
	}

	/**
	 * Global (non-namespaced, non-method, non-closure) function declarations: lowercase name => [name, line].
	 */
	private static function global_function_declarations( array $tokens ) {
		$out           = array();
		$depth         = 0;
		$class_depths  = array(); // Brace depth at which each open class body started.
		$pending_class = false;
		$namespaced    = false;
		$count         = count( $tokens );

		for ( $i = 0; $i < $count; $i++ ) {
			$t = $tokens[ $i ];
			switch ( $t[0] ) {
				case 'T_NAMESPACE':
					$n = self::next_index( $tokens, $i );
					// `namespace Foo;` / `namespace Foo {` → namespaced; `namespace {` → global.
					$namespaced = null !== $n && 'NAME' === $tokens[ $n ][0];
					break;
				case 'T_CLASS':
				case 'T_TRAIT':
				case 'T_INTERFACE':
				case 'T_ENUM':
					$p = self::prev_index( $tokens, $i );
					if ( null === $p || 'T_DOUBLE_COLON' !== $tokens[ $p ][0] ) {
						$pending_class = true;
					}
					break;
				case 'T_CURLY_OPEN':
				case 'T_DOLLAR_OPEN_CURLY_BRACES':
					$depth++;
					break;
				case 'T_FUNCTION':
					if ( ! $class_depths && ! $namespaced ) {
						$n = self::next_index( $tokens, $i );
						if ( null !== $n && '&' === $tokens[ $n ][1] ) {
							$n = self::next_index( $tokens, $n );
						}
						if ( null !== $n && 'NAME' === $tokens[ $n ][0] && false === strpos( $tokens[ $n ][1], '\\' ) ) {
							$out[ strtolower( $tokens[ $n ][1] ) ] = array(
								'name'  => $tokens[ $n ][1],
								'line'  => $tokens[ $n ][2],
								'index' => $n,
							);
						}
					}
					break;
				default:
					if ( '{' === $t[0] ) {
						if ( $pending_class ) {
							$class_depths[] = $depth;
							$pending_class  = false;
						}
						$depth++;
					} elseif ( '}' === $t[0] ) {
						$depth--;
						if ( $class_depths && end( $class_depths ) === $depth ) {
							array_pop( $class_depths );
						}
					}
			}
		}
		return $out;
	}

	// ---------------------------------------------------------------------------------------------

	private function check_name( array $tokens, $i, $target_version, array $declared, array $ctx, array &$findings ) {
		$t    = $tokens[ $i ];
		$p    = self::prev_index( $tokens, $i );
		$n    = self::next_index( $tokens, $i );
		$prev = null !== $p ? $tokens[ $p ] : null;
		$next = null !== $n ? $tokens[ $n ] : null;

		$prev_type = null !== $prev ? $prev[0] : '';
		// Declarations, members, imports: never global symbol uses.
		if ( in_array( $prev_type, array( 'T_FUNCTION', 'T_CONST', 'T_CLASS', 'T_INTERFACE', 'T_TRAIT', 'T_ENUM', 'T_NAMESPACE', 'T_USE', 'T_GOTO', 'T_OBJECT_OPERATOR', 'T_NULLSAFE_OBJECT_OPERATOR', 'T_DOUBLE_COLON', 'T_INSTEADOF', 'T_AS' ), true ) ) {
			return;
		}
		$versioned = self::in_ranges( $ctx['versioned'], $i );
		$is_call   = null !== $next && '(' === $next[0] && 'T_NEW' !== $prev_type;
		$is_class  = ( null !== $next && ( 'T_DOUBLE_COLON' === $next[0] || ( '(' === $next[0] && 'T_NEW' === $prev_type ) ) )
			|| in_array( $prev_type, array( 'T_NEW', 'T_EXTENDS', 'T_IMPLEMENTS', 'T_INSTANCEOF' ), true )
			|| ( null !== $prev && ',' === $prev[0] && self::in_implements_list( $tokens, $i ) );

		if ( $is_class ) {
			// Unqualified class names inside a namespace refer to that namespace unless imported.
			$class = self::resolve_class( $t[1], $ctx );
			if ( null === $class ) {
				return;
			}
			$lower = strtolower( $class );
			$this->add( $findings, 'classes', $lower, $class, $t[2], $target_version, $versioned, isset( $ctx['guards']['class'][ $lower ] ) );
			if ( null !== $next && 'T_DOUBLE_COLON' === $next[0] ) {
				$c = self::next_index( $tokens, $n );
				if ( null !== $c && 'NAME' === $tokens[ $c ][0] ) {
					$after = self::next_index( $tokens, $c );
					if ( null === $after || '(' !== $tokens[ $after ][0] ) {
						$key = $lower . '::' . $tokens[ $c ][1];
						$stmt = self::statement_guard( $tokens, $i, $key );
						$this->add( $findings, 'class_constants', $key, $class . '::' . $tokens[ $c ][1], $t[2], $target_version, $versioned || 'version' === $stmt, isset( $ctx['guards']['constant'][ $key ] ) || 'name' === $stmt );
					}
				}
			}
			return;
		}

		// Functions and constants fall back to the global namespace, so only fully qualified
		// non-global names (Foo\bar) are skipped.
		$global = self::global_name( $t[1] );
		if ( null === $global ) {
			return;
		}
		$lower = strtolower( $global );

		if ( $is_call ) {
			if ( isset( $declared[ $lower ] ) ) {
				return; // The component defines it itself (polyfill).
			}
			$stmt    = self::statement_guard( $tokens, $i, $lower );
			$by_ver  = $versioned || 'version' === $stmt;
			$by_name = isset( $ctx['guards']['function'][ $lower ] ) || 'name' === $stmt;
			if ( isset( $this->rules['functions'][ $lower ] ) ) {
				$this->add( $findings, 'functions', $lower, $global . '()', $t[2], $target_version, $by_ver, $by_name );
			} else {
				foreach ( $this->rules['function_prefixes'] as $prefix => $rule ) {
					if ( 0 === strpos( $lower, $prefix ) ) {
						$this->add( $findings, 'function_prefixes', $prefix, $global . '()', $t[2], $target_version, $by_ver, $by_name );
						break;
					}
				}
			}
			// Only changing a removed/deprecated setting matters; reading it (ini_get) is harmless.
			if ( 'ini_set' === $lower || 'ini_alter' === $lower ) {
				$arg = self::next_index( $tokens, $n );
				if ( null !== $arg && 'T_CONSTANT_ENCAPSED_STRING' === $tokens[ $arg ][0] ) {
					$setting = strtolower( substr( $tokens[ $arg ][1], 1, -1 ) );
					$this->add( $findings, 'ini', $setting, $global . "( '" . $setting . "' )", $t[2], $target_version, $versioned );
				}
			}
			return;
		}
		// Constants are case-sensitive.
		if ( isset( $this->rules['constants'][ $global ] ) ) {
			$stmt = self::statement_guard( $tokens, $i, $global );
			$this->add( $findings, 'constants', $global, $global, $t[2], $target_version, $versioned || 'version' === $stmt, isset( $ctx['guards']['constant'][ $global ] ) || 'name' === $stmt );
		}
	}

	/** Resolve a class reference to a global class name, or null if it lives in a namespace. */
	private static function resolve_class( $name, array $ctx ) {
		if ( '\\' === $name[0] ) {
			return self::global_name( $name );
		}
		if ( false !== strpos( $name, '\\' ) ) {
			// Qualified (Foo\Bar): global only if Foo is imported as a global alias — not a removed-class case.
			return null;
		}
		$lower = strtolower( $name );
		if ( in_array( $lower, array( 'self', 'static', 'parent' ), true ) ) {
			return null;
		}
		if ( isset( $ctx['imports'][ $lower ] ) ) {
			return self::global_name( '\\' . $ctx['imports'][ $lower ] );
		}
		return '' === $ctx['namespace'] ? $name : null;
	}

	/** Record `use Foo\Bar as Baz;` / `use Normalizer;` class imports (alias lowercase => FQN). Skips closures and use function/const. */
	private static function read_import( array $tokens, $i, array &$imports ) {
		$p = self::prev_index( $tokens, $i );
		if ( null !== $p && ')' === $tokens[ $p ][0] ) {
			return; // Closure: function () use ( $x ).
		}
		$count = count( $tokens );
		$name  = null;
		$alias = null;
		for ( $j = $i + 1; $j < $count; $j++ ) {
			$tt = $tokens[ $j ];
			if ( self::is_trivia( $tt ) ) {
				continue;
			}
			if ( in_array( $tt[0], array( 'T_FUNCTION', 'T_CONST' ), true ) ) {
				return;
			}
			if ( 'NAME' === $tt[0] ) {
				if ( null === $name ) {
					$name = ltrim( $tt[1], '\\' );
				} else {
					$alias = $tt[1];
				}
				continue;
			}
			if ( 'T_AS' === $tt[0] ) {
				continue;
			}
			if ( ',' === $tt[0] || ';' === $tt[0] ) {
				if ( null !== $name && false === strpos( $name, '{' ) ) {
					$parts                                = explode( '\\', $name );
					$imports[ strtolower( null !== $alias ? $alias : end( $parts ) ) ] = $name;
				}
				if ( ';' === $tt[0] ) {
					return;
				}
				$name  = null;
				$alias = null;
				continue;
			}
			return; // Group use `{` or anything unexpected: ignore.
		}
	}

	/**
	 * Names checked with function_exists / is_callable / defined / class_exists / interface_exists
	 * anywhere in the file: ['function' => [lower => true], 'constant' => [exact|lowerclass::CONST => true], 'class' => [lower => true]].
	 */
	private static function name_guards( array $tokens ) {
		$out   = array( 'function' => array(), 'constant' => array(), 'class' => array() );
		$map   = array( 'function_exists' => 'function', 'is_callable' => 'function', 'defined' => 'constant', 'class_exists' => 'class', 'interface_exists' => 'class' );
		$count = count( $tokens );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( 'NAME' !== $tokens[ $i ][0] ) {
				continue;
			}
			$fn = strtolower( ltrim( $tokens[ $i ][1], '\\' ) );
			if ( ! isset( $map[ $fn ] ) ) {
				continue;
			}
			$open = self::next_index( $tokens, $i );
			$arg  = null !== $open && '(' === $tokens[ $open ][0] ? self::next_index( $tokens, $open ) : null;
			if ( null === $arg || 'T_CONSTANT_ENCAPSED_STRING' !== $tokens[ $arg ][0] ) {
				continue;
			}
			$kind                    = $map[ $fn ];
			$out[ $kind ][ self::guard_literal( $tokens[ $arg ][1], $kind ) ] = true;
		}
		return $out;
	}

	/**
	 * Token ranges that only run on some PHP versions, judged by the direction of the version test:
	 * - `if ( <older-PHP test> ) { A } else { B }` → A is version-guarded, B is not (B runs on new PHP).
	 * - `if ( <newer-PHP test> ) { A } else { B }` → B (and later elseif/else branches) is guarded, A is not.
	 * - `if ( <newer-PHP test> ) { return; }` → the rest of the enclosing block (file or function) only runs on
	 *   older PHP (the polyfill bootstrap pattern). `if ( PHP_VERSION_ID < 70400 ) { return; }` is NOT a guard.
	 * Unclear tests (no recognisable direction) guard the if-body only.
	 */
	private static function version_guarded_ranges( array $tokens ) {
		$ranges   = array();
		$count    = count( $tokens );
		$close_of = array(); // Index of each `{` => its `}`.
		$encloser = array(); // Index of each `if` => innermost enclosing `{` (null at top level).
		$stack    = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$type = $tokens[ $i ][0];
			if ( '{' === $type || 'T_CURLY_OPEN' === $type || 'T_DOLLAR_OPEN_CURLY_BRACES' === $type ) {
				$stack[] = $i;
			} elseif ( '}' === $type ) {
				if ( $stack ) {
					$close_of[ array_pop( $stack ) ] = $i;
				}
			} elseif ( 'T_IF' === $type ) {
				$encloser[ $i ] = $stack ? end( $stack ) : null;
			}
		}

		foreach ( $encloser as $i => $parent ) {
			$cond = self::condition( $tokens, $i );
			if ( null === $cond ) {
				continue;
			}
			$body = self::next_index( $tokens, $cond[1] );
			if ( null === $body ) {
				continue;
			}
			$end        = self::body_end( $tokens, $body, $close_of );
			$sig        = self::significant( $tokens, $cond[0], $cond[1] );
			$is_version = self::is_version_test( $sig );
			$all_newer  = $is_version && self::newer_implies( $sig ); // True on every newer PHP.
			if ( $is_version && ! self::implies_newer( $sig ) ) {
				$ranges[] = array( $body, $end );
			}
			$first = self::next_index( $tokens, '{' === $tokens[ $body ][0] ? $body : $cond[1] );
			if ( $all_newer && null !== $first && in_array( $tokens[ $first ][0], array( 'T_RETURN', 'T_EXIT' ), true ) ) {
				$ranges[] = array( $end, null !== $parent && isset( $close_of[ $parent ] ) ? $close_of[ $parent ] : $count - 1 );
			}

			// elseif / else branches (brace form).
			$seen_newer = $all_newer;
			$cur        = $end;
			while ( '}' === $tokens[ $cur ][0] ) {
				$n = self::next_index( $tokens, $cur );
				if ( null === $n ) {
					break;
				}
				$c2 = null;
				if ( 'T_ELSEIF' === $tokens[ $n ][0] ) {
					$c2 = self::condition( $tokens, $n );
					$b  = null === $c2 ? null : self::next_index( $tokens, $c2[1] );
				} elseif ( 'T_ELSE' === $tokens[ $n ][0] ) {
					$b = self::next_index( $tokens, $n );
					if ( null !== $b && 'T_IF' === $tokens[ $b ][0] ) {
						$c2 = self::condition( $tokens, $b );
						$b  = null === $c2 ? null : self::next_index( $tokens, $c2[1] );
					}
				} else {
					break;
				}
				if ( null === $b || '{' !== $tokens[ $b ][0] || ! isset( $close_of[ $b ] ) ) {
					break;
				}
				if ( $seen_newer ) {
					$ranges[] = array( $b, $close_of[ $b ] );
				}
				if ( null !== $c2 ) {
					$sig2 = self::significant( $tokens, $c2[0], $c2[1] );
					if ( self::is_version_test( $sig2 ) ) {
						if ( ! self::implies_newer( $sig2 ) ) {
							$ranges[] = array( $b, $close_of[ $b ] );
						}
						$seen_newer = $seen_newer || self::newer_implies( $sig2 );
					}
				}
				$cur = $close_of[ $b ];
			}
		}
		return $ranges;
	}

	/** [open, close] parenthesis indexes of the condition after `if`/`elseif` at $i, or null. */
	private static function condition( array $tokens, $i ) {
		$open = self::next_index( $tokens, $i );
		if ( null === $open || '(' !== $tokens[ $open ][0] ) {
			return null;
		}
		$close = self::matching( $tokens, $open );
		return null === $close ? null : array( $open, $close );
	}

	/** Last token index of an if-body starting at $body: `{…}`, `: … endif/else`, or a single statement. */
	private static function body_end( array $tokens, $body, array $close_of ) {
		$count = count( $tokens );
		$type  = $tokens[ $body ][0];
		if ( '{' === $type ) {
			return isset( $close_of[ $body ] ) ? $close_of[ $body ] : $count - 1;
		}
		$stop = ':' === $type ? array( 'T_ENDIF', 'T_ELSE', 'T_ELSEIF' ) : array( ';' );
		for ( $e = $body + 1; $e < $count; $e++ ) {
			if ( in_array( $tokens[ $e ][0], $stop, true ) ) {
				return $e;
			}
		}
		return $count - 1;
	}

	/** Non-whitespace/comment tokens between $open and $close (exclusive). */
	private static function significant( array $tokens, $open, $close ) {
		$sig = array();
		for ( $j = $open + 1; $j < $close; $j++ ) {
			if ( ! self::is_trivia( $tokens[ $j ] ) ) {
				$sig[] = $tokens[ $j ];
			}
		}
		return $sig;
	}

	// LIBXML_VERSION counts too: PHP 8.0+ requires libxml2 >= 2.9.0, so `LIBXML_VERSION < 20900` blocks are old-PHP only.
	const VERSION_NAMES = '/^\\\\?(PHP_VERSION_ID|PHP_VERSION|PHP_MAJOR_VERSION|PHP_MINOR_VERSION|PHP_RELEASE_VERSION|LIBXML_VERSION|version_compare|phpversion)$/i';

	private static function is_version_test( array $sig ) {
		foreach ( $sig as $t ) {
			if ( 'NAME' === $t[0] && preg_match( self::VERSION_NAMES, $t[1] ) ) {
				return true;
			}
		}
		return false;
	}

	/** Condition can only be true on NEWER PHP: a pure conjunction with at least one "newer" comparison. */
	private static function implies_newer( array $sig ) {
		foreach ( $sig as $t ) {
			if ( in_array( $t[0], array( '!', 'T_BOOLEAN_OR', 'T_LOGICAL_OR', 'T_LOGICAL_XOR', '?' ), true ) ) {
				return false;
			}
		}
		$n = count( $sig );
		for ( $k = 0; $k < $n; $k++ ) {
			if ( self::newer_at( $sig, $k ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Condition is true on EVERY newer PHP: some top-level `||` alternative consists only of version terms
	 * (no variables, no negation) and contains a "newer" comparison.
	 */
	private static function newer_implies( array $sig ) {
		$alts  = array( array() );
		$depth = 0;
		foreach ( $sig as $t ) {
			if ( '(' === $t[0] ) {
				$depth++;
			} elseif ( ')' === $t[0] ) {
				$depth--;
			}
			if ( 0 === $depth && in_array( $t[0], array( 'T_BOOLEAN_OR', 'T_LOGICAL_OR' ), true ) ) {
				$alts[] = array();
				continue;
			}
			$alts[ count( $alts ) - 1 ][] = $t;
		}
		foreach ( $alts as $alt ) {
			$pure  = true;
			$newer = false;
			$n     = count( $alt );
			for ( $k = 0; $k < $n; $k++ ) {
				$t = $alt[ $k ];
				if ( in_array( $t[0], array( '!', 'T_VARIABLE', 'T_BOOLEAN_OR', 'T_LOGICAL_OR', 'T_LOGICAL_XOR', '?' ), true )
					|| ( 'NAME' === $t[0] && ! preg_match( self::VERSION_NAMES, $t[1] ) ) ) {
					$pure = false;
					break;
				}
				$newer = $newer || self::newer_at( $alt, $k );
			}
			if ( $pure && $newer ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Is $sig[$k] the start of a "PHP is at least X" comparison? PHP_VERSION_ID >= N, PHP_VERSION_ID > N,
	 * N <= PHP_VERSION_ID, N < PHP_VERSION_ID (same for PHP_MAJOR_VERSION),
	 * version_compare( PHP_VERSION, 'x', '>=' | '>' | 'ge' | 'gt' ).
	 */
	private static function newer_at( array $sig, $k ) {
		$t = $sig[ $k ];
		if ( 'NAME' !== $t[0] ) {
			return false;
		}
		if ( preg_match( '/^\\\\?(PHP_VERSION_ID|PHP_MAJOR_VERSION|LIBXML_VERSION)$/', $t[1] ) ) {
			$after  = isset( $sig[ $k + 1 ] ) ? $sig[ $k + 1 ][0] : '';
			$before = $k > 0 ? $sig[ $k - 1 ][0] : '';
			return in_array( $after, array( 'T_IS_GREATER_OR_EQUAL', '>' ), true ) || in_array( $before, array( 'T_IS_SMALLER_OR_EQUAL', '<' ), true );
		}
		if ( preg_match( '/^\\\\?version_compare$/i', $t[1] ) ) {
			$lits  = array();
			$count = count( $sig );
			for ( $m = $k + 1; $m < $count && ')' !== $sig[ $m ][0]; $m++ ) {
				if ( 'T_CONSTANT_ENCAPSED_STRING' === $sig[ $m ][0] ) {
					$lits[] = strtolower( substr( $sig[ $m ][1], 1, -1 ) );
				}
			}
			$first_is_php = isset( $sig[ $k + 2 ] ) && 'NAME' === $sig[ $k + 2 ][0] && preg_match( '/^\\\\?(PHP_VERSION|phpversion)$/i', $sig[ $k + 2 ][1] );
			return $first_is_php && 2 === count( $lits ) && in_array( $lits[1], array( '>=', '>', 'ge', 'gt' ), true );
		}
		return false;
	}

	/**
	 * Is the symbol at $i the fallback of a same-statement check — `defined( 'NEW' ) ? NEW : OLD`,
	 * `PHP_VERSION_ID < 80000 ? old() : new()`? Returns 'version' (a version test, or a check for a DIFFERENT
	 * name: the old symbol is only the fallback), 'name' (a check for this very symbol), or ''.
	 *
	 * @param string $key Rule key of the symbol (constant name or lowerclass::CONST or lower function name).
	 */
	private static function statement_guard( array $tokens, $i, $key ) {
		$found = '';
		for ( $j = $i - 1; $j >= 0; $j-- ) {
			$type = $tokens[ $j ][0];
			if ( ';' === $type || '{' === $type || '}' === $type || 'T_OPEN_TAG' === $type ) {
				break;
			}
			if ( 'NAME' !== $type ) {
				continue;
			}
			$fn = strtolower( ltrim( $tokens[ $j ][1], '\\' ) );
			if ( preg_match( '/^(php_version_id|php_version|php_major_version|version_compare)$/', $fn ) ) {
				return 'version';
			}
			if ( in_array( $fn, array( 'defined', 'function_exists', 'is_callable' ), true ) ) {
				$o   = self::next_index( $tokens, $j );
				$arg = null !== $o && '(' === $tokens[ $o ][0] ? self::next_index( $tokens, $o ) : null;
				if ( null === $arg || 'T_CONSTANT_ENCAPSED_STRING' !== $tokens[ $arg ][0] ) {
					continue;
				}
				$value = self::guard_literal( $tokens[ $arg ][1], 'defined' === $fn ? 'constant' : 'function' );
				if ( $value === $key || ( 'defined' !== $fn && $value === strtolower( $key ) ) ) {
					$found = 'name';
				} else {
					return 'version';
				}
			}
		}
		return $found;
	}

	/** Normalise a guard's string literal: 'Foo::BAR' → 'foo::BAR', '\\X' → 'X', functions/classes lowercase. */
	private static function guard_literal( $literal, $kind ) {
		$value = ltrim( stripslashes( substr( $literal, 1, -1 ) ), '\\' );
		if ( 'constant' === $kind ) {
			$parts = explode( '::', $value, 2 );
			return 2 === count( $parts ) ? strtolower( ltrim( $parts[0], '\\' ) ) . '::' . $parts[1] : $value;
		}
		return strtolower( $value );
	}

	private static function in_ranges( array $ranges, $i ) {
		foreach ( $ranges as $r ) {
			if ( $i > $r[0] && $i <= $r[1] ) {
				return true;
			}
		}
		return false;
	}

	/** Index of the bracket matching the one at $i ( ( [ { ), or null. */
	private static function matching( array $tokens, $i ) {
		$pairs = array( '(' => ')', '[' => ']', '{' => '}' );
		$depth = 0;
		$count = count( $tokens );
		for ( $j = $i; $j < $count; $j++ ) {
			$type = $tokens[ $j ][0];
			if ( isset( $pairs[ $type ] ) || 'T_CURLY_OPEN' === $type || 'T_DOLLAR_OPEN_CURLY_BRACES' === $type ) {
				$depth++;
			} elseif ( in_array( $type, $pairs, true ) ) {
				$depth--;
				if ( 0 === $depth ) {
					return $j;
				}
			}
		}
		return null;
	}

	/** Parameter-list rules: implicitly nullable typed parameters (`Foo $x = null`, deprecated in 8.4). */
	private function check_parameters( array $tokens, $i, $target_version, array &$findings ) {
		$count = count( $tokens );
		$j     = self::next_index( $tokens, $i );
		if ( null !== $j && '&' === $tokens[ $j ][1] ) {
			$j = self::next_index( $tokens, $j );
		}
		if ( null !== $j && 'NAME' === $tokens[ $j ][0] ) {
			$j = self::next_index( $tokens, $j );
		}
		if ( null === $j || '(' !== $tokens[ $j ][0] ) {
			return;
		}
		$depth = 0;
		$param = array();
		for ( ; $j < $count; $j++ ) {
			$text = $tokens[ $j ][1];
			$type = $tokens[ $j ][0];
			if ( in_array( $type, array( 'T_WHITESPACE', 'T_COMMENT', 'T_DOC_COMMENT' ), true ) ) {
				continue;
			}
			if ( in_array( $type, array( '(', '[', '{' ), true ) || 'T_ATTRIBUTE' === $type ) {
				$depth++;
				if ( 1 === $depth ) {
					continue;
				}
			} elseif ( in_array( $type, array( ')', ']', '}' ), true ) ) {
				$depth--;
				if ( 0 === $depth ) {
					$this->check_param( $param, $target_version, $findings );
					return;
				}
			}
			if ( 1 === $depth && ',' === $type ) {
				$this->check_param( $param, $target_version, $findings );
				$param = array();
			} elseif ( 1 === $depth ) {
				$param[] = $tokens[ $j ];
			}
		}
	}

	private function check_param( array $param, $target_version, array &$findings ) {
		$var = null;
		foreach ( $param as $k => $p ) {
			if ( 'T_VARIABLE' === $p[0] ) {
				$var = $k;
				break;
			}
		}
		if ( null === $var ) {
			return;
		}
		$default = array_slice( $param, $var + 1 );
		if ( 2 !== count( $default ) || '=' !== $default[0][1] || 'null' !== strtolower( ltrim( $default[1][1], '\\' ) ) ) {
			return;
		}
		$type = '';
		foreach ( array_slice( $param, 0, $var ) as $p ) {
			if ( in_array( $p[0], array( 'T_PUBLIC', 'T_PROTECTED', 'T_PRIVATE', 'T_READONLY', 'T_ELLIPSIS', 'T_PUBLIC_SET', 'T_PROTECTED_SET', 'T_PRIVATE_SET' ), true ) || '&' === $p[0] || 'T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG' === $p[0] || 'T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG' === $p[0] ) {
				continue;
			}
			$type .= strtolower( $p[1] );
		}
		if ( '' === $type || '?' === $type[0] || 'mixed' === $type || preg_match( '/(^|\|)\\\\?null(\||$)/', $type ) ) {
			return; // Untyped, already nullable, or mixed.
		}
		$this->add( $findings, 'syntax', 'implicit_nullable', 'implicitly nullable parameter ' . $param[ $var ][1], $param[ $var ][2], $target_version );
	}

	/**
	 * Record a finding if the rule applies at the target version.
	 *
	 * @param bool $version_guard Only runs on other PHP versions (version check / fallback branch) → safe.
	 * @param bool $name_guard    Only runs if function_exists()/defined()/class_exists() says the symbol exists.
	 *                            That makes a REMOVED symbol or a polyfill declaration safe, but not a DEPRECATED
	 *                            one: it still exists, so the check passes and the deprecation notice fires.
	 */
	private function add( array &$findings, $group, $key, $symbol, $line, $target_version, $version_guard = false, $name_guard = false ) {
		if ( ! isset( $this->rules[ $group ][ $key ] ) ) {
			return;
		}
		$rule = $this->rules[ $group ][ $key ];
		if ( isset( $rule['added'] ) && version_compare( $target_version, $rule['added'], '>=' ) ) {
			$severity = self::SEVERITY_ERROR; // Redeclaring a built-in function is a fatal error.
			$since    = $rule['added'];
		} elseif ( isset( $rule['removed'] ) && version_compare( $target_version, $rule['removed'], '>=' ) ) {
			// A removed ini setting just makes ini_set() return false — not fatal.
			$severity = 'ini' === $group ? self::SEVERITY_WARNING : self::SEVERITY_ERROR;
			$since    = $rule['removed'];
		} elseif ( isset( $rule['deprecated'] ) && version_compare( $target_version, $rule['deprecated'], '>=' ) ) {
			$severity = self::SEVERITY_WARNING;
			$since    = $rule['deprecated'];
		} else {
			return;
		}
		$what  = isset( $rule['added'] ) ? 'redeclare' : ( isset( $rule['removed'] ) && $since === $rule['removed'] ? 'removed' : 'deprecated' );
		$guard = $version_guard ? 'version' : ( $name_guard && 'deprecated' !== $what ? 'check' : '' );
		$findings[] = array(
			'line'        => (int) $line,
			'rule'        => $group . ':' . $key,
			'kind'        => $group,
			'symbol'      => $symbol,
			'severity'    => $severity,
			'since'       => $since,
			'guarded'     => '' !== $guard,
			'guard'       => $guard,
			'what'        => $what,
			'replacement' => isset( $rule['replacement'] ) ? $rule['replacement'] : '',
		);
	}

	/** True if the NAME at $i is inside an `implements A, B` / `extends A, B` (interface) list. */
	private static function in_implements_list( array $tokens, $i ) {
		for ( $j = $i - 1; $j >= 0; $j-- ) {
			$type = $tokens[ $j ][0];
			if ( 'T_IMPLEMENTS' === $type || 'T_EXTENDS' === $type ) {
				return true;
			}
			if ( ! in_array( $type, array( 'NAME', 'T_WHITESPACE', 'T_COMMENT', 'T_DOC_COMMENT' ), true ) && ',' !== $tokens[ $j ][0] ) {
				return false;
			}
		}
		return false;
	}

	/** "\foo" / "foo" → "foo"; qualified "Ns\foo" or "namespace\foo" → null. */
	private static function global_name( $name ) {
		if ( '\\' === $name[0] ) {
			$rest = substr( $name, 1 );
			return ( '' !== $rest && false === strpos( $rest, '\\' ) ) ? $rest : null;
		}
		return false === strpos( $name, '\\' ) ? $name : null;
	}

	private static function is_cast( array $t ) {
		return in_array( $t[0], array( 'T_BOOL_CAST', 'T_INT_CAST', 'T_DOUBLE_CAST', 'T_STRING_CAST', 'T_ARRAY_CAST', 'T_OBJECT_CAST', 'T_UNSET_CAST', 'T_BINARY_CAST' ), true );
	}

	private static function prev_index( array $tokens, $i ) {
		for ( $j = $i - 1; $j >= 0; $j-- ) {
			if ( ! self::is_trivia( $tokens[ $j ] ) ) {
				return $j;
			}
		}
		return null;
	}

	private static function next_index( array $tokens, $i ) {
		$count = count( $tokens );
		for ( $j = $i + 1; $j < $count; $j++ ) {
			if ( ! self::is_trivia( $tokens[ $j ] ) ) {
				return $j;
			}
		}
		return null;
	}

	/** Whitespace/comments are dropped by tokenize(); kept for clarity where token lists are walked. */
	private static function is_trivia( array $t ) {
		return 'T_WHITESPACE' === $t[0] || 'T_COMMENT' === $t[0] || 'T_DOC_COMMENT' === $t[0];
	}

	/**
	 * Tokenize into compact [type, text, line] lists with names merged into a single 'NAME' token on every
	 * version, and whitespace/comments dropped (nothing needs them; they are ~half of all tokens).
	 * PHP 7: T_STRING, T_NS_SEPARATOR runs (and T_NAMESPACE + T_NS_SEPARATOR for namespace\foo).
	 * PHP 8: T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE.
	 *
	 * Memory matters: this runs inside a normal admin request on shared hosting. Lists (not keyed arrays),
	 * one shared string per token type, and freeing token_get_all()'s output while converting keep the peak
	 * at roughly 1/4 of the naive approach.
	 */
	public static function tokenize( $code ) {
		$out   = array();
		$line  = 1;
		$names = array(); // token id => shared type-name string.
		$skip  = array( T_WHITESPACE => true, T_COMMENT => true, T_DOC_COMMENT => true );
		$piece = array( 'T_STRING' => true, 'T_NS_SEPARATOR' => true, 'T_NAME_QUALIFIED' => true, 'T_NAME_FULLY_QUALIFIED' => true, 'T_NAME_RELATIVE' => true );
		// PHP 7.x emits an E_COMPILE_WARNING for broken input (e.g. an unterminated comment), which
		// set_error_handler() cannot intercept. A scanned file must never print into our admin/AJAX
		// output, so silence it for this one call.
		$raw   = @token_get_all( (string) $code ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$n     = count( $raw );
		$last  = -1;
		$gap   = false; // Was whitespace/comment dropped since the last kept token?
		for ( $k = 0; $k < $n; $k++ ) {
			$tok       = $raw[ $k ];
			$raw[ $k ] = null; // Free as we go.
			if ( is_array( $tok ) ) {
				$line = $tok[2];
				if ( isset( $skip[ $tok[0] ] ) ) {
					$line += substr_count( $tok[1], "\n" );
					$gap   = true;
					continue;
				}
				if ( ! isset( $names[ $tok[0] ] ) ) {
					$names[ $tok[0] ] = token_name( $tok[0] );
				}
				$type = $names[ $tok[0] ];
				$text = $tok[1];
			} else {
				$type = $tok;
				$text = $tok;
			}
			if ( isset( $piece[ $type ] ) ) {
				$joins = $last >= 0 && ! $gap && (
					( 'NAME' === $out[ $last ][0] && ( 'T_NS_SEPARATOR' === $type || '\\' === substr( $out[ $last ][1], -1 ) ) )
					|| ( 'T_NAMESPACE' === $out[ $last ][0] && 'T_NS_SEPARATOR' === $type )
				);
				if ( $joins ) {
					$out[ $last ][1] .= $text;
					$out[ $last ][0]  = 'NAME';
				} else {
					$out[] = array( 'NAME', $text, $line );
					++$last;
				}
			} else {
				$out[] = array( $type, $text, $line );
				++$last;
			}
			$gap   = false;
			$line += substr_count( $text, "\n" );
		}
		return $out;
	}
}
