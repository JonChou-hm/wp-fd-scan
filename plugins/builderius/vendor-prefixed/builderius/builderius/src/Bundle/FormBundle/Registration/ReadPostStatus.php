<?php

namespace Builderius\Bundle\FormBundle\Registration;

use Builderius\Swoop\Bundle\PostBundle\PostStatus\PostStatusInterface;

class ReadPostStatus implements PostStatusInterface
{
    /**
     * @inheritDoc
     */
    public function getStatus()
    {
        return 'read';
    }

    /**
     * @inheritDoc
     */
    public function getArguments()
    {
        return [
            'label' => _x('Read', 'post status', 'builderius'),
            'public' => false,
            'internal' => true,
            'protected' => true,
            'show_in_admin_all_list' => true,
            'show_in_admin_status_list' => true,
            // translators: %s is the number of read posts.
            'label_count' => _n_noop(
                'Read <span class="count">(%s)</span>',
                'Read <span class="count">(%s)</span>',
                'builderius'
            ),
        ];
    }
}