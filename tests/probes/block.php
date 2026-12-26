<?php
// The block «Coco Form»: the shortcode's form, by number; in the editor a picture that sends nothing.
include __DIR__ . '/lib.inc';
use CocoFormLite\Settings;
$old = get_option( 'coco_form_lite_settings' ); settings( array( 'form_styles' => 'modern' ) );
$id = form( '', array( '_cfl_html_title' => 'Ask us' ) );
$block = fn( array $a ): string => do_blocks( '<!-- wp:coco-form-lite/form ' . wp_json_encode( (object) $a ) . ' /-->' );

$type = WP_Block_Type_Registry::get_instance()->get_registered( 'coco-form-lite/form' ); check( 'registered', $type !== null && $type->editor_script_handles === array( 'cfl-block' ) );
$html = $block( array( 'id' => $id ) ); check( 'the form in the page, usable', str_contains( $html, 'data-cfl-id="' . $id . '"' ) && ! str_contains( $html, 'inert' ), substr( $html, 0, 200 ) );
wp_update_post( array( 'ID' => $id, 'post_title' => 'Another name' ) ); check( 'still there after the form is renamed', str_contains( $block( array( 'id' => $id ) ), 'data-cfl-id="' . $id . '"' ) );
$html = $block( array( 'id' => $id, 'display' => 'popup', 'button' => '<img src=x onerror=alert(1)>' ) ); check( 'as a pop-up, the text of the button is text', str_contains( $html, '<dialog class="cfl-popup"' ) && ! str_contains( $html, '<img src=x' ), substr( $html, 0, 300 ) );
check( 'nothing chosen, a page as number, nonsense: no form', ! str_contains( $block( array() ) . $block( array( 'id' => 1 ) ) . $block( array( 'id' => 'x"><script>' ) ), '<form' ) );
update_post_meta( $id, '_cfl_is_active', '0' ); wp_set_current_user( 0 ); check( 'switched off: visitors see nothing', trim( strip_tags( $block( array( 'id' => $id ) ) ) ) === '' ); wp_set_current_user( 1 ); update_post_meta( $id, '_cfl_is_active', '1' );

$ask = function ( int $user ) use ( $id ) { wp_set_current_user( $user ); $r = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/coco-form-lite/form' ); $r->set_query_params( array( 'context' => 'edit', 'attributes' => array( 'id' => $id ) ) ); return rest_do_request( $r ); };
check( 'visitors cannot ask for the preview', $ask( 0 )->get_status() === 401, (string) $ask( 0 )->get_status() );
defined( 'REST_REQUEST' ) || define( 'REST_REQUEST', true );
$route = $GLOBALS['wp']->query_vars['rest_route'] ?? null; $GLOBALS['wp']->query_vars['rest_route'] = '/wp/v2/pages/2'; check( 'the REST copy of a page is not a preview', ! str_contains( $block( array( 'id' => $id ) ), 'inert' ) );
$GLOBALS['wp']->query_vars['rest_route'] = '/wp/v2/block-renderer/coco-form-lite/form'; $html = (string) ( $ask( 1 )->get_data()['rendered'] ?? '' ); check( 'the editor gets a picture with its stylesheet', str_contains( $html, '<div inert>' ) && str_contains( $html, 'coco-form-modern' ), substr( $html, 0, 300 ) );
$GLOBALS['wp']->query_vars['rest_route'] = $route;
wp_delete_post( $id, true ); update_option( 'coco_form_lite_settings', $old ); Settings::flush(); done();
