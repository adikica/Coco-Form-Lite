<?php
// [doc] This file is part of the refactor-pack; logic preserved.

declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

final class AdminActions {
    public function hooks(): void {
        add_action('admin_post_cfl_duplicate_form', [$this,'duplicate_form']);
    }
    public function duplicate_form(): void {
        if (!current_user_can('manage_options')) wp_die('Forbidden');
        $form_id = (int)($_GET['form_id'] ?? 0);
        check_admin_referer('cfl_duplicate_'.$form_id);
        if ($form_id <= 0 || get_post_type($form_id) !== 'coco_form') wp_die('Invalid form');

        $src = get_post($form_id);
        $new_id = wp_insert_post(['post_type'=>'coco_form','post_status'=>'draft','post_title'=>$src->post_title.' (Copy)'], true);
        if (is_wp_error($new_id)) wp_die('Could not duplicate');

        $keys = ['_cfl_email_to','_cfl_email_subject','_cfl_email_from','_cfl_html_title','_cfl_html_subtitle','_cfl_wrapper_class','_cfl_additional_headers','_cfl_redirect_to','_cfl_is_active','_cfl_form_html','_cfl_success_message','_cfl_button_label'];
        foreach ($keys as $k) update_post_meta($new_id,$k,get_post_meta($form_id,$k,true));

        wp_safe_redirect(get_edit_post_link($new_id,'')); exit;
    }
}
