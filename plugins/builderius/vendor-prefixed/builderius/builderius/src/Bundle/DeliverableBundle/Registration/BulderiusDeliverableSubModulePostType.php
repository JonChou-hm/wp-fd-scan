<?php

namespace Builderius\Bundle\DeliverableBundle\Registration;

use Builderius\Swoop\Bundle\PostBundle\PostType\PostTypeInterface;

class BulderiusDeliverableSubModulePostType implements PostTypeInterface
{
    const POST_TYPE = 'builderius_dsm';

    /**
     * @inheritDoc
     */
    public function getType(): string
    {
        return self::POST_TYPE;
    }

    /**
     * @inheritDoc
     */
    public function getArguments(): array
    {
        return [
            'public' => false,
            'rewrite' => false,
            'show_ui' => false,
            'show_in_menu' => false,
            'show_in_nav_menus' => false,
            'exclude_from_search' => true,
            'capability_type' => 'post',
            'hierarchical' => false,
            'show_in_rest' => false,
            'supports' => ['title', 'thumbnail', 'author']
        ];
    }
}
