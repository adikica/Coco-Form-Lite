<?php
// includes/PostTypes.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

final class PostTypes
{
    /** Normal boot path: defer to `init`, where post types belong. */
    public function register(): void
    {
        add_action('init', [$this, 'register_now']);
    }

    /**
     * Register immediately.
     *
     * Activation hooks run after `init` has already fired, so queuing another
     * `init` callback there registers nothing — which is what the previous
     * version did before calling flush_rewrite_rules().
     */
    public function register_now(): void
    {
        register_post_type('coco_form', [
            'labels' => [
                'name'          => __('Coco Forms', 'coco-form-lite'),
                'singular_name' => __('Coco Form', 'coco-form-lite'),
                'edit_item'     => __('Edit Form', 'coco-form-lite'),
                'add_new_item'  => __('Add New Form', 'coco-form-lite'),
                'search_items'  => __('Search Forms', 'coco-form-lite'),
                'not_found'     => __('No forms found.', 'coco-form-lite'),
            ],
            'public'              => false,
            'publicly_queryable'  => false,
            'exclude_from_search' => true,
            'show_ui'             => true,
            'show_in_menu'        => false,
            'show_in_rest'        => false,
            'supports'            => ['title'],
            'map_meta_cap'        => true,
            'capability_type'     => 'post',
            'delete_with_user'    => false,
            'can_export'          => true,
        ]);

        SpamFolder::register_status();

        register_post_type('coco_form_entry', [
            'labels' => [
                'name'          => __('Coco Form Entries', 'coco-form-lite'),
                'singular_name' => __('Coco Form Entry', 'coco-form-lite'),
            ],
            'public'              => false,
            'publicly_queryable'  => false,
            'exclude_from_search' => true,
            'show_ui'             => false,
            'show_in_menu'        => false,
            // Entries hold visitor-submitted personal data: never expose them
            // over the REST API, where an authenticated low-privilege user
            // could otherwise enumerate them.
            'show_in_rest'        => false,
            'supports'            => ['title'],
            'map_meta_cap'        => true,
            'capability_type'     => 'post',
            'delete_with_user'    => false,
            'can_export'          => false,
        ]);
    }
}
