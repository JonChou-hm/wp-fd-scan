<?php

namespace Builderius\Bundle\ComponentBundle\Model;

use Builderius\Bundle\VCSBundle\Model\AbstractBuilderiusVCSOwner;

class BuilderiusComponent extends AbstractBuilderiusVCSOwner implements BuilderiusComponentInterface
{
    const BUILDER_MODE_LINK_FIELD = 'builder_mode_link';
    const REMOVABLE_FIELD = 'removable';
    const CATEGORIES_FIELD = 'categories';
    const DESCRIPTION_FIELD = 'description';
    /** Category names kept for a deleted component (History stash), restored with it. */
    const CATEGORY_NAMES_FIELD = 'category_names';

    public function getBuilderModeLink(): string
    {
        return $this->get(self::BUILDER_MODE_LINK_FIELD);
    }

    public function setBuilderModeLink(string $link): static
    {
        $this->set(self::BUILDER_MODE_LINK_FIELD, $link);

        return $this;
    }

    public function isRemovable(): bool
    {
        return $this->get(self::REMOVABLE_FIELD, true);
    }

    /**
     * The component's categories (BuilderiusCategory, group "component"), read when asked.
     *
     * @return array
     */
    public function getCategories(): array
    {
        $categories = $this->get(self::CATEGORIES_FIELD, []);

        return $categories instanceof \Closure ? $categories() : $categories;
    }

    /** The component's description (its post excerpt). */
    public function getDescription(): string
    {
        $description = $this->get(self::DESCRIPTION_FIELD, '');

        return (string)($description instanceof \Closure ? $description() : $description);
    }
}
