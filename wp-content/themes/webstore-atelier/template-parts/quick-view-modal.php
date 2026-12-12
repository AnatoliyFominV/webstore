<?php
/**
 * Quick View Modal for Shop / Homepage Product Cards.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="ws-modal ws-quick-view" id="ws-quick-view-modal" hidden aria-hidden="true">
    <div class="ws-modal__backdrop" data-ws-modal-close></div>
    <div class="ws-modal__panel ws-quick-view__panel" role="dialog" aria-modal="true" aria-labelledby="ws-qv-title">
        <button type="button" class="ws-close-btn ws-quick-view__close" aria-label="<?php esc_attr_e('Close quick view', 'webstore-atelier'); ?>" data-ws-modal-close>&times;</button>
        <div class="ws-quick-view__content" data-ws-qv-content>
            <p class="ws-muted"><?php esc_html_e('Loading piece…', 'webstore-atelier'); ?></p>
        </div>
    </div>
</div>
