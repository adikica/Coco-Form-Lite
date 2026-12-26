<?php
// How long an answer may and must be: the server counts like the browser, so nobody passes the one and fails the other.
include __DIR__ . '/lib.inc';
wipe(); settings( array() );
$f = form( '<label for="e">Email</label><input type="email" id="e" name="email" required><label for="m">Message</label><textarea id="m" name="message" minlength="10" maxlength="60" required></textarea><label for="p">Code</label><input type="text" id="p" name="code" minlength="4">' );
$say = fn( string $text, string $code = '' ) => submit( $f, array( 'email' => 'ana@example.al', 'message' => $text, 'code' => $code ) );
echo "-- at most\n";
$lines = implode( "\r\n", array_fill( 0, 30, 'x' ) ); // the browser counts 59: a line break is one character there, two on the way here
[ $r, $m ] = $say( $lines ); check( '59 characters with 29 line breaks pass a limit of 60', $r === 'accepted', "$r $m" );
[ $r ] = $say( str_repeat( 'y', 61 ) ); check( '61 do not', $r === 'too_long', $r );
[ $r ] = $say( str_repeat( 'ë', 60 ) ); check( '60 letters with accents do', $r === 'accepted', $r );
echo "-- at least\n";
[ $r, $m ] = $say( 'too short' ); check( '9 of 10: told how many it takes', $r === 'too_short' && str_contains( $m, '10' ) && str_contains( $m, 'Message' ), "$r $m" );
[ $r ] = $say( 'just right' ); check( '10 of 10', $r === 'accepted', $r );
[ $r ] = $say( '👍👍👍👍👍' ); check( 'five emoji are ten in the browser, so here too', $r === 'accepted', $r );
[ $r ] = $say( "ok        \r\n   " ); check( 'spaces do not fill it up', $r === 'too_short', $r );
[ $r ] = $say( 'a long enough text', 'abc' ); check( 'a short answer field too', $r === 'too_short', $r );
[ $r ] = $say( 'another good text', '' ); check( 'an optional field may stay empty', $r === 'accepted', $r );
wipe(); done();
