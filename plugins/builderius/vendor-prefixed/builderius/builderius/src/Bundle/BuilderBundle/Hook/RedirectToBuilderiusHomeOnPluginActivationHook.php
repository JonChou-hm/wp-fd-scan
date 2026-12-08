<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class RedirectToBuilderiusHomeOnPluginActivationHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        if (get_transient('builderius_home_redirect')) {
            delete_transient('builderius_home_redirect');

            wp_safe_redirect(admin_url('admin.php?page=builderius'));
            exit;
        }
    }
}