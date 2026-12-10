<?php

class LSD_Element_Excerpt extends LSD_Element_Content
{
    public $key = 'excerpt';
    public $label;

    public function __construct()
    {
        parent::__construct();

        $this->label = esc_html__('Listing Excerpt', 'listdom');
    }

    /**
     * Forward excerpt options to the shared content renderer.
     *
     * @param mixed $post_id
     * @param mixed $limit
     * @param mixed $read_more
     * @param mixed $full
     * @param mixed $auto_p
     */
    public function get($post_id, $limit = 15, $read_more = false, $full = false, $auto_p = true)
    {
        return $this->excerpt($post_id, $limit, $read_more, $full, $auto_p);
    }
}
