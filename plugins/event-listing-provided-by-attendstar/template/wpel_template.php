<?php
/**
 * The template for displaying all events.
 *
 *
 * @package WordPress
 * @plugin Event Listings Provided By AttendStar
 * @since Event Listing 1.0.2
 */

if( ! defined( 'WPEL_FILE' ) ) die('move');

$wpel_options = get_option('wpel_options');
$st = __('Event name, city, state or keyword','wpel_lang');
if( isset( $_REQUEST['st'] ) && trim( $_REQUEST['st'] ) != '' )
	$st = trim( strip_tags( $_REQUEST['st'] ) );

get_header(); 
?>
	<div class="header page">
		<h1 class="wpel-h1"><?php echo $this->wpel_title; ?></h1>
	</div>
	<div class="padding">
	<div class="page_content wple-page-content">
		<div class="wpel-page">
			<form method="get" id="eventsearch" action="<?php echo get_option('siteurl') ."/". $wpel_options['slug'] ."/"?>">
			<div>
			<input value="<?php echo $st;?>" name="st" id="st" type="text" 
						onblur="javascript:if(this.value==''){ this.value='<?php _e('Event name, city, state or keyword','wpel_lang');?>';}" 
						onfocus="javascript:if(this.value=='<?php _e('Event name, city, state or keyword','wpel_lang');?>'){ this.value='';}" />
			<input id="eventsearchsubmit" class="buttonPro" value="Search" type="submit"/>
			</div>
			</form>
		<?php
		if( ! empty( $events ) )
		{
			foreach($events as $event)
			{
				if( $event->has_page > 0 )
				{
					$event->link = get_permalink( $event->has_page );
					$descr = $this->wpel_excerpt( $event->descr, $event->link );
				} else
					$descr = stripslashes( $event->descr );
			?>
				<div id="wpel-<?php echo $event->id?>">
				<h1 class="wpel-title">
					<span class="wpel-location"><?php echo $event->city. ', ' .$event->state; ?></span>
					<span><?php echo stripslashes($event->title); ?></span> 
				</h1>
				<div style="clear: both"></div>

					<table border="0" class="wpel-block">
						<tbody>
						<tr>
							<td width="50px">
								<div class="wpel-date">
									<div class="wpel-date-top"><?php echo date("M", strtotime($event->start_date)) . '</div>
									<div class="wpel-date-bottom">
										<div class="wpel-date-date">' . date("j", strtotime($event->start_date)) . '</div>
										<div class="wpel-date-year">' . date("Y", strtotime($event->start_date)); ?></div>
									</div>
								</div>
							</td>
							<td>
								<div class="wpel-period">
									<?php echo '<strong><em>'.__('Event date: ','wpel_lang').'</em></strong>';
									if( $event->allday == 0 )
										echo date($this->date_format, strtotime($event->start_date))." <strong><em>To</em></strong> ". 
											date($this->date_format, strtotime($event->end_date));
									else
										echo date("j M, Y", strtotime($event->start_date))." - [".__('All Day Event','wple_lang')."]";
									?>
								</div>
								<div class="wpel-content"><?php echo $descr; ?></div>
								<div class="wpel-tags">
									<?php echo __('Tagged: ','wpel_lang').implode(" | ", $this->create_tag_links($event->tags ) );?>
								</div>
							</td>
							<td width="50px">
								<a href="<?php echo $event->link;?>" <?php if( $event->has_page == 0 ) { ?>target="_blank"<?php } ?> class="wpel-button"><?php _e('Details', 'wpel_lang');?></a>
							</td>
						</tr>
						</tbody>
					</table>
				</div><hr class="wpel-hr" />
			<?php
			}
			echo $page_links;
		}
		else
		{
			echo '<div id="no-result">'.__('No Events Found.').'</div>';
		}
		?>
		</div>
	</div>
	<?php get_sidebar('event_listing'); ?>
	<div class="clear"></div>
	</div>
<?php get_footer(); ?>