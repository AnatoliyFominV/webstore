<?php
/**
 * Standard WordPress Page Template.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<section class="ws-page">
    <div class="ws-container ws-container--narrow">
        <?php while (have_posts()) : the_post(); ?>
            <article class="ws-prose">
                <h1><?php the_title(); ?></h1>
                <div><?php the_content(); ?></div>
            </article>
        <?php endwhile; ?>
    </div>
</section>
<?php
get_footer();
