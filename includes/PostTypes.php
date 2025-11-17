<?php
// [doc] This file is part of the refactor-pack; logic preserved.

declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

final class PostTypes {
    public function register(): void {
        add_action('init', function (): void {
            register_post_type('coco_form', [
                'label' => 'Coco Forms',
                'public' => false,
                'show_ui' => true,
                'show_in_menu' => false,
                'supports' => ['title'],
                'map_meta_cap' => true,
            ]);
            register_post_type('coco_form_entry', [
                'label' => 'Coco Form Entries',
                'public' => false,
                'show_ui' => false,
                'supports' => ['title'],
                'map_meta_cap' => true,
            ]);
        });
    }
}
