<?php

namespace Builderius\Bundle\BuilderBundle\Hook;

use Builderius\Swoop\Bundle\HookBundle\Model\AbstractAction;

class ChangeHomePageSubmenuHook extends AbstractAction
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        if ( ! empty( $GLOBALS['submenu']['builderius'] ) ) {
            $GLOBALS['submenu']['builderius'][0][0] = esc_attr__( 'Home', 'builderius' );
        }
    }
}
