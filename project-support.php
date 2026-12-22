<?php
namespace SmartBeaverImport;
defined('ABSPATH') || exit;

const PROJECT_DONATE='https://www.paypal.biz/MPeterdamm';

function render_support_panel() {
    ?>
    <h2><?php esc_html_e('Support SmartBeaver', 'smartbeaver-import'); ?></h2>
    <div class="sb-support-intro">
        <div>
            <h3><?php esc_html_e('More time for your photos.', 'smartbeaver-import'); ?></h3>
            <p><?php esc_html_e('I have been building WordPress websites professionally for over ten years. Along the way, I have learned where everyday workflows get stuck, which steps can be simplified, and what helps images and galleries load faster. That experience is built into SmartBeaver.', 'smartbeaver-import'); ?></p>
            <p><?php esc_html_e('If SmartBeaver saves you time, a voluntary donation helps me keep improving it and make working with photos in WordPress even easier.', 'smartbeaver-import'); ?></p>
        </div>
        <img src="<?php echo esc_url(plugins_url('smartbeaver-logo.png', __FILE__)); ?>" width="96" height="96" alt="">
    </div>
    <ul class="sb-support-reasons">
        <li>
            <strong><?php esc_html_e('Improve photography tools', 'smartbeaver-import'); ?></strong>
            <span><?php esc_html_e('New features for imports, galleries, and image optimization.', 'smartbeaver-import'); ?></span>
        </li>
        <li>
            <strong><?php esc_html_e('Make everyday tasks easier', 'smartbeaver-import'); ?></strong>
            <span><?php esc_html_e('Fewer steps and clear help where you need it in the plugin.', 'smartbeaver-import'); ?></span>
        </li>
        <li>
            <strong><?php esc_html_e('Test updates carefully', 'smartbeaver-import'); ?></strong>
            <span><?php esc_html_e('Time for bug fixes and testing with new WordPress versions.', 'smartbeaver-import'); ?></span>
        </li>
    </ul>
    <div class="sb-support-actions">
        <p><?php esc_html_e('€10, €25, €100, or any amount you choose on PayPal.', 'smartbeaver-import'); ?></p>
        <div>
            <a class="button sb-support-donate" href="<?php echo esc_url(PROJECT_DONATE); ?>" target="_blank" rel="noopener noreferrer">
                <span class="dashicons dashicons-heart" aria-hidden="true"></span>
                <?php esc_html_e('Donate with PayPal', 'smartbeaver-import'); ?>
            </a>
            <a href="https://github.com/herrMartin/smartbeaver" target="_blank" rel="noopener noreferrer"><?php esc_html_e('SmartBeaver on GitHub', 'smartbeaver-import'); ?></a>
        </div>
    </div>
    <p class="sb-support-thanks"><?php esc_html_e('Supporters feed busy beavers.', 'smartbeaver-import'); ?></p>
    <?php
}
