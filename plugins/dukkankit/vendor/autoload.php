<?php

spl_autoload_register( static function ( string $class ): void {
    $prefixes = [
        "DukkanKit\\" => "src/",
    ];
    foreach ( $prefixes as $prefix => $directory ) {
        if ( ! str_starts_with( $class, $prefix ) ) {
            continue;
        }
        $relative = substr( $class, strlen( $prefix ) );
        $file = dirname( __DIR__ ) . '/' . $directory . str_replace( '\\', '/', $relative ) . '.php';
        if ( is_file( $file ) ) {
            require $file;
        }
    }
} );
