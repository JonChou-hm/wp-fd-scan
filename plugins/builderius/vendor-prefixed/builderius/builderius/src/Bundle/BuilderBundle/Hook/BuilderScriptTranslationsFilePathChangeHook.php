<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class BuilderScriptTranslationsFilePathChangeHook extends AbstractFilter
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $file = $args[0];
        $handle = $args[1];
        $domain = $args[2];
        if ($domain === 'builderius' && $handle === 'builderius-builder') {
            $file = str_replace('-' . $handle, '', $file);
        }

        return $file;
    }
}