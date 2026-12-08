<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class AllowUnfilteredUploadsForBuilderiusDeveloperHook extends AbstractFilter
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $caps = $args[0];
        $cap = $args[1];
        $userId = $args[2];
        $user = get_user_by('ID', $userId);
        if ($cap == 'unfiltered_upload' && $user->has_cap(BuilderiusDevelopmentCapabilityAddingHook::BUILDERIUS_DEVELOPMENT_CAPABILITY)) {
            $caps = [];
            $caps[] = $cap;
        }

        return $caps;
    }
}