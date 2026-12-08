<?php

namespace Builderius\Swoop\Bundle\PostBundle\PostType\Processor;

use Builderius\Swoop\Bundle\PostBundle\PostType\PostTypeInterface;
interface PostTypesProcessorInterface
{
    /**
     * @param PostTypeInterface[] $postTypes
     */
    public function registerPostTypes(array $postTypes);
}
