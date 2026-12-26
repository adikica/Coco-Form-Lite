<?php
// What the server makes of several looks, for tests/looks-same.js: the preview script must make the same of them.
include __DIR__ . '/lib.inc';
use CocoFormLite\Look; use CocoFormLite\Settings;
$old = get_option( 'coco_form_lite_settings' );
settings( array( 'form_styles' => 'modern' ) );
$html = '<div class="cfl-field"><label for="n">Name *</label><input type="text" id="n" name="n"></div><div class="cfl-field"><label for="q">What kind of windows do you need, and how many?</label><textarea id="q" name="q"></textarea></div><div class="cfl-field"><label for="d">Thirty characters and not more</label><input type="date" id="d" name="d"></div><div class="cfl-field"><label><input type="checkbox" name="c" value="1"> I agree</label></div><div class="cfl-field"><label for="p">Phone</label><input type="tel" id="p" name="p" placeholder="+355"></div>';
$looks = array(
	array( 'style' => 'modern' ),
	array( 'style' => 'modern', 'labels' => 'notch', 'accent' => '#0f766e', 'radius' => '4' ),
	array( 'style' => 'modern', 'labels' => 'inside', 'fields' => 'soft', 'space' => 'airy', 'size' => 'large' ),
	array( 'style' => 'modern', 'labels' => 'notch', 'fields' => 'line', 'font' => 'serif', 'space' => 'compact' ),
	array( 'style' => 'modern', 'labels' => 'border', 'fields' => 'line' ),
	array( 'style' => 'modern', 'labels' => 'border', 'box' => '#14213d', 'accent' => '#fca311', 'font' => 'own:Playfair Display' ),
	array( 'style' => 'modern', 'labels' => 'border', 'box' => 'none' ),
	array( 'style' => 'modern', 'labels' => 'notch', 'box' => 'none', 'ink' => '#ffffff', 'radius' => '0', 'size' => 'small' ),
	array( 'style' => 'modern', 'box' => '#808080', 'ink' => '#777777', 'font' => 'mono', 'radius' => '24' ),
	array( 'style' => 'minimal', 'labels' => 'notch', 'radius' => '12' ),
	array( 'style' => 'none', 'labels' => 'inside' ),
);
$vars = new ReflectionMethod( Look::class, 'vars' ); $out = array();
foreach ( $looks as $look ) { foreach ( array( false, true ) as $popup ) {
	$look = Look::clean( $look ); $tags = new WP_HTML_Tag_Processor( Look::prepare( $html, $look, $popup ) ); $fields = array(); $long = array();
	while ( $tags->next_tag() ) { if ( in_array( $tags->get_tag(), array( 'INPUT', 'TEXTAREA' ), true ) ) { $fields[] = $tags->get_attribute( 'name' ) . '=' . $tags->get_attribute( 'placeholder' ); } if ( $tags->get_tag() === 'LABEL' ) { $long[] = $tags->has_class( 'cfl-long' ) ? 1 : 0; } }
	$class = explode( ' ', Look::attributes( $look, $popup )['class'] ); sort( $class );
	$out[] = array( 'look' => $look, 'popup' => $popup, 'class' => $class, 'vars' => $vars->invoke( null, $look, $popup ), 'placeholders' => $fields, 'long' => $long );
} }
update_option( 'coco_form_lite_settings', $old ); Settings::flush();
$script = array( 'spaces' => 'SPACES', 'sizes' => 'SIZES', 'fonts' => 'FONTS', 'long' => 'LONG_LABEL' );
foreach ( $script as $key => $const ) { $script[ $key ] = ( new ReflectionClassConstant( Look::class, $const ) )->getValue(); }
header( 'Content-Type: application/json' ); echo wp_json_encode( array( 'html' => $html, 'data' => $script, 'cases' => $out ) );
