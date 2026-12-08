<?php

namespace Builderius\Swoop\Bundle\MetaBoxBundle\Processor;

use Builderius\Swoop\Bundle\MetaBoxBundle\Model\MetaBoxInterface;
interface MetaBoxesProcessorInterface
{
    /**
     * @param MetaBoxInterface[] $metaBoxes
     */
    public function registerMetaBoxes(array $metaBoxes);
}
