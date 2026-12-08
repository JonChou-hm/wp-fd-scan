<?php

namespace Builderius\Bundle\TemplateBundle\Applicant;

use Builderius\Swoop\Bundle\KernelBundle\ParameterBag\ParameterBag;

class BuilderiusTemplateApplicant extends ParameterBag implements BuilderiusTemplateApplicantInterface
{
    const LABEL_FIELD = 'label';
    const URL_FIELD = 'url';
    const CATEGORY_FIELD = 'category';
    const SORT_ORDER_FIELD = 'sortOrder';
    const NOTICES_FIELD = 'notices';

    public function getLabel(): string
    {
        return $this->get(self::LABEL_FIELD);
    }

    public function setLabel(string $label): static
    {
        $this->set(self::LABEL_FIELD, $label);

        return $this;
    }

    public function getUrl(): string
    {
        return $this->get(self::URL_FIELD);
    }

    public function setUrl(string $url): static
    {
        $this->set(self::URL_FIELD, $url);

        return $this;
    }

    public function getCategory(): string
    {
        return $this->get(self::CATEGORY_FIELD, 'other');
    }


    public function setCategory(string $category): static
    {
        $this->set(self::CATEGORY_FIELD, $category);

        return $this;
    }

    public function getSortOrder(): int
    {
        return $this->get(self::SORT_ORDER_FIELD, 10);
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->set(self::SORT_ORDER_FIELD, $sortOrder);

        return $this;
    }

    public function getNotices(): array
    {
        return $this->get(self::NOTICES_FIELD, []);
    }

    public function setNotices(array $notices): static
    {
        $this->set(self::NOTICES_FIELD, $notices);

        return $this;
    }

    public function addNotice(string $notice): static
    {
        $notices = $this->getNotices();
        
        // Prevent duplicate notices
        if (!in_array($notice, $notices, true)) {
            $notices[] = $notice;
            $this->setNotices($notices);
        }

        return $this;
    }
}