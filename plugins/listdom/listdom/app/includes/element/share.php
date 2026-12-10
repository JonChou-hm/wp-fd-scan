<?php

class LSD_Element_Share extends LSD_Element
{
    private static $modal_ids = [];

    public $key = 'share';
    public $label;
    public $layout;
    public $args;

    /**
     * Build the modal element ID.
     *
     * @param mixed $id Control ID.
     * @return string
     */
    public static function modal_dom_id($id): string
    {
        $base = 'lsd-share-modal-' . $id;
        if (!isset(self::$modal_ids[$base]))
        {
            self::$modal_ids[$base] = 1;
            return $base;
        }

        return $base . '-' . ++self::$modal_ids[$base];
    }

    public function __construct(string $layout = 'full', array $args = [])
    {
        parent::__construct();

        $this->label = esc_html__('Share', 'listdom');
        $this->inline_title = true;
        $this->layout = $layout;
        $this->args = $args;
    }

    public function get($post_id = null)
    {
        if (!LSD_Components::socials()) return '';

        if (is_null($post_id))
        {
            global $post;
            $post_id = $post->ID;
        }

        // Generate output
        ob_start();
        include lsd_template('elements/share.php');

        return $this->content(
            ob_get_clean(),
            $this,
            [
                'post_id' => $post_id,
            ]
        );
    }
}
