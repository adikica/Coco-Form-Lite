<?php
// The AI check in a real submission. The service is made up (no request leaves); what it answers or breaks is set per case.
include __DIR__ . '/lib.inc';
use CocoFormLite\AiCheck; use CocoFormLite\Settings; use CocoFormLite\SpamFolder; use CocoFormLite\Submit;
$calls = array(); $next = null;
add_filter( 'pre_http_request', function ( $null, $args, $url ) use ( &$calls, &$next ) { if ( ! str_contains( $url, 'api.' ) && ! str_contains( $url, 'googleapis' ) ) { return $null; } $calls[] = array( $url, $args['body'] ); return is_callable( $next ) ? $next() : $next; }, 10, 3 );
$http = fn( int $code, $body ): array => array( 'response' => array( 'code' => $code, 'message' => '' ), 'headers' => array(), 'body' => is_string( $body ) ? $body : wp_json_encode( $body ), 'cookies' => array(), 'filename' => null );
$say  = fn( array $v ): array => $http( 200, array( 'content' => array( array( 'type' => 'text', 'text' => wp_json_encode( $v + array( 'verdict' => 'spam', 'kind' => 'advertising', 'phrases' => array() ) ) ) ), 'stop_reason' => 'end_turn' ) );
$ai   = array( 'ai_provider' => 'anthropic', 'ai_key' => 'sk-ant-test-1234567890', 'ai_mode' => 'hold', 'ai_mail' => 'payer@example.com', 'spam_digest' => '0' );
$html = '<label for="n">Your name</label><input type="text" id="n" name="first_name" required><label for="e">Email</label><input type="email" id="e" name="email" required><label for="t">Phone</label><input type="tel" id="t" name="phone"><label for="m">Message</label><textarea id="m" name="message" required></textarea><input type="hidden" name="source" value="footer-secret">';
$old = get_option( 'coco_form_lite_settings' ); $f = form( $html ); wipe(); settings( $ai ); AiCheck::forget_state(); delete_option( 'coco_form_lite_ai_count' );
$text = fn(): string => 'We offer first page rankings on Google for your website, ' . wp_generate_password( 12, false ) . ' reply today';
$last = fn() => ( $e = entries() ) ? end( $e ) : null;
$send = function ( array $over = array() ) use ( $f, $text, &$calls, $last ) { $calls = array(); $m = count( mails() ); [ $r, $message ] = submit( $f, msg( $over + array( 'message' => $text() ) ) ); $e = $last(); return array( 'r' => $r, 'message' => $message, 'calls' => count( $calls ), 'mails' => array_slice( mails(), $m ), 'status' => $e->post_status ?? '', 'id' => (int) ( $e->ID ?? 0 ), 'ai' => $e ? get_post_meta( $e->ID, '_cfl_ai', true ) : null ); };
$cron = function (): void { foreach ( array( false, true ) as $a ) { if ( $at = wp_next_scheduled( AiCheck::CRON_MAIL, array( $a ) ) ) { wp_unschedule_event( $at, AiCheck::CRON_MAIL, array( $a ) ); do_action( AiCheck::CRON_MAIL, $a ); } } };
$to = fn( array $s, string $who ): int => count( array_filter( $s['mails'], fn( $m ) => in_array( $who, $m['to'], true ) ) );
$fine = fn( array $s ): bool => $s['r'] === 'accepted' && $s['status'] === 'private' && $to( $s, 'client@example.com' ) === 1 && str_contains( $s['message'], 'has been sent' );

$part = (int) ( $_GET['part'] ?? 0 ); // 1, 2 or 3: a third of it, so several sites can share the work
if ( ! $part || $part === 1 ) {
echo "-- whatever goes wrong, the message is stored, mailed and thanked for\n";
foreach ( array(
	'timeout' => new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ), 'no credit' => $http( 402, '{"type":"error","error":{"type":"billing_error","message":"no money"}}' ), 'no credit as 400' => $http( 400, '{"error":{"message":"Your credit balance is too low to access the Anthropic API."}}' ),
	'wrong key' => $http( 401, '{"error":{"message":"invalid x-api-key"}}' ), 'rate limit' => $http( 429, '{"error":{"type":"rate_limit_error"}}' ), 'overloaded' => $http( 529, '{}' ), 'unknown model' => $http( 404, '{"error":{"message":"model"}}' ), 'request refused' => $http( 400, '{"error":{"message":"bad"}}' ),
	'HTML' => $http( 200, '<html>login</html>' ), 'empty' => $http( 200, '' ), 'refusal' => $http( 200, array( 'content' => array(), 'stop_reason' => 'refusal' ) ), 'numbers' => $http( 200, '{"content":7}' ), 'wrong types' => $say( array( 'verdict' => array( 'spam' ), 'kind' => 5, 'phrases' => 'x' ) ), 'unknown verdict' => $say( array( 'verdict' => 'delete everything' ) ),
	'an exception' => function () { throw new RuntimeException( 'x' ); }, 'a type error' => function () { return strlen( array() ); }, 'nonsense from another plugin' => fn() => array( 'response' => 'x' ), 'null inside' => fn() => array(),
) as $what => $answer ) { AiCheck::forget_state(); $next = $answer; try { $s = $send(); } catch ( Throwable $t ) { $s = array( 'r' => get_class( $t ) . $t->getMessage(), 'status' => '', 'mails' => array(), 'message' => '', 'calls' => 0, 'ai' => null ); } check( $what, $fine( $s ) && $s['calls'] === 1 && ( $s['ai']['verdict'] ?? 'x' ) === '', json_encode( array( $s['r'], $s['status'], count( $s['mails'] ), $s['calls'], $s['ai'] ) ) ); }

}
if ( ! $part || $part === 2 ) {
echo "-- what a verdict does\n"; AiCheck::forget_state(); wipe();
$next = $say( array( 'phrases' => array( 'first page rankings', 'not in the message', 'WE OFFER', 7, 'x' ) ) ); $t = $text(); $s = $send( array( 'message' => $t ) );
check( 'spam: thanked as always, held, not mailed', $s['r'] === 'accepted' && str_contains( $s['message'], 'has been sent' ) && $s['status'] === 'cfl_spam' && $s['mails'] === array(), json_encode( $s ) );
check( 'the reason in words', str_contains( SpamFolder::reason( $s['id'] ), 'AI check — Spam: advertising' ), SpamFolder::reason( $s['id'] ) );
check( 'only phrases that stand in the message are kept', $s['ai']['phrases'] === array( 'first page rankings', 'WE OFFER' ), json_encode( $s['ai'] ) );
$held = $s['id']; $s = $send( array( 'message' => $t, 'email' => 'other@example.al', 'first_name' => 'Another' ) ); check( 'the same text from somebody else: held without asking the AI', $s['calls'] === 0 && $s['status'] === 'cfl_spam' && get_post_meta( $s['id'], '_cfl_spam_reason', true ) === 'seen_before', json_encode( $s ) );
SpamFolder::release( $held ); $next = $say( array( 'verdict' => 'real', 'kind' => 'enquiry' ) ); $s = $send( array( 'message' => $t, 'email' => 'third@example.al' ) ); check( '«Not spam» forgets the text', $fine( $s ) && $s['calls'] === 1, json_encode( $s ) );
$next = $say( array( 'verdict' => 'SPAM' ) ); $s = $send(); check( 'capital letters in the verdict', $s['status'] === 'cfl_spam', $s['status'] );
$next = $say( array( 'verdict' => 'unsure' ) ); $s = $send(); check( 'unsure: delivered, and noted', $fine( $s ) && AiCheck::words( $s['ai'] ) === 'Not sure', json_encode( $s['ai'] ) );
settings( array( 'ai_mode' => 'note' ) + $ai ); $next = $say( array() ); $s = $send(); check( 'mode «note»: spam is delivered, and noted', $fine( $s ) && $s['ai']['verdict'] === 'spam', json_encode( $s ) ); settings( $ai );
SpamFolder::mark( $s['id'] ); $stored = get_post_meta( $s['id'], '_cfl_fields', true ); $s = $send( array( 'message' => $stored['message'], 'email' => 'fourth@example.al' ) ); check( 'marked by a person: the next copy is held for free', $s['calls'] === 0 && $s['status'] === 'cfl_spam', json_encode( $s ) );

echo "-- when it is not asked\n"; $next = $say( array( 'verdict' => 'real' ) );
settings( array( 'forbidden_words' => 'casino bonus' ) + $ai ); $s = $send( array( 'message' => 'Get your casino bonus now, it is free for all of you' ) ); check( 'a free rule was enough', $s['calls'] === 0 && $s['status'] === 'cfl_spam' ); settings( $ai );
$s = $send( array( 'message' => 'Call me' ) ); check( 'too little text', $fine( $s ) && $s['calls'] === 0 && $s['ai']['why'] === 'short', json_encode( $s['ai'] ) );
update_post_meta( $f, '_cfl_ai_off', '1' ); $s = $send(); check( 'switched off for this form', $fine( $s ) && $s['calls'] === 0 && $s['ai'] === '', json_encode( $s['ai'] ) ); delete_post_meta( $f, '_cfl_ai_off' );
settings( array( 'ai_key' => '' ) + $ai ); $s = $send(); check( 'no key', $fine( $s ) && $s['calls'] === 0 ); settings( $ai );
if ( function_exists( 'wp_supports_ai' ) ) { add_filter( 'wp_supports_ai', '__return_false' ); $s = $send(); check( 'AI is off for the whole site', $fine( $s ) && $s['calls'] === 0 ); remove_filter( 'wp_supports_ai', '__return_false' ); }
delete_option( 'coco_form_lite_ai_count' ); settings( array( 'ai_daily_max' => '2' ) + $ai ); $send(); $send(); $s = $send(); check( 'the day\'s limit', $fine( $s ) && $s['calls'] === 0 && $s['ai']['why'] === 'limit' && AiCheck::today() === array( 2, 2 ), json_encode( $s['ai'] ) ); settings( $ai ); delete_option( 'coco_form_lite_ai_count' );
$sid = wp_generate_uuid4(); $calls = array(); $m = msg( array( 'message' => $text() ) ); submit( $f, $m, array(), $sid ); submit( $f, $m, array(), $sid ); check( 'the browser\'s retry with the same id asks once', count( $calls ) === 1, (string) count( $calls ) );

echo "-- what leaves the site\n";
$s = $send( array( 'first_name' => 'Ana Hoxha', 'email' => 'ana.hoxha@example.al', 'phone' => '+355 69 123 4567', 'message' => "Hello, I am at +355 (0)69 765-4321 or ana.private@mail.example, IBAN AL47 2121 1009 0000 0002 3569 8741. See https://example.com/a@b/12345678 \xe2\x80\x9e2 windows, 120x140\xe2\x80\x9c", 'source' => 'footer-secret' ) ); $sent = str_replace( '\/', '/', (string) ( $calls[0][1] ?? '' ) );
check( 'no name, address, number or hidden field', $sent !== '' && ! preg_match( '/Hoxha|ana\.private|ana\.hoxha|765-4321|123 4567|2121 1009|footer-secret/', $sent ), $sent );
check( 'but the message, its links and the domain of the address', str_contains( $sent, '120x140' ) && str_contains( $sent, 'example.com/a@b/12345678' ) && str_contains( $sent, '@example.al' ) && str_contains( $sent, '[number]' ), $sent );
$send( array( 'message' => str_repeat( 'long text ', 3000 ) ) ); check( 'a long message is cut', strlen( (string) $calls[0][1] ) < 9000, (string) strlen( (string) $calls[0][1] ) );

}
if ( ! $part || $part === 3 ) {
echo "-- a service that refuses\n"; wipe(); AiCheck::forget_state();
$next = $http( 402, '{"error":{"message":"Out of credit. <b>Pay</b> sk-ant-test-1234567890"}}' ); $one = $send(); $cron(); $two = $send(); $three = $send(); $cron();
check( 'asked once, then paused', array( $one['calls'], $two['calls'], $three['calls'] ) === array( 1, 0, 0 ) && $fine( $two ) && $two['ai']['why'] === 'paused', json_encode( array( $one['calls'], $two['calls'], $two['ai'] ) ) );
$all = array_values( array_filter( mails(), fn( $m ) => in_array( 'payer@example.com', $m['to'], true ) ) ); check( 'one mail, to whoever pays, without the key', count( $all ) === 1 && str_contains( $all[0]['message'], 'Your forms keep working' ) && str_contains( $all[0]['message'], 'Out of credit' ) && ! str_contains( $all[0]['message'], 'sk-ant' ) && ! str_contains( $all[0]['message'], '<b>' ), json_encode( $all ) );
$at = wp_next_scheduled( AiCheck::CRON ); check( 'tried again in an hour', $at && abs( $at - time() - HOUR_IN_SECONDS ) < 30, (string) ( $at - time() ) );
AiCheck::retest(); $cron(); check( 'still refused: no second mail', count( array_filter( mails(), fn( $m ) => in_array( 'payer@example.com', $m['to'], true ) ) ) === 1 );
$next = $say( array( 'verdict' => 'real' ) ); $calls = array(); AiCheck::retest(); $cron(); $s = $send(); $cron(); $all = array_values( array_filter( mails(), fn( $m ) => in_array( 'payer@example.com', $m['to'], true ) ) );
check( 'it answers again: one mail, and messages are checked', count( $all ) === 2 && str_contains( $all[1]['subject'], 'works again' ) && $s['calls'] === 1 && ! AiCheck::state()['paused'] && ! wp_next_scheduled( AiCheck::CRON ), json_encode( array( count( $all ), $s['calls'] ) ) );
update_option( 'probe_mail_fails', 1 ); $next = $http( 401, '{}' ); $send(); $cron(); check( 'a mail that failed is tried again', AiCheck::state()['mailed'] === false ); delete_option( 'probe_mail_fails' ); AiCheck::retest(); $cron(); check( 'and then sent', AiCheck::state()['mailed'] === true );

echo "-- one hostile message cannot switch it off\n"; wipe(); AiCheck::forget_state();
$next = $http( 400, '{"error":{"message":"content"}}' ); $s = $send(); check( 'a rejected request alone does not pause, and nobody is mailed', ! AiCheck::state()['paused'] && ! wp_next_scheduled( AiCheck::CRON_MAIL, array( false ) ) && wp_next_scheduled( AiCheck::CRON ) <= time() );
$next = $say( array( 'verdict' => 'real' ) ); AiCheck::retest(); check( 'our own text is accepted: all is well', AiCheck::state()['since'] === 0 );
$next = $http( 404, '{"error":{"message":"model gone"}}' ); $send(); AiCheck::retest(); $cron(); check( 'our own text is rejected too: paused, one mail', AiCheck::state()['paused'] && AiCheck::state()['mailed'] && str_contains( AiCheck::reason( AiCheck::state() ), 'model gone' ) );
AiCheck::forget_state(); wipe(); $next = new WP_Error( 'x', 'timed out' ); $n = array(); for ( $i = 0; $i < 5; $i++ ) { $n[] = $send()['calls']; } $cron(); check( 'an outage: three visitors wait, the others do not, nobody is mailed yet', $n === array( 1, 1, 1, 0, 0 ) && count( array_filter( mails(), fn( $m ) => in_array( 'payer@example.com', $m['to'], true ) ) ) === 0, json_encode( $n ) );
update_option( 'coco_form_lite_ai_state', array( 'since' => time() - 7 * HOUR_IN_SECONDS, 'retry_at' => 0 ) + AiCheck::state(), false ); $send(); $cron(); check( 'after six hours it is told', AiCheck::state()['mailed'] );
for ( $i = 0, AiCheck::forget_state(), $next = $http( 200, 'x' ); $i < 5; $i++ ) { $send(); } check( 'unreadable answers never pause it', ! AiCheck::state()['paused'] );
}
AiCheck::forget_state(); delete_option( 'coco_form_lite_ai_count' ); wp_delete_post( $f, true ); wipe(); update_option( 'coco_form_lite_settings', $old ); Settings::flush(); done();
