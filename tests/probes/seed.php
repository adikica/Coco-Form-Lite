<?php
include __DIR__ . '/lib.inc';
wipe(); settings( array( 'forbidden_words' => 'casino bonus', 'max_links' => '0' ) );
$f = form( '', array( '_cfl_wrapper_class' => '' ) );
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Contact', 'post_content' => '[coco_form id="' . $f . '"]' ) );
$u = username_exists( 'ed' ) ?: wp_create_user( 'ed', 'password', 'ed@example.com' ); ( new WP_User( $u ) )->set_role( 'editor' );
$nasty = "=HYPERLINK(\"x\") \"quoted\\\" ëç <500 & more \x08 end";
$a = submit( $f, msg( array( 'first_name' => 'Ana Hoxha', 'message' => $nasty ) ) )[2]['entry_id'];
$b = submit( $f, msg( array( 'first_name' => 'Marco Rossi', 'message' => "Buongiorno,\nvorrei un preventivo per tre finestre.", 'office' => array( 'Tirana, Albania', 'Rome' ) ) ) )[2]['entry_id'];
update_option( 'probe_mail_fails', 1 ); $c = submit( $f, msg( array( 'first_name' => 'Blerina Kola', 'message' => 'Mail server was down for this one' ) ) )[2]['entry_id']; delete_option( 'probe_mail_fails' );
$d = submit( $f, msg( array( 'first_name' => 'Win Big', 'message' => 'Best casino bonus "><img src=x onerror=alert(1)> today' ) ) )[2]['entry_id'];
submit( $f, msg( array( 'first_name' => 'Jon Doe', 'message' => 'proof of payment https://smallpdf.com/file' ) ), array( 'doc' => array( 'name' => 'a.pdf', 'error' => 0 ) ) );
delete_option( 'probe_mails' );
echo json_encode( array( 'form' => $f, 'page' => get_permalink( $page ), 'a' => $a, 'b' => $b, 'c' => $c, 'd' => $d ) );
