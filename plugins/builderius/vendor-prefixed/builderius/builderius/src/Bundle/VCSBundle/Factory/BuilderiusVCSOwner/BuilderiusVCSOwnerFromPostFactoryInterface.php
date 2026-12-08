<?php

namespace Builderius\Bundle\VCSBundle\Factory\BuilderiusVCSOwner;

use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;

interface BuilderiusVCSOwnerFromPostFactoryInterface
{
    public function createOwner(\WP_Post $post): ?BuilderiusVCSOwnerInterface;
}