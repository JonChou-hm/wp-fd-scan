<?php

namespace Builderius\Swoop\Bundle\CronBundle\Scheduler\Chain\Element;

use Builderius\Swoop\Bundle\CronBundle\Model\CronCommandInterface;
interface CronCommandsSchedulerChainElementInterface
{
    /**
     * @param CronCommandInterface $command
     * @return bool
     */
    public function isApplicable(CronCommandInterface $command);
    /**
     * @param CronCommandInterface $command
     * @param string $pluginBaseName
     */
    public function schedule(CronCommandInterface $command, $pluginBaseName);
}
