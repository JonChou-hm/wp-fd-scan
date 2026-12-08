<?php 

namespace Particles\Layer\Db;

if( !interface_exists('Particles\Layer\Db\Db') ):
interface Db{

	/* To Select columns */
	static function select( $columns );

	/* To specify where condition */
	function where( $columnOne, $operator, $columnTwo );

	/* To specify Table name */
	function from( $table );

	/* To Group by column */
	function groupBy( $column );

	/* Get the final result */
	function get();

}
endif;