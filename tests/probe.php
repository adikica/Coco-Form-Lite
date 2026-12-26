<?php
// Test site only: run a probe file inside WordPress, and never let a mail leave.
// It logs in as anybody (?as=1), so on every site but a throw-away one (SQLite, opened as 127.0.0.1) it does nothing.
if ( ! defined( 'ABSPATH' ) || ! in_array( strtok( (string) ( $_SERVER['HTTP_HOST'] ?? '' ), ':' ), array( '127.0.0.1', 'localhost' ), true )
	|| ! in_array( $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', array( '127.0.0.1', '::1' ), true )
	|| ( ! defined( 'DB_ENGINE' ) && ! file_exists( WP_CONTENT_DIR . '/db.php' ) && ! class_exists( 'WP_SQLite_DB' ) ) ) { return; }
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	$log   = (array) get_option( 'probe_mails', array() );
	$log[] = array( 'to' => (array) $atts['to'], 'subject' => $atts['subject'], 'message' => $atts['message'], 'headers' => $atts['headers'], 'attachments' => count( (array) $atts['attachments'] ) );
	update_option( 'probe_mails', wp_slash( $log ) === $log ? $log : $log, false );
	return ! get_option( 'probe_mail_fails' );
}, 10, 2 );
// One meta key the database «refuses», set over HTTP: /?probe=refuse&key=_cfl_uploaded_files
foreach ( array( 'add_post_metadata', 'update_post_metadata' ) as $probe_hook ) { add_filter( $probe_hook, fn( $v, $o, $k ) => $k === get_option( 'probe_refuse' ) ? false : $v, 10, 3 ); }
if ( isset( $_GET["form"] ) && isset( $_GET["probe"] ) ) { $GLOBALS["argv"] = array( "", ABSPATH . "wp-load.php", (int) $_GET["form"] ); }
if ( isset( $_GET['probe'] ) ) {
	add_action( 'wp_loaded', function () {
		global $argv; $GLOBALS["form_id"] = (int) ( $_GET["form"] ?? 0 ); wp_set_current_user( (int) ( $_GET['as'] ?? 0 ) );
		header( 'Content-Type: text/plain; charset=utf-8' );
		include WP_CONTENT_DIR . '/mu-plugins/probes/' . basename( $_GET['probe'] ) . '.php';
		exit;
	}, 9999 );
}
