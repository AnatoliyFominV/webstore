<?php
/**
 * Product Post Type Archive Template.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

get_header();
get_template_part('template-parts/catalog-archive');
get_footer();
