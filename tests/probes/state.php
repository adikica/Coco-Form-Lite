<?php
include __DIR__ . '/lib.inc';
$out = array(); foreach ( entries() as $e ) { $id = (int) $e->ID; $files = array_filter( (array) get_post_meta( $id, '_cfl_uploaded_files', true ), 'is_array' ); $out[ $id ] = array( $e->post_status, (string) get_post_meta( $id, '_cfl_sent', true ), array_map( fn( $x ) => is_file( $x['path'] ), $files ) ); }
$kept = array_filter( (array) glob( CocoFormLite\Security::upload_basedir() . '/*/*/*' ), fn( $x ) => ! str_ends_with( $x, 'index.php' ) );
echo json_encode( array( 'entries' => $out, 'files' => count( $kept ), 'mails' => array_map( fn( $m ) => array( $m['subject'], $m['attachments'] ), mails() ) ) );
