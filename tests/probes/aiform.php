<?php
// The switch per form, its copy, export and import; the warning while the check is paused; what stays after an uninstall is in life.php.
include __DIR__ . '/lib.inc'; use CocoFormLite\AiCheck; use CocoFormLite\Settings; use CocoFormLite\FormEditor;
$old = get_option( 'coco_form_lite_settings' ); wipe(); $f = form(); settings( array( 'ai_provider' => 'anthropic', 'ai_key' => 'good-key', 'ai_mode' => 'hold' ) ); AiCheck::forget_state();
$save = function ( array $post ) use ( $f ) { $_POST = wp_slash( $post + array( 'is_active' => '1', 'email_to' => 'client@example.com' ) ); foreach ( ( new ReflectionClass( FormEditor::class ) )->getConstants() as $k => $v ) { if ( $k === 'NONCE_FIELD' ) { $field = $v; } if ( $k === 'NONCE_ACTION' ) { $action = $v; } } $_POST[ $field ] = wp_create_nonce( $action ); ( new FormEditor() )->save( $f, get_post( $f ) ); $_POST = array(); };
$off = fn( int $id ): string => (string) get_post_meta( $id, AiCheck::META_OFF, true );
$spam = array( 'message' => 'We bring first page rankings on Google to you, ' . wp_generate_password( 6, false ) );
$save( array() ); check( 'no service chosen, the switch is not on the screen: nothing changes', $off( $f ) === '' );
$save( array( 'ai_shown' => '1', 'ai_check' => '1' ) ); check( 'left on: no meta', $off( $f ) === '' && get_post_meta( $f, AiCheck::META_OFF ) === array() );
$save( array( 'ai_shown' => '1' ) ); check( 'switched off: kept', $off( $f ) === '1' );
delete_option( 'probe_ai_sent' ); [ $r ] = submit( $f, msg( $spam ) ); $e = entries(); check( 'off: nothing goes to the service, the message is delivered', get_option( 'probe_ai_sent' ) === false && end( $e )->post_status === 'private' && get_post_meta( end( $e )->ID, '_cfl_ai', true ) === '' );
$save( array() ); check( 'saved by code without the switch: still off', $off( $f ) === '1' );
foreach ( array( 'handle_duplicate_form', 'handle_export_form_json', 'handle_import_form_json' ) as $m ) { $body = implode( '', array_slice( file( ( new ReflectionMethod( 'CocoFormLite\AdminMenu', $m ) )->getFileName() ), ( new ReflectionMethod( 'CocoFormLite\AdminMenu', $m ) )->getStartLine(), 120 ) ); check( "$m carries it", str_contains( $body, 'AiCheck::META_OFF' ) ); }
$save( array( 'ai_shown' => '1', 'ai_check' => '1' ) ); wipe(); submit( $f, msg( array( 'message' => 'Another offer of first page rankings, ' . wp_generate_password( 6, false ) ) ) ); $e = entries(); check( 'on again: held', end( $e )->post_status === 'cfl_spam' );

echo "-- the warning\n";
require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php'; require_once ABSPATH . 'wp-admin/includes/screen.php'; require_once ABSPATH . 'wp-admin/includes/template.php';
$notice = function ( string $screen ): string { set_current_screen( $screen ); ob_start(); AiCheck::notice(); return ob_get_clean(); };
check( 'all is well: none', $notice( 'dashboard' ) === '' );
settings( array( 'ai_provider' => 'anthropic', 'ai_key' => 'broke-key', 'ai_mode' => 'hold' ) ); wipe(); submit( $f, msg( array( 'message' => 'A second offer of first page rankings, ' . wp_generate_password( 6, false ) ) ) ); $e = entries();
check( 'no credit: delivered, and paused at once', end( $e )->post_status === 'private' && AiCheck::state()['paused'] );
check( 'a warning on the Dashboard with the reason', str_contains( $notice( 'dashboard' ), 'credit balance is too low' ) );
check( 'on the forms list', $notice( 'edit-coco_form' ) !== '' && $notice( 'toplevel_page_coco-form-lite' ) !== '' );
check( 'not on other screens', $notice( 'edit-post' ) === '' && $notice( 'plugins' ) === '' );
check( 'not twice on the settings page', $notice( 'coco-form-lite_page_coco-form-lite-settings' ) === '' );
wp_set_current_user( 0 ); check( 'not for others', $notice( 'dashboard' ) === '' ); wp_set_current_user( 1 );
settings( array( 'ai_provider' => '' ) ); check( 'service switched off: no warning', $notice( 'dashboard' ) === '' );
AiCheck::forget_state(); wipe(); wp_delete_post( $f, true ); update_option( 'coco_form_lite_settings', $old ); Settings::flush(); done();
