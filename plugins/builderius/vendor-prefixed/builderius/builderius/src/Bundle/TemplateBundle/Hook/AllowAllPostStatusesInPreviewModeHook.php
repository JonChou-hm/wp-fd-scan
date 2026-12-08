<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class AllowAllPostStatusesInPreviewModeHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        /** @var \WP_Query $q */
        $q = $args[0];
        if ($q->is_main_query() && $q->is_singular()) {
            $q->set('post_status', get_post_stati());
        }
    }
}
