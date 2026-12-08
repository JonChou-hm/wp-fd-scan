<?php
	/**
	 *	Standard View
	 */

	$nr 	= absint( gourmand_mod::get( 'front-page-content-latest-news-nr-articles' ) );
 	$cols	= absint( gourmand_mod::get( 'front-page-content-latest-news-nr-cols' ) );

 	if( $nr == 0 )
 		$nr = $cols = 4;
?>

<article <?php post_class(); ?>>

	<?php gourmand_template::partial( 'templates/article/thumbnail/grid', absint( $cols ) ); ?>

	<?php gourmand_template::partial( 'templates/article/meta/views' ); ?>

	<?php gourmand_template::partial( 'templates/article/title/grid' ); ?>

	<?php gourmand_template::partial( 'templates/article/meta/categories' ); ?>

	<div class="clearfix"></div>
</article>
