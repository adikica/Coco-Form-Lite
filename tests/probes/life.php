<?php
include __DIR__ . '/lib.inc'; require_once ABSPATH . 'wp-admin/includes/plugin.php';
use CocoFormLite\SpamFolder;
check( 'updated from 1.3.5 by copying the files: version stored', get_option( 'coco_form_lite_db_version' ) === '1.4.0', (string) get_option( 'coco_form_lite_db_version' ) );
wipe(); settings( array( 'forbidden_words' => 'casino bonus' ) ); $f = form( '<input name="zip" pattern="\d{4}">' ); submit( $f, array( 'zip' => 'casino bonus' ) ); $f2 = form(); submit( $f2, msg( array( 'message' => 'casino bonus life' ) ) );
$ev = fn() => array( (bool) wp_next_scheduled( SpamFolder::CRON_DIGEST ), (bool) wp_next_scheduled( 'cfl_prune_entries' ) );
check( 'both jobs planned', $ev() === array( true, true ), json_encode( $ev() ) );
deactivate_plugins( 'coco-form-lite/coco-form-lite.php' ); check( 'deactivated: no job left, held message still there', $ev() === array( false, false ) && count( entries( 'cfl_spam' ) ) >= 1, json_encode( $ev() ) );
activate_plugin( 'coco-form-lite/coco-form-lite.php' ); check( 'activated again: both jobs planned, settings kept', $ev() === array( true, true ) && get_option( 'coco_form_lite_settings' )['forbidden_words'] === 'casino bonus' );
define( 'WP_UNINSTALL_PLUGIN', 'coco-form-lite/coco-form-lite.php' ); $un = WP_PLUGIN_DIR . '/coco-form-lite/uninstall.php'; $n = count( entries() ); ( fn() => include $un )(); check( 'uninstall without the option keeps everything', count( entries() ) === $n && $n > 0 );
wp_schedule_single_event( time() + 9999, SpamFolder::CRON_DIGEST ); settings( array( 'delete_data_on_uninstall' => '1' ) ); ( fn() => include $un )(); wp_cache_flush();
check( 'uninstall with the option: entries, held ones too, options and jobs gone', entries() === array() && get_option( 'coco_form_lite_settings' ) === false && $ev() === array( false, false ) ); done();
