<?php
/*  Copyright 2013 quote-land. 

    This program is free software; you can redistribute it and/or modify
    it under the terms of the GNU General Public License, version 2, as 
    published by the Free Software Foundation.

    This program is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with this program.
*/
/*
Plugin Name: Quote of the day Widget
Description: Show a quote of the day in your site's sidebar. To install, click activate and then go to Appearance > Widgets and look for the 'Quote of the day Widget'. Next, drag the widget to your sidebar.
Version: 1.0
Author: Quote Land
Author URI: http://www.quote-land.com
*/

/**
 * Adds QuoteLand_Widget widget.
 */
class QuoteLand_Widget extends WP_Widget {

	/**
	 * Register widget with WordPress.
	 */
	function __construct() {
		parent::__construct(
			'foo_widget', // Base ID
			__('Quote of the day Widget', 'text_domain'), // Name
			array( 'description' => __( 'Display a quote of the day in your blog.  ', 'text_domain' ), ) // Args
		);
	}

	/**
	 * Front-end display of widget.
	 *
	 * @see WP_Widget::widget()
	 *
	 * @param array $args     Widget arguments.
	 * @param array $instance Saved values from database.
	 */
	public function widget( $args, $instance ) {
		$qtype = apply_filters( 'widget_title', $instance['qtype'] );

                $title_hash = array(
                     "quotebr" => "Quote of the Day"
                 );

		echo $args['before_widget'];
		if ( ! empty( $qtype) )
			echo $args['before_title'] . $title_hash[$qtype]. $args['after_title'];

		$url = 'http://www.quote-land.com/category/quote-of-the-day/feed/';
$rss = simplexml_load_file($url);

$items = $rss->channel->item;

// first item is this:
$items[0];
// first title:
// first url:



		echo __( $items[0]->children('content', true)->encoded);
		
	}

	/**
	 * Back-end widget form.
	 *
	 * @see WP_Widget::form()
	 *
	 * @param array $instance Previously saved values from database.
	 */
	public function form( $instance ) {
		if ( isset( $instance[ 'qtype' ] ) ) {
			$qtype = $instance[ 'qtype' ];
		}
		else {

			$qtype = "qotd";
		}

		//more categories coming soon
		?>
	         <p>
			<label for="<?php echo $this->get_field_id( 'qtype' ); ?>">What type of quotes would you like?</label> 
			<select id="<?php echo $this->get_field_id( 'qtype' ); ?>" name="<?php echo $this->get_field_name( 'qtype' ); ?>" class="widefat" style="width:100%;">
				<option value="quotebr" <?php if ( 'quotebr' == $qtype ) echo 'selected="selected"'; ?>>Quote of the Day</option>

			</select>
		</p>
		<?php 
	}

	/**
	 * Sanitize widget form values as they are saved.
	 *
	 * @see WP_Widget::update()
	 *
	 * @param array $new_instance Values just sent to be saved.
	 * @param array $old_instance Previously saved values from database.
	 *
	 * @return array Updated safe values to be saved.
	 */
	public function update( $new_instance, $old_instance ) {
		$instance = array();
		$instance['qtype'] = ( ! empty( $new_instance['qtype'] ) ) ? strip_tags( $new_instance['qtype'] ) : '';

		return $instance;
	}

} // class QuoteLand_Widget

// register QuoteLand_Widget widget
function register_foo_widget() {
    register_widget( 'QuoteLand_Widget' );
}
add_action( 'widgets_init', 'register_foo_widget' );
?>
