<?php
/**
 * SPG Template: Fixture Throws
 */
echo 'partial output that must be discarded';
throw new RuntimeException( 'fragment blew up' );
