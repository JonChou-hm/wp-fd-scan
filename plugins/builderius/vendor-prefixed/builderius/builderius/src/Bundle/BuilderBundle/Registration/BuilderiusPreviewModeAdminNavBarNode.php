<?php

namespace Builderius\Bundle\BuilderBundle\Registration;

use Builderius\Swoop\Bundle\MenuBundle\Model\AdminBarNode;
use Builderius\Bundle\BuilderBundle\Helper\BuilderiusPreviewModeHelper;

class BuilderiusPreviewModeAdminNavBarNode extends AdminBarNode
{
    public function getTitle(): string
    {
        $user = apply_filters('builderius_get_current_user', wp_get_current_user());
        $devMode = BuilderiusPreviewModeHelper::isDevPreview((int) $user->ID);
        $status = $devMode ? 'dev' : 'prod';

        $html = '<div class="builderius-status-management-wrapper">';
        $html .= '<span class="status-heading">' . __('Select to preview', 'builderius') . '</span>';
        $html .= '<span class="builderius-status-item ' . ($status === 'dev' ? 'active' : '') . '"><i class="mode-dev"></i>' . __('Development site version', 'builderius') . '</span>';
        $html .= '<span class="builderius-status-item ' . ($status === 'prod' ? 'active' : '') . '"><i class="mode-prod"></i>' . __('Live site version', 'builderius') . '</span>';
        $html .= '<div>';

        return $html;
    }
}
