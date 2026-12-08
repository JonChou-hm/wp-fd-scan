<?php
/*
Plugin Name: Feedback Unlocked Download
Description: Collect feedback before unlocking a link
Author: Greg Saint
Version: 1.2
*/

wp_enqueue_script('jquery');

// we need a handler for the form submit
add_action('wp_head', 'fbul_submit_javascript');
add_shortcode( 'feedbackUnlockedLink', 'fbul_drawForm_func');
$callback = 'fbul_submit_callback';
add_action('wp_ajax_fbul_submit', $callback);
add_action('wp_ajax_nopriv_fbul_submit', $callback);

//[feedbackUnlockedLink href="/aTrack.mp3"]Download aTrack[/feedbackUnlockedLink]
// so, this guy should build us a form that will let us unlock a download
// the shortcode should specify the media item to download
// once the form is submitted, a download link will appear below it. allowing
// user to downlad that media item
// link should be one-time use (ideally, probably ok with reusable to start)
// form will need to submit via AJAX, so we don't leave the page
// success response from ajax and use javascript to open the link
function fbul_drawForm_func( $atts, $content ){

    $fbul = new FeedbackUnlockedLink($atts["href"], $content);
    return $fbul->getForm();
}

function fbul_submit_javascript() {
    ?>
    <script type="text/javascript" >
        
    $fbulWorking = false;
    
    $fbulSubmitFunction = function() {
        // semifore to prevent button mashing
        if ($fbulWorking) {
            return false;
        }
        $fbulWorking = true;
        
        jQuery('.error').hide();
        var formId = jQuery(this).attr('id');

        var data = {
                action: 'fbul_submit',
                nonce: jQuery('input#nonce').val(),
                name: jQuery('input#name').val(),
                affils: jQuery('input#affils').val(),
                feedback: jQuery('textarea#feedback').val(),
                post_id: jQuery('input#post_id').val(),
                link: jQuery('input#link').val(),
                content: jQuery('input#content').val()
        };

            
        $validation_error = false;
        // validate in reverse order so the highest form field gets focus
        if (data['feedback'] == "") {
            jQuery('div#feedback_error').show();
            jQuery('input#feedback').focus();
            $validation_error = true;
        }

        if (data['name'] == "") {
            jQuery('div#name_error').show();
            jQuery('input#name').focus();
            $validation_error = true;
        }

        if ($validation_error) {
            $fbulWorking = false;
            return false;
        }

        jQuery.post('<?php echo admin_url('admin-ajax.php'); ?>', data, function(response) {
                jQuery('span#name').replaceWith(data['name']);
                jQuery('a#fbul_link').attr("href", response);
                jQuery('div#fbul').hide();
                jQuery('div#fbul_complete').show();
        });
        return false;
    }
    
    jQuery.noConflict(); 
    jQuery(document).ready(function() {
        jQuery('.error').hide();
        jQuery('#fbul_submit').click($fbulSubmitFunction);
        jQuery('div#fbul_complete').hide();
        jQuery('#fbul_form').submit($fbulSubmitFunction);
    });
    </script>
    <?php
}

class FeedbackUnlockedLink 
{
    private $link;
    private $content;
    
    public function __construct($link, $content) {      
        // these don't work, but I need them to
        $this->link = $link;
        $this->content = $content;
    }
       
    // TODO: draw the form with a unique id
    public function getForm() {
        $post_id = get_the_ID();
        $base64link = base64_encode($this->link);
        if ( function_exists('wp_create_nonce') ) {
           $nonce = wp_create_nonce('feedback_nonce');
        }
        return <<<CONTENT
            <br/>
            <div id='fbul'>
                <form id='fbul_form'>
                    <input type='hidden' name='nonce' id='nonce' value='{$nonce}'/>
                    <input type='hidden' name='post_id' id='post_id' value='{$post_id}'/>
                    <input type='hidden' name='link' id='link' value='{$base64link}'/>
                    <table>
                        <th colspan='2'>Please provide feedback to unlock the download link</th>
                        <tr>
                            <td><label for='name'>DJ Name <span style='color:red'>*</span></label></td>
                            <td>
                                <div><input type='text' name='name' id='name' size='24' maxlength='64'/></div>
                                <div class='error' id='name_error'><label for='name' style='color:red'>DJ Name is required</label></div>
                            </td>
                        </tr>
                        <tr>
                            <td><label for='affils'>Affiliations</label></td>
                            <td><input class='field' type='text' name='affils' id='affils' size='48' maxlength='128'/></td>
                        </tr>
                        <tr>
                            <td><label for="feedback">Feedback <span style='color:red'>*</span></label></td>
                            <td>
                                <div><textarea cols='56' rows='10' name='feedback' id='feedback'></textarea></div>
                                <div class='error' id='feedback_error'><label for='feedback' style='color:red'>Feedback is required</label></div>
                            </td>
                        </tr>
                        <tr>
                        <td></td>
                        <td><a id='fbul_submit' href='#' class='button medium highlight fade'>Submit Feedback</a></td>
                        </tr>
                    </table>
                </form>
            </div>
            <div id='fbul_complete'>
                Thanks <span id='name'></span>, here is your link: <a id="fbul_link">{$this->content}</a>
                <br/>
                <br/>
            </div>
CONTENT;
    }
}

// what this guy really should do is pull the instance of FeedbackUnlockedLink
// from the session or something, and pull the link/content values from there
// instead of having to pass them through the form fields / post params
// not sure how to do session stuff in a shortcode though
function fbul_submit_callback() {
    
    if (empty($_POST)) {
        die('no post');
    }

    if (!check_ajax_referer('feedback_nonce', 'nonce', false)) {
        die('security check');
    }
    
    wp_new_comment(array(
        comment_post_ID => $_POST['post_id'],
        comment_author => $_POST['name'],
        comment_content => "Affiliations: " . $_POST['affils'] . "\n" . $_POST['feedback']
    ));
    echo base64_decode($_POST['link']);
    die();
}

?>