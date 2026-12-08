<?php

namespace Builderius\Bundle\TemplateBundle\Applicant;

interface BuilderiusTemplateApplicantInterface
{
    public function getLabel(): string;

    public function setLabel(string $label): static;

    public function getUrl(): string;

    public function setUrl(string $url): static;

    public function getCategory(): string;

    public function setCategory(string $category): static;

    public function getSortOrder(): int;

    public function setSortOrder(int $sortOrder): static;

    public function getNotices(): array;

    public function setNotices(array $notices): static;

    public function addNotice(string $notice): static;
}