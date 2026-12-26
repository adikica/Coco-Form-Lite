<?php
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$r = activate_plugin( 'coco-form-lite/coco-form-lite.php' ); echo is_wp_error( $r ) ? $r->get_error_message() : 'active ' . get_option( 'coco_form_lite_db_version' ), "\n";
