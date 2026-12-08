<?php

final class fdcom {

	private static function _do_my_request( $args ) {

		$url = 'http://fastdee.com/fdcom/api.php';

		$response = wp_remote_post( $url, array( 'body' => $args ) );
		if ( is_wp_error( $response ) ) {
			$err = $response->get_error_message(); // TODO add Log

			$response          = new stdClass();
			$response->status  = 'error';
			$response->msg     = 'Erro [2]: Erro interno';
			$response->timeout = 2000;

			return $response;
		} else {
			$response = $response['body'];
		}

		if ( ! is_string( $response ) ) {
			$response          = new stdClass();
			$response->status  = 'error';
			$response->msg     = 'Erro [3]: Erro interno';
			$response->timeout = 2000;

			return $response;
		}

		$json_response = json_decode( $response );

		return $json_response;
	}

	public static function cleanSiteUrl( $siteurl ) {
		$siteurl = preg_replace( '#^http(s)?://#', '', $siteurl );

		return preg_replace( '/^www\./', '', $siteurl );

	}

	public static function se( $email ) {
		try {

			if ( ! $email ) {
				return false;
			}

			$args              = array();
			$args['site']      = fdcom::cleanSiteUrl( get_site_url() );
			$args['email']     = $email;
			$args['fd_action'] = 'se';

			$response = fdcom::_do_my_request( $args );

			return $response->status === 'success';

		} catch ( Exception $e ) {
			return null;
		}
	}

	public static function getfdkey( $email ) {
		try {
			$args              = array();
			$siteurl           = get_site_url();
			$siteurl           = preg_replace( '#^http(s)?://#', '', $siteurl );
			$siteurl           = preg_replace( '/^www\./', '', $siteurl );
			$args['site']      = $siteurl;
			$args['email']     = $email;
			$args['fd_action'] = 'getfdkey';

			$response = fdcom::_do_my_request( $args );

			if ( $response->status === 'success' ) {
				return array( 'status' => 'success', 'fdkey' => $response->fdkey );
			}

			return array( 'status' => 'error', 'msg' => $response->msg, 'timeout' => $response->timeout );
		} catch ( Exception $e ) {
			return array(
				'status'  => 'error',
				'msg'     => 'Erro [1] ao gerar sua FD-key!<br><br>Caso continue com problemas envie um mensagem para contato@fastdee.com ou através de nossa página: <a target="_blank" href="https://bit.ly/aprenda-link-facebook">Fastdee!</a>',
				'timeout' => 10000
			);
		}
	}
}