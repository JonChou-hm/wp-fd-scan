<?php

namespace EasyContent\WordPress\Rest\Actions;

class GetTags extends BaseAction
{
    public function run(\WP_REST_Request $request)
    {
        // URL: POST http://easycontent.wp/wp-json/easycontent/v1/tags

        return get_tags(['hide_empty' => false]);
    }
}
