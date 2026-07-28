<?php
/**
 * SPG Template: Fixture OK
 */
?>
<article data-set="<?php echo (int) $spg_set_id; ?>">
    <h1>{{spg_name}}</h1>
    <span class="city"><?php spg_the_field( 'city' ); ?></span>
    <span class="raw"><?php echo $spg_row['city']; ?></span>
    <span class="post"><?php echo $spg_post->post_title; ?></span>
</article>
