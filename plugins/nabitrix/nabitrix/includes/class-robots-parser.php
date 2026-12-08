<?php
/**
 * Minimal robots.txt parser.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Reads robots.txt text and answers one question: how is this crawler treated for the site as a whole?
 * Pure PHP, no WordPress calls.
 *
 * Deliberately simple. It looks at the root of the site: a "Disallow: /" means blocked, other Disallow rules
 * mean partly blocked. Wildcards inside paths, longest-match precedence and Crawl-delay are not interpreted.
 */
final class Robots_Parser {

	/**
	 * Input beyond this many bytes is ignored (Google also caps robots.txt at 500 KiB).
	 */
	const MAX_BYTES = 512000;

	/**
	 * Splits robots.txt into groups of user agents and their rules.
	 *
	 * @param mixed $text robots.txt contents.
	 * @return array List of { agents: string[] (lower case), rules: array of { 0: 'allow'|'disallow', 1: path } }.
	 */
	public static function parse( $text ) {
		if ( ! is_string( $text ) ) {
			return array();
		}

		$text = substr( $text, 0, self::MAX_BYTES );
		$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );

		$groups = array();
		$index  = -1;
		$ruled  = false;

		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			$sep  = strpos( $line, ':' );
			if ( '' === $line || false === $sep ) {
				continue;
			}

			$field = strtolower( trim( substr( $line, 0, $sep ) ) );
			$value = trim( substr( $line, $sep + 1 ) );

			if ( 'user-agent' === $field ) {
				// A user-agent line after rules starts a new group; consecutive ones share a group.
				if ( $index < 0 || $ruled ) {
					$groups[] = array(
						'agents' => array(),
						'rules'  => array(),
					);
					++$index;
					$ruled = false;
				}
				$groups[ $index ]['agents'][] = strtolower( $value );
			} elseif ( ( 'allow' === $field || 'disallow' === $field ) && $index >= 0 ) {
				$groups[ $index ]['rules'][] = array( $field, $value );
				$ruled                       = true;
			}
		}

		return $groups;
	}

	/**
	 * How a crawler is treated.
	 *
	 * A group naming the crawler wins; otherwise the "*" group applies; otherwise nothing is said about it.
	 *
	 * @param string $token  Crawler token as used in robots.txt, e.g. "GPTBot".
	 * @param array  $groups Result of parse().
	 * @return array { status: 'allowed'|'blocked'|'partial'|'unspecified', via: 'own'|'wildcard'|'none' }
	 */
	public static function status_for( $token, array $groups ) {
		$token = strtolower( $token );
		$own   = self::rules_for( $token, $groups );
		$via   = 'own';

		if ( null === $own ) {
			$own = self::rules_for( '*', $groups );
			$via = 'wildcard';
		}
		if ( null === $own ) {
			return array(
				'status' => 'unspecified',
				'via'    => 'none',
			);
		}

		$disallow_all = false;
		$allow_all    = false;
		$some_blocked = false;

		foreach ( $own as $rule ) {
			list( $type, $path ) = $rule;
			if ( '' === $path ) {
				continue;
			}
			$is_root = in_array( $path, array( '/', '/*' ), true );
			if ( 'disallow' === $type ) {
				$disallow_all = $disallow_all || $is_root;
				$some_blocked = $some_blocked || ! $is_root;
			} elseif ( $is_root ) {
				$allow_all = true;
			}
		}

		if ( $disallow_all && ! $allow_all ) {
			$status = 'blocked';
		} elseif ( $some_blocked ) {
			$status = 'partial';
		} else {
			$status = 'allowed';
		}

		return array(
			'status' => $status,
			'via'    => $via,
		);
	}

	/**
	 * Rules of every group that names an agent, or null when no group does.
	 *
	 * @param string $agent  Lower-case agent.
	 * @param array  $groups Result of parse().
	 * @return array|null
	 */
	private static function rules_for( $agent, array $groups ) {
		$found = false;
		$rules = array();

		foreach ( $groups as $group ) {
			if ( in_array( $agent, $group['agents'], true ) ) {
				$found = true;
				$rules = array_merge( $rules, $group['rules'] );
			}
		}

		return $found ? $rules : null;
	}
}
