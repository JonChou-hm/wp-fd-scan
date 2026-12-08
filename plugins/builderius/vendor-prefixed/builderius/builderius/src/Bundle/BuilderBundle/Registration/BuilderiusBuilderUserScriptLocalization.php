<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use WP_User;
use Builderius\Bundle\BuilderBundle\Helper\BuilderiusPreviewModeHelper;

class BuilderiusBuilderUserScriptLocalization extends AbstractBuilderiusBuilderScriptLocalization
{
    const PROPERTY_NAME = 'user';

    /**
     * @inheritDoc
     */
    public function getPropertyData()
    {
        /** @var WP_User $currentUser */
        $currentUser = apply_filters('builderius_get_current_user', wp_get_current_user());
        $devMode = BuilderiusPreviewModeHelper::isDevPreview((int) $currentUser->ID);

        return [
            'id' => $currentUser->ID,
            'login' => $currentUser->user_login,
            'email' => $currentUser->user_email,
            'firstName' => $currentUser->first_name,
            'lastName' => $currentUser->last_name,
            'roles' => $currentUser->roles,
            'builderiusPreviewMode' => $devMode ? 'dev' : 'prod'
        ];
    }
}
