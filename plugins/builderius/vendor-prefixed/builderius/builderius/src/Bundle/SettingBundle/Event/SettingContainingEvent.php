<?php

namespace Builderius\Bundle\SettingBundle\Event;

use Builderius\Bundle\SettingBundle\Model\BuilderiusSettingInterface;
use Builderius\Symfony\Contracts\EventDispatcher\Event;

class SettingContainingEvent extends Event
{
    private \WP_Error $error;

    public function __construct(private BuilderiusSettingInterface $setting)
    {
    }

    public function getSetting(): BuilderiusSettingInterface
    {
        return $this->setting;
    }

    public function setSetting(BuilderiusSettingInterface $setting): static
    {
        $this->setting = $setting;

        return $this;
    }

    public function getError(): \WP_Error
    {
        return $this->error;
    }

    public function setError(\WP_Error $error): static
    {
        $this->error = $error;

        return $this;
    }
}