<?php

namespace Builderius\Bundle\SettingBundle\Model;

class BuilderiusSettingCssValue extends BuilderiusSettingValue implements BuilderiusSettingCssValueInterface
{
    const PSEUDO_CLASS_FIELD = 'pseudo_class';
    const MEDIA_QUERY_FIELD = 'media_query';
    const DEFAULT_PSEUDO_CLASS = 'original';
    const DEFAULT_MEDIA_QUERY = 'all';

    public function setPseudoClass(string $pseudoClass): static
    {
        $this->set(self::PSEUDO_CLASS_FIELD, $pseudoClass);
        
        return $this;
    }

    public function getPseudoClass(): string
    {
        return $this->get(self::PSEUDO_CLASS_FIELD, self::DEFAULT_PSEUDO_CLASS);
    }

    public function setMediaQuery(string $mediaQuery): static
    {
        $this->set(self::MEDIA_QUERY_FIELD, $mediaQuery);

        return $this;
    }

    public function getMediaQuery(): string
    {
        return $this->get(self::MEDIA_QUERY_FIELD, self::DEFAULT_MEDIA_QUERY);
    }
}
