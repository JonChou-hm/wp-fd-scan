<?php

namespace Builderius\Bundle\TemplateBundle\Applicant;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusTemplateApplicantChangeSet extends ParameterBag implements BuilderiusTemplateApplicantChangeSetInterface
{
    const OBJECT_BEFORE_FIELD = 'objectBefore';
    const OBJECT_AFTER_FIELD = 'objectAfter';
    const ACTION_FIELD = 'action';

    public function setObjectBefore(object $object): static
    {
        $this->set(self::OBJECT_BEFORE_FIELD, $object);

        return $this;
    }

    public function getObjectBefore(): object
    {
        return $this->get(self::OBJECT_BEFORE_FIELD);
    }

    public function setObjectAfter(object $object): static
    {
        $this->set(self::OBJECT_AFTER_FIELD, $object);

        return $this;
    }

    public function getObjectAfter(): object
    {
        return $this->get(self::OBJECT_AFTER_FIELD);
    }

    public function setAction(string $action): static
    {
        $this->set(self::ACTION_FIELD, $action);

        return $this;
    }

    public function getAction(): string
    {
        return $this->get(self::ACTION_FIELD);
    }
}