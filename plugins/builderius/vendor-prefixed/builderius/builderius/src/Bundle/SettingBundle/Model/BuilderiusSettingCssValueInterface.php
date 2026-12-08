<?php

namespace Builderius\Bundle\SettingBundle\Model;

interface BuilderiusSettingCssValueInterface
{
    public function setPseudoClass(string $pseudoClass): static;

    public function getPseudoClass(): string;

    public function setMediaQuery(string $mediaQuery): static;

    public function getMediaQuery(): string;
}
