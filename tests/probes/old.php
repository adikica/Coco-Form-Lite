<?php
include __DIR__ . '/lib.inc'; settings( array() );
$GLOBALS['passed'] = 0; $GLOBALS['failed'] = 0;
$id = form( '<label for="name">Name</label><input type="text" id="name" name="name" required><label for="email">Email</label><input type="email" id="email" name="email" required><label for="message">Message</label><textarea id="message" name="message" required></textarea>' );
echo $id;
