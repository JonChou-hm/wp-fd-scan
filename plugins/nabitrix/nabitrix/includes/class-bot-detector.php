<?php
/**
 * AI bot detection by User-Agent.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Maps a User-Agent header to a bot id. Pure PHP, no WordPress calls.
 *
 * This is a claim, not proof: anyone can send any User-Agent, and no IP is stored to verify it.
 */
final class Bot_Detector {

	/**
	 * User-Agent values longer than this are ignored; real bot UAs are a few hundred bytes.
	 */
	const MAX_UA_LENGTH = 1024;

	/**
	 * Bot id => token, for loggable bots only.
	 *
	 * @var array
	 */
	private $tokens = array();

	/**
	 * Builds the detector from registry entries.
	 *
	 * @param array $bots Registry entries (see data/bots.php).
	 */
	public function __construct( array $bots ) {
		foreach ( $bots as $bot ) {
			if ( ! isset( $bot['id'], $bot['token'] ) ) {
				continue;
			}
			if ( isset( $bot['loggable'] ) && false === $bot['loggable'] ) {
				continue;
			}
			$this->tokens[ $bot['id'] ] = $bot['token'];
		}
	}

	/**
	 * Returns the id of the first bot whose token appears in the User-Agent, or null.
	 *
	 * @param mixed $user_agent Raw User-Agent header.
	 * @return string|null
	 */
	public function match( $user_agent ) {
		if ( ! is_string( $user_agent ) || '' === $user_agent || strlen( $user_agent ) > self::MAX_UA_LENGTH ) {
			return null;
		}

		foreach ( $this->tokens as $id => $token ) {
			if ( false !== stripos( $user_agent, $token ) ) {
				return $id;
			}
		}

		return null;
	}
}
