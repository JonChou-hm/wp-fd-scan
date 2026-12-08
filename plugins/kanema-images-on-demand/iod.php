<?php
/*
Plugin Name: Kanema Images On Demand
Plugin URI: http://www.kanema.com.br
Description: Let the pictures on your blog loaded only on demand, ie, the User is only charging what you want, making browsing faster and saves bandwidth. Also works with Google Analytics recording what was not born in Kb! It's still in beta.
Version: 0.2.8 beta
Author: Eduardo Pacheco
Author URI: http://www.kanema.com.br
*/

function remote_file_size($url){
	if ( ! file_exists($url) ) {
		$parsed = parse_url($url);
		$host = $parsed["host"];
		$fp = @fsockopen($host, 80, $errno, $errstr, 20);
		if(!$fp)return false;
		else {
			 @fputs($fp, "HEAD $url HTTP/1.1\r\n");
			 @fputs($fp, "HOST: $host\r\n");
			 @fputs($fp, "Connection: close\r\n\r\n");
			 $headers = "";
			 while(!@feof($fp))$headers .= @fgets ($fp, 128);
		}
		@fclose ($fp);
		$return = false;
		$arr_headers = explode("\n", $headers);
		foreach($arr_headers as $header) {
			 $s = "Content-Length: ";
			 if(substr(strtolower ($header), 0, strlen($s)) == strtolower($s)) {
					 $return = trim(substr($header, strlen($s)));
					 break;
			 }
		}
	} else {
		if ( file_exists($url) ) {
			$return = intval(filesize((string)$url));
		} else {
			$return = 0;
		}
	}
	$return = ($return > 0) ? round(($return / 1024), 0) : 0;
	return $return;
};

function kanema_iod($src) {
	require_once('phpQuery.php');
	$doc = phpQuery::newDocumentXHTML($src);
	phpQuery::selectDocument($doc);

	foreach(pq('img') as $img)
	pq($img)
		->wrap('<del><noscript><del></del></noscript></del>')
		->parent()
		->parent()
		->attr('title',
			str_replace('"','\'',
				str_replace('src=','longdesc=',
					str_replace('/>',' size=\''. remote_file_size( pq($img)->attr('src') ) .'\' ',
						str_replace('<img ','',
							pq($img)->parent()->html() )
						)
					)
				)
			);

	/* Otimização para o google */
	if ( strstr($_SERVER['HTTP_USER_AGENT'], "Googlebot" ) == true ){
		$host = gethostbyaddr($_SERVER['REMOTE_ADDR']);
		if ( substr($host, (strlen($host)-13)) == 'googlebot.com' ){
			foreach( pq('div, span, font, noscript') as $elements )
			pq($elements)->replaceWith( pq($elements)->html() );
			pq('span, p, h1, h2, h3, h4, h5, h6, img')->removeAttr('class')->removeAttr('onclick')->removeAttr('id');
			pq('script, style, iframe, link')->remove();
		}
	}
	
	return $doc->html();
}

function kanema_iod_header() {
	echo '<script type="text/javascript" src="' . WP_CONTENT_URL . '/plugins/kanema-images-on-demand/jquery.min.js"></script>';
	echo '<script type="text/javascript" src="' . WP_CONTENT_URL . '/plugins/kanema-images-on-demand/iod.jquery.js"></script>';
	echo '<script type="text/javascript">$(function(){$("img[longdesc]").css({ background: \'#ddd url(' . WP_CONTENT_URL . '/plugins/kanema-images-on-demand/loading.gif) 50% 50% no-repeat\' });});</script>';
}

function kanema_iod_footer() {
	echo '<noscript>plugin IOD by: <a href="http://www.kanema.com.br" title="eduardo pacheco">eduardo pacheco</a></noscript>';
}

add_filter('the_content','kanema_iod');
add_filter('wp_head','kanema_iod');
add_filter('wp_fotter','kanema_iod');
add_action( 'wp_head', 'kanema_iod_header' );
add_action( 'wp_footer', 'kanema_iod_footer' );


?>