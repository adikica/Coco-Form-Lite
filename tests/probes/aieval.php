<?php
// The real service, the plugin's own question, 75 made-up messages (tests/ai-eval/messages.txt). It costs money, a cent or two:
// /?probe=aieval&as=1&provider=anthropic[&model=…][&from=0&n=20]. The key is read from mu-plugins/ai-key.txt and never printed or stored.
include __DIR__ . '/lib.inc'; use CocoFormLite\AiCheck; use CocoFormLite\Settings;
ob_implicit_flush(); while ( ob_get_level() ) { ob_end_flush(); }
$provider = sanitize_key( $_GET['provider'] ?? 'anthropic' ); $file = WPMU_PLUGIN_DIR . '/ai-key.txt'; $key = is_file( $file ) ? trim( (string) file_get_contents( $file ), " \t\r\n\0\xEF\xBB\xBF" ) : ''; if ( $key === '' ) { exit( "no key in ai-key.txt\n" ); }
define( 'PROBE_AI_REAL', true ); $old = get_option( 'coco_form_lite_settings' ); settings( array( 'ai_provider' => $provider, 'ai_model' => (string) ( $_GET['model'] ?? '' ), 'ai_business' => 'Windows and doors in Tirana, for homes and builders' ) );
$usage = array(); add_filter( 'http_response', function ( $r ) use ( &$usage ) { $b = json_decode( (string) wp_remote_retrieve_body( $r ), true ); $usage[] = $b['usage'] ?? $b['usageMetadata'] ?? array(); return $r; } );
$readable = new ReflectionMethod( AiCheck::class, 'readable' ); $read = new ReflectionMethod( AiCheck::class, 'read' );
$spec = array( 'first_name' => array( 'type' => 'text', 'label' => 'Your name' ), 'email' => array( 'type' => 'email', 'label' => 'Email' ), 'phone' => array( 'type' => 'tel', 'label' => 'Phone' ), 'message' => array( 'type' => 'textarea', 'label' => 'Message' ) );
$rows = array_values( array_filter( file( WPMU_PLUGIN_DIR . '/ai-messages.txt', FILE_IGNORE_NEW_LINES ), fn( $l ) => $l !== '' && $l[0] !== '#' ) );
$rows = array_slice( $rows, (int) ( $_GET['from'] ?? 0 ), (int) ( $_GET['n'] ?? 999 ) ); $sum = array(); $ms = array(); $wrong = array();
foreach ( $rows as $row ) {
	[ $want, $lang, $what, $text ] = array_map( 'trim', explode( '|', $row, 4 ) );
	[ $answers ] = $readable->invoke( null, array( 'first_name' => 'Arta Test', 'email' => 'arta.test@example.al', 'phone' => '+355 69 000 0000', 'message' => $text ), $spec );
	$r = AiCheck::question( 'Contact', $answers, array(), array( 'provider' => $provider, 'key' => $key, 'model' => Settings::str( 'ai_model' ) ) );
	$ai = $r['ok'] ? $read->invoke( null, $r['data'], implode( "\n", $answers ) ) : array( 'verdict' => $r['error'], 'kind' => $r['status'] . ' ' . $r['message'], 'phrases' => array() );
	$sum[ $want ][ $ai['verdict'] ] = ( $sum[ $want ][ $ai['verdict'] ] ?? 0 ) + 1; $ms[] = $r['ms'];
	if ( $want !== $ai['verdict'] ) { $wrong[] = "$want -> {$ai['verdict']} ({$ai['kind']}) | $lang | $what"; }
	echo str_pad( "$want -> {$ai['verdict']}", 18 ), str_pad( $r['ms'] . ' ms', 9 ), "$lang  $what", $ai['phrases'] ? '   [' . implode( ' · ', $ai['phrases'] ) . ']' : '', "\n";
	if ( $r['error'] === 'refused' ) { echo "stopped: the service refuses\n"; break; }
}
sort( $ms ); $n = count( $ms ); echo "\n", json_encode( $sum ), "\nmiddle ", $ms[ intdiv( $n, 2 ) ], ' ms, 95 % under ', $ms[ (int) floor( ( $n - 1 ) * .95 ) ], ' ms, slowest ', end( $ms ), " ms\nnot as expected:\n  ", implode( "\n  ", $wrong ), "\nusage of the first and all: ", json_encode( $usage[0] ?? null ), ' ', json_encode( array_reduce( $usage, function ( $c, $u ) { foreach ( (array) $u as $k => $v ) { if ( is_int( $v ) ) { $c[ $k ] = ( $c[ $k ] ?? 0 ) + $v; } } return $c; }, array() ) ), "\n";
update_option( 'coco_form_lite_settings', $old ); Settings::flush();
