<?php
include __DIR__ . '/lib.inc';
use CocoFormLite\Retention;
wipe(); settings( array() ); $f = form();
[ $r ] = submit( $f, msg( array( 'office' => array( 'Rome' ) ) ) ); check( 'plain checkbox option accepted', $r === 'accepted', $r );
[ $r, , $p ] = submit( $f, msg( array( 'office' => array( 'Tirana, Albania', 'Rome' ) ) ) ); check( 'checkbox option with a comma accepted', $r === 'accepted', $r );
if ( $p ) { check( 'both choices stored as one line', get_post_meta( $p['entry_id'], '_cfl_fields', true )['office'] === 'Tirana, Albania, Rome', json_encode( get_post_meta( $p['entry_id'], '_cfl_fields', true ) ) ); }
[ $r ] = submit( $f, msg( array( 'office' => array( 'Paris' ) ) ) ); check( 'an option the form does not offer is still refused', $r === 'bad_choice', $r );
[ $r ] = submit( $f, msg( array( 'office' => array( 'Tirana' ) ) ) ); check( 'half of a comma option is refused', $r === 'bad_choice', $r );
$text = "Folder C:\\Users\\Ana\\doc \"x\" O'Hara\nline two ëç";
[ $r, , $p ] = submit( $f, msg( array( 'message' => $text ) ) ); $got = (string) ( get_post_meta( $p['entry_id'] ?? 0, '_cfl_fields', true )['message'] ?? '' ); check( 'backslashes, quotes, line break, ë ç stored as typed', $got === $text, $got );
// GDPR: 60 entries of one person, 55 lookalikes that only contain the address, mixed.
wipe();
for ( $i = 0; $i < 115; $i++ ) { $id = wp_insert_post( array( 'post_type' => 'coco_form_entry', 'post_status' => 'private', 'post_title' => "e$i" ) ); add_post_meta( $id, '_cfl_fields', array( 'email' => $i % 23 < 12 ? 'gone@example.al' : 'xgone@example.al', 'message' => "m$i" ) ); $i % 23 < 12 ? $mine[] = $id : $other[] = $id; }
$seen = array(); $page = 1; do { $out = Retention::export( 'gone@example.al', $page++ ); foreach ( $out['data'] as $d ) { $seen[] = $d['item_id']; } } while ( ! $out['done'] && $page < 20 );
check( 'export returns every entry of the person once (' . count( $mine ) . ')', count( $seen ) === count( $mine ) && count( array_unique( $seen ) ) === count( $mine ), (string) count( $seen ) );
$page = 1; do { $out = Retention::erase( 'gone@example.al', $page++ ); } while ( ! $out['done'] && $page < 20 );
$left = array_column( entries(), 'ID' ); check( 'erase removes every entry of the person', ! array_intersect( $mine, $left ), count( array_intersect( $mine, $left ) ) . ' left' );
check( 'erase touches nobody else', count( array_intersect( $other, $left ) ) === count( $other ) );
wipe(); done();
