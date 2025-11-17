<?php
/* Refactor-pack: structure-only; logic preserved. */
declare(strict_types=1);
/**
 * Plugin Name: Coco Form Lite
 * Description: Lightweight custom form builder with inline CSS/JS and on-demand reCAPTCHA. PHP 8.3+, shortcode [coco_form id="123"].
 * Version: 1.1.0
 * Author: Coco
 * Requires PHP: 8.3
 */

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

spl_autoload_register(static function(string $class): void {
    $ns = __NAMESPACE__ . '\\';
    if (str_starts_with($class, $ns)) {
        $rel = str_replace($ns, '', $class);
        $rel = str_replace('\\', DIRECTORY_SEPARATOR, $rel);
        $path = __DIR__ . '/includes/' . $rel . '.php';
        if (is_file($path)) require_once $path;
    }
});

const VERSION = '1.1.0';
const OPT_SETTINGS = 'coco_form_lite_settings';

function activate(): void { (new PostTypes())->register(); flush_rewrite_rules(); }
register_activation_hook(__FILE__, __NAMESPACE__.'\activate');

function deactivate(): void { flush_rewrite_rules(); }
register_deactivation_hook(__FILE__, __NAMESPACE__.'\deactivate');

add_action('plugins_loaded', static function (): void {
    (new PostTypes())->register();
    if (is_admin()) {
        (new AdminMenu())->hooks();
        (new AdminEntries())->hooks();
        (new AdminActions())->hooks();
    }
    (new Shortcode())->hooks();
    (new Submit())->hooks();
});
