<?php
// For walk.py: a small line above the title on every form.
include __DIR__ . '/lib.inc';
foreach ( get_posts( array( 'post_type' => 'coco_form', 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any' ) ) as $id ) { update_post_meta( $id, '_cfl_upper_title', 'Upper' ); update_post_meta( $id, '_cfl_upper_title_icon', 'https://example.com/i.png' ); }
echo '{}';
