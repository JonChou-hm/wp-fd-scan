<?php

namespace Builderius\Bundle\TemplateBundle\Location\Provider;

class AvailablePostStatusesProvider extends AbstractLocationConditionArgumentsProvider
{
    public function getArguments(): array
    {
        $results = [];

        foreach (get_post_stati([], 'objects') as $status) {
            if ($status->name !== 'auto-draft') {
                $results[] = ['value' => $status->name, 'title' => $status->label];
            }
        }

        return $this->sort($results);
    }
}
