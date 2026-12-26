<?php
/**
 * Uninstall routine.
 *
 * Deliberately conservative: WordPress runs this on plugin *delete*, which is
 * one misclick away from "deactivate". Nothing is removed unless the admin
 * explicitly ticked "Delete everything on uninstall" in the settings, so an
 * accidental delete-and-reinstall keeps every form and entry intact.
 *
 * @package CocoFormLite
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

$cfl_settings = get_option('coco_form_lite_settings', []);

if (!is_array($cfl_settings) || ($cfl_settings['delete_data_on_uninstall'] ?? '0') !== '1') {
    return;
}

global $wpdb;

// --- Uploaded files -----------------------------------------------------
$cfl_uploads = wp_upload_dir();
$cfl_dir     = trailingslashit($cfl_uploads['basedir']) . 'coco-forms';

if (is_dir($cfl_dir)) {
    $cfl_items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($cfl_dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($cfl_items as $cfl_item) {
        $cfl_item->isDir() ? @rmdir($cfl_item->getPathname()) : @unlink($cfl_item->getPathname());
    }
    @rmdir($cfl_dir);
}

// --- Posts + meta -------------------------------------------------------
// Batched so a site with a large entry table does not exhaust memory or the
// PHP time limit mid-delete.
foreach (['coco_form_entry', 'coco_form'] as $cfl_type) {
    do {
        $cfl_ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 500",
                $cfl_type
            )
        );

        foreach ($cfl_ids as $cfl_id) {
            wp_delete_post((int) $cfl_id, true);
        }
    } while (!empty($cfl_ids));
}

// --- Options, transients, cron -----------------------------------------
delete_option('coco_form_lite_settings');
delete_option('coco_form_lite_texts');
delete_option('coco_form_lite_db_version');
delete_option('coco_form_lite_ai_state');
delete_option('coco_form_lite_ai_count');
delete_option('coco_form_lite_replies');

wp_unschedule_hook('cfl_prune_entries');
wp_unschedule_hook('cfl_spam_digest');
wp_unschedule_hook('cfl_ai_retest');
wp_unschedule_hook('cfl_ai_mail');

// Transients are cheap to leave behind but tidy to remove; object-cache-backed
// installs have no rows here, which is fine — those expire on their own.
$wpdb->query(
    "DELETE FROM {$wpdb->options}
      WHERE option_name LIKE '\_transient\_cfl\_%'
         OR option_name LIKE '\_transient\_timeout\_cfl\_%'"
);
