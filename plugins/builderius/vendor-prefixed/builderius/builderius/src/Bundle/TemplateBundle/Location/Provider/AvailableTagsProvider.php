<?php

namespace Builderius\Bundle\TemplateBundle\Location\Provider;

class AvailableTagsProvider extends AbstractLocationConditionArgumentsProvider
{
    public function __construct(private string $field = 'term_id')
    {
    }

    public function getArguments(): array
    {
        $results = [];
        /** @var \WP_Term|array $tag */
        foreach (get_tags(['hide_empty' => false]) as $tag) {
            // Handle both object and array formats
            if (is_object($tag)) {
                $results[] = ['value' => $tag->{$this->field}, 'title' => $tag->name];
            } elseif (is_array($tag)) {
                $results[] = ['value' => $tag[$this->field] ?? '', 'title' => $tag['name'] ?? ''];
            }
        }

        return $this->sort($results);
    }
}
