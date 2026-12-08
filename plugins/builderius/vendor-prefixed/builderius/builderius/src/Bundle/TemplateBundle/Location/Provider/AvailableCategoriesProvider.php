<?php

namespace Builderius\Bundle\TemplateBundle\Location\Provider;

class AvailableCategoriesProvider extends AbstractLocationConditionArgumentsProvider
{
    public function __construct(private string $field = 'term_id')
    {
    }

    public function getArguments(): array
    {
        $results = [];
        foreach (get_categories(['hide_empty' => false]) as $category) {
            $results[] = ['value' => $category->{$this->field}, 'title' => $category->name];
        }

        return  $this->sort($results);
    }
}
