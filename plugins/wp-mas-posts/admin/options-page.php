<div class="wrap">
    <h1><?php _e('Post Styles & Settings', 'wp-mas-posts'); ?></h1>

    <nav class="nav-tab-wrapper">
        <?php
        $valid_query = array(
            'general',
            'posts-wrap',
            'posts-card',
            'posts-image',
            'posts-content',
            'posts-category',
            'posts-header',
            'posts-avatar',
            'posts-title',
            'posts-excerpt',
            'posts-footer',
            'posts-more',
            'posts-pagination'
        );

        $section = (isset($_GET['section']) and in_array($_GET['section'], $valid_query)) ? $_GET['section'] : 'posts-wrap';
        ?>

        <a class="nav-tab <?php echo ($section == 'posts-wrap') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-wrap'))); ?>">
            <?php _e('posts wrap', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-card') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-card'))); ?>">
            <?php _e('post card', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-image') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-image'))); ?>">
            <?php _e('image', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-header') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-header'))); ?>">
            <?php _e('header', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-avatar') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-avatar'))); ?>">
            <?php _e('avatar', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-content') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-content'))); ?>">
            <?php _e('content', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-category') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-category'))); ?>">
            <?php _e('category', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-title') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-title'))); ?>">
            <?php _e('title', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-excerpt') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-excerpt'))); ?>">
            <?php _e('excerpt', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-more') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-more'))); ?>">
            <?php _e('read more', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-footer') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-footer'))); ?>">
            <?php _e('footer', 'wp-mas-posts'); ?>
        </a>

        <a class="nav-tab <?php echo ($section == 'posts-pagination') ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(array('section' => 'posts-pagination'))); ?>">
            <?php _e('pagination', 'wp-mas-posts'); ?>
        </a>
    </nav>

    <div class="nav-content">
        <?php
        if ($section == 'posts-card') {
            include WPMP_ADMIN_PATH . 'forms/post-card.php';
        } elseif ($section == 'posts-image') {
            include WPMP_ADMIN_PATH . 'forms/post-image.php';
        } elseif ($section == 'posts-header') {
            include WPMP_ADMIN_PATH . 'forms/post-header.php';
        } elseif ($section == 'posts-avatar') {
            include WPMP_ADMIN_PATH . 'forms/post-avatar.php';
        } elseif ($section == 'posts-content') {
            include WPMP_ADMIN_PATH . 'forms/post-content.php';
        } elseif ($section == 'posts-category') {
            include WPMP_ADMIN_PATH . 'forms/post-category.php';
        } elseif ($section == 'posts-title') {
            include WPMP_ADMIN_PATH . 'forms/post-title.php';
        } elseif ($section == 'posts-excerpt') {
            include WPMP_ADMIN_PATH . 'forms/post-excerpt.php';
        } elseif ($section == 'posts-more') {
            include WPMP_ADMIN_PATH . 'forms/post-more.php';
        } elseif ($section == 'posts-footer') {
            include WPMP_ADMIN_PATH . 'forms/post-footer.php';
        } elseif ($section == 'posts-pagination') {
            include WPMP_ADMIN_PATH . 'forms/pagination.php';
        } else {
            include WPMP_ADMIN_PATH . 'forms/posts-wrap.php';
        }
        ?>
    </div>
</div>