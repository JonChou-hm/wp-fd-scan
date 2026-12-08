<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class BuilderScriptTranslationsLoadHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        wp_set_script_translations( 'builderius-builder', 'builderius', dirname(__DIR__, 3) . '/Resources/languages-js' );
    }
}