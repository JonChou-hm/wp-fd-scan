<?php

namespace Builderius\Swoop\Bundle\PostBundle\Url;

interface UrlGeneratorInterface
{
    /**
     * @return string
     */
    public function generate();
}
