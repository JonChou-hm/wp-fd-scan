<?php

namespace Builderius\Bundle\ComponentBundle\Provider;

use Builderius\Bundle\ComponentBundle\Model\BuilderiusComponentInterface;

interface BuilderiusComponentsProviderInterface
{
    public function getComponentPost(string $name): ?\WP_Post;

    public function getComponent(string $name): ?BuilderiusComponentInterface;

    /**
     * @return \WP_Post[]
     */
    public function getComponentPosts(): array;

    /**
     * @return BuilderiusComponentInterface[]
     */
    public function getComponents(): array;
}
