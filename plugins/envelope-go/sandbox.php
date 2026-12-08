<?php defined( 'WPINC' ) || exit;

/**
 * Sandbox function.
 * 
 * @since 0.1.0
 * @version 0.5.1 (22-09-2026)
 *
 * @return void
 */
function engo_run_sandbox() {

	$x = false; // установите true, чтобы использовать песочницу
	if ( true === $x ) {
		printf( '%s:<br/><pre style="border:2px solid red;padding:10px;">',
			esc_html__( 'The sandbox is working. The result will appear below', 'envelope-go' )
		);
		$time_start = microtime( true );
		/* вставьте ваш код ниже */
		// Example:
		// $filters = [
		// 	'email' => 'djdiplomat@yandex.ru', // конкретный email
		// 	'limit' => 15,                     // сколько записей
		// 	'offset' => 0                      // с какого места (0 = первые 15)
		// ];
		// $result = ENGO_Email_Tracker::get_statistics( $filters );
		// var_dump( $result );


		/* дальше не редактируем */
		$time_end = microtime( true );
		$time = $time_end - $time_start;
		printf( '</pre><br/>%s<br/>%s %d %s',
			esc_html__( 'The sandbox is working correctly', 'envelope-go' ),
			esc_html__( 'The execution time of the test script was', 'envelope-go' ),
			esc_html( $time ),
			esc_html__( 'seconds', 'envelope-go' )
		);
	} else {
		printf( '%s sandbox.php',
			esc_html__( 'The sandbox is not active. To activate, edit the file', 'envelope-go' )
		);
	}

}