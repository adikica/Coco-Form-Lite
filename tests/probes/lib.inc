<?php
// THROW-AWAY SITE ONLY: these tests delete every entry. Anything but the SQLite test WordPress is refused.
if ( ! defined( "DB_ENGINE" ) && ! file_exists( WP_CONTENT_DIR . "/db.php" ) && ! class_exists( "WP_SQLite_DB" ) ) { exit( "refused: not the throw-away site" ); }
use CocoFormLite\Security; use CocoFormLite\Submit; use CocoFormLite\SubmitRejected; use CocoFormLite\Settings;
$GLOBALS['t'] = array( 0, 0 ); ob_implicit_flush(); while ( ob_get_level() ) { ob_end_flush(); } $GLOBALS['t_at'] = microtime( true ); // each line at once; one that took long says so
function check( string $name, bool $ok, string $got = '' ): void { $GLOBALS['t'][ $ok ? 0 : 1 ]++; echo $ok ? 'PASS  ' : 'FAIL  ', $name, $ok || $got === '' ? '' : "   got: $got", ( $s = microtime( true ) - $GLOBALS['t_at'] ) > 3 ? sprintf( '   (%.1f s)', $s ) : '', "\n"; $GLOBALS['t_at'] = microtime( true ); }
function done(): void { [ $p, $f ] = $GLOBALS['t']; echo "summary: passed $p failed $f\n"; }
function form( string $html = '', array $meta = array() ): int {
	$html = $html ?: '<label for="n">Name</label><input type="text" id="n" name="first_name" required><label for="e">Email</label><input type="email" id="e" name="email" required><label for="m">Message</label><textarea id="m" name="message" required></textarea><label><input type="checkbox" name="office[]" value="Tirana, Albania"> Tirana, Albania</label><label><input type="checkbox" name="office[]" value="Rome"> Rome</label><input type="file" name="doc">';
	$id = wp_insert_post( array( 'post_type' => 'coco_form', 'post_status' => 'publish', 'post_title' => 'Contact' ) );
	foreach ( $meta + array( '_cfl_form_html' => $html, '_cfl_is_active' => '1', '_cfl_email_to' => 'client@example.com' ) as $k => $v ) { update_post_meta( $id, $k, wp_slash( $v ) ); }
	return $id;
}
function settings( array $v ): void { update_option( 'coco_form_lite_settings', $v + array( 'rate_limit_enabled' => '0' ) ); Settings::flush(); }
/** One submission the way the browser sends it. Returns [reason or 'accepted', message, payload]. */
function submit( int $form, array $fields, array $files = array(), string $sid = '' ): array {
	add_filter( 'cfl_min_fill_seconds', '__return_zero' );
	$post = $fields + array( 'form_id' => (string) $form, '_cfl_ts' => Security::issue_timestamp( $form ), Security::honeypot_name( $form ) => '', '_cfl_sid' => $sid ?: wp_generate_uuid4() );
	try { $p = ( new Submit() )->process( wp_slash( $post ), $files, false ); return array( 'accepted', (string) $p['message'], $p ); }
	catch ( SubmitRejected $e ) { return array( $e->reason, $e->getMessage(), array() ); }
}
function entries( string $status = '' ): array { global $wpdb; return $wpdb->get_results( "SELECT ID, post_status FROM {$wpdb->posts} WHERE post_type='coco_form_entry'" . ( $status ? $wpdb->prepare( ' AND post_status=%s', $status ) : '' ) . ' ORDER BY ID' ); }
function wipe(): void { // entries with files the real way; the others in two queries: SQLite writes each small step to the disk
	global $wpdb; $quick = array(); foreach ( entries() as $e ) { if ( get_post_meta( (int) $e->ID, '_cfl_uploaded_files', true ) ) { wp_delete_post( (int) $e->ID, true ); } else { $quick[] = (int) $e->ID; } }
	foreach ( array_chunk( $quick, 200 ) as $ids ) { $in = implode( ',', $ids ); $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($in)" ); $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'coco_form_entry' AND ID IN ($in)" ); } wp_cache_flush();
	 delete_option( 'probe_mails' ); delete_option( 'probe_mail_fails' ); }
function mails(): array { wp_cache_delete( 'probe_mails', 'options' ); return (array) get_option( 'probe_mails', array() ); }
function msg( array $over = array() ): array { return $over + array( 'first_name' => 'Ana Hoxha', 'email' => 'ana@example.al', 'message' => 'Përshëndetje, sa kushton një dritare? ' . wp_generate_password( 8, false ) ); }
