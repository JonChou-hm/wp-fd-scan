<?php

namespace Builderius\Swoop\Bundle\PageBundle\Model;

use Builderius\Symfony\Component\Templating\EngineInterface;
abstract class AbstractPage implements PageInterface
{
    /**
     * @var EngineInterface
     */
    protected $templating;
    /**
     * @param EngineInterface $templating
     */
    public function setTemplating(EngineInterface $templating)
    {
        $this->templating = $templating;
    }
}
