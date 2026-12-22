<?php
/**
 * Plugin Name: SmartBeaver Import
 * Description: Import photos into the Media Library as color-managed WebP files.
 * Version: 1.4.1
 * Requires at least: 6.6
 * Requires PHP: 8.0
 * Text Domain: smartbeaver-import
 * Domain Path: /languages
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 *
 * @license GPL-2.0-or-later
 */

namespace SmartBeaverImport;

defined('ABSPATH') || exit;

require_once __DIR__ . '/color.php';
require_once __DIR__ . '/parallel.php';
require_once __DIR__ . '/project-support.php';

const SLUG = 'smartbeaver-import';
const AJAX = 'smartbeaver_import';
const DEFAULT_HEIGHT = 2880;
const DEFAULT_QUALITY = 80;
const DEFAULT_EFFORT = 3;
const HEIGHTS = [1080, 1440, 1920, 2880];
const QUALITIES = [75, 80, 85, 90, 92];

add_action('init', static function () {
    load_plugin_textdomain('smartbeaver-import', false, dirname(plugin_basename(__FILE__)) . '/languages');
});

add_action('admin_menu', static function () {
    $screen = add_menu_page(
        __('SmartBeaver Import', 'smartbeaver-import'),
        __('SmartBeaver Import', 'smartbeaver-import'),
        'upload_files',
        SLUG,
        __NAMESPACE__ . '\render_page',
        'dashicons-upload',
        7
    );
    add_action('admin_enqueue_scripts', static function ($hook) use ($screen) {
        if ($hook !== $screen) {
            return;
        }
        wp_enqueue_style(SLUG, plugins_url('import.css', __FILE__), ['dashicons'], '1.4.1');
        if (show_support()) {
            return;
        }
        wp_enqueue_script(SLUG, plugins_url('import-progress.js', __FILE__), [], '1.4.1', true);
        wp_localize_script(SLUG, 'smartBeaverImport', [
            'url' => admin_url('admin-ajax.php'),
            'action' => AJAX,
            'nonce' => wp_create_nonce(AJAX),
            'queued' => __('Queued', 'smartbeaver-import'),
            'uploading' => __('Uploading…', 'smartbeaver-import'),
            'uploadPercent' => __('Uploading… %d%%', 'smartbeaver-import'),
            'processing' => __('Upload complete. Server is processing the image…', 'smartbeaver-import'),
            /* translators: %s: elapsed time in minutes and seconds. */
            'processingTime' => __('%s since upload finished', 'smartbeaver-import'),
            'failed' => __('Import could not be confirmed. Check the Media Library before retrying.', 'smartbeaver-import'),
            'progress' => __('%1$d of %2$d processed', 'smartbeaver-import'),
            'autoParallel' => __('Auto: %d at a time', 'smartbeaver-import'),
        ]);
    });
});

function import_admin_url() {
    return add_query_arg('page', SLUG, admin_url('admin.php'));
}

add_action('admin_init', static function () {
    global $pagenow;
    // Keep bookmarks to the former Media submenu working.
    if ($pagenow !== 'upload.php' || ($_GET['page'] ?? '') !== SLUG || !current_user_can('upload_files')) {
        return;
    }
    $url = import_admin_url();
    wp_safe_redirect(show_support() ? add_query_arg('view', 'support', $url) : $url);
    exit;
});

function show_support() {
    // This query parameter only selects the displayed tab.
    return isset($_GET['view']) && $_GET['view'] === 'support';
}

function render_page() {
    if (!current_user_can('upload_files')) {
        return;
    }
    $support = show_support();
    $import_url = import_admin_url();
    ?>
    <div class="wrap fwi">
        <h1 class="fwi-brand">
            <img src="<?php echo esc_url(plugins_url('smartbeaver-logo.png', __FILE__)); ?>" width="48" height="48" alt="">
            <?php esc_html_e('SmartBeaver Import', 'smartbeaver-import'); ?>
        </h1>
        <nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('SmartBeaver Import', 'smartbeaver-import'); ?>">
            <a class="nav-tab<?php echo $support ? '' : ' nav-tab-active'; ?>"
               href="<?php echo esc_url($import_url); ?>" <?php echo $support ? '' : 'aria-current="page"'; ?>>
                <?php esc_html_e('Import images', 'smartbeaver-import'); ?>
            </a>
            <a class="nav-tab<?php echo $support ? ' nav-tab-active' : ''; ?>"
               href="<?php echo esc_url(add_query_arg('view', 'support', $import_url)); ?>" <?php echo $support ? 'aria-current="page"' : ''; ?>>
                <?php esc_html_e('Support SmartBeaver', 'smartbeaver-import'); ?>
            </a>
        </nav>
        <?php if ($support) : ?>
            <section class="fwi-support">
                <?php render_support_panel(); ?>
            </section>
        <?php else : ?>
            <?php render_import(); ?>
        <?php endif; ?>
    </div>
    <?php
}

function render_import() {
    $color_managed = supports_color_conversion();
    ?>
        <p><?php esc_html_e('Import images into the WordPress Media Library. JPEG and PNG are converted to WebP when their colors can be handled safely.', 'smartbeaver-import'); ?></p>
        <form id="fwi-form">
            <fieldset>
                <legend><?php esc_html_e('Import settings', 'smartbeaver-import'); ?></legend>
                <div class="fwi-settings">
                    <?php
                    render_slider('height', __('Maximum WebP height (px)', 'smartbeaver-import'), HEIGHTS, DEFAULT_HEIGHT, ' px');
                    render_slider('quality', __('WebP quality', 'smartbeaver-import'), QUALITIES, DEFAULT_QUALITY);
                    ?>
                    <label>
                        <?php esc_html_e('Encoding effort (Imagick)', 'smartbeaver-import'); ?>
                        <select name="effort" aria-describedby="fwi-effort-help" <?php disabled(!$color_managed); ?>>
                            <option value="0"><?php esc_html_e('Fast', 'smartbeaver-import'); ?></option>
                            <option value="3" selected><?php esc_html_e('Balanced', 'smartbeaver-import'); ?></option>
                            <option value="6"><?php esc_html_e('Higher compression effort', 'smartbeaver-import'); ?></option>
                        </select>
                        <span class="description" id="fwi-effort-help"><?php esc_html_e('File size also depends on pixel dimensions, image detail, and transparency. Higher encoding effort takes longer and can make the file smaller at the same quality.', 'smartbeaver-import'); ?></span>
                    </label>
                    <label>
                        <?php esc_html_e('Parallel uploads', 'smartbeaver-import'); ?>
                        <select name="parallel" aria-describedby="fwi-parallel-help">
                            <?php // Older cached scripts can use the numeric fallback and start one upload. ?>
                            <option value="1" data-auto><?php esc_html_e('Auto', 'smartbeaver-import'); ?></option>
                            <option value="1">1</option>
                            <option value="2">2</option>
                            <option value="3">3</option>
                        </select>
                        <span class="description" id="fwi-parallel-help"><?php esc_html_e('Auto starts with one upload and uses two only when the server reports sufficient CPU and memory. You can also choose a fixed number.', 'smartbeaver-import'); ?></span>
                    </label>
                </div>
            </fieldset>
            <div class="fwi-drop" id="fwi-drop">
                <label for="fwi-files"><?php esc_html_e('Drop images here or choose files', 'smartbeaver-import'); ?></label>
                <input id="fwi-files" type="file" aria-describedby="fwi-autostart" multiple accept=".jpg,.jpeg,.jpe,.png,.webp,.gif,.avif,image/jpeg,image/png,image/webp,image/gif,image/avif">
                <p class="description" id="fwi-autostart"><?php esc_html_e('Import starts as soon as you choose or drop images.', 'smartbeaver-import'); ?></p>
                <p class="description">
                    <?php
                    printf(
                        /* translators: %s: maximum upload file size. */
                        esc_html__('Maximum file size: %s per image.', 'smartbeaver-import'),
                        esc_html(size_format(wp_max_upload_size()))
                    );
                    ?>
                </p>
            </div>
            <noscript><p><?php esc_html_e('This importer requires JavaScript.', 'smartbeaver-import'); ?></p></noscript>
        </form>
        <p id="fwi-progress" role="status"></p>
        <ul id="fwi-results"></ul>
        <p><a href="<?php echo esc_url(admin_url('upload.php')); ?>"><?php esc_html_e('Open Media Library', 'smartbeaver-import'); ?></a></p>
        <aside class="fwi-color-info" aria-labelledby="fwi-color-heading">
            <h2 id="fwi-color-heading"><?php esc_html_e('Color profiles on import', 'smartbeaver-import'); ?></h2>
            <p><?php esc_html_e('With Imagick, the importer detects supported embedded ICC profiles in JPEG and PNG, converts the colors to sRGB, and embeds the sRGB profile in the WebP file. This also applies to CMYK JPEGs with a usable profile.', 'smartbeaver-import'); ?></p>
            <p><?php esc_html_e('With GD, a JPEG can be imported as WebP with its original RGB profile. If the colors cannot be handled safely, the image is saved in its source format.', 'smartbeaver-import'); ?></p>
            <p class="fwi-color-status">
                <?php
                if ($color_managed) {
                    esc_html_e('Available on this server: Imagick with WebP.', 'smartbeaver-import');
                } elseif (function_exists('imagewebp')) {
                    esc_html_e('Available on this server: GD with WebP.', 'smartbeaver-import');
                } else {
                    esc_html_e('This server has no supported WebP encoder. Images are imported in their source formats.', 'smartbeaver-import');
                }
                ?>
            </p>
        </aside>
    <?php
}

function render_slider($name, $label, $presets, $default, $unit = '') {
    $id = 'fwi-' . $name;
    ?>
    <div class="fwi-slider">
        <label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
        <span class="fwi-slider-value" aria-hidden="true"><?php echo esc_html($default . $unit); ?></span>
        <input id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" type="range"
               min="0" max="<?php echo esc_attr(count($presets) - 1); ?>" step="1"
               value="<?php echo esc_attr(array_search($default, $presets, true)); ?>"
               data-presets="<?php echo esc_attr(implode(',', $presets)); ?>" data-unit="<?php echo esc_attr($unit); ?>"
               aria-valuetext="<?php echo esc_attr($default . $unit); ?>">
        <div class="fwi-slider-ticks" aria-hidden="true">
            <?php foreach ($presets as $preset) : ?>
                <span><?php echo esc_html($preset); ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

add_action('wp_ajax_' . AJAX, __NAMESPACE__ . '\ajax_import');

function posted_int($name, $default, $min, $max) {
    $value = isset($_POST[$name]) && is_string($_POST[$name]) ? wp_unslash($_POST[$name]) : '';
    $value = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    return $value === false ? $default : $value;
}

function ajax_import() {
    if (!current_user_can('upload_files') || !check_ajax_referer(AJAX, 'nonce', false)) {
        wp_send_json_error(['message' => __('You are not authorized to import images. Reload the page and sign in again.', 'smartbeaver-import')], 403);
    }
    if (!isset($_FILES['image']['name'], $_FILES['image']['tmp_name']) ||
        !is_string($_FILES['image']['name']) || !is_string($_FILES['image']['tmp_name'])) {
        wp_send_json_error(['message' => __('Choose an image to upload.', 'smartbeaver-import')], 400);
    }
    $result = import_image(
        HEIGHTS[posted_int('height', array_search(DEFAULT_HEIGHT, HEIGHTS, true), 0, count(HEIGHTS) - 1)],
        QUALITIES[posted_int('quality', array_search(DEFAULT_QUALITY, QUALITIES, true), 0, count(QUALITIES) - 1)],
        posted_int('effort', DEFAULT_EFFORT, 0, 6)
    );
    if (is_wp_error($result)) {
        wp_send_json_error(['message' => wp_strip_all_tags($result->get_error_message())], 400);
    }
    if (isset($_POST['auto_parallel']) && $_POST['auto_parallel'] === '1') {
        $result['parallel'] = automatic_parallelism();
    }
    wp_send_json_success($result);
}

function import_image($height, $quality, $effort) {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    $mimes = get_allowed_mime_types();
    $webp_allowed = in_array('image/webp', $mimes, true);
    $mimes = array_intersect($mimes, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif']);
    if (!$mimes) {
        return new \WP_Error('no_image_mimes', __('This site does not allow any of the supported image formats.', 'smartbeaver-import'));
    }

    $upload_path = '';
    $webp_path = '';
    $input_size = (int) ($_FILES['image']['size'] ?? 0);
    $protect_profile = false;
    $keep_full_size = false;
    $note = __('Imported in source format.', 'smartbeaver-import');
    $prepare = static function ($upload, $context) use ($height, $quality, $effort, $webp_allowed, &$upload_path, &$webp_path, &$protect_profile, &$keep_full_size, &$note) {
        if ($context !== 'upload' || $upload_path !== '') {
            return $upload;
        }
        $upload_path = $upload['file'];
        if ($upload['type'] === 'image/webp') {
            $keep_full_size = true;
            return $upload;
        }
        if (!in_array($upload['type'], ['image/jpeg', 'image/png'], true)) {
            return $upload;
        }

        // If color inspection fails, keep the full-size source and avoid derivatives that might alter its colors.
        $protect_profile = true;
        try {
            $is_png = $upload['type'] === 'image/png';
            $png = $is_png ? png_characteristics($upload_path) : ['animated' => false, 'icc' => false, 'other_color' => false];
            $icc = $is_png ? '' : jpeg_icc($upload_path);
            $size = wp_getimagesize($upload_path);
            if (!$size || $size['mime'] !== $upload['type']) {
                throw new \RuntimeException('image');
            }
            $cmyk = ($size['channels'] ?? 0) === 4;
            $protect_profile = $icc !== '' || $cmyk || $png['icc'] || $png['other_color'] || $png['animated'];
            if ($png['animated']) {
                $note = __('Animated PNG imported in source format.', 'smartbeaver-import');
                return $upload;
            }
            if ($png['other_color'] || ($cmyk && $icc === '')) {
                throw new \RuntimeException('color_profile');
            }
            if (!$webp_allowed) {
                $note = __('WebP uploads are disabled on this site. Imported in source format.', 'smartbeaver-import');
                return $upload;
            }

            $result = encode_webp($upload_path, $upload['type'], $icc, $cmyk, $png['icc'], $quality, $height, $effort);
            try {
                $webp_path = store_webp($result['path'], $upload_path);
            } finally {
                wp_delete_file($result['path']);
            }
            $protect_profile = $result['color'] === 'preserved';
            $notes = [
                'srgb' => __('Imported as WebP. ICC profile converted to sRGB.', 'smartbeaver-import'),
                'preserved' => __('Imported as WebP. Embedded RGB profile retained. Previews were skipped to preserve the profile.', 'smartbeaver-import'),
                'untagged' => __('Imported as WebP.', 'smartbeaver-import'),
            ];
            $note = $notes[$result['color']];
            $upload['file'] = $webp_path;
            $upload['url'] = substr($upload['url'], 0, strrpos($upload['url'], '/') + 1) . rawurlencode(basename($webp_path));
            $upload['type'] = 'image/webp';
        } catch (\Throwable $error) {
            if ($protect_profile) {
                $note = __('Imported in source format. Color or profile could not be converted safely. Previews were skipped.', 'smartbeaver-import');
            } else {
                $note = __('WebP encoding unavailable for this image. Imported in source format.', 'smartbeaver-import');
            }
        }
        return $upload;
    };
    $limit = static function ($threshold, $size, $file) use (&$upload_path, &$webp_path, &$protect_profile, &$keep_full_size) {
        if (($webp_path !== '' && $file === $webp_path) || (($protect_profile || $keep_full_size) && $file === $upload_path)) {
            return false;
        }
        return $threshold;
    };
    $sizes = static function ($sizes, $metadata, $id) use (&$protect_profile, &$upload_path, &$webp_path) {
        $path = get_attached_file($id, true);
        return $protect_profile && ($path === $upload_path || $path === $webp_path) ? [] : $sizes;
    };

    add_filter('wp_handle_upload', $prepare, 10, 2);
    add_filter('big_image_size_threshold', $limit, 10, 3);
    add_filter('intermediate_image_sizes_advanced', $sizes, 10, 3);
    try {
        $id = media_handle_upload('image', 0, [], ['test_form' => false, 'mimes' => $mimes]);
    } finally {
        remove_filter('wp_handle_upload', $prepare, 10);
        remove_filter('big_image_size_threshold', $limit, 10);
        remove_filter('intermediate_image_sizes_advanced', $sizes, 10);
    }

    if (is_wp_error($id) || !$id) {
        foreach (array_filter([$upload_path, $webp_path]) as $path) {
            wp_delete_file($path);
        }
        return is_wp_error($id) ? $id : new \WP_Error('attachment', __('Could not create a Media Library entry.', 'smartbeaver-import'));
    }

    $metadata = wp_get_attachment_metadata($id);
    if ($webp_path !== '') {
        if (!empty($metadata['width']) && !empty($metadata['height']) && get_post_mime_type($id) === 'image/webp') {
            wp_delete_file($upload_path);
        } else {
            $note = __('Imported. The source file was kept because image metadata could not be generated.', 'smartbeaver-import');
        }
    }

    $output_path = get_attached_file($id, true);
    $output_size = ($output_path ? wp_filesize($output_path) : 0) ?: (int) ($metadata['filesize'] ?? 0);
    return [
        'note' => $note,
        'sizes' => describe_sizes($input_size, $output_size),
        'url' => get_edit_post_link($id, 'raw') ?: admin_url('upload.php'),
    ];
}

function describe_sizes($input, $output) {
    $unknown = __('unavailable', 'smartbeaver-import');
    $input_label = $input > 0 ? size_format($input, 2) : $unknown;
    $output_label = $output > 0 ? size_format($output, 2) : $unknown;
    $change = __('Change unavailable', 'smartbeaver-import');

    if ($input > 0 && $output > 0) {
        $percent = abs($input - $output) * 100 / $input;
        $number = $percent < 0.1 ? '< ' . number_format_i18n(0.1, 1) : number_format_i18n($percent, 1);
        if ($output < $input) {
            /* translators: %s: percentage. */
            $change = sprintf(__('%s%% smaller', 'smartbeaver-import'), $number);
        } elseif ($output > $input) {
            /* translators: %s: percentage. */
            $change = sprintf(__('%s%% larger', 'smartbeaver-import'), $number);
        } else {
            $change = __('0% change', 'smartbeaver-import');
        }
    }

    return sprintf(
        /* translators: 1: original file size; 2: result file size; 3: percentage change. */
        __('Input: %1$s · Result: %2$s · %3$s', 'smartbeaver-import'),
        $input_label,
        $output_label,
        $change
    );
}

function store_webp($encoded, $source) {
    $directory = dirname($source);
    $filename = wp_unique_filename($directory, pathinfo($source, PATHINFO_FILENAME) . '.webp');
    $path = $directory . '/' . $filename;
    $input = fopen($encoded, 'rb');
    if (!$input) {
        throw new \RuntimeException('read');
    }

    try {
        // Exclusive creation protects another import using the same name.
        $output = @fopen($path, 'xb');
        if (!$output) {
            throw new \RuntimeException('write');
        }
        try {
            $copied = stream_copy_to_stream($input, $output);
        } finally {
            fclose($output);
        }
        if (!$copied || $copied !== filesize($encoded)) {
            wp_delete_file($path);
            throw new \RuntimeException('write');
        }
        $permissions = fileperms($source);
        if ($permissions !== false) {
            chmod($path, $permissions & 0666);
        }
    } finally {
        fclose($input);
    }
    return $path;
}
