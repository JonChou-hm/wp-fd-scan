<?php

namespace Builderius\Bundle\SettingBundle\Registration;

use Builderius\Swoop\Bundle\PostBundle\PostType\PostTypeInterface;

class BuilderiusGlobalSettingsSetPostType implements PostTypeInterface
{
    const POST_TYPE = 'builderius_sett_set';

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
            'supports' => ['title', 'thumbnail', 'author']
        ];
    }
}
