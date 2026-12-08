<?php

namespace Builderius\Bundle\FormBundle\Registration;

use Builderius\Swoop\Bundle\PostBundle\PostStatus\PostStatusInterface;

class UnreadPostStatus implements PostStatusInterface
{
    /**
     * @inheritDoc
     */
    public function getStatus()
    {
        return 'unread';
    }

    /**
     * @inheritDoc
     */
    public function getArguments()
    {
        return [
            'label' => _x('Unread', 'post status', 'builderius'),
            'public' => false,
            'internal' => true,
            'protected' => true,
            'show_in_admin_all_list' => true,
            'show_in_admin_status_list' => true,
            // translators: %s is the number of unread posts.
            'label_count' => _n_noop(
                'Unread <span class="count">(%s)</span>',
                'Unread <span class="count">(%s)</span>',
                'builderius'
            ),
        ];
    }
}