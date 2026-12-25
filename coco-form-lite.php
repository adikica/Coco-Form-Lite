<?php
declare(strict_types=1);
/**
 * Plugin Name:       Coco Form Lite
 * Plugin URI:        https://github.com/adikica/Coco-Form-Lite
 * Description:       Lightweight custom form builder with hardened spam protection, server-side validation, protected file uploads and entry management. Shortcode: [coco_form id="123"].
 * Version:           1.7.0
 * Requires at least: 6.2
 * Requires PHP:      8.3
 * Author:            Adi Kica
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       coco-form-lite
 * Domain Path:       /languages
 */

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

const VERSION = '1.7.0';
const OPT_SETTINGS = 'coco_form_lite_settings';
const OPT_DB_VER   = 'coco_form_lite_db_version';

spl_autoload_register(static function (string $class): void {
    $ns = __NAMESPACE__ . '\\';
    if (!str_starts_with($class, $ns)) {
        return;
    }
    $relative = str_replace([$ns, '\\'], ['', DIRECTORY_SEPARATOR], $class);
    $path     = __DIR__ . '/includes/' . $relative . '.php';
    if (is_file($path)) {
        require_once $path;
    }
});

/* ============================================================
 *   LIFECYCLE
 * ============================================================ */

/**
 * Activation.
 *
 * PostTypes::register() only queues an `init` callback, and `init` has already
 * fired by the time an activation hook runs — so the previous version flushed
 * rewrite rules before the post types existed. Both CPTs are private and carry
 * no rewrite rules, so the flush was pointless; what activation actually needs
 * to do is lay down the upload guards and schedule the cleanup job.
 */
function activate(): void
{
    (new PostTypes())->register_now();

    Security::harden_upload_dir();
    SpamFolder::queue_digest(); // plans the daily cleanup too; deactivating removed both

    // A fresh install starts with the recommended spam phrases. A site that already ran this plugin is never touched
    // (an update must not start rejecting messages on its own): fresh means BOTH the settings and the version record
    // are absent (a returning install has the version record even when it never saved its settings). Its owner can
    // tick «Add the recommended spam phrases» in Settings.
    if (get_option(OPT_SETTINGS, null) === null && get_option(OPT_DB_VER, null) === null) {
        add_option(OPT_SETTINGS, ['forbidden_words' => implode("\n", Settings::recommended_forbidden_words()), 'forbidden_whole_words' => '1', 'form_styles' => 'modern', 'inline_errors' => '1']);
        Settings::flush(); // a Settings::all() read earlier in this request must not keep the empty default
    }

    update_option(OPT_DB_VER, VERSION);
}
register_activation_hook(__FILE__, __NAMESPACE__ . '\activate');

function deactivate(): void
{
    Retention::unschedule();
    wp_unschedule_hook(SpamFolder::CRON_DIGEST);
    wp_unschedule_hook(AiCheck::CRON);
    wp_unschedule_hook(AiCheck::CRON_MAIL);
}
register_deactivation_hook(__FILE__, __NAMESPACE__ . '\deactivate');

/* ============================================================
 *   BOOT
 * ============================================================ */

add_action('plugins_loaded', static function (): void {
    load_plugin_textdomain('coco-form-lite', false, dirname(plugin_basename(__FILE__)) . '/languages');

    (new PostTypes())->register();
    (new Shortcode())->hooks();
    (new Block())->hooks();
    $submit = new Submit();
    $submit->hooks();
    (new FallbackPost())->hooks($submit); // the same submission without AJAX, when admin-ajax.php is blocked
    (new Uploads())->hooks();
    (new Retention())->hooks();
    (new SpamFolder())->hooks();
    Language::hooks();
    AiCheck::hooks();
    (new FormEditor())->hooks(); // its preview is a front end page
    (new SettingsPage())->hooks(); // so is its sample form

    if (is_admin()) {
        (new AdminMenu())->hooks();
        (new AdminEntries())->hooks();
        (new SpamTools())->hooks();
        (new Suggestions())->hooks();
        (new MailEditor())->hooks();
    }
});

/**
 * Repair guard files and the cron schedule after an update that changed either,
 * without waiting for the admin to re-save the settings screen.
 */
add_action('admin_init', static function (): void {
    if (get_option(OPT_DB_VER) === VERSION) {
        return;
    }

    Security::harden_upload_dir();
    Retention::reschedule();

    update_option(OPT_DB_VER, VERSION);
});

/** Settings link on the Plugins screen. */
add_filter('plugin_action_links_' . plugin_basename(__FILE__), static function (array $links): array {
    array_unshift($links, sprintf(
        '<a href="%s">%s</a>',
        esc_url(admin_url('admin.php?page=coco-form-lite-settings')),
        esc_html__('Settings', 'coco-form-lite')
    ));
    return $links;
});
