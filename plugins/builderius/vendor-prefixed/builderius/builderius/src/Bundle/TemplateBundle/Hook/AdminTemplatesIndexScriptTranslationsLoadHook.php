<?php

namespace Builderius\Bundle\TemplateBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class AdminTemplatesIndexScriptTranslationsLoadHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        wp_set_script_translations( 'builderius-admin-templates-index', 'builderius', dirname(__DIR__, 3) . '/Resources/languages-js' );
    }
}