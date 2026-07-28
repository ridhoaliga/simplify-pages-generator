<?php
/**
 * SPG Template: Echoes Row
 *
 * Deliberately echoes a row value, which is the documented way to use the
 * helpers - and the reason fragment output must not be trusted as template
 * source. See TwigSandboxTest.
 */
?>
<h1><?php spg_the_field( 'name' ); ?></h1>
