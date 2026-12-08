<?php
/**
 * Clearyvo Spell Checker in the shared Clearyvo AI layer (family 3.8.2). The AI tools themselves are the plugin's own
 * clearyvo/spelling-* abilities (0.1.3+); this file adds the server-side translation check and the undo of the logged
 * dictionary and ignore changes. Fixes are undone by the family itself (change_post).
 *
 * @package Clearyvo_Spell_Checker
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'CVSPL_AI_Actions', false ) ) {

	/**
	 * Abilities of the Spell Checker.
	 */
	final class CVSPL_AI_Actions {

		/**
		 * Hooks.
		 */
		public static function init() {
			add_filter( 'wpsitechecker_undo_spell', array( __CLASS__, 'undo' ), 10, 2 );
			add_filter( 'wpsitechecker_scan_jobs', array( __CLASS__, 'jobs' ) );
		}

		/**
		 * Checks that run on the server (family 3.8.1). The spell check itself runs in the browser (Hunspell in
		 * WebAssembly) from the Spell Checker page; the Translation Checker runs on the server.
		 *
		 * @param array $j Jobs.
		 * @return array
		 */
		public static function jobs( $j ) {
			if ( class_exists( 'CVTR_Translation' ) ) {
				$j['translation'] = WPSiteChecker_Family_Jobs::cursor_job( 'Translation check', array( 'CVTR_Translation', 'ajax_scan' ) );
			}
			return $j;
		}

		/**
		 * Undo.
		 *
		 * @param mixed $r Result so far.
		 * @param array $u Undo data.
		 * @return mixed
		 */
		public static function undo( $r, $u ) {
			if ( ! class_exists( 'CVSPL_Store' ) ) {
				return $r;
			}
			switch ( $u['do'] ?? '' ) {
				case 'dict':
					CVSPL_Store::remove_words( CVSPL_Store::DICT, (array) $u['words'] );
					return true;
				case 'unignore':
					CVSPL_Store::remove_words( CVSPL_Store::IGNORED, (array) $u['words'] );
					return true;
				case 'unignore_on':
					$v    = CVSPL_Store::ignored_on();
					$post = (int) ( $u['post'] ?? 0 );
					if ( isset( $v[ $post ] ) ) {
						$v[ $post ] = array_values( array_diff( (array) $v[ $post ], array( CVSPL_Store::clean_word( (string) ( $u['word'] ?? '' ) ) ) ) );
						if ( ! $v[ $post ] ) {
							unset( $v[ $post ] );
						}
						update_option( CVSPL_Store::IGNORED_ON, $v, false );
					}
					return true;
			}
			return $r;
		}
	}

	CVSPL_AI_Actions::init();
}
