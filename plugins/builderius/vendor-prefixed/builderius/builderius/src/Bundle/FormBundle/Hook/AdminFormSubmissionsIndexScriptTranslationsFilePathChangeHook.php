<?php

namespace Builderius\Bundle\FormBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class AdminFormSubmissionsIndexScriptTranslationsFilePathChangeHook extends AbstractFilter
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $file = $args[0];
        $handle = $args[1];
        $domain = $args[2];
        if ($domain === 'builderius' && $handle === 'builderius-admin-form-submissions-index') {
            $file = str_replace('-' . $handle, '', $file);
        }

        return $file;
    }
}