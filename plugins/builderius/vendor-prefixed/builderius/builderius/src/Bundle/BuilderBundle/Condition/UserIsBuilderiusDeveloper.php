<?php

namespace Builderius\Bundle\BuilderBundle\Condition;

use Builderius\Bundle\BuilderBundle\RestApi\RestRequestAuthentication;
use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class UserIsBuilderiusDeveloper extends AbstractCondition
{
    /**
     * Whether the request is being made by someone allowed to develop with
     * Builderius.
     *
     * Always through the `builderius_get_current_user` filter, and never from the
     * runtime cache directly. The filter owns when a resolved user may be reused
     * and when it has to be worked out again - in particular that a user resolved
     * from the auth cookie at 'init' is not the answer for a REST request, which
     * WordPress may since have decided is anonymous. Reading the cache here meant
     * that decision could be skipped, and a nonce-less request to a Builderius
     * route was accepted while core's own routes refused it.
     */
    protected function getResult(): bool
    {
        /*
         * WordPress's own verdict first, and it is not negotiable.
         *
         * The filter's answer is cached for the request and filled by whoever
         * asks first, which on a REST request can be BEFORE core's cookie check
         * has run - PRO's user-switching hook asks at priority 99 and core's
         * check is at 100. Core answers a nonce-less request by calling
         * `wp_set_current_user(0)`; a cache filled before that still holds the
         * administrator, and this used to hand them back. Measured: a nonce-less
         * POST to builderius/v1/html-images/start answered 201 while core's
         * wp/v2/users/me answered 401 to the same cookie.
         */
        if (!RestRequestAuthentication::isTrustworthy()) {
            return false;
        }

        /** @var \WP_User|bool $user */
        $user = apply_filters('builderius_get_current_user', wp_get_current_user());

        return $user instanceof \WP_User && $user->has_cap('builderius-development');
    }
}
