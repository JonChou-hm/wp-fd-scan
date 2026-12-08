<?php

namespace Builderius\Bundle\ReleaseBundle\Hook;

use Builderius\Bundle\ReleaseBundle\Registration\BulderiusReleaseArchivePostType;
use Builderius\Swoop\Bundle\HookBundle\Model\AbstractFilter;

class AttachmentFolderChangeForReleaseArchivesHook extends AbstractFilter
{
    /**
     * @inheritDoc
     */
    public function getFunction(...$args)
    {
        $file = $args[0];
        add_filter( 'upload_dir', [$this, 'changeUploadDir'] );
        return $file;
    }

    /**
     * @param array $param
     * @return array
     */
    public function changeUploadDir(array $param)
    {
        if (isset($_REQUEST['post_id'])) {
            $id = $_REQUEST['post_id'];
            if (BulderiusReleaseArchivePostType::POST_TYPE == get_post_type($id)) {
                $dir = '/builderius_releases';
                $param['path'] = $param['basedir'] . $dir;
                $param['url'] = $param['baseurl'] . $dir;
            }
        }

        return $param;
    }
}