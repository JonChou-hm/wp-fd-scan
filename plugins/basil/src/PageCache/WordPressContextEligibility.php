<?php
/**
 * Post-query WordPress request eligibility.
 *
 * @package BasilCache
 */

declare(strict_types=1);

namespace BasilCache\PageCache;

/**
 * Rejects WordPress contexts that are dynamic, private, or unsupported.
 */
final class WordPressContextEligibility {

	/**
	 * Determine whether a state represents public cacheable HTML context.
	 *
	 * @param WordPressRequestState $state Post-query request facts.
	 */
	public function allows( WordPressRequestState $state ): bool {
		return ! $state->multisite
			&& ! $state->admin
			&& ! $state->login
			&& ! $state->rest
			&& ! $state->ajax
			&& ! $state->cron
			&& ! $state->preview
			&& ! $state->feed
			&& ! $state->search
			&& ! $state->error
			&& ! $state->password_protected
			&& ! $state->authenticated
			&& ! $state->embed
			&& ! $state->no_cache_constant;
	}

	/**
	 * Capture the current resolved WordPress request state.
	 */
	public function current_state(): WordPressRequestState {
		$is_login = isset( $GLOBALS['pagenow'] )
			&& is_string( $GLOBALS['pagenow'] )
			&& 'wp-login.php' === $GLOBALS['pagenow'];

		return new WordPressRequestState(
			is_multisite(),
			is_admin(),
			$is_login,
			defined( 'REST_REQUEST' ) && true === REST_REQUEST,
			wp_doing_ajax(),
			wp_doing_cron(),
			is_preview(),
			is_feed(),
			is_search(),
			is_404(),
			is_singular() && post_password_required(),
			is_user_logged_in(),
			is_embed(),
			defined( 'DONOTCACHEPAGE' ) && true === DONOTCACHEPAGE
		);
	}
}
