<!DOCTYPE html>
<html <?php language_attributes(); ?>  class="no-js">
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
 	<link rel="pingback" href="<?php bloginfo( 'pingback_url' ); ?>">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
 	
  <?php wp_body_open(); ?>
<div class="vb-body-wrap">
 
<div class="vb-content-wrapper"  >


</div>
</div>
<?php vb_footer_builder_config();?>
<footer><?php wp_footer(); ?></footer>
    

</body>
</html>