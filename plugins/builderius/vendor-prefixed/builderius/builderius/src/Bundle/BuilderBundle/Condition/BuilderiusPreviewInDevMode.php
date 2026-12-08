<?php

namespace Builderius\Bundle\BuilderBundle\Condition;

use Builderius\Bundle\TemplateBundle\Cache\BuilderiusRuntimeObjectCache;
use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;
use Exception;
use WP_User;
use Builderius\Bundle\BuilderBundle\Helper\BuilderiusPreviewModeHelper;

class BuilderiusPreviewInDevMode extends AbstractCondition
{
    private BuilderiusRuntimeObjectCache $cache;

    public function setCache(BuilderiusRuntimeObjectCache $cache): static
    {
        $this->cache = $cache;

        return $this;
    }

    protected function getResult(): bool
    {
        try {
            /** @var WP_User|bool $user */
            $user = $this->cache->get('builderius_current_user');
            if (false === $user) {
                $user = apply_filters('builderius_get_current_user', wp_get_current_user());
            }
            return BuilderiusPreviewModeHelper::isDevPreview((int) $user->ID)
                && user_can($user, 'builderius-development');
        } catch (Exception) {
            return false;
        }
    }
}