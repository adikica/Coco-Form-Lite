<?php
// The database refuses one write or read: nothing may be called stored, sent or erased that is not.
include __DIR__ . '/lib.inc';
use CocoFormLite\Retention; use CocoFormLite\SpamFolder; use CocoFormLite\Submit;
global $wpdb; $wpdb->suppress_errors(); wipe(); settings( array( 'forbidden_words' => 'casino bonus' ) ); $f = form();
$without = function ( string $key, callable $do ) { $stop = fn( $v, $o, $k ) => $k === $key ? false : $v; add_filter( 'add_post_metadata', $stop, 10, 3 ); add_filter( 'update_post_metadata', $stop, 10, 3 ); $r = $do(); remove_filter( 'add_post_metadata', $stop ); remove_filter( 'update_post_metadata', $stop ); return $r; };
$broken = function ( string $has, callable $do, int $from = 1 ) { $n = 0; $cut = function ( $q ) use ( $has, $from, &$n ) { return str_contains( $q, $has ) && ++$n >= $from ? 'BROKEN' : $q; }; add_filter( 'query', $cut ); $r = $do(); remove_filter( 'query', $cut ); return $r; };

echo "-- storing\n";
foreach ( array( '_cfl_form_id', '_cfl_spam_reason' ) as $key ) { [ $r ] = $without( $key, fn() => submit( $f, msg( array( 'message' => "casino bonus $key" ) ) ) ); check( "held, $key not stored: the visitor is told, no half entry", $r === 'not_saved' && entries() === array(), $r . ' ' . count( entries() ) ); wipe(); }
[ $r ] = $without( '_cfl_form_id', fn() => submit( $f, msg() ) ); check( 'normal, form not stored: mailed, no half entry', $r === 'accepted' && count( mails() ) === 1 && entries() === array(), $r . ' ' . count( entries() ) ); wipe();

echo "-- the lock\n"; update_option( 'probe_mail_fails', 1 ); $e = submit( $f, msg() )[2]['entry_id']; delete_option( 'probe_mail_fails' ); delete_option( 'probe_mails' );
$r = $broken( 'cfl_claim_', fn() => ( new Submit() )->send_stored( $e ) ); check( 'no lock to be had: «Send again» does not mail', $r === 'busy' && mails() === array(), $r );
check( 'a moment later it does', ( new Submit() )->send_stored( $e ) === 'sent' && count( mails() ) === 1 );
$x = submit( $f, msg( array( 'message' => 'casino bonus status' ) ) )[2]['entry_id']; delete_option( 'probe_mails' ); $r = ( new Submit() )->send_stored( $x ); check( 'a message in the Spam folder is never mailed from there', $r === 'missing' && mails() === array(), $r );

echo "-- mailed, but that could not be noted\n"; wipe(); $state = fn( $id ) => ( fn() => self::mail_state( $id ) )->bindTo( null, CocoFormLite\AdminEntries::class )();
$e = $without( '_cfl_sent', fn() => submit( $f, msg() ) )[2]['entry_id']; check( 'first mail: listed as «not known», not as «not sent»', count( mails() ) === 1 && $state( $e ) === 'Not known', $state( $e ) );
update_option( 'probe_mail_fails', 1 ); $e = submit( $f, msg() )[2]['entry_id']; delete_option( 'probe_mail_fails' ); check( 'a mail the server refused: «Not sent»', $state( $e ) === 'Not sent', $state( $e ) );
$without( '_cfl_sent', fn() => ( new Submit() )->send_stored( $e ) ); check( 'the same with «Send again»', $state( $e ) === 'Not known', $state( $e ) );
( new Submit() )->send_stored( $e ); check( 'a person can still send it: «Sent»', $state( $e ) === 'Sent', $state( $e ) );

$e = $without( '_cfl_sent', fn() => submit( $f, msg() ) )[2]['entry_id']; SpamFolder::mark( $e ); delete_option( 'probe_mails' ); check( '«not known», to Spam and back: not mailed by itself', SpamFolder::release( $e ) === 'unknown' && mails() === array() && get_post_status( $e ) === 'private' );
$GLOBALS['ran'] = 0; foreach ( array( 'cfl_before_submit', 'cfl_after_submit' ) as $hook ) { add_action( $hook, function () { $GLOBALS['ran']++; } ); }
foreach ( array( '_cfl_hooks_due', '_cfl_sent' ) as $key ) { $e = submit( $f, msg( array( 'message' => "casino bonus note $key" ) ) )[2]['entry_id']; delete_option( 'probe_mails' ); $GLOBALS['ran'] = 0; $keep = fn( $v, $o, $k ) => $k === $key ? false : $v; add_filter( 'delete_post_metadata', $keep, 10, 3 ); $r = SpamFolder::release( $e ); remove_filter( 'delete_post_metadata', $keep ); check( "$key cannot be taken off: nothing mailed, no hook, still «Not sent»", $r === 'busy' && mails() === array() && $GLOBALS['ran'] === 0 && $state( $e ) === 'Not sent', "$r " . count( mails() ) . ' ' . $GLOBALS['ran'] . ' ' . $state( $e ) );
	( new Submit() )->send_stored( $e ); check( 'and afterwards it goes out once, hooks once', count( mails() ) === 1 && $GLOBALS['ran'] === 2 ); }
$e = submit( $f, msg( array( 'message' => 'casino bonus unread' ) ) )[2]['entry_id']; delete_option( 'probe_mails' ); $r = $broken( 'meta_value FROM', fn() => ( wp_cache_flush() || true ) && SpamFolder::release( $e ) ? get_post_status( $e ) : '' ); check( 'an entry that cannot be read is not mailed empty', mails() === array(), count( mails() ) . ' mails' );

echo "-- the database stops answering halfway\n"; wipe();
$file = wp_upload_dir()['basedir'] . '/probe-contract.txt'; file_put_contents( $file, 'x' ); $g = form( '', array( '_cfl_attach_uploads' => '1' ) );
$held = function ( string $word ) use ( $g, $file ) { $e = submit( $g, msg( array( 'message' => "casino bonus $word" ) ) )[2]['entry_id']; update_post_meta( $e, '_cfl_uploaded_files', array( array( 'field' => 'doc', 'name' => 'probe-contract.txt', 'original' => 'contract.txt', 'size' => 1, 'type' => 'text/plain', 'path' => $file, 'url' => '' ) ) ); delete_option( 'probe_mails' ); return $e; };
$e = $held( 'one' ); $gone = false; $mark = function ( $i, $o, $k ) use ( &$gone ) { $gone = $gone || $k === '_cfl_hooks_due'; }; $cut = function ( $q ) use ( &$gone ) { return $gone && str_contains( $q, 'post_id, meta_key, meta_value FROM' ) ? 'BROKEN' : $q; };
add_action( 'deleted_post_meta', $mark, 10, 3 ); add_filter( 'query', $cut ); $r = SpamFolder::release( $e ); remove_filter( 'query', $cut ); remove_action( 'deleted_post_meta', $mark ); $m = mails();
check( 'after the notes are taken off: mailed with its file and address, or not at all', $m === array() ? $r !== 'sent' : count( $m ) === 1 && $m[0]['attachments'] === 1 && str_contains( $m[0]['message'], 'contract.txt' ), "$r, files " . ( $m[0]['attachments'] ?? '-' ) );
$e = $held( 'two' ); $n = 0; $cut = function ( $q ) use ( $g ) { return str_contains( $q, 'meta_value FROM' ) && preg_match( '/post_id IN \(' . $g . '\)/', $q ) ? 'BROKEN' : $q; }; clean_post_cache( $g );
add_filter( 'query', $cut ); $r = SpamFolder::release( $e ); remove_filter( 'query', $cut ); $m = mails(); check( 'the form cannot be read: not mailed to the site admin instead', $m === array() && $r === 'busy' && $state( $e ) === 'Not sent', "$r to " . ( $m[0]['to'][0] ?? '-' ) . ' ' . $state( $e ) );
check( 'and afterwards it goes to the client, with its file', ( new Submit() )->send_stored( $e ) === 'sent' && mails()[0]['to'] === array( 'client@example.com' ) && mails()[0]['attachments'] === 1 );
$e = $held( 'outage' ); wp_cache_delete( $g, 'posts' ); wp_cache_delete( $g, 'post_meta' ); $down = function ( $q ) use ( $g ) { return preg_match( '/\\b(ID|post_id)( = | IN \\()' . $g . '\\b/', $q ) ? 'BROKEN' : $q; };
add_filter( 'query', $down ); $r = SpamFolder::release( $e ); remove_filter( 'query', $down ); $r2 = ( new Submit() )->send_stored( $e ); $m = mails(); check( 'the form is gone from the database for a moment: the next try goes to the client, not to the admin', $r === 'busy' && $r2 === 'sent' && count( $m ) === 1 && $m[0]['to'] === array( 'client@example.com' ), "$r $r2 to " . ( $m[0]['to'][0] ?? '-' ) );
unlink( $file );
$press = function ( int $e, callable $during ) { $go = ''; $stop = function ( $to ) use ( &$go ) { $go = $to; throw new Exception( 'redirect' ); }; add_filter( 'wp_redirect', $stop ); try { $during( fn() => ( fn() => $this->change( 'notspam', array( $e ), admin_url( 'x' ) ) )->call( new CocoFormLite\AdminEntries() ) ); } catch ( Exception $x ) {} remove_filter( 'wp_redirect', $stop );
	wp_parse_str( (string) wp_parse_url( $go, PHP_URL_QUERY ), $q ); $old = $_GET; $_GET = $q; ob_start(); ( fn() => $this->render_notice() )->call( new CocoFormLite\AdminEntries() ); $_GET = $old; return ob_get_clean(); };
$e = $without( '_cfl_sent', fn() => submit( $g, msg() ) )[2]['entry_id']; SpamFolder::mark( $e ); $h = $press( $e, fn( $go ) => $go() ); check( '«Not spam», but it may have been mailed before: the notice says it was not emailed now', str_contains( $h, 'notice-warning' ) && str_contains( $h, 'Moved to the inbox: 1' ) && str_contains( $h, 'Not emailed now: 1' ), trim( strip_tags( $h ) ) );
$e = $held( 'three' ); $h = $press( $e, function ( $go ) use ( $g, $cut ) { clean_post_cache( $g ); add_filter( 'query', $cut ); try { $go(); } finally { remove_filter( 'query', $cut ); } } ); check( '«Not spam», the database does not answer: the same', str_contains( $h, 'notice-warning' ) && str_contains( $h, 'Not emailed now: 1' ) && $state( $e ) === 'Not sent', trim( strip_tags( $h ) ) );
$e = $held( 'four' ); $h = $press( $e, fn( $go ) => $go() ); check( '«Not spam», all well: a green notice', str_contains( $h, 'notice-success' ) && str_contains( $h, 'Emailed: 1' ) && ! str_contains( $h, 'Not emailed' ), trim( strip_tags( $h ) ) );

echo "-- personal data\n"; wipe();
$two = array(); foreach ( array( 1, 2 ) as $i ) { $two[ $i ] = wp_insert_post( array( 'post_type' => 'coco_form_entry', 'post_status' => 'private', 'post_title' => "two$i" ) ); add_post_meta( $two[ $i ], '_cfl_fields', array( 'email' => 'two@example.al' ) ); } wp_cache_flush(); get_post_meta( $two[2], 'x', true ); // the second one is in memory already, the first has to be read
$one = function ( $q ) use ( $two ) { return str_contains( $q, 'post_id, meta_key, meta_value FROM' ) && str_contains( $q, "({$two[1]})" ) ? 'BROKEN' : $q; }; add_filter( 'query', $one ); $r = Retention::erase( 'two@example.al' ); remove_filter( 'query', $one ); check( 'one unreadable entry does not keep the next one', get_post( $two[1] ) && ! get_post( $two[2] ), json_encode( array( (bool) get_post( $two[1] ), (bool) get_post( $two[2] ) ) ) ); wipe();
$seed = function () use ( $wpdb ) { // plain rows in one transaction: 205 times wp_insert_post() takes 10 seconds here
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_cfl_fields'" ); $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'coco_form_entry'" ); $wpdb->query( 'START TRANSACTION' );
	for ( $i = 0; $i < 205; $i++ ) { $wpdb->insert( $wpdb->posts, array( 'post_type' => 'coco_form_entry', 'post_status' => 'private', 'post_title' => "e$i", 'post_content' => '', 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '', 'post_date' => '2026-12-01 10:00:00', 'post_date_gmt' => '2026-12-01 10:00:00' ) ); $wpdb->insert( $wpdb->postmeta, array( 'post_id' => $wpdb->insert_id, 'meta_key' => '_cfl_fields', 'meta_value' => serialize( array( 'email' => 'gone@example.al' ) ) ) ); }
	$wpdb->query( 'COMMIT' ); wp_cache_flush();
};
$seed(); $n = count( entries() ); check( '205 entries to work on', $n === 205, (string) $n );
foreach ( array( 1 => 'first', 2 => 'second' ) as $from => $word ) {
	$r = $broken( 'pm.meta_value LIKE', fn() => Retention::export( 'gone@example.al' ), $from ); check( "$word read fails: export says so", is_wp_error( $r ), 'an answer without an error' );
	$r = $broken( 'pm.meta_value LIKE', fn() => Retention::erase( 'gone@example.al' ), $from ); check( "$word read fails: erase says so and deletes nothing", is_wp_error( $r ) && count( entries() ) === $n, count( entries() ) . ' left' ); $n = count( entries() );
}
wp_cache_flush(); $r = $broken( 'post_id, meta_key, meta_value', fn() => Retention::export( 'gone@example.al' ) ); check( 'the entry itself cannot be read: export says so', is_wp_error( $r ), 'an answer without an error' );
wp_cache_flush(); $r = $broken( 'post_id, meta_key, meta_value', fn() => Retention::erase( 'gone@example.al' ) ); check( 'its file list cannot be read: it is kept and named', ! is_wp_error( $r ) && $r['items_retained'] && ! $r['items_removed'] && count( entries() ) === $n, json_encode( $r ) );
$r = Retention::export( 'gone@example.al' ); check( 'reads again: 50 of them, more to come', ! is_wp_error( $r ) && count( $r['data'] ) === 50 && ! $r['done'] );
$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'coco_form_entry'" ); $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_cfl_fields'" ); wipe(); done();
