<?php

namespace Builderius\Bundle\ComponentBundle\Registration;

use Builderius\Swoop\Bundle\PostBundle\PostType\PostTypeInterface;

class BuilderiusComponentPostType implements PostTypeInterface
{
    const POST_TYPE = 'builderius_component';
    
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
            // excerpt: the component's description
            'supports' => ['title', 'thumbnail', 'author', 'excerpt']
        ];
    }
}
