<?php

namespace Builderius\Bundle\BuilderBundle\RestApi;

/**
 * Did WordPress itself authenticate this REST request?
 *
 * Every permission callback here asks `builderius_get_current_user` who is
 * making the request. That filter answers with a user resolved from the auth
 * COOKIE, and on a REST request that is not the same question: a cookie travels
 * with any request a browser is told to make, including one another site told it
 * to make, and the nonce that does not is the whole of WordPress's CSRF
 * protection for its API.
 *
 * The answer is also cached for the request, and the cache is filled by whoever
 * asks first. On a REST request that can easily be BEFORE core's cookie check
 * has run - PRO's user-switching hook sits on `rest_authentication_errors` at
 * priority 99 and its own conditions ask, and core's check is at 100. Anything
 * reading the cache afterwards then sees a logged-in administrator on a request
 * WordPress has already decided is anonymous. Measured: a nonce-less POST to
 * builderius/v1/html-images/start answered 201 while core's wp/v2/users/me
 * answered 401 to the same cookie.
 *
 * So a permission callback asks this first, and it does not consult the filter,
 * the cache, or anything Builderius owns. `get_current_user_id()` after
 * authentication is WordPress's own verdict: zero means the request is anonymous,
 * whatever else may have been resolved earlier and left lying about.
 *
 * Outside a REST request this is not the right question - wp-admin, the front end
 * and wp-cli all establish a user their own way - so it only applies where the
 * nonce is what stands between a cookie and an action.
 */
final class RestRequestAuthentication
{
    /**
     * True unless this is a REST request WordPress treats as anonymous.
     */
    public static function isTrustworthy(): bool
    {
        if (!defined('REST_REQUEST') || !REST_REQUEST) {
            return true;
        }

        return get_current_user_id() > 0;
    }
}
