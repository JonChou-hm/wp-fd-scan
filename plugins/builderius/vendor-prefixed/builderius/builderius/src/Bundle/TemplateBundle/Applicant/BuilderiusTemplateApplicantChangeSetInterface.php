<?php

namespace Builderius\Bundle\TemplateBundle\Applicant;

interface BuilderiusTemplateApplicantChangeSetInterface
{
    const CREATE_ACTION = 'create';
    const UPDATE_ACTION = 'update';
    const DELETE_ACTION = 'delete';

    public function setObjectBefore(object $object): static;

    public function getObjectBefore(): object;

    public function setObjectAfter(object $object): static;

    public function getObjectAfter(): object;

    public function setAction(string $action): static;

    public function getAction(): string;
}