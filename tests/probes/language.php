<?php
// Visitors read the page's language: shipped files, own words, a theme's file, and nothing that could stop a message.
include __DIR__ . '/lib.inc';
use CocoFormLite\Language;
wipe(); settings( array() ); delete_option( Language::OPTION ); $f = form();
$in = function ( string $locale, callable $do ) { $set = fn() => $locale; add_filter( 'pre_determine_locale', $set ); add_filter( 'locale', $set ); try { return $do(); } finally { remove_filter( 'pre_determine_locale', $set ); remove_filter( 'locale', $set ); } };
$ask = fn() => submit( $f, array( 'first_name' => '', 'email' => 'ana@example.al', 'message' => 'x' ) )[1];

echo "-- shipped languages\n";
$want = array( 'en_US' => 'Please fill in the “Name” field.', 'fr_FR' => 'Remplissez le champ', 'fr_CA' => 'Remplissez le champ', 'es_MX' => 'Rellene el campo «Name».', 'de_AT' => 'Bitte füllen Sie das Feld „Name“ aus.', 'it_IT' => 'Compili il campo «Name».', 'sq' => 'Ju lutemi plotësoni fushën «Name».', 'ja' => 'Please fill in the “Name” field.' );
foreach ( $want as $locale => $text ) { $got = $in( $locale, $ask ); check( "$locale", str_contains( $got, $text ) && str_contains( $got, 'Name' ), $got ); }
$en = Language::file( 'en' )['texts']; foreach ( array( 'fr', 'es', 'de', 'it', 'sq' ) as $code ) { $texts = Language::file( $code )['texts']; $bad = array_filter( array_keys( $en ), fn( $t ) => ! isset( $texts[ $t ] ) || ! Language::fits( $t, $texts[ $t ] ) ); check( "$code: every sentence, every placeholder", $bad === array() && count( $texts ) === count( $en ), json_encode( array_values( $bad ) ) ); }
$code = ''; foreach ( array( 'Submit', 'Validator', 'Security', 'Uploads', 'FallbackPost', 'Shortcode' ) as $file ) { $code .= file_get_contents( WP_PLUGIN_DIR . "/coco-form-lite/includes/$file.php" ); } $gone = array_filter( array_keys( $en ), fn( $t ) => ! str_contains( $code, "'" . str_replace( "'", "\\'", $t ) . "'" ) ); check( 'every sentence of the files is one the code says', $gone === array(), json_encode( array_values( $gone ), JSON_UNESCAPED_UNICODE ) );
$page = $in( 'fr_FR', fn() => do_shortcode( "[coco_form id=\"$f\" display=\"popup\"]" ) ); check( 'the pop-up button and its close button too', str_contains( $page, 'Contactez-nous' ) && str_contains( $page, 'aria-label="Fermer"' ) );

echo "-- own words\n";
$key = md5( 'Please fill in the “%s” field.' ); $k2 = md5( 'Please enter your full name.' );
$wrong = $in( 'fr_FR', fn() => Language::save( array( 'own_text' => array( 'fr_FR' => array( $key => 'Il manque : %s !', $k2 => '  <b>Votre nom</b> svp ' ) ) ) ) ); check( 'taken', $wrong === array() && $in( 'fr_FR', $ask ) === 'Il manque : Name !', $in( 'fr_FR', $ask ) );
check( 'as plain text', $in( 'fr_FR', fn() => __( 'Please enter your full name.', 'coco-form-lite' ) ) === 'Votre nom svp' ); check( 'only for that language', str_contains( $in( 'it_IT', $ask ), 'Compili' ) );
$wrong = $in( 'fr_FR', fn() => Language::save( array( 'own_text' => array( 'fr_FR' => array( $key => 'Il manque %s et %s' ) ) ) ) ); check( 'a second placeholder is refused, the words from before stay', count( $wrong ) === 1 && $in( 'fr_FR', $ask ) === 'Il manque : Name !', $in( 'fr_FR', $ask ) );
update_option( Language::OPTION, array( 'fr_FR' => array( 'Please fill in the “%s” field.' => '' ) ) ); $in( 'fr_FR', fn() => Language::save( array( 'own_text' => array( 'fr_FR' => array( $key => '' ) ) ) ) ); check( 'emptied: the shipped sentence again', str_contains( $in( 'fr_FR', $ask ), 'Remplissez' ) && get_option( Language::OPTION ) === array() );

echo "-- a theme adds a language\n";
$dir = get_stylesheet_directory() . '/coco-form-lite/languages'; wp_mkdir_p( $dir ); file_put_contents( "$dir/pt.php", "<?php return array( 'name' => 'Português', 'send' => 'Enviar', 'lists' => array( 'Contacto' => array( 'Nome *', 'Email *' ) ), 'texts' => array( 'Please fill in the “%s” field.' => 'Preencha o campo «%s».', 'Please enter your full name.' => 'Sem %s' ) );" );
check( 'its sentences', $in( 'pt_BR', $ask ) === 'Preencha o campo «Name».', $in( 'pt_BR', $ask ) ); check( 'a broken one falls back to English', $in( 'pt_PT', fn() => __( 'Please enter your full name.', 'coco-form-lite' ) ) === 'Please enter your full name.' );
$lists = Language::ready_lists(); check( 'its ready list in the form editor', ( $lists['pt']['forms']['Contacto'] ?? '' ) === "Nome *\nEmail *" && count( $lists ) === 7, json_encode( array_keys( $lists ) ) );
unlink( "$dir/pt.php" ); rmdir( $dir ); rmdir( dirname( $dir ) ); wipe(); done();
