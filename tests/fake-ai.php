<?php
// Test site only (probe.php decides that): a made-up AI service, so nothing leaves and nobody pays. The key says what it does:
// «bad…» 401, «broke…» 402, «slow…» timeout, else it answers. Spam is what holds «rankings» or «backlinks»; «maybe» is unsure.
if ( ! defined( 'ABSPATH' ) || ( ! defined( 'DB_ENGINE' ) && ! file_exists( WP_CONTENT_DIR . '/db.php' ) && ! class_exists( 'WP_SQLite_DB' ) ) ) { return; }
add_filter( 'pre_http_request', function ( $null, $args, $url ) {
	if ( defined( 'PROBE_AI_REAL' ) ) { return $null; }
	if ( ! in_array( wp_parse_url( $url, PHP_URL_HOST ), array( 'api.anthropic.com', 'api.openai.com', 'api.deepseek.com', 'api.mistral.ai', 'generativelanguage.googleapis.com' ), true ) ) { return $null; }
	$sent  = strtolower( (string) $args['body'] );
	if ( ! isset( $_GET['probe'] ) ) { usleep( 700000 ); } // a person in the browser sees the wait
	$who   = implode( ' ', (array) $args['headers'] );
	$reply = fn( int $code, array $body ): array => array( 'response' => array( 'code' => $code, 'message' => '' ), 'headers' => array(), 'body' => wp_json_encode( $body ), 'cookies' => array(), 'filename' => null );
	update_option( 'probe_ai_sent', array( $url, $args['body'] ), false );
	if ( str_contains( $who, 'bad' ) ) { return $reply( 401, array( 'error' => array( 'message' => 'invalid x-api-key' ) ) ); }
	if ( str_contains( $who, 'broke' ) ) { return $reply( 402, array( 'error' => array( 'message' => 'Your credit balance is too low.' ) ) ); }
	if ( str_contains( $who, 'slow' ) ) { return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 5000 milliseconds' ); }
	$spam = str_contains( $sent, 'first page rankings' ) || str_contains( $sent, 'cheap backlinks' );
	$text = wp_json_encode( array( 'verdict' => $spam ? 'spam' : ( str_contains( $sent, 'perhaps maybe' ) ? 'unsure' : 'real' ), 'kind' => $spam ? 'advertising' : 'enquiry', 'phrases' => $spam ? array( str_contains( $sent, 'cheap backlinks' ) ? 'cheap backlinks' : 'first page rankings' ) : array() ) );
	return str_contains( $url, 'anthropic' ) ? $reply( 200, array( 'content' => array( array( 'type' => 'text', 'text' => $text ) ), 'stop_reason' => 'end_turn' ) )
		: ( str_contains( $url, 'googleapis' ) ? $reply( 200, array( 'candidates' => array( array( 'content' => array( 'parts' => array( array( 'text' => $text ) ) ), 'finishReason' => 'STOP' ) ) ) )
		: ( preg_match( '/openai|deepseek/', $url ) ? $reply( 200, array( 'output' => array( array( 'type' => 'message', 'content' => array( array( 'type' => 'output_text', 'text' => $text ) ) ) ), 'status' => 'completed' ) )
		: $reply( 200, array( 'choices' => array( array( 'message' => array( 'content' => $text ), 'finish_reason' => 'stop' ) ) ) ) ) );
}, 10, 3 );
