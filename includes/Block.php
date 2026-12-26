<?php
// includes/Block.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

/**
 * The block «Coco Form» for the page editor: the shortcode with a list to choose from and the form to look at.
 * It stores the form's number, never its name, so a renamed form stays on its pages.
 */
final class Block
{
    private const NAME = 'coco-form-lite/form';

    public function hooks(): void
    {
        add_action('init', [$this, 'register']);
        add_action('enqueue_block_editor_assets', [$this, 'editor_data']);
    }

    public function register(): void
    {
        $file = 'assets/js/block.js';
        wp_register_script(
            'cfl-block',
            plugin_dir_url(__DIR__) . $file,
            ['wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render'],
            (string) filemtime(plugin_dir_path(__DIR__) . $file),
            true
        );
        register_block_type(self::NAME, [
            'api_version'           => 3,
            'title'                 => 'Coco Form',
            'description'           => __('A form you made with Coco Form Lite, in the page or as a pop-up.', 'coco-form-lite'),
            'category'              => 'widgets',
            'icon'                  => 'feedback',
            'keywords'              => ['form', 'contact', 'email'],
            'attributes'            => [
                'id'      => ['type' => 'integer', 'default' => 0],
                'display' => ['type' => 'string', 'default' => ''],
                'button'  => ['type' => 'string', 'default' => ''],
            ],
            'supports'              => ['html' => false, 'className' => false, 'customClassName' => false],
            'editor_script_handles' => ['cfl-block'],
            'render_callback'       => [$this, 'render'],
        ]);
    }

    /** @param array<string,mixed> $attributes */
    public function render(array $attributes): string
    {
        $html = (new Shortcode())->render([
            'id'      => (string) ($attributes['id'] ?? ''),
            'display' => (string) ($attributes['display'] ?? ''),
            'button'  => (string) ($attributes['button'] ?? ''),
        ]);

        // In the editor the form is a picture: a click selects the block and sends nothing. The page around it was
        // built without the form's stylesheets, so they come along.
        return self::is_editor_preview() ? Shortcode::print_enqueued_styles() . '<div inert>' . $html . '</div>' : $html;
    }

    /** The editor asks for a block's look at this address. The REST API's own copy of a post is not a preview. */
    private static function is_editor_preview(): bool
    {
        return defined('REST_REQUEST') && REST_REQUEST
            && str_contains((string) ($GLOBALS['wp']->query_vars['rest_route'] ?? ''), '/block-renderer/' . self::NAME);
    }

    public function editor_data(): void
    {
        $forms = [];
        foreach (get_posts(['post_type' => 'coco_form', 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'title', 'order' => 'ASC']) as $form) {
            $name = $form->post_title !== '' ? $form->post_title : __('(no title)', 'coco-form-lite');
            if (get_post_meta($form->ID, '_cfl_is_active', true) !== '1') {
                /* translators: %s: name of a form */
                $name = sprintf(__('%s (switched off)', 'coco-form-lite'), $name);
            }
            $forms[] = ['value' => $form->ID, 'label' => $name];
        }

        wp_localize_script('cfl-block', 'cflBlock', [
            'name'  => self::NAME,
            'forms' => $forms,
            'edit'  => admin_url('post.php?action=edit&post='),
            'new'   => admin_url('post-new.php?post_type=coco_form'),
            'text'  => [
                'form'    => __('Form', 'coco-form-lite'),
                'choose'  => __('Choose a form…', 'coco-form-lite'),
                'none'    => __('There is no form yet.', 'coco-form-lite'),
                'add'     => __('Make a form', 'coco-form-lite'),
                'change'  => __('Edit this form', 'coco-form-lite'),
                /* translators: %s: number of a form */
                'gone'    => __('Form %s (not found)', 'coco-form-lite'),
                'display' => __('How visitors see it', 'coco-form-lite'),
                'own'     => __('As set in the form', 'coco-form-lite'),
                'page'    => __('In the page', 'coco-form-lite'),
                'popup'   => __('Pop-up with a button', 'coco-form-lite'),
                'button'  => __('Text on the button that opens it', 'coco-form-lite'),
                'same'    => __('Empty: the text set in the form.', 'coco-form-lite'),
            ],
        ]);
    }
}
