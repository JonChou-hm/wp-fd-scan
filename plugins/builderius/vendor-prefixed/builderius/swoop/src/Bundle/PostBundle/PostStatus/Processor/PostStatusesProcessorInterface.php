<?php

namespace Builderius\Swoop\Bundle\PostBundle\PostStatus\Processor;

use Builderius\Swoop\Bundle\PostBundle\PostStatus\PostStatusInterface;
interface PostStatusesProcessorInterface
{
    /**
     * @param PostStatusInterface[] $postStatuses
     */
    public function registerPostStatuses(array $postStatuses);
}
