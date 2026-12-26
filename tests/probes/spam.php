<?php
include __DIR__ . '/lib.inc';
use CocoFormLite\Retention; use CocoFormLite\SpamFolder; use CocoFormLite\Submit; use CocoFormLite\Security; use CocoFormLite\Settings;
$GLOBALS['h'] = array(); foreach ( array( 'cfl_before_submit', 'cfl_after_submit', 'cfl_held_as_spam' ) as $hook ) { add_action( $hook, function () use ( $hook ) { $GLOBALS['h'][] = substr( $hook, 4 ); }, 10, 3 ); }
function hooks(): string { $h = implode( ',', $GLOBALS['h'] ); $GLOBALS['h'] = array(); return $h; }
$sent = fn( $id ) => (string) get_post_meta( $id, '_cfl_sent', true );
wipe(); wp_unschedule_hook( SpamFolder::CRON_DIGEST ); wp_unschedule_hook( 'cfl_prune_entries' );
settings( array( 'forbidden_words' => "casino bonus\nC:\\temp", 'max_links' => '0', 'block_bot_names' => '1', 'block_disposable_emails' => '1' ) );
$f = form();

echo "-- a normal message\n";
[ $r, $okmsg, $ok ] = submit( $f, msg() ); check( 'accepted, in the inbox', $r === 'accepted' && get_post_status( $ok['entry_id'] ) === 'private' ); check( 'one mail', count( mails() ) === 1 ); check( 'both hooks ran', hooks() === 'before_submit,after_submit' );

echo "-- held: forbidden phrase\n"; delete_option( 'probe_mails' ); $sid = wp_generate_uuid4(); $m = msg( array( 'message' => "Get your CASINO\n bonus now, dear" ) );
[ $r, $msg, $p ] = submit( $f, $m, array(), $sid ); $id = $p['entry_id'] ?? 0;
check( 'visitor sees exactly the normal answer', $r === 'accepted' && $msg === $okmsg && array_keys( $p ) === array_keys( $ok ), "$r $msg" );
check( 'in the Spam folder, not mailed', get_post_status( $id ) === 'cfl_spam' && count( mails() ) === 0, (string) get_post_status( $id ) );
check( 'theme hooks did not run', hooks() === 'held_as_spam' ); check( 'reason names the phrase', SpamFolder::reason( $id ) === 'Contains «casino bonus»', SpamFolder::reason( $id ) );
[ , , $again ] = submit( $f, $m, array(), $sid ); check( 'browser retry (same id) answers the same, no second entry', $again === $p && count( entries( 'cfl_spam' ) ) === 1 );
[ $r ] = submit( $f, $m ); check( 'same text again: «already received», like a real message', $r === 'duplicate', $r );
[ , , $p2 ] = submit( $f, msg( array( 'message' => 'see C:\temp\x' ) ) ); check( 'a phrase with a backslash is shown as typed', SpamFolder::reason( $p2['entry_id'] ) === 'Contains «C:\temp»', SpamFolder::reason( $p2['entry_id'] ) ); hooks();
check( 'summary mail and cleanup are planned', (bool) wp_next_scheduled( SpamFolder::CRON_DIGEST ) && (bool) wp_next_scheduled( 'cfl_prune_entries' ) );
$at = ( new DateTimeImmutable( '@' . wp_next_scheduled( SpamFolder::CRON_DIGEST ) ) )->setTimezone( wp_timezone() ); check( 'summary at the next 08:00, within a day', $at->format( 'H:i' ) === '08:00' && $at->getTimestamp() - time() <= DAY_IN_SECONDS && $at->getTimestamp() > time(), $at->format( 'c' ) );

echo "-- refused with a reason, copy kept\n"; $n = count( entries( 'cfl_spam' ) ); $m = msg( array( 'message' => 'proof https://smallpdf.com/file' ) ); $files = array( 'doc' => array( 'name' => 'a.pdf', 'error' => 0 ) );
[ $r, $msg ] = submit( $f, $m, $files ); $copy = (int) max( array_column( entries( 'cfl_spam' ), 'ID' ) );
check( 'links: still asked to remove them', $r === 'too_many_links' && str_contains( $msg, 'remove the links' ), "$r $msg" ); check( 'a copy is in the Spam folder', count( entries( 'cfl_spam' ) ) === $n + 1 && get_post_meta( $copy, '_cfl_fields', true )['message'] === $m['message'] );
check( 'it says he was asked, and one file was not kept', SpamFolder::reason( $copy ) === 'Too many links (1 > 0) — the sender was asked to correct it' && get_post_meta( $copy, '_cfl_spam_files', true ) === '1', SpamFolder::reason( $copy ) );
submit( $f, $m, $files ); check( 'pressing Send twice keeps one copy', count( entries( 'cfl_spam' ) ) === $n + 1 );
[ $r ] = submit( $f, array( 'message' => 'no link now' ) + $m ); check( 'the corrected message goes through', $r === 'accepted', $r );
[ $r ] = submit( $f, msg( array( 'first_name' => 'R' ) ) ); check( 'one-letter name: asked, kept', $r === 'bot_name' && count( entries( 'cfl_spam' ) ) === $n + 2, $r );
[ $r ] = submit( $f, msg( array( 'first_name' => 'KevinexhabNH' ) ) ); check( 'spam-tool name: held, thanked', $r === 'accepted' && count( entries( 'cfl_spam' ) ) === $n + 3, $r );
[ $r ] = submit( $f, msg( array( 'email' => 'x@10minutemail.com' ) ) ); check( 'temporary address: asked, kept', $r === 'disposable_email' && count( entries( 'cfl_spam' ) ) === $n + 4, $r );
[ $r ] = submit( $f, msg( array( 'email' => 'not an address' ) ) ); check( 'a typing mistake is not spam: refused, nothing kept', $r === 'bad_email' && count( entries( 'cfl_spam' ) ) === $n + 4, $r );

echo "-- reCAPTCHA\n"; hooks(); $score = 0.1; $success = true; add_filter( 'pre_http_request', function ( $x, $a, $u ) use ( &$score, &$success ) { return str_contains( $u, 'siteverify' ) ? array( 'headers' => array(), 'body' => json_encode( array( 'success' => $success, 'score' => $score, 'action' => Security::CAPTCHA_ACTION, 'hostname' => parse_url( home_url(), PHP_URL_HOST ) ) ), 'response' => array( 'code' => 200, 'message' => '' ), 'cookies' => array() ) : $x; }, 10, 3 );
$base = get_option( 'coco_form_lite_settings' ); settings( array( 'recaptcha_secret' => 's' ) + $base ); $n = count( entries() );
[ $r, , $p ] = submit( $f, msg( array( 'recaptcha_token' => 't' ) ) ); check( 'low score: held, thanked', $r === 'accepted' && get_post_status( $p['entry_id'] ) === 'cfl_spam' && SpamFolder::reason( $p['entry_id'] ) === 'Low reCAPTCHA score (0.10 < 0.50)', $r );
[ $r ] = submit( $f, msg() ); check( 'no token: refused, nothing stored', $r === 'recaptcha_missing' && count( entries() ) === $n + 1, $r );
$success = false; [ $r ] = submit( $f, msg( array( 'recaptcha_token' => 't', 'message' => 'casino bonus x' ) ) ); check( 'bad token plus phrase: refused, nothing stored', $r === 'recaptcha_failed' && count( entries() ) === $n + 1, $r );
// The three rules that ask the visitor to correct something keep a copy, but only for a visitor reCAPTCHA let through.
check( 'a broken byte hides neither a link nor a bot name', Settings::count_links( "\xFF see https://smallpdf.com/x" ) === 1 && Settings::bot_name_problem( array( 'first_name' => "\xFF KevinexhabNH" ), array() ) === 'pattern', Settings::count_links( "\xFF see https://smallpdf.com/x" ) . Settings::bot_name_problem( array( 'first_name' => "\xFF KevinexhabNH" ), array() ) );
[ $r ] = submit( $f, msg( array( 'message' => "\xFF casino bonus" ) ) ); echo "  (a broken byte in a real submission: $r)\n";
$ask = array( 'too_many_links' => array( 'message' => 'proof https://smallpdf.com/captcha' ), 'bot_name' => array( 'first_name' => 'R' ), 'disposable_email' => array( 'email' => 'x@10minutemail.com' ) );
$all = settings( array( 'recaptcha_secret' => 's', 'max_links' => '0', 'block_bot_names' => '1', 'block_disposable_emails' => '1' ) + $base ); wp_unschedule_hook( SpamFolder::CRON_DIGEST ); $n = count( entries() );
foreach ( $ask as $rule => $over ) {
	[ $r ] = submit( $f, msg( $over ) ); [ $r2 ] = submit( $f, msg( $over + array( 'recaptcha_token' => 'bad' ) ) );
	check( "$rule without a good token: refused by reCAPTCHA, no copy, no summary", $r === 'recaptcha_missing' && $r2 === 'recaptcha_failed' && count( entries() ) === $n && ! wp_next_scheduled( SpamFolder::CRON_DIGEST ), "$r $r2 " . ( count( entries() ) - $n ) . ' stored' ); $n = count( entries() ); wp_unschedule_hook( SpamFolder::CRON_DIGEST );
}
$success = true; foreach ( array( 'good' => 0.9, 'low' => 0.1 ) as $word => $score ) { foreach ( $ask as $rule => $over ) { [ $r ] = submit( $f, msg( $over + array( 'recaptcha_token' => 't', 'phone' => $word ) ) ); check( "$rule with a $word score: asked to correct it, a copy kept", $r === $rule && count( entries() ) === ++$n, "$r " . count( entries() ) . " of $n" ); $n = count( entries() ); } }
settings( array( 'recaptcha_secret' => 's' ) + $base );
$success = true; $score = 0.9; [ $r, , $p ] = submit( $f, msg( array( 'recaptcha_token' => 't' ) ) ); check( 'good score: inbox', get_post_status( $p['entry_id'] ) === 'private' ); settings( $base );

echo "-- «Not spam»\n"; delete_option( 'probe_mails' ); hooks();
check( 'released: sent', SpamFolder::release( $id ) === 'sent' && get_post_status( $id ) === 'private' && $sent( $id ) === '1' ); $mail = mails();
check( 'one mail, to the client, with the message, reply to the sender', count( $mail ) === 1 && $mail[0]['to'] === array( 'client@example.com' ) && str_contains( $mail[0]['message'], 'CASINO' ) && in_array( 'Reply-To: ana@example.al', $mail[0]['headers'], true ), json_encode( $mail ) );
check( 'the hooks of a real message ran now', hooks() === 'before_submit,after_submit' );
check( 'second click does nothing', SpamFolder::release( $id ) === 'missing' && ( new Submit() )->send_stored( $id ) === 'already' && count( mails() ) === 1 );
SpamFolder::mark( $id ); check( 'marked by hand, then back: not mailed twice', SpamFolder::reason( $id ) === 'Marked as spam by hand' && SpamFolder::release( $id ) === 'already' && get_post_status( $id ) === 'private' && count( mails() ) === 1 );
update_option( 'probe_mail_fails', 1 ); $x = (int) $p2['entry_id']; hooks();
check( 'mail server down: in the inbox as failed, not lost', SpamFolder::release( $x ) === 'failed' && get_post_status( $x ) === 'private' && $sent( $x ) === '0' ); delete_option( 'probe_mail_fails' ); hooks();
$claim = Security::claim_submission( $f, 'entry-' . $x ); $c = count( mails() ); check( 'while another request is sending it: busy, no mail', ( new Submit() )->send_stored( $x ) === 'busy' && count( mails() ) === $c ); Security::release_submission( $f, 'entry-' . $x, $claim );
check( 'sent again: sent once, hooks not repeated', ( new Submit() )->send_stored( $x ) === 'sent' && $sent( $x ) === '1' && hooks() === '' && ( new Submit() )->send_stored( $x ) === 'already' );

echo "-- the first mail is still on its way when a person acts\n"; delete_option( 'probe_mails' ); hooks(); $said = null; $act = null;
$meanwhile = function ( $x ) use ( &$said, &$act ) { if ( $act ) { $go = $act; $act = null; $said = $go( (int) max( array_column( entries(), 'ID' ) ) ); } return $x; }; add_filter( 'pre_wp_mail', $meanwhile, 5 );
$act = fn( $e ) => ( new Submit() )->send_stored( $e ); [ , , $p ] = submit( $f, msg() ); check( '«Send again» meanwhile: busy, one mail', $said === 'busy' && count( mails() ) === 1 && $sent( $p['entry_id'] ) === '1', $said . ' ' . count( mails() ) );
$act = function ( $e ) { SpamFolder::mark( $e ); return SpamFolder::release( $e ); }; $c = count( mails() ); hooks(); submit( $f, msg() ); $h = hooks(); check( 'Spam and back meanwhile: one mail, hooks once', $said === 'unknown' && count( mails() ) === $c + 1 && $h === 'before_submit,after_submit', "$said " . ( count( mails() ) - $c ) . " $h" );
remove_filter( 'pre_wp_mail', $meanwhile, 5 );
// «Send again» in the moments before the first mail starts: at the entry's birth, and when the browser's answer is remembered. The visitor's own request is the only sender.
$told = array(); $tell = function ( $form, $entry, $sent ) use ( &$told ) { $told[] = $sent; }; add_action( 'cfl_after_submit', $tell, 10, 3 );
foreach ( array( 'at its birth' => 'wp_insert_post', 'before the mail' => 'pre_set_transient_' ) as $word => $hook ) { foreach ( array( 'mail works', 'mail fails', 'mail works, first note refused' ) as $case ) {
	$sid = wp_generate_uuid4(); $at = $hook === 'wp_insert_post' ? $hook : $hook . 'cfl_done_' . md5( $f . '|' . $sid ); $early = null; $told = array(); delete_option( 'probe_mails' ); if ( $case === 'mail fails' ) { update_option( 'probe_mail_fails', 1 ); }
	$once = function ( $v ) use ( &$once, &$early, $at ) { remove_filter( $at, $once ); $early = ( new Submit() )->send_stored( (int) max( array_column( entries(), 'ID' ) ) ); return $v; }; add_filter( $at, $once );
	$n = 0; $refuse = function ( $v, $o, $k ) use ( &$n, $case ) { return $case === 'mail works, first note refused' && $k === '_cfl_sent' && ++$n === 1 ? false : $v; }; add_filter( 'update_post_metadata', $refuse, 10, 3 );
	[ $r, , $q2 ] = submit( $f, msg(), array(), $sid ); remove_filter( 'update_post_metadata', $refuse ); delete_option( 'probe_mail_fails' ); $works = $case !== 'mail fails'; $want = array( 'mail works' => 'sent', 'mail fails' => 'failed', 'mail works, first note refused' => 'unknown' )[ $case ];
	check( "«Send again» $word, $case: one try, the truth told", in_array( $early, array( 'busy', 'missing' ), true ) && $r === 'accepted' && count( mails() ) === 1 && $told === array( $works ) && empty( $q2['warning'] ) === $works && Submit::mail_state( $q2['entry_id'] ) === $want, json_encode( array( $early, $r, count( mails() ), $told, $q2, Submit::mail_state( (int) ( $q2['entry_id'] ?? 0 ) ) ) ) );
} }
remove_action( 'cfl_after_submit', $tell );
$born = function ( $id ) use ( &$born, $f, &$foreign ) { remove_action( 'wp_insert_post', $born ); $foreign = array( $id, Security::claim_submission( $f, 'entry-' . $id ) ); }; add_action( 'wp_insert_post', $born ); $n = count( entries() ); delete_option( 'probe_mails' );
[ $r ] = submit( $f, msg() ); check( 'no lock for the new entry: mailed without one, nothing half stored', $r === 'accepted' && count( mails() ) === 1 && count( entries() ) === $n, "$r " . count( mails() ) . ' ' . ( count( entries() ) - $n ) ); Security::release_submission( $f, 'entry-' . $foreign[0], (string) $foreign[1] );
hooks(); check( 'afterwards the entry is free again', ( new Submit() )->send_stored( $p['entry_id'] ) === 'already' );

echo "-- the hooks of a real message run once per message\n"; update_option( 'probe_mail_fails', 1 ); hooks();
[ , , $p ] = submit( $f, msg() ); $e = $p['entry_id']; $h1 = hooks(); SpamFolder::mark( $e ); $r = SpamFolder::release( $e ); $h2 = hooks(); check( 'normal, mail failed, Spam and back: not again', $h1 === 'before_submit,after_submit' && $r === 'failed' && $h2 === '', "$h1 | $r | $h2" );
[ , , $p ] = submit( $f, msg( array( 'message' => 'casino bonus hooks' ) ) ); $e = $p['entry_id']; hooks(); SpamFolder::release( $e ); $h1 = hooks(); SpamFolder::mark( $e ); SpamFolder::release( $e ); $h2 = hooks(); check( 'held, released, Spam and back: not again', $h1 === 'before_submit,after_submit' && $h2 === '', "$h1 | $h2" );
[ , , $p ] = submit( $f, msg( array( 'message' => 'casino bonus late' ) ) ); $e = $p['entry_id']; hooks(); $claim = Security::claim_submission( $f, 'entry-' . $e ); $r = SpamFolder::release( $e ); Security::release_submission( $f, 'entry-' . $e, $claim ); $h1 = hooks(); delete_option( 'probe_mail_fails' ); $r2 = ( new Submit() )->send_stored( $e ); $h2 = hooks(); check( 'released but not sent: they run with «Send again»', $r === 'busy' && $h1 === '' && $r2 === 'sent' && $h2 === 'before_submit,after_submit', "$r | $h1 | $r2 | $h2" );

echo "-- storage fails\n"; $n = count( entries() ); $stop = fn( $v, $o, $k ) => $k === '_cfl_fields' ? false : $v; add_filter( 'add_post_metadata', $stop, 10, 3 ); add_filter( 'update_post_metadata', $stop, 10, 3 );
[ $r ] = submit( $f, msg( array( 'message' => 'casino bonus store' ) ) ); check( 'held but not storable: the visitor is told', $r === 'not_saved' && count( entries() ) === $n, $r );
[ $r ] = submit( $f, msg() ); check( 'normal, not storable, mailed: accepted', $r === 'accepted' && count( entries() ) === $n, $r );
update_option( 'probe_mail_fails', 1 ); [ $r ] = submit( $f, msg() ); check( 'normal, neither stored nor mailed: the visitor is told', $r === 'not_saved', $r ); delete_option( 'probe_mail_fails' ); remove_filter( 'add_post_metadata', $stop ); remove_filter( 'update_post_metadata', $stop );
wipe(); done();
