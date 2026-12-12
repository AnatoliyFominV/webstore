<?php
/**
 * Template Name: About
 * Atelier philosophy, materials, and showroom contact.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<section class="ws-about">
    <div class="ws-container ws-container--narrow">
        <div class="ws-about__sheet">
            <header class="ws-about__header">
                <p class="ws-eyebrow"><?php esc_html_e('The Atelier', 'webstore-atelier'); ?></p>
                <h1 class="ws-about__title"><?php esc_html_e('Slow Garments for Everyday Ritual', 'webstore-atelier'); ?></h1>
            </header>

            <div class="ws-about__body">
                <p>
                    <?php esc_html_e('Atelier was founded around a simple conviction: clothing should feel calm against the skin, carry honest natural weight, and outlast the seasons. We cut small editions from Belgian flax linen, undyed wool, and long-staple organic cotton.', 'webstore-atelier'); ?>
                </p>
                <p>
                    <?php esc_html_e('Every pattern is drafted in-house with generous ease through the shoulder and French-seamed interiors. Rather than chasing seasonal novelty, we refine our core silhouettes year after year.', 'webstore-atelier'); ?>
                </p>
            </div>

            <div class="ws-about__pillars">
                <div>
                    <h2><?php esc_html_e('Natural Fibers', 'webstore-atelier'); ?></h2>
                    <p><?php esc_html_e('100% linen, merino wool, cashmere, and organic cotton sourced from heritage European and Japanese mills.', 'webstore-atelier'); ?></p>
                </div>
                <div>
                    <h2><?php esc_html_e('Small-Batch Craft', 'webstore-atelier'); ?></h2>
                    <p><?php esc_html_e('Produced in numbered runs of 20 to 60 pieces per colorway to avoid overproduction and preserve tailoring detail.', 'webstore-atelier'); ?></p>
                </div>
                <div>
                    <h2><?php esc_html_e('Showroom & Care', 'webstore-atelier'); ?></h2>
                    <p><?php esc_html_e('Private fittings in Moscow by appointment. Complimentary mending for any Atelier garment.', 'webstore-atelier'); ?></p>
                </div>
            </div>
        </div>
    </div>
</section>
<?php
get_footer();
