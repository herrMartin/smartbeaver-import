<?php
namespace SmartBeaverImport;

defined('ABSPATH') || exit;

/**
 * Recommend at most two uploads when Linux exposes a measurable CPU and memory
 * budget for this PHP process. Hosting without these signals stays sequential.
 */
function automatic_parallelism() {
    if (PHP_OS_FAMILY !== 'Linux' || !in_array(PHP_SAPI, ['fpm-fcgi', 'cgi-fcgi', 'litespeed', 'apache2handler'], true)) {
        return 1;
    }

    $php_limit = wp_convert_hr_to_bytes(ini_get('memory_limit'));
    $image_limit = wp_convert_hr_to_bytes(WP_MAX_MEMORY_LIMIT);
    if ($php_limit <= 0 || $image_limit <= 0) {
        return 1;
    }

    $membership = @file_get_contents('/proc/self/cgroup', false, null, 0, 8192);
    $meminfo = @file_get_contents('/proc/meminfo', false, null, 0, 2048);
    $status = @file_get_contents('/proc/self/status', false, null, 0, 8192);
    if (!$membership || !preg_match('~^0::(/[a-zA-Z0-9_./:@-]*)$~m', $membership, $group) ||
        !$meminfo || !preg_match('/^MemAvailable:\s+(\d+) kB$/m', $meminfo, $available) ||
        !$status || !preg_match('/^Cpus_allowed_list:\h*(\d+)([-,])/m', $status)) {
        return 1;
    }

    $root = '/sys/fs/cgroup';
    $path = realpath($root . $group[1]);
    if ($path === false || ($path !== $root && !str_starts_with($path, $root . '/')) ||
        !is_file($root . '/cgroup.controllers')) {
        return 1;
    }

    $memory_headroom = (int) $available[1] * 1024;
    $cpu_budget = INF;
    $has_memory_group = false;
    for ($dir = $path; ; $dir = dirname($dir)) {
        $cpu = @file_get_contents($dir . '/cpu.max', false, null, 0, 128);
        if ($cpu && preg_match('/^(\d+)\s+([1-9]\d*)$/', trim($cpu), $quota)) {
            $cpu_budget = min($cpu_budget, (int) $quota[1] / (int) $quota[2]);
        }

        $max = @file_get_contents($dir . '/memory.max', false, null, 0, 128);
        $high = @file_get_contents($dir . '/memory.high', false, null, 0, 128);
        $used = @file_get_contents($dir . '/memory.current', false, null, 0, 128);
        foreach ([$max, $high] as $limit) {
            if ($limit !== false && ctype_digit(trim($limit))) {
                if ($used === false || !ctype_digit(trim($used))) {
                    return 1;
                }
                $has_memory_group = true;
                $memory_headroom = min($memory_headroom, (int) trim($limit) - (int) trim($used));
            }
        }

        if ($dir === $root) {
            break;
        }
    }

    // Budget one reserve per potential import and leave one more for other requests.
    $reserve = max(256 * MB_IN_BYTES, $php_limit, $image_limit);
    return $has_memory_group && is_finite($cpu_budget) && $cpu_budget >= 2 && $memory_headroom >= 3 * $reserve ? 2 : 1;
}
