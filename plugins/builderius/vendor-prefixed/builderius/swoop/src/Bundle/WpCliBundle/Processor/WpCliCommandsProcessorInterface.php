<?php

namespace Builderius\Swoop\Bundle\WpCliBundle\Processor;

use Builderius\Swoop\Bundle\WpCliBundle\Model\WpCliCommandInterface;
interface WpCliCommandsProcessorInterface
{
    /**
     * @param WpCliCommandInterface[] $commands
     */
    public function registerCommands(array $commands);
}
