<?php
// A form's own look: what is stored, what reaches the page, and that styles load once with several looks on one page.
include __DIR__ . '/lib.inc';
use CocoFormLite\Look; use CocoFormLite\Settings;
$html = '<div class="cfl-field"><label for="n">Name *</label><input type="text" id="n" name="n" required></div><div class="cfl-field"><label for="q">What kind of windows do you need, and how many?</label><textarea id="q" name="q" placeholder="For example"></textarea></div><div class="cfl-actions"><button type="submit">Send</button></div>';
$old = get_option( 'coco_form_lite_settings' );
settings( array( 'form_styles' => 'modern', 'style_accent' => '#1f5fbf', 'style_radius' => '8' ) );

echo "-- what is stored\n";
$post = array( 'look_style' => 'modern', 'look_accent' => '#1f5fbf', 'look_box' => '', 'look_box_colour' => '#ffffff', 'look_ink' => '', 'look_radius' => '8', 'look_font' => '', 'look_font_name' => '', 'look_size' => '', 'look_space' => 'normal', 'look_labels' => 'top', 'look_fields' => 'box' );
check( 'nothing changed: nothing stored', Look::own_from( $post ) === array(), json_encode( Look::own_from( $post ) ) );
$own = Look::own_from( array( 'look_radius' => '20', 'look_labels' => 'notch' ) + $post ); check( 'only what differs', $own === array( 'radius' => '20', 'labels' => 'notch' ), json_encode( $own ) );
settings( array( 'form_styles' => 'modern', 'style_accent' => '#aa0000', 'style_radius' => '4' ) ); $l = Look::form( $own ); check( 'the rest follows Settings', $l['accent'] === '#aa0000' && $l['radius'] === '20', json_encode( $l ) );
$bad = Look::clean( array( 'style' => 'x', 'accent' => 'red;}', 'box' => 'url(x)', 'ink' => '#fff', 'radius' => '999', 'font' => 'own:A"; } body{x', 'size' => 'huge', 'space' => array(), 'labels' => '<b>', 'fields' => null ) );
check( 'nonsense and attacks become valid values', $bad === array( 'style' => 'none', 'accent' => '#1f5fbf', 'box' => '', 'ink' => '#ffffff', 'radius' => '24', 'font' => 'own:A  bodyx', 'size' => '', 'space' => 'normal', 'labels' => 'top', 'fields' => 'box' ), json_encode( $bad ) );
$set = Look::settings_from( array( 'look_box' => 'own', 'look_box_colour' => '#14213d', 'look_font' => 'own', 'look_font_name' => 'Playfair Display' ) + $post ); check( 'Settings gets its own keys, and the old switch', $set['style_box'] === '#14213d' && $set['style_font'] === 'own:Playfair Display' && $set['load_default_css'] === '1', json_encode( $set ) );

echo "-- in the page\n";
settings( array( 'form_styles' => 'modern' ) );
$a = form( $html, array( '_cfl_look' => array( 'accent' => '#aa0000', 'labels' => 'notch', 'radius' => '20' ) ) ); $b = form( $html, array( '_cfl_look' => array( 'box' => 'none', 'labels' => 'border', 'fields' => 'line', 'space' => 'compact' ) ) ); $c = form( $html ); $d = form( $html, array( '_cfl_look' => array( 'style' => 'minimal' ) ) );
$page = do_shortcode( "[coco_form id=\"$a\"][coco_form id=\"$b\"][coco_form id=\"$c\"][coco_form id=\"$d\"][coco_form id=\"$b\" display=\"popup\"]" ); ob_start(); wp_print_styles(); $css = ob_get_clean() . $page;
preg_match_all( '/<div class="(cfl-wrap [^"]*)"([^>]*)>/', $page, $m );
check( 'own colours and corners on the box, nothing else', str_contains( $m[2][0], 'style="--cfl-accent:#aa0000;--cfl-radius:20px"' ) && str_contains( $m[1][0], 'cfl-modern cfl-labels-notch cfl-fields-box' ), $m[1][0] . $m[2][0] );
check( 'no box: label above instead of on a border, letters of the page', str_contains( $m[1][1], 'cfl-labels-top cfl-fields-line cfl-nobox' ) && str_contains( $m[2][1], '--cfl-box:transparent;--cfl-ink:currentColor' ), $m[1][1] . $m[2][1] );
check( 'a form like the site carries no style', ! str_contains( $m[2][2], 'style=' ), $m[2][2] );
check( 'as a pop-up the window has a background', str_contains( $page, '<dialog class="cfl-popup" style="--cfl-space:.7"' ) && ! str_contains( $m[1][4], 'nobox' ), $m[1][4] );
foreach ( array( 'coco-form-modern.', 'coco-form-minimal.', 'coco-popup.', ':root{' ) as $one ) { check( "once: $one", substr_count( $css, $one ) === 1, (string) substr_count( $css, $one ) ); }
check( 'moving labels: an empty placeholder where there is none, a long question marked', str_contains( $page, 'placeholder=" "' ) && substr_count( $page, 'class="cfl-long"' ) === 1 && str_contains( $page, 'placeholder="For example"' ), (string) substr_count( $page, 'cfl-long' ) );
check( 'stored HTML is untouched', get_post_meta( $a, '_cfl_form_html', true ) === $html );
settings( array( 'load_default_css' => '1' ) ); check( 'a site from before 1.5.0 with the old stylesheet: minimal', Look::site()['style'] === 'minimal' );
settings( array() ); check( 'and one without: none', Look::site()['style'] === 'none' && Look::attributes( Look::site() )['style'] === '' );
foreach ( array( $a, $b, $c, $d ) as $id ) { wp_delete_post( $id, true ); } update_option( 'coco_form_lite_settings', $old ); Settings::flush(); done();
