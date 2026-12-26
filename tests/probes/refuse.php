<?php
include __DIR__ . '/lib.inc';
update_option( 'probe_refuse', (string) ( $_GET['key'] ?? '' ) ); echo '{}';
