<?php  if ( ! defined( 'ABSPATH' ) ) exit;  ?>
<div id="im_view_options">
	<h3 class="hndle"><span><?php esc_html_e('TextP2P:- General Settings', 'textp2p-texting-widget');?></span></h3>
	<div class="inside">
             <?php
            $options = get_option( 'imtextp2p_options' );
            $im_username  = $options['im_username'];
            $im_secretkey = $options['im_secretkey'];
            $im_ApiListID = $options['im_api_list_id'];
            $im_CacheMessage = get_option( 'im_textp2p_dismiss_cache_message' );
            $listContent = "";
            $Listdata = array();
            $imConnect = "display:inline-block";
            $imConnected = "display:none";
            $imDisconnect = "display:none";
            $imCacheError = "display:none";
            $imReadonly = "";
            $listContentError = "";
            if(!empty($im_username) && !empty($im_secretkey)){
            $Listdata =   imTextP2PGetList($im_username,$im_secretkey,$im_ApiListID,'NoEcho');
            
              if(count($Listdata)> 0){
                  if($Listdata['code'] == "200"){
                      $listContent = $Listdata['content'] ;
                      $imConnect = "display:none";
                      $imConnected = "display:inline-block";
                      $imDisconnect = "display:inline-block";
                      $imReadonly = "readonly=readonly";
                      if($im_CacheMessage == "SHOW")
                          {
                             $imCacheError = "display:block";
                          }else{
                             $imCacheError = "display:none";
                          }
                  }else{
                      
                      $listContentError = $Listdata['content'] ;
                      $imReadonly = "";
                      $imCacheError = "display:none";
                  }
                  
              }
              
            }

            ?>
         
            <div class="cache-error-message" style="<?php echo esc_attr( $imCacheError ); ?>">
                <div class="im-textp2p-cache-notice">
                    <b><?php esc_html_e( 'The TextP2P Plugin has been successfully configured. If you are using Wordpress caching, please be sure to clear it.', 'textp2p-texting-widget' ); ?></b>
                    <a href="https://www.wpbeginner.com/beginners-guide/how-to-clear-your-cache-in-wordpress" target="_blank"><?php esc_html_e( 'Click here for instructions', 'textp2p-texting-widget' ); ?></a>
                    <button type="button" class="im-textp2p-cache-dismiss-notice notice-dismiss"><span class="screen-reader-text"><?php esc_html_e( 'Dismiss this notice.', 'textp2p-texting-widget' ); ?></span></button>
                </div>
            </div>
         
            <div class="error-message"><?php echo esc_html( $listContentError ); ?></div>
          <form method="post" action="options.php" name="im-general-setting-form" id="im-general-setting-form">
            <div class="im-loading-img-wrapper">
                <img src="<?php echo esc_url( plugins_url( '/textp2p-texting-widget/assets/images/im-loading.gif' ) ); ?>"  class="im-loading-img"/>
            </div>  

		<table class="form-table">
			<tbody>
                            
				<tr valign="top">
                                    <th valign="top" colspan="2">
                                        <?php
                                        printf(
                                            /* translators: 1: URL to application page, 2: URL to free trial page */
                                            esc_html__( 'Enter your username and API secret key which you will get from %1$s inside your TextP2P account. If you do not yet have an account you can sign up for a free trial at %2$s.', 'textp2p-texting-widget' ),
                                            '<a target="_blank" href="https://app.textp2p.com/application.php">' . esc_html__( 'application page', 'textp2p-texting-widget' ) . '</a>',
                                            '<a target="_blank" href="https://app.textp2p.com/FREE14DayTrial.php">textp2p.com</a>'
                                        );
                                        ?>
                                    </th>
				</tr>
                                <tr valign="top">
                                    <th scope="row"><?php esc_html_e( 'Username:', 'textp2p-texting-widget' ); ?></th>
                                    <td>
                                        
                                        <input name="im_username" id="im-username" value="<?php echo esc_attr( $options['im_username'] ); ?>" type="text" <?php echo ( $imReadonly ? 'readonly="readonly"' : '' ); ?> />
                                    </td>
                                </tr>
                                <tr valign="top">
                                    <th scope="row"><?php esc_html_e( 'API secret Key:', 'textp2p-texting-widget' ); ?></th>
                                    <td>
                                        <input name="im_secretkey" id="im-api-secret-key" value="<?php echo esc_attr( $options['im_secretkey'] ); ?>" type="text" <?php echo ( $imReadonly ? 'readonly="readonly"' : '' ); ?> />
                                    </td>
                                </tr>
                                <tr valign="top">
                                    <th></th>
                                    <td>
                                        <span id="im-api-connect" class="button-primary" style="<?php echo esc_attr( $imConnect ); ?>"><?php esc_html_e( 'Connect', 'textp2p-texting-widget' ); ?></span>
                                        <span id="im-api-connected" class="im-connected" style="<?php echo esc_attr( $imConnected ); ?>"><?php esc_html_e( 'Connected', 'textp2p-texting-widget' ); ?></span>
                                        <span id="im-api-disconnect" class="im-disconnected" style="<?php echo esc_attr( $imDisconnect ); ?>"><?php esc_html_e( 'Disconnect', 'textp2p-texting-widget' ); ?></span>
                                    </td>
                                </tr>
                               
                                
			</tbody>
		</table> 
                <table class="im-api-response-data form-table">
                    <tbody>
                           <?php 
                          
                           
                           $allowed_html = array(
                                'table'  => array( 'class' => array(), 'id' => array() ),
                                'tbody'  => array(),
                                'tr'     => array( 'class' => array(), 'valign' => array() ),
                                'th'     => array( 'class' => array(), 'scope' => array(), 'colspan' => array() ),
                                'td'     => array( 'class' => array(), 'scope' => array(), 'colspan' => array() ),
                                'select' => array( 'name' => array(), 'id' => array(), 'class' => array(), 'multiple' => array() ),
                                'option' => array( 'value' => array(), 'selected' => array() ),
                                'optgroup' => array( 'label' => array() ),
                                'input'  => array(
                                    'type'  => array(),
                                    'name'  => array(),
                                    'id'    => array(),
                                    'value' => array(),
                                    'class' => array(),
                                ),
                                'label'  => array( 'for' => array(), 'class' => array() ),
                                'i'      => array( 'class' => array() ),
                                'p'      => array( 'class' => array() ),
                                'br'     => array(),
                                'b'      => array(),
                                'strong' => array(),
                                'a'      => array( 'href' => array(), 'target' => array(), 'class' => array() ),
                            );

                            echo wp_kses( $listContent, $allowed_html ); ?>
                    </tbody>
                </table>
            </form>
	</div>
</div>