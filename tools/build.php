<?php
/**
 * Makes the small CSS and JS files of a release with wikimedia/minify. For the release folder only: the library stays
 * out of the plugin, or a theme that brings its own copy and this one would declare the same classes.
 *
 *   php tools/build.php <plugin folder> <folder of wikimedia/minify>
 */
[ , $plugin, $lib ] = $argv + array( null, '', '' );
if ( ! is_dir( "$plugin/assets" ) || ! is_file( "$lib/src/CSSMin.php" ) ) { fwrite( STDERR, "usage: php build.php <plugin> <wikimedia/minify>\n" ); exit( 2 ); }
spl_autoload_register( function ( $class ) use ( $lib ) { $file = $lib . '/src/' . basename( str_replace( '\\', '/', $class ) ) . '.php'; if ( str_starts_with( $class, 'Wikimedia\\Minify\\' ) && is_file( $file ) ) { require $file; } } );
foreach ( array( 'css/coco-form-minimal.css', 'css/coco-form-modern.css', 'css/coco-popup.css', 'js/coco-form.js' ) as $name ) {
	$text  = file_get_contents( "$plugin/assets/$name" );
	$js    = str_ends_with( $name, '.js' );
	$error = null;
	$small = $js ? Wikimedia\Minify\JavaScriptMinifier::minify( $text, function ( $e ) use ( &$error ) { $error = $e; } ) : Wikimedia\Minify\CSSMin::minify( $text );
	if ( $error !== null || trim( $small ) === '' ) { fwrite( STDERR, "$name: " . ( $error ? $error->getMessage() : 'empty' ) . "\n" ); exit( 1 ); }
	$to = preg_replace( '/\.(css|js)$/', '.min.$1', $name );
	file_put_contents( "$plugin/assets/$to", $small . "\n" );
	printf( "%-26s %6d -> %6d bytes, sent %5d -> %5d\n", $name, strlen( $text ), strlen( $small ), strlen( gzencode( $text, 6 ) ), strlen( gzencode( $small, 6 ) ) );
}
