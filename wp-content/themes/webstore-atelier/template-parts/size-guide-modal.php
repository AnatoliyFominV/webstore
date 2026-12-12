<?php
/**
 * Size Guide Modal for Product Detail Pages.
 *
 * @package Webstore_Atelier
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="ws-modal" id="ws-size-guide-modal" hidden aria-hidden="true">
    <div class="ws-modal__backdrop" data-ws-modal-close></div>
    <div class="ws-modal__panel" role="dialog" aria-modal="true" aria-labelledby="ws-size-guide-title">
        <div class="ws-modal__header">
            <h2 class="ws-modal__title" id="ws-size-guide-title"><?php esc_html_e('Size Guide', 'webstore-atelier'); ?></h2>
            <button type="button" class="ws-close-btn" aria-label="<?php esc_attr_e('Close size guide', 'webstore-atelier'); ?>" data-ws-modal-close>&times;</button>
        </div>
        <div class="ws-modal__body">
            <p class="ws-modal__intro">
                <?php esc_html_e('Our silhouettes are cut with an unhurried, relaxed drape. Measurements below are body measurements in centimeters.', 'webstore-atelier'); ?>
            </p>
            <div class="ws-table-wrap">
                <table class="ws-size-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Size', 'webstore-atelier'); ?></th>
                            <th><?php esc_html_e('RU / EU', 'webstore-atelier'); ?></th>
                            <th><?php esc_html_e('Chest (cm)', 'webstore-atelier'); ?></th>
                            <th><?php esc_html_e('Waist (cm)', 'webstore-atelier'); ?></th>
                            <th><?php esc_html_e('Hip (cm)', 'webstore-atelier'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr><td>XS</td><td>42 / 34</td><td>82–86</td><td>64–68</td><td>88–92</td></tr>
                        <tr><td>S</td><td>44 / 36</td><td>86–90</td><td>68–72</td><td>92–96</td></tr>
                        <tr><td>M</td><td>46 / 38</td><td>90–96</td><td>72–78</td><td>96–102</td></tr>
                        <tr><td>L</td><td>48–50 / 40</td><td>96–102</td><td>78–84</td><td>102–108</td></tr>
                        <tr><td>XL</td><td>52 / 42</td><td>102–108</td><td>84–90</td><td>108–114</td></tr>
                        <tr><td>ONE SIZE</td><td>42–50</td><td>82–104</td><td>64–86</td><td>88–110</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="ws-modal__footnote">
                <?php esc_html_e('Between sizes? Choose your usual size for our signature relaxed fit, or size down for a closer shoulder.', 'webstore-atelier'); ?>
            </p>
        </div>
    </div>
</div>
