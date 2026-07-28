<?php
/**
 * SPG Template: Fixture Unremovable Buffer
 */
echo 'BEFORE';
// A buffer that refuses to pop, as zlib compression or a non-removable
// handler would produce. ob_end_flush() returns false and leaves it in place.
ob_start( null, 0, PHP_OUTPUT_HANDLER_STDFLAGS & ~PHP_OUTPUT_HANDLER_REMOVABLE );
echo 'TRAPPED';
