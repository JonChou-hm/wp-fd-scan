<?php
//check access
if (!function_exists('is_admin')) {
	header('Status: 403 Forbidden');
	header('HTTP/1.1 403 Forbidden');
	exit();
}

add_action('wp_enqueue_scripts', 'hamyar_script');

function hamyar_make_ticket() {
	$return = '';
	if (isset($_GET['hamyar_do'])) {
		if (isset($_GET['hamyar_id'])) {
			if (!empty($_GET['hamyar_id'])) {
				if (hamyar_check_id($_GET['hamyar_id'])) {
					$return .= "<script type='text/javascript' src='" . get_bloginfo('url') . "/wp-content/plugins/hamyar-ticketing-system/scripts/script.js'></script>
<link rel='stylesheet' type='text/css' media='all'  href='" . get_bloginfo('url') . "/wp-content/plugins/hamyar-ticketing-system/scripts/style.css'/>";
					if (isset($_GET['hamyar_pass'])) {
						if (!empty($_GET['hamyar_pass'])) {
							if (hamyar_pass($_GET['hamyar_pass'])) {
								$return .= hamyar_get_ticket($_GET['hamyar_id']);
								$return .= hamyar_get_tickets($_GET['hamyar_id']);
								$return .= '<div class="hamyar_box2"><h1>' . __('Answer to ticket', 'hts') . '</h1><div class="hamyar_margin"></div><textarea rows="10" cols="200" style="width:97% !important;" id="hamyar_matn"></textarea><div align="center"><input type="submit" class="btn" id="hamyar_answer" value="' . __('GO!', 'hts') . '" style="width:99.1% !important;"/></div></div>';
							} else {
								$return .= '

<div class="hamyar_box">
  <h1>
     ';
								$return .= __('login', 'hts');
								$return .= '
  </h1>
  <p>
     ';
								$return .= __('Your entered password is wrong', 'hts');
								$return .= "
  </p>
  <form methode='get' action=''>
    <input type='password' id='hamyar_pass' name='hamyar_pass' value=''/>
    <input type='hidden' id='hamyar_do' name='hamyar_do' value='read'/>
    <input type='hidden' id='hamyar_id' name='hamyar_id' value='";
								$return .= $_GET['hamyar_id'];
								$return .= "'/>
    <br/>
    <input type='submit' class='btn' id='hamyar_pass_go' value='" . __('GO!', 'hts') . "'/>
  </form>
</div>";

							}
						} else {
							$return .= '

<div class="hamyar_box">
  <h1>
     ';
							$return .= __('login', 'hts');
							$return .= '
  </h1>
  <p>
    ';
							$return .= __('To see this ticket you need the password that you have entered in registeration form.', 'hts');
							$return .= "
  </p>
  <form methode='get' action=''>
    <input type='password' id='hamyar_pass' name='hamyar_pass' value=''/>
    <input type='hidden' id='hamyar_do' name='hamyar_do' value='read'/>
    <input type='hidden' id='hamyar_id' name='hamyar_id' value='";
							$return .= $_GET['hamyar_id'];
							$return .= "'/>
    <br/>
    <input type='submit' class='btn' id='hamyar_pass_go' value='" . __('GO!', 'hts') . "'/>
  </form>
</div>";

						}
					} else {

						$return .= '

<div class="hamyar_box">
  <h1>
     ';
						$return .= __('login', 'hts');
						$return .= '
  </h1>
  <p>
    ';
						$return .= __('To see this ticket you need the password that you have entered in registeration form.', 'hts');
						$return .= "
  </p>
  <form methode='get' action=''>
    <input type='password' id='hamyar_pass' name='hamyar_pass' value=''/>
    <input type='hidden' id='hamyar_do' name='hamyar_do' value='read'/>
    <input type='hidden' id='hamyar_id' name='hamyar_id' value='";
						$return .= $_GET['hamyar_id'];
						$return .= "'/>
    <br/>
    <input type='submit' class='btn' id='hamyar_pass_go' value='" . __('GO!', 'hts') . "'/>
  </form>
</div>";

					}
				} else {
					$return .= __('Not found!', 'hts');
				}
			}
		}
	} else {
		$code = hamyar_get_code();
		if (!isset($_SESSION['hamyar_rand_code']) || empty($_SESSION['hamyar_rand_code']) || $_SESSION['hamyar_rand_code'] != $code) {
			$return .= '<script type="text/javascript">document.location.reload(true)</script>';
		}
		$return .= "
<script type='text/javascript' src='";
		$return .= get_bloginfo('url');
		$return .= "/wp-content/plugins/hamyar-ticketing-system/scripts/script.js'></script>
<link rel='stylesheet' type='text/css' media='all'  href='";
		$return .= get_bloginfo('url');
		$return .= "/wp-content/plugins/hamyar-ticketing-system/scripts/style.css'/>
<div class='hamyar_box'>
  <h1>
    <div class='hamyar_search'>
       " . __('Search in tickets', 'hts') . "
    </div>
  </h1>
  <div id='hamyar_search'>
     " . __('Enter ticket id', 'hts') . "
    <br/>
    <input type='text' id='hamyar_search_id' value=''/>
    <br/>
    <input type='submit' class='btn' id='hamyar_search_go' value='  " . __('GO!', 'hts') . "'/>
  </div>
</div>
<div class='hamyar_box'>
  <h1>
    <div class='hamyar_new'>
        " . __('Send new ticket', 'hts') . "
    </div>
  </h1>
  <div id='hamyar_new'>
    <table width='100%'>
      <tr class='hamyar_name'>
        <td>  " . __('Your name:', 'hts') . " </td>
        <td><input type='text' id='hamyar_name' /></td>
      </tr>
      <tr class='hamyar_email'>
        <td>  " . __('Your email:', 'hts') . " </td>
        <td><input type='text' id='hamyar_email' /></td>
      </tr>
      <tr class='hamyar_subject'>
        <td>  " . __('Ticket subject:', 'hts') . " </td>
        <td><input type='text' id='hamyar_subject' /></td>
      </tr>
      <tr class='hamyar_pass'>
        <td>  " . __('Ticket password:', 'hts') . " </td>
        <td><input type='password' id='hamyar_pass' /></td>
      </tr>
      <tr class='hamyar_code'>
        <td>  " . __('Captcha code:', 'hts') . " </td>
        <td><input type='text' id='hamyar_code' placeholder='  " . __('Enter', 'hts');
		$return .= $code;
		$return .= "'/></td>
      </tr>
      <tr class='hamyar_important'>
        <td>  " . __('Importance level:', 'hts') . " </td>
        <td><select size='1'  id='hamyar_important'>
            <option value='high'>
             " . __('high', 'hts') . "
            </option>
            <option value='normal'>
             " . __('normal', 'hts') . "
            </option>
            <option value='low'>
              " . __('low', 'hts') . "
            </option>
          </select></td>
      </tr>
      <tr class='hamyar_matn'>
        <td>  " . __('Ticket text:', 'hts') . " </td>
        <td><textarea rows='10' cols='60' id='hamyar_matn'></textarea></td>
      </tr>
      <tr>
        <td>  " . __('Send it!', 'hts') . "</td>
        <td><input type='submit' class='btn' id='hamyar_go' value='  " . __('GO!', 'hts') . "'/></td>
      </tr>
    </table>
  </div>
</div>";

	}
	$return .= '
<div align="center"><br/>
  <a href="http://hamyar.org">
   ' . __('BY : Hamyar', 'hts') . ' 
  </a></div>
<script type="text/javascript">
var $ = jQuery;';
	$return .= "
$(document).ready(function() {
	$('.hamyar_new').click(function() {
		$('#hamyar_search').slideUp();
		$('#hamyar_new').slideToggle();
	});
	$('.hamyar_search').click(function() {
		$('#hamyar_new').slideUp();
		$('#hamyar_search').slideToggle();
	}); ";
	$return .= "
	$(\"#hamyar_search_go\").click(function() {
		var id = $('#hamyar_search_id').val(), ok = true;
		if (id) {
			$('#hamyar_search_id').removeClass('hamyar_invalid');
		} else {
			$('#hamyar_search_id').addClass('hamyar_invalid');
			ok = false;
		}
		if (ok) {
			$('#hamyar_search_go').attr('value', '" . __('loading...', 'hts') . "');

			$.post('', {
				hamyar_id : id
			}, function(data) {
				$('#hamyar_search_go').attr('value', data);
				if (data == '" . __('Redireting...', 'hts') . "') {
					window.location = (location.href + '?hamyar_do=read&hamyar_id=' + id);
				}
			});

		} else {
			$('#hamyar_search_go').attr('value', '" . __('Enter ID.', 'hts') . "');
		}

	});
	$(\"#hamyar_answer\").click(function() {
		var answer = $('#hamyar_matn').val(), ok = true;
		if (answer) {
			$('#hamyar_matn').removeClass('hamyar_invalid');
		} else {
			$('#hamyar_matn').addClass('hamyar_invalid');
			ok = false;
		}
		if (ok) {
			$('#hamyar_answer').attr('value', '" . __('loading...', 'hts') . "');

			$.post('', {
				hamyar_answer : answer
			}, function(data) {
				$('#hamyar_answer').attr('value', data);
				if ( data = '" . __('Sending...', 'hts') . "') {
					document.location.reload(true);
				}
			});

		} else {
			$('#hamyar_answer').attr('value', '" . __('Enter a massege!', 'hts') . "');
			
		}

	});
	$(\"#hamyar_close\").click(function() {
		$('#hamyar_close').attr('value', '" . __('loading...', 'hts') . "');
		$.post('', {
			hamyar_close : 'close'
		}, function(data) {
			$('#hamyar_close').attr('value', data);
		});
	});
	$(\"#hamyar_go\").click(function() {
		var name = $('#hamyar_name').val(), email = $('#hamyar_email').val(), code = $('#hamyar_code').val(), pass = $('#hamyar_pass').val(), subject = $('#hamyar_subject').val(), matn = $('#hamyar_matn').val(), important = $('#hamyar_important').val(), ok = true;
		if (name) {
			$('#hamyar_name').removeClass('hamyar_invalid');
		} else {
			$('#hamyar_name').addClass('hamyar_invalid');
			ok = false;
		}
		if (email) {
			$('#hamyar_email').removeClass('hamyar_invalid');
		} else {
			$('#hamyar_email').addClass('hamyar_invalid');
			ok = false;
		}
		if (subject) {
			$('#hamyar_subject').removeClass('hamyar_invalid');
		} else {
			$('#hamyar_subject').addClass('hamyar_invalid');
			ok = false;
		}
		if (code) {
			$('#hamyar_code').removeClass('hamyar_invalid');
		} else {
			$('#hamyar_code').addClass('hamyar_invalid');
			ok = false;
		}
		if (pass) {
			$('#hamyar_pass').removeClass('hamyar_invalid');
		} else {
			$('#hamyar_pass').addClass('hamyar_invalid');
			ok = false;
		}
		if (matn) {
			$('#hamyar_matn').removeClass('hamyar_invalid');
		} else {
			$('#hamyar_matn').addClass('hamyar_invalid');
			ok = false;
		}
		if (ok) {
			$('#hamyar_go').attr('value', '" . __('loading...', 'hts') . "');

			$.post('', {
				hamyar_name : name,
				hamyar_email : email,
				hamyar_subject : subject,
				hamyar_code : code,
				hamyar_pass : pass,
				hamyar_matn : matn,
				hamyar_important : important,
				hamyar_do : 'add'
			}, function(data) {
				if (data == '" . __('A problem has been occurred!', 'hts') . "' || data == '" . __('Your email address is not valid!', 'hts') . "' || data == '" . __('The entered captcha code is incorrect!', 'hts') . "') {
					$('#hamyar_go').attr('value', data);
				} else {
					$('#hamyar_go').attr('value', '" . __('Redireting...', 'hts') . "');
					window.location = (location.href + '?hamyar_do=read&hamyar_id=' + data);				
				}
			});

		} else {
			$('#hamyar_go').attr('value', '" . __('Complete all fields', 'hts') . "');
		}
	});
});
$(document).ready(function() {

	$(\"#hamyar_copy\").zclip({
		path : 'http://hamyar.org/priv8/ticket/ZeroClipboard.swf',
		copy : $('#hamyar_copy2').val(),

		afterCopy : function() {
			alert('" . __('The id has been copied', 'hts') . "');
		}
	});

}); 
</script>";
	return $return;
}

add_shortcode('hamyar_ticket', 'hamyar_make_ticket');
?>