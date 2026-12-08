<?php

namespace Builderius\Bundle\ImportExportBundle\Ajax;

use Builderius\Bundle\BuilderBundle\Hook\BuilderiusDevelopmentCapabilityAddingHook;

/**
 * These handlers export and import a whole release. Say who may.
 *
 * `check_ajax_referer` answers a different question: it says the request came
 * from this site rather than from somewhere that borrowed the browser's cookie.
 * It says nothing about whether the person is allowed to do the thing. The two
 * are easy to conflate because a nonce is only ever issued to someone who could
 * already load the screen that carries it — `builderius_ajax_nonce` rides on the
 * builder and the Builderius admin screens, and that menu wants `manage_options`
 * — so in practice nobody else has one.
 *
 * "In practice nobody else has one" is a property of where a script happens to
 * be enqueued today, and these handlers read and write every template on the
 * site. The capability is the thing that actually describes who may, and it is
 * what every REST endpoint here already asks for, so asking it is also the
 * answer to "why is the ajax path different".
 *
 * In ONE place on purpose. The same guard copied into seven files is how the
 * REST endpoints ended up with it in one and missing from six, which took weeks
 * to notice; a handler added later gets this by using the trait, and if the
 * capability ever changes there is a single definition to change.
 */
trait RequiresBuilderiusDeveloper
{
    /**
     * Stop unless the current user may develop with Builderius.
     *
     * Answers and exits, the way `check_ajax_referer` does, so a caller can read
     * the two lines at the top of `handle()` as "this request is allowed to be
     * here" and get on with the work.
     */
    protected function assertBuilderiusDeveloper(): void
    {
        if (current_user_can(BuilderiusDevelopmentCapabilityAddingHook::BUILDERIUS_DEVELOPMENT_CAPABILITY)) {
            return;
        }

        wp_send_json(
            ['message' => __('Sorry, you are not allowed to do that.', 'builderius')],
            403
        );
    }
}
