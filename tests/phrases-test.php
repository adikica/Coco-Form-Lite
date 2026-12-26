<?php
// php phrases-test.php : the class alone, with WordPress's own remove_accents().
define( 'ABSPATH', __DIR__ ); define( 'WPINC', 'x' );
$wp = rtrim( $argv[1] ?? exit( "php tests/phrases-test.php <WordPress>/wp-includes\n" ), '/' ) . '/'; $src = file_get_contents( $wp . 'formatting.php' );
function get_locale() { return 'en_US'; } function mbstring_binary_safe_encoding() {} function reset_mbstring_encoding() {}
foreach ( array( 'seems_utf8', 'remove_accents' ) as $fn ) { $a = strpos( $src, "function $fn(" ); $b = strpos( $src, "\n}\n", $a ); eval( substr( $src, $a, $b - $a + 3 ) ); }
if ( ! function_exists( 'wp_is_valid_utf8' ) ) { function wp_is_valid_utf8( $s ) { return mb_check_encoding( $s, 'UTF-8' ); } }
$plugin = is_dir( __DIR__ . '/../coco-form-lite' ) ? __DIR__ . '/../coco-form-lite' : __DIR__ . '/..'; require $plugin . '/includes/Phrases.php'; use CocoFormLite\Phrases;
$p = $f = 0; $t = function ( $text, $list, $whole, $want, $why ) use ( &$p, &$f ) { $got = Phrases::find( array( 'm' => $text ), $list, $whole ); $ok = $got === $want; $ok ? $p++ : $f++; if ( ! $ok ) { echo "FAIL  $why   got: ", var_export( $got, true ), "\n"; } };
foreach ( array( false, true ) as $w ) {
	$t( "Get your CASINO\n  Bonus now", 'casino bonus', $w, 'casino bonus', 'case and line break' );
	$t( "cas\u{200B}ino bo\u{00AD}nus", 'casino bonus', $w, 'casino bonus', 'invisible characters' );
	$t( "ｃａｓｉｎｏ bonus", 'casino bonus', $w, 'casino bonus', 'full width letters' );
	$t( "\u{0441}\u{0430}sin\u{043E} bonus", 'casino bonus', $w, 'casino bonus', 'look-alike letters in a mixed word' );
	$t( 'canlı casino oyna', 'canli casino', $w, 'canli casino', 'Turkish dotless i' ); $t( 'canli casino', 'canlı casino', $w, 'canlı casino', 'accent in the list only' );
	$t( 'Përshëndetje, dua çmimin', 'pershendetje', $w, 'pershendetje', 'Albanian letters' );
	$t( 'Москва — красивый город, оса', 'oca', $w, null, 'a Russian word is not read as Latin' ); $t( 'Η Αθήνα είναι ωραία', 'aonva', $w, null, 'a Greek word is not read as Latin' );
	$t( 'купить казино онлайн', 'казино', $w, 'казино', 'a Russian phrase still works' ); $t( '在线赌场奖金大放送', '赌场', $w, '赌场', 'Chinese, no spaces' );
	$t( 'see [url=http://x]', '[url=', $w, '[url=', 'symbols' ); $t( 'see C:\temp\x', 'C:\temp', $w, 'C:\temp', 'backslash' ); $t( 'call 12345 now', '12345', $w, '12345', 'digits only' );
	$t( 'a perfectly normal question', "casino bonus\n\nviagra online", $w, null, 'normal text' ); $t( "bad utf8 \xC3\x28 casino bonus", 'casino bonus', $w, 'casino bonus', 'broken bytes do not hide the rest' );
	$t( "\xFF casino\u{200B} bonus", 'casino bonus', $w, 'casino bonus', 'a broken byte does not switch off the search for invisible characters' ); $t( "\xFF ｃａｓｉｎｏ bonus", 'casino bonus', $w, 'casino bonus', 'nor for full width letters' ); $t( "cas\xFFino bonus", 'casino bonus', $w, 'casino bonus', 'a broken byte inside a word' );
}
$t( 'our specialist will call', 'cialis', false, 'cialis', 'anywhere: inside a word, as before' ); $t( 'our specialist will call', 'cialis', true, null, 'whole words: not in «specialist»' );
$t( 'A flat in Seoul', 'seo', true, null, 'not in «Seoul»' ); $t( 'We do SEO, cheap', 'seo', true, 'seo', '«SEO,»' ); $t( 'the space is big', 'spa', true, null, 'not in «space»' );
$t( 'best casinos here', 'casino', true, 'casino', 'plural' ); $t( 'cam girls online', 'cam girl', true, null, 'a four letter word needs its own plural' ); $t( 'free-spins/now', 'free spins', true, null, 'a hyphen is not a space' );
$t( 'x', '', true, null, 'empty list' );
$t0 = hrtime( true ); $long = array( 'm' => str_repeat( 'Buongiorno, vorrei un preventivo per tre finestre in legno. ', 90 ) ); $list = file_get_contents( $plugin . '/includes/recommended-forbidden-words.txt' ); for ( $i = 0; $i < 100; $i++ ) { Phrases::find( $long, $list, true ); } printf( "5 KB of text, %d phrases: %.2f ms\n", count( Phrases::lines( $list ) ), ( hrtime( true ) - $t0 ) / 1e8 );
$t0 = hrtime( true ); Phrases::find( array( 'm' => str_repeat( "a\u{0430}", 100000 ) ), $list, true ); printf( "300 KB of one mixed word: %.0f ms\n", ( hrtime( true ) - $t0 ) / 1e6 );
echo "passed $p failed $f\n";
