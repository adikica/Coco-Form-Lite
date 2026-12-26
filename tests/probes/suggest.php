<?php
// New «Forbidden words» out of spam: what is offered, what never is, and how it is counted.
include __DIR__ . '/lib.inc'; ob_implicit_flush(); while ( ob_get_level() ) { ob_end_flush(); } $GLOBALS['t0'] = microtime( true ); wp_defer_term_counting( true ); remove_all_actions( 'transition_post_status' );
use CocoFormLite\AiCheck; use CocoFormLite\Settings; use CocoFormLite\SpamFolder; use CocoFormLite\Suggestions; use CocoFormLite\Submit;
$old = get_option( 'coco_form_lite_settings' ); wipe(); $f = form(); update_post_meta( $f, '_cfl_email_to', 'boss@dritare-tirana.al' );
settings( array( 'ai_provider' => 'anthropic', 'ai_key' => 'k', 'forbidden_whole_words' => '1', 'forbidden_words' => "casino bonus", 'ai_business' => 'Windows and doors in Tirana' ) );
$fresh = function (): void { ( new ReflectionProperty( Suggestions::class, 'messages' ) )->setValue( null, null ); };
$add = function ( string $text, string $status = 'private', ?array $phrases = null, string $reason = '', int $days = 0 ) use ( $f ): int {
	$at = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
	global $wpdb; $wpdb->insert( $wpdb->posts, array( 'post_type' => 'coco_form_entry', 'post_status' => $status, 'post_title' => 'e', 'post_date' => $at, 'post_date_gmt' => $at, 'post_modified' => $at, 'post_modified_gmt' => $at, 'post_content' => '', 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '' ) ); $id = (int) $wpdb->insert_id; $meta = fn( string $k, $v ) => $wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => $k, 'meta_value' => maybe_serialize( $v ) ) );
	$meta( '_cfl_form_id', $f ); $meta( '_cfl_fields', array( 'first_name' => 'Ana', 'email' => wp_generate_password( 6, false ) . '@example.al', 'message' => $text ) );
	if ( $phrases !== null ) { $meta( '_cfl_ai', array( 'verdict' => 'spam', 'kind' => 'advertising', 'phrases' => $phrases, 'why' => '' ) ); }
	if ( $reason !== '' ) { $meta( '_cfl_spam_reason', $reason ); }
	wp_cache_set( 'last_changed', microtime(), 'posts' ); return $id;
};
$offered = function () use ( $fresh ): array { $fresh(); return array_column( Suggestions::all(), 'phrase' ); };
$spam = fn( string $phrase, int $n = 2, string $status = 'cfl_spam' ) => array_map( fn( $i ) => $add( "Offer number $i for you and your company: $phrase, answer us today, code " . wp_generate_password( 6, false ), $status, array( $phrase ), $status === 'cfl_spam' ? 'ai_spam' : '' ), range( 1, $n ) );
$clean = function () { global $wpdb; foreach ( array_chunk( array_map( 'intval', array_column( entries(), 'ID' ) ), 200 ) as $ids ) { $in = implode( ',', $ids ); $wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($in)" ); $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'coco_form_entry' AND ID IN ($in)" ); } wp_cache_flush(); };
$real = function ( int $n = 12 ) use ( $add ) { for ( $i = 0; $i < $n; $i++ ) { $add( "Good morning, I need a quote for $i windows in Durres, when can you come and measure? " . wp_generate_password( 6, false ) ); } };

$part = (int) ( $_GET['part'] ?? 0 ); // 1 or 2: one half, so two sites can share the work
if ( $part !== 2 ) {
echo "-- a new site: nothing to compare with, nothing is offered\n";
$spam( 'first page rankings' ); $spam( 'good morning dear' ); $spam( 'need a quote' );
check( 'no real message: nothing', $offered() === array(), json_encode( $offered() ) );
$real( 9 ); check( '9 real messages: nothing', $offered() === array(), json_encode( $offered() ) );
$real( 1 ); check( '10 real messages: the spam phrase, not «need a quote» that customers write', $offered() === array( 'first page rankings', 'good morning dear' ), json_encode( $offered() ) );

echo "-- what a sender puts in on purpose\n";
$clean(); $real();
foreach ( array( 'the own domain' => 'https://' . wp_parse_url( home_url(), PHP_URL_HOST ) . '/contact', 'the own mail domain' => 'dritare-tirana.al', 'the name of the site' => get_bloginfo( 'name' ), 'what the business does' => 'windows and doors', 'a field of the form' => 'Tirana, Albania', 'a freemail address' => 'gmail.com', 'google.co.uk' => 'https://maps.google.co.uk/maps?q=1', 'a big platform' => 'https://drive.google.com/file/d/123', 'a short link' => 'https://bit.ly/3xYz', 'one word' => 'windows', 'one letter each' => 'a b c', 'digits' => '100 000', 'our own mark' => 'call [number] now', 'an address' => 'call me@spam.biz now', 'already in the list' => 'Cásino  Bonus', 'HTML' => '<b>x</b>', 'very long' => 'one two three four five six seven eight nine words' ) as $what => $phrase ) {
	$ids = $spam( $phrase ); $got = $offered(); check( "never offered: $what", $got === array(), json_encode( $got ) ); foreach ( $ids as $id ) { wp_delete_post( $id, true ); }
}

}
if ( $part !== 1 ) {
$clean(); $real();
echo "-- what is offered\n";
$spam( 'https://www.Seo-Best.example/offer?id=1' ); check( 'a link becomes its host', $offered() === array( 'seo-best.example' ), json_encode( $offered() ) );
$clean(); $real(); $spam( 'faqja e parë në Google' ); check( 'Albanian phrase, as it was written', $offered() === array( 'faqja e parë në Google' ), json_encode( $offered() ) );
$clean(); $real(); $spam( 'cheap backlinks', 1 ); check( 'seen once: not offered', $offered() === array() );
$clean(); $real(); for ( $i = 0; $i < 3; $i++ ) { $add( 'The very same long text about cheap backlinks for your website, from many addresses', 'cfl_spam', array( 'cheap backlinks' ), 'ai_spam' ); } check( 'one text sent three times is one message', $offered() === array() );
$clean(); $real(); $spam( 'cheap backlinks', 3, 'private' ); check( 'only marked by the AI, still in the inbox: not spam before a person says so', $offered() === array(), json_encode( $offered() ) );
$clean(); $real(); $ids = $spam( 'cheap backlinks', 3 ); $add( 'We are your customer and ask about the cheap backlinks invoice you sent us last week', 'private' ); check( 'one real message has it: not offered', $offered() === array() );
$clean(); $real(); $ids = $spam( 'cheap backlinks', 3 ); foreach ( $ids as $id ) { wp_update_post( array( 'ID' => $id, 'post_status' => 'private' ) ); } check( '«Not spam» on all three: real now, not offered', $offered() === array(), json_encode( $offered() ) );
$clean(); $real(); for ( $i = 0; $i < 3; $i++ ) { $add( "Old offer $i of cheap backlinks for your website, answer today " . $i, 'cfl_spam', array( 'cheap backlinks' ), 'ai_spam', 100 ); } check( 'older than 90 days: not counted', $offered() === array() );
$clean(); $real(); $spam( 'cheap backlinks', 2 ); $spam( 'first page rankings', 4 ); check( 'the most frequent first', $offered() === array( 'first page rankings', 'cheap backlinks' ), json_encode( $offered() ) );
for ( $i = 0; $i < 12; $i++ ) { $spam( 'offer kind ' . chr( 97 + $i ) . 'xy' ); } check( 'at most ten', count( $offered() ) === 10 );
foreach ( array( 'a word' => 'x', 'a list in a list' => array( array( 'a' ) ), 'null' => null ) as $what => $broken ) { $id = $add( 'Broken entry with something in it for you, number one', 'cfl_spam', array( 'a b' ) ); update_post_meta( $id, '_cfl_ai', array( 'verdict' => 'spam', 'phrases' => $broken ) ); update_post_meta( $id, '_cfl_fields', $broken ); $ok = true; try { $offered(); } catch ( Throwable $t ) { $ok = false; echo $t->getMessage(), "\n"; } check( "a broken entry ($what) breaks nothing", $ok ); }

echo "-- the numbers are those of the real check\n";
$clean(); $real(); $spam( 'cheap backlinks', 3 ); $fresh();
$p = Suggestions::preview( 'cheap backlinks' ); check( '3 spam, 0 of 12 real', array( $p['spam'], $p['real'], $p['of'] ) === array( 3, 0, 12 ), json_encode( $p ) );
$p = Suggestions::preview( 'a quote' ); check( 'a phrase customers use: 12 of 12, with one of them shown', $p['real'] === 12 && str_contains( $p['example'], 'a quote' ), json_encode( $p ) ); echo '      ', Suggestions::words( $p ), "\n";
$p = Suggestions::preview( 'window' ); check( 'whole words, a short ending allowed, like the real check', $p['real'] === 12 ); $p = Suggestions::preview( 'dow' ); check( 'a part of a word: 0', $p['real'] === 0 );
settings( array( 'forbidden_whole_words' => '0' ) ); $p = Suggestions::preview( 'dow' ); check( 'the same with «whole words» off: 12', $p['real'] === 12 );
$hit = Settings::find_forbidden( array( 'Ana', 'CHEAP  backlínks here' ), 'cheap backlinks' ); check( 'once in the list it holds the next one', $hit === 'cheap backlinks' );
}
if ( ! empty( $_GET['many'] ) ) { // slow to build on SQLite: /?probe=suggest&as=1&many=100
	$clean(); for ( $i = 0; $i < (int) $_GET['many']; $i++ ) { $add( str_repeat( 'A real and rather long message about windows and doors in the city, ', 12 ) . $i ); $add( str_repeat( 'We sell first page rankings and other things you never asked for. ', 12 ) . $i, 'cfl_spam', array( 'first page rankings', 'never asked for' ), 'ai_spam' ); }
	wp_cache_flush(); $t = microtime( true ); $n = count( $offered() ); check( 'many long messages', $n === 2, (string) $n ); printf( "      %.2f s\n", microtime( true ) - $t );
}
$clean(); wp_delete_post( $f, true ); update_option( 'coco_form_lite_settings', $old ); Settings::flush();
done();
