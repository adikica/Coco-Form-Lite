<?php
// The same form three times on one page (hero, footer, pop-up), per style level: every file once.
include __DIR__ . '/lib.inc'; use CocoFormLite\Settings; use CocoFormLite\Shortcode;
wipe(); $f = form( '', array( '_cfl_open_label' => 'Write to us', '_cfl_html_title' => 'Contact' ) ); $g = form( '', array( '_cfl_display' => 'popup' ) );
$content = "[coco_form id=\"$f\"]<p>middle</p>[coco_form id=\"$f\"][coco_form id=\"$f\" display=\"popup\"][coco_form id=\"$f\" display=\"popup\" button=\"Second button\"][coco_form id=\"$g\"]";
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Looks', 'post_content' => $content ) );
$get = fn() => (string) wp_remote_retrieve_body( wp_remote_get( get_permalink( $page ), array( 'timeout' => 30 ) ) );
echo json_encode( array( 'page' => get_permalink( $page ), 'f' => $f, 'g' => $g ) );
