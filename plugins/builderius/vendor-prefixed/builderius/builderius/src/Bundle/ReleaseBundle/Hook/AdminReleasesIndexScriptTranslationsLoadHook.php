<?php

namespace Builderius\Bundle\ReleaseBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class AdminReleasesIndexScriptTranslationsLoadHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        wp_set_script_translations( 'builderius-admin-releases-index', 'builderius', dirname(__DIR__, 3) . '/Resources/languages-js' );
    }
}