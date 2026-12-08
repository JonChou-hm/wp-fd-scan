<?php

class VounceAI_Page_Table extends VounceAI_WP_List_Table
{
    private $item_scroll_threshold = 10;

    public function __construct($page_urls)
    {
        parent::__construct();

        $this->items = array_map(function ($url) {
            return array(
                'url' => $url
            );
        }, $page_urls);

        $this->_column_headers = array(
            array(
                'url' => 'URL'
            ),
            array(),
            array()
        );
    }

    protected function column_default($item, $column_name)
    {
        $url = $item['url'];

        // Extract slug from URL (assuming plugin is at /wordpress/slug)
        // Usually $url is "localhost/wordpress/my-slug"
        $slug = '';

        if (preg_match('/\/wordpress\/([a-z0-9-]+)(\/.*)?$/', $url, $matches)) {
            $slug = $matches[1];
        }

        switch ($column_name) {
            case 'url':
                return sprintf(
                    '<a href="%1$s" target="_blank">%2$s</a>',
                    esc_attr($url),
                    esc_html($url)
                );

            default:
                return isset($item[$column_name])
                    ? $item[$column_name]
                    : '';
        }
    }

    protected function display_tablenav($which)
    {
        // Intentionally left empty.
    }

    protected function get_table_classes()
    {
        $super = parent::get_table_classes();

        if (count($this->items) > $this->item_scroll_threshold) {
            $super[] = 'ub-table-scroll';
        }

        return $super;
    }

    public function no_items()
    {
        esc_html_e(
            'None of your Vounce AI Pages have been published to WordPress.',
            'vounce-ai'
        );
    }
}