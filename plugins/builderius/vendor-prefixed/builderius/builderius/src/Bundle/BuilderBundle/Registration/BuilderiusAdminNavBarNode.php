<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Swoop\Bundle\MenuBundle\Model\AdminBarNode;
use Builderius\Bundle\BuilderBundle\Helper\BuilderiusPreviewModeHelper;

class BuilderiusAdminNavBarNode extends AdminBarNode
{
    public function getTitle(): string
    {
        $user = apply_filters('builderius_get_current_user', wp_get_current_user());
        $devMode = BuilderiusPreviewModeHelper::isDevPreview((int) $user->ID);
        $mode = $devMode ? 'dev' : 'prod';

        $html = '<div class="builderius-status-wrapper mode-' . esc_attr( $mode ) . '">';
        $html .= '<svg width="19" height="19" viewBox="0 0 19 19" fill="none" xmlns="http://www.w3.org/2000/svg">
    <path d="M18.4747 11.8065L16.047 10.9464L9.56102 13.4399V10.2563L18.4732 6.74479L9.55844 3.28595L7.11018 4.16057V4.85252L3.76969 6.08736V2.97438L7.11018 1.73797L3.76969 0.5L0.448024 1.73797V4.85409L2.92554 5.77669L0.447632 6.74636V9.9117L2.88499 10.8594L0.449575 11.8065V14.9838L9.561 18.5V15.3352L18.4747 11.8065Z" fill="white"/>
</svg>';
        $html .= '<span class="ab-label">' . __('Builderius', 'builderius') . '</span><span class="builderius-mode">' . ($devMode ? __('[dev]', 'builderius') : __('[live]', 'builderius') ) . '</span>';
        $html .= '</div>';

        return $html;
    }
}
