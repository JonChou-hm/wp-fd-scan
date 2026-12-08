<?php

namespace Builderius\Bundle\VCSBundle\Registration;

use Builderius\Swoop\Bundle\PostBundle\PostType\PostTypeInterface;

class BuilderiusBranchHeadCommitPostType implements PostTypeInterface
{
    const POST_TYPE = 'builderius_bh_commit';

    public function getType(): string
    {
        return self::POST_TYPE;
    }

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
            'supports' => ['author']
        ];
    }
}
