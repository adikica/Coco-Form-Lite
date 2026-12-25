<?php
// Saving a form keeps the HTML its owner wrote (WordPress may sort attributes), and nothing that can run gets in.
include __DIR__ . '/lib.inc';
use CocoFormLite\AdminMenu;
$parts = function ( string $html ): array { $t = new WP_HTML_Tag_Processor( $html ); $out = array(); while ( $t->next_tag( array( 'tag_closers' => 'visit' ) ) ) { $a = array(); foreach ( $t->is_tag_closer() ? array() : (array) $t->get_attribute_names_with_prefix( '' ) as $n ) { $a[ $n ] = $t->get_attribute( $n ); } ksort( $a ); $out[] = array( ( $t->is_tag_closer() ? '/' : '' ) . $t->get_tag(), $a ); } return $out; };
$save = fn( string $html ): string => wp_kses( $html, AdminMenu::allowed_form_html() );
$forms = array(
	'demo form' => file_get_contents( WP_PLUGIN_DIR . '/coco-form-lite/templates/demo-form.html' ),
	'grid, icon, pattern, hidden field' => '<div class="grid md:grid-cols-2"><div><label for="fn" class="fw-600">Nome <span class="req">*</span></label><input type="text" id="fn" name="first_name" pattern="\d{4}" class="input-lg" data-x="1" required></div></div><p class="note">We answer within <strong>24 hours</strong>.</p><input type="hidden" name="source" value="footer"><button type="submit" class="btn">Invia <i class="icon" aria-hidden="true"></i></button>',
	'names for screen readers' => '<input type="email" name="email" placeholder="E-mail" aria-label="E-mail" aria-describedby="h" aria-required="true"><small id="h">Only for the answer</small><fieldset role="group" aria-labelledby="t"><legend id="t">Office</legend><label><input type="checkbox" name="office[]" value="Tirana, Albania"> Tirana</label></fieldset>',
	'a table' => '<table class="t"><thead><tr><th scope="col">Day</th></tr></thead><tbody><tr><td colspan="2"><input type="date" name="day" min="2026-01-01"></td></tr></tbody></table>',
	'lists' => '<select name="rooms" multiple><optgroup label="Big"><option value="1">One</option><option value="2" selected>Two</option></optgroup></select><input list="c" name="city"><datalist id="c"><option value="Tirana"></option></datalist>',
);
foreach ( $forms as $name => $html ) { $once = $save( $html ); check( "kept: $name", $parts( $once ) === $parts( $html ), $once ); check( "saved twice: $name", $save( $once ) === $once ); }
$bad = $save( '<p onclick="x()">a</p><script>alert(1)</script><iframe src="//x"></iframe><a href="javascript:alert(1)">b</a><input name="n" onfocus="x()" formaction="javascript:x()" autofocus><button type="submit" formaction="https://evil.example">c</button><td onmouseover="x()" aria-label="&quot; onload=x()">d</td><style>body{display:none}</style><form action="https://evil.example"><svg onload="x()"></svg><img src=x onerror="x()">' );
$t = new WP_HTML_Tag_Processor( $bad ); $found = array(); while ( $t->next_tag() ) { if ( in_array( $t->get_tag(), array( 'SCRIPT', 'IFRAME', 'STYLE', 'FORM', 'SVG', 'IMG' ), true ) ) { $found[] = $t->get_tag(); } foreach ( (array) $t->get_attribute_names_with_prefix( '' ) as $n ) { if ( str_starts_with( $n, 'on' ) || $n === 'formaction' || stripos( (string) $t->get_attribute( $n ), 'javascript:' ) !== false ) { $found[] = $n; } } }
check( 'nothing that runs or sends elsewhere', $found === array(), implode( ' ', $found ) . ' in ' . $bad );
done();
