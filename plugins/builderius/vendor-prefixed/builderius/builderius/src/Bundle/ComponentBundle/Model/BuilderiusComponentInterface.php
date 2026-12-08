<?php

namespace Builderius\Bundle\ComponentBundle\Model;

use Builderius\Bundle\VCSBundle\Model\BuilderiusVCSOwnerInterface;

interface BuilderiusComponentInterface extends BuilderiusVCSOwnerInterface
{
    public function getBuilderModeLink(): string;

    public function setBuilderModeLink(string $link): static;

    public function isRemovable(): bool;
}
