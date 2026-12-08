<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class AdminHomeIndexScriptTranslationsLoadHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        wp_set_script_translations( 'builderius-admin-home-index', 'builderius', dirname(__DIR__, 3) . '/Resources/languages-js' );
    }
}