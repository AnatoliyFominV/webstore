<?php
/**
 * 404 Not Found Template.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();
?>
<section class="ws-page ws-404">
    <div class="ws-container ws-container--narrow">
        <p class="ws-eyebrow">404</p>
        <h1 class="ws-page__title"><?php esc_html_e('Page Not Found', 'webstore-atelier'); ?></h1>
        <p class="ws-muted"><?php esc_html_e('The piece or page you are looking for may have moved or sold out.', 'webstore-atelier'); ?></p>
        <a class="ws-btn ws-btn--outline" href="<?php echo esc_url(ws_atelier_page_url('shop')); ?>">
            <?php esc_html_e('Return to Collection', 'webstore-atelier'); ?>
        </a>
    </div>
</section>
<?php
get_footer();
