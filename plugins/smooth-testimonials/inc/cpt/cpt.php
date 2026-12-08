<?php
  if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
  }
  

function stsm_register_testimonial_cpt() {
  register_post_type( 'stsm-testimonial', array(
    'labels'               => array(
      'name'               => __( 'Testimonials', 'smooth-testimonials' ),
      'singular_name'      => __( 'Testimonial', 'smooth-testimonials' ),
      'add_new'            => __( 'Add New', 'smooth-testimonials' ),
      'add_new_item'       => __( 'Add New Testimonial', 'smooth-testimonials' ),
      'edit_item'          => __( 'Edit Testimonial', 'smooth-testimonials' ),
      'new_item'           => __( 'New Testimonial', 'smooth-testimonials' ),
      'view_item'          => __( 'View Testimonial', 'smooth-testimonials' ),
      'view_items'         => __( 'View Testimonials', 'smooth-testimonials' ),
      'search_items'       => __( 'Search Testimonials', 'smooth-testimonials' ),
      'not_found'          => __( 'No Testimonials found', 'smooth-testimonials' ),
      'not_found_in_trash' => __( 'No Testimonials found in Trash', 'smooth-testimonials' ),
      'all_items'          => __( 'All Testimonials', 'smooth-testimonials' ),
      'archives'           => __( 'Testimonial Archives', 'smooth-testimonials' ),
      'insert_into_item'   => __( 'Insert into Testimonial', 'smooth-testimonials' ),
      'uploaded_to_this_item' => __( 'Uploaded to this Testimonial', 'smooth-testimonials' ),
    ),
    'public'             => true,
    'has_archive'        => false,
    'show_in_menu'        => false,
    'rewrite'            => array( 'slug' => 'testimonials' ),
    'menu_icon'          => 'dashicons-format-quote',
    'supports'           => array( 'title', 'editor', 'thumbnail' ),
    'show_in_rest'       => false, // Enable Gutenberg support
    'hierarchical'       => false,
  ));

  register_post_type('stsm-group', array(
    'labels' => array(
      'name'               => __( 'Groups', 'smooth-testimonials' ),
      'singular_name'      => __( 'Group', 'smooth-testimonials' ),
      'add_new'            => __( 'Add New Group', 'smooth-testimonials' ),
      'add_new_item'       => __( 'Add New Group', 'smooth-testimonials' ),
      'edit_item'          => __( 'Edit Group', 'smooth-testimonials' ),
      'new_item'           => __( 'New Group', 'smooth-testimonials' ),
      'view_item'          => __( 'View Group', 'smooth-testimonials' ),
      'search_items'       => __( 'Search Groups', 'smooth-testimonials' ),
      'not_found'          => __( 'No Groups Found', 'smooth-testimonials' ),
      'not_found_in_trash' => __( 'No Groups Found in Trash', 'smooth-testimonials' ),
    ),
    'public'             => true,
    'menu_icon'          => 'dashicons-groups',
    'supports'           => array( 'title' ),
    'has_archive'        => true,
    'show_in_menu'        => false,
    'rewrite'            => array( 'slug' => 'groups' ),
    'show_in_rest'       => false,
  ));

}
add_action( 'init', 'stsm_register_testimonial_cpt' );


function stsm_testimonial_menu() {
  add_menu_page( 
    __( 'SM Testimonials', 'smooth-testimonials' ), 
    __( 'SM Testimonials', 'smooth-testimonials' ),
    'manage_options', 
    'edit.php?post_type=stsm-testimonial', 
    '',
    'dashicons-testimonial',
    30
  );

  add_submenu_page(
    'edit.php?post_type=stsm-testimonial',
    __( 'All Testimonials', 'smooth-testimonials' ),
    __( 'All Testimonials', 'smooth-testimonials' ),
    'manage_options', 
    'edit.php?post_type=stsm-testimonial'
  );

  add_submenu_page(
    'edit.php?post_type=stsm-testimonial',
    __( 'New Testimonial', 'smooth-testimonials' ),
    __( 'New Testimonial', 'smooth-testimonials' ),
    'manage_options', 
    'post-new.php?post_type=stsm-testimonial'
  );

  add_submenu_page(
    'edit.php?post_type=stsm-testimonial',
    __( 'Manage Groups', 'smooth-testimonials' ),
    __( 'Manage Groups', 'smooth-testimonials' ),
    'manage_options', 
    'edit.php?post_type=stsm-group'
  );

  add_submenu_page(
    'edit.php?post_type=stsm-testimonial',
    __( 'Get Help', 'smooth-testimonials' ),
    __( 'Get Help', 'smooth-testimonials' ),
    'manage_options', 
    'stsm-get-help',
    'stsm_get_help_callback'
  );

}
add_action( 'admin_menu', 'stsm_testimonial_menu' );


function stsm_get_help_callback() {
  ?>
  <div class="stsm-help-wrapper">
    <div class="stsm-help-header">
      <h2 class="title"><?php echo esc_html__( 'Smooth Testimonials V - 1.0.0', 'smooth-testimonials' ); ?></h2>
      <p><?php echo esc_html__( 'Need assistance? Feel free to contact me anytime!', 'smooth-testimonials' ); ?></p>
    </div>
    <div class="stsm-help-mid">
      <div class="stsm-help-video">
        <iframe src="https://www.youtube.com/embed/8H0NMsag7VI?si=zKpWUUqCSzjk9Hrv"></iframe>
      </div>
      <div class="stsm-author-bio">
        <h2><?php echo esc_html__( 'About Author', 'smooth-testimonials' ); ?></h2>
        <h3><?php echo esc_html__( 'Mizanur Rahaman', 'smooth-testimonials' ); ?></h3>
        <p><?php echo esc_html__( 'I am a skilled WordPress developer with over 5 years of experience specializing in both theme and plugin development. Known for creating custom solutions that are not only functional but also user-friendly. With a strong grasp of WordPress core, PHP, JavaScript, and modern development practices, they ensure high-quality, optimized plugins that cater to a wide range of needs. Dedicated to continuous learning and improvement, I am consistently pushes the boundaries of WordPress development.', 'smooth-testimonials' ); ?></p>
        <ul class="social-media">
          <li><a href="https://www.facebook.com/mizanurrahamansinhaa" target="_blank">Facebook</a></li>
          <li><a href="https://www.linkedin.com/in/mizanur-rahaman-sinha/" target="_blank">Linkedin</a></li>
          <li><a>Skype: mizan75kpi</a></li>
        </ul>
      </div>
    </div>
    <div class="stsm-helo-list">
      <div class="stsm-help-type">
        <h3><?php echo esc_html__( 'Explore Documentation', 'smooth-testimonials' ); ?></h3>
        <p><?php echo esc_html__( 'Discover the full potential of Smooth Testimonials with our comprehensive documentation.', 'smooth-testimonials' ); ?></p>
        <a href="#"><?php echo esc_html__( 'Documentation', 'smooth-testimonials' ); ?></a>
      </div>
      <div class="stsm-help-type">
        <h3><?php echo esc_html__( 'Get Support Now', 'smooth-testimonials' ); ?></h3>
        <p><?php echo esc_html__( 'Our Technical Support team is always ready to provide swift and reliable assistance.', 'smooth-testimonials' ); ?></p>
        <a href="#"><?php echo esc_html__( 'Ask Now', 'smooth-testimonials' ); ?></a>
      </div>
      <div class="stsm-help-type">
        <h3><?php echo esc_html__( 'Rate My Plugin', 'smooth-testimonials' ); ?></h3>
        <p><?php echo esc_html__( 'Share your feedback and help us improve with your review!', 'smooth-testimonials' ); ?></p>
        <a href="#"><?php echo esc_html__( 'Rate Now', 'smooth-testimonials' ); ?></a>
      </div>
      <div class="stsm-help-type">
        <h3><?php echo esc_html__( 'Donate to Support', 'smooth-testimonials' ); ?></h3>
        <p><?php echo esc_html__( 'Support our development efforts by making a donation! Your contribution helps us continue improving and maintaining this plugin. Thank you for your generosity!', 'smooth-testimonials' ); ?></p>
        <a href="#"><?php echo esc_html__( 'Donate', 'smooth-testimonials' ); ?></a>
      </div>
    </div>
  </div>
  <?php
}

?>