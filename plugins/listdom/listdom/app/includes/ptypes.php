<?php

class LSD_PTypes extends LSD_Base
{
    public function init()
    {
        // Listings Post Type
        $listings = new LSD_PTypes_Listing();
        $listings->init();

        // Shortcode Post Type
        $shortcode = new LSD_PTypes_Shortcode();
        $shortcode->init();

        // Template Builder Post Type
        $template = new LSD_PTypes_Template();
        $template->init();

        // Content Reports Post Type
        $report = new LSD_PTypes_Report();
        $report->init();

        // Render No Item Screen
        add_action('manage_posts_extra_tablenav', [$this, 'create_first_item']);
    }

    public function create_first_item($which)
    {
        global $post_type;

        // It's not one of Listdom Post Types
        if (!in_array($post_type, $this->postTypes()) || 'bottom' !== $which) return;

        // Template Builder has its own onboarding screen
        if ($post_type === LSD_Base::PTYPE_TEMPLATE) return;

        $counts = (array) wp_count_posts($post_type);

        unset($counts['auto-draft']);
        $count = array_sum($counts);

        // Item found
        if ($count > 0) return;

        // Hide Table
        LSD_Assets::footer('<style>.wp-list-table, .subsubsub, .tablenav.top{display: none}</style>');

        echo '<div class="lsd-blank-state">';

        switch ($post_type)
        {
            case LSD_Base::PTYPE_LISTING:
                ?>
                <p class="lsd-blank-state-message"><?php esc_html_e('Ready to start? Create your first listing here.', 'listdom'); ?></p>
                <a class="button button-primary button-hero"
                   href="<?php echo admin_url('post-new.php?post_type=' . $post_type); ?>"><?php esc_html_e('Create your first listing', 'listdom'); ?></a>
                <?php
                break;

            case LSD_Base::PTYPE_SHORTCODE:
                ?>
                <p class="lsd-blank-state-message"><?php esc_html_e("Use the shortcodes to show a list of your directories and listings on any page and with your desired skin and style.", 'listdom'); ?></p>
                <a class="button button-primary button-hero"
                   href="<?php echo admin_url('post-new.php?post_type=' . $post_type); ?>"><?php esc_html_e('Create your first shortcode', 'listdom'); ?></a>
                <?php
                break;

            case LSD_Base::PTYPE_SEARCH:
                ?>
                <p class="lsd-blank-state-message"><?php esc_html_e("You can create various search and filter forms by inserting different fields, rows etc.!", 'listdom'); ?></p>
                <a class="button button-primary button-hero"
                   href="<?php echo admin_url('post-new.php?post_type=' . $post_type); ?>"><?php esc_html_e('Create your first search and filter form', 'listdom'); ?></a>
                <?php
                break;

            case LSD_Base::PTYPE_NOTIFICATION:
                ?>
                <p class="lsd-blank-state-message"><?php esc_html_e("You can create various notifications to be sent in different hooks!", 'listdom'); ?></p>
                <a class="button button-primary button-hero"
                   href="<?php echo admin_url('post-new.php?post_type=' . $post_type); ?>"><?php esc_html_e('Create your first notification', 'listdom'); ?></a>
                <?php
                break;
        }

        echo '</div>';
    }
}
