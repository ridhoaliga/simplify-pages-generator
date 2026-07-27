<?php
/**
 * SPG Elementor Template Wrapper
 *
 * This file ensures that the_content() is called, allowing Elementor to initialize correctly
 * when editing a template page that might use a theme template without this function.
 *
 * @package Simplify_Pages_Generator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

while ( have_posts() ) : the_post();
	the_content();
endwhile;
