<?php 
namespace Particles\Layer\Db;

if( !class_exists('Particles\Layer\Db\Model') ):
class Model implements Db {

	private static $_instance = null;

	private $handler = null;

	private $query = null;

	private $columns = array();

	private $tables = array();

	private $conditions = array();

	protected $table='';

	function __construct(){
		global $wpdb;
		$this->handler = $wpdb;
	}

	public function __call($method, $args) {
		$array = preg_split('#([A-Z][^A-Z]*)#', $method, null, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
		$this->where( $args[0], $args[1], $args[2], strtoupper( $array[0] ) );
		return $this;
	}

	/* To Select columns */
	static function  select( $columns ){

		self::$_instance = new self;
		$partial = explode('\\', get_called_class() );

		if( in_array( 'Models', $partial ) )
			self::$_instance->tables[] = strtolower( $partial[ ( sizeof( $partial ) - 1 ) ] );

		return self::$_instance->column( $columns );
	}

	function column( $columns ){
		$this->columns[] = $columns;
		return $this;		
	}

	/* To specify where condition */
	function where( $columnOne, $operator, $columnTwo, $magic='' ){

		if( is_string( $columnTwo ) )
			$columnTwo = "'" . $columnTwo . "'";

		$this->conditions[] = ' ' . $magic . ' ' . $columnOne . ' ' . $operator . ' ' . $columnTwo;
		return $this;
	}

	/* To specify Table name */
	function from( $table  ){
		$this->tables[] = $table;
		return $this;
	}

	/* To Group by column */
	function groupBy( $column ){

	}

	function buildQuery(){
		if( is_null( $this->query ) ){
			$this->query = 'SELECT ';

			foreach ($this->columns as $column) {
				$this->query .= ' ' . $column;	
			}

			$this->query .= $this->columns ? ' FROM ' : '';

			foreach ($this->tables as $table) {
				$this->query .= ' ' . $table;	
			}

			$this->query .= $this->conditions ? ' WHERE ' : '';

			foreach ($this->conditions as $condition) {
				$this->query .= ' ' . $condition;	
			}

		}

		return $this->query;
	}

	function get(){
		return $this->handler->get_results( 
			$this->buildQuery() 
		);
	}
}
endif;