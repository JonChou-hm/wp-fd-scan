<?php

namespace Builderius\Bundle\TemplateBundle\Condition;

use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

class IsAdminSingularGutenbergEditorPage extends AbstractCondition
{
    protected function getResult(): bool
    {
        if (!is_admin()) {
            return false;
        }

        // Get the current screen object
        $screen = get_current_screen();

        // Ensure the screen object is available and check its properties
        if ($screen && $screen->base === 'post' && $screen->is_block_editor === true) {
            // Check specifically for post and page post types
            if ($screen->post_type === 'post' || $screen->post_type === 'page') {
                return true;
            }
        }

        return false;
    }
}