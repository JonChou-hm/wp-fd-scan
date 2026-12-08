<?php

namespace Builderius\Swoop\Bundle\CronBundle\Checker\CronCommand;

use Builderius\Swoop\Bundle\CronBundle\Model\CronCommandInterface;
interface CronCommandCheckerInterface
{
    /**
     * @param CronCommandInterface $command
     * @return boolean
     */
    public function check(CronCommandInterface $command);
}
