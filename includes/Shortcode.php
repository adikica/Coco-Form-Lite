<?php
// includes/Shortcode.php
declare(strict_types=1);

namespace CocoFormLite;

if (!defined('ABSPATH')) { exit; }

final class Shortcode {
    private static bool $assets_enqueued = false;
    private static array $forms_on_page = [];

    public function hooks(): void { 
        add_shortcode('coco_form', [$this, 'render']);
        
        // Enqueue shared assets in footer after all shortcodes render
        add_action('wp_footer', [$this, 'enqueue_shared_assets'], 5);
    }

 // includes/Shortcode.php

public function render(array $atts, ?string $content = null): string {
    $atts = shortcode_atts(['id' => ''], $atts, 'coco_form');
    $id = (int) $atts['id'];
    
    if ($id <= 0) {
        return '<!-- coco_form: missing id -->';
    }

    // Cache form data
    $cache_key = 'cfl_form_' . $id . '_v' . \CocoFormLite\VERSION;
    $form_data = get_transient($cache_key);

    if ($form_data === false) {
        $post = get_post($id);
        if (!$post || $post->post_type !== 'coco_form') {
            return '<!-- coco_form: invalid id -->';
        }

        $active = get_post_meta($id, '_cfl_is_active', true) === '1';
        if (!$active) {
            return '<!-- coco_form: inactive -->';
        }

        $form_data = [
            'upper_title' => (string) get_post_meta($id, '_cfl_upper_title', true),
            'upper_title_icon' => (string) get_post_meta($id, '_cfl_upper_title_icon', true),
            'title' => (string) get_post_meta($id, '_cfl_html_title', true),
            'subtitle' => (string) get_post_meta($id, '_cfl_html_subtitle', true),
            'wrapper' => (string) get_post_meta($id, '_cfl_wrapper_class', true),
            'form_html' => (string) get_post_meta($id, '_cfl_form_html', true),
            'success_message' => (string) get_post_meta($id, '_cfl_success_message', true),
            'button_label' => (string) get_post_meta($id, '_cfl_button_label', true),
        ];

        set_transient($cache_key, $form_data, DAY_IN_SECONDS);
    }

    // Get reCAPTCHA config
    $opts = get_option(\CocoFormLite\OPT_SETTINGS, []);
    $siteKey = isset($opts['recaptcha_site_key']) ? (string) $opts['recaptcha_site_key'] : '';
    
    // Register this form for shared JS initialization
    self::$forms_on_page[$id] = [
        'nonce' => wp_create_nonce('cfl_submit_' . $id),
        'ajax' => admin_url('admin-ajax.php'),
        'siteKey' => $siteKey,
        'buttonLabel' => $form_data['button_label'] ?: 'Send',
        'successMessage' => $form_data['success_message'] ?: 'Submitted successfully. Redirecting...'
    ];

    do_action('cfl_before_render', $id, $form_data);

    // Render form HTML only
    ob_start();
    echo '<div class="cfl-wrap ' . esc_attr($form_data['wrapper']) . '">';
    
    // Upper title with icon
    if ($form_data['upper_title'] || $form_data['upper_title_icon']) {
        echo '<center class="cfl-upper-title flex gap-8 items-center justify-center">';
        
        if ($form_data['upper_title_icon']) {
            $icon_url = esc_url($form_data['upper_title_icon']);
            $ext = strtolower(pathinfo($icon_url, PATHINFO_EXTENSION));
            
            if ($ext === 'svg') {
                $svg_content = @file_get_contents($icon_url);
                if ($svg_content !== false && str_starts_with(trim($svg_content), '<svg')) {
                    echo '<div class="cfl-icon">' . $svg_content . '</div>';
                } else {
                    echo '<img src="' . $icon_url . '" alt="" class="cfl-icon" />';
                }
            } else {
                echo '<img src="' . $icon_url . '" alt="" class="cfl-icon" />';
            }
        }
        
        if ($form_data['upper_title']) {
            echo '<span class="cfl-upper-title-text font-open-sans fw-600 text-16 leading-28">' . esc_html($form_data['upper_title']) . '</span>';
        }
        
        echo '</center>';
    }
    
    if ($form_data['title']) {
        echo '<center class="cfl-title h2 mb-32 oswald fw-500">' . esc_html($form_data['title']) . '</center>';
    }
    
    if ($form_data['subtitle']) {
        echo '<p class="cfl-sub">' . esc_html($form_data['subtitle']) . '</p>';
    }
    
    echo '<div class="cfl-error" role="alert" aria-live="assertive"></div>';
    echo '<div class="cfl-success" role="status" aria-live="polite"></div>';
    
    // UPDATED: Removed novalidate to enable HTML5 validation
    echo '<form class="cfl-form" data-cfl-id="' . esc_attr((string) $id) . '">';
    echo $form_data['form_html'];
    echo '</form>';
    echo '</div>';
    
    return (string) ob_get_clean();
}

    /**
     * Enqueue shared CSS and JS once for all forms on page
     */
    public function enqueue_shared_assets(): void {
        if (empty(self::$forms_on_page) || self::$assets_enqueued) {
            return;
        }

        self::$assets_enqueued = true;

	// includes/Shortcode.php - Update render method


		
	   // NEW: Expose config globally for popup re-initialization
    $forms_config = wp_json_encode(self::$forms_on_page);
    echo "<script>window.cocoFormsConfig = {$forms_config};</script>";
		
        // Inject CSS once
       // echo '<style>' . $this->get_form_styles() . '</style>';

        // Inject JS once with all form configs
        $forms_config = wp_json_encode(self::$forms_on_page);
        echo $this->get_form_script($forms_config);
    }

    /* =======================
     *   STYLES (unchanged)
     * ======================= */

    private function get_form_styles(): string {
        return <<<'CSS'
.cfl-wrap{max-width:640px;margin:24px auto;padding:24px;background:#fff;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.1)}
.cfl-upper-title{display:flex;align-items:center;gap:12px;margin-bottom:16px}
.cfl-upper-title .cfl-icon{width:48px;height:48px;flex-shrink:0}
.cfl-upper-title .cfl-icon svg{width:100%;height:100%;display:block}
.cfl-upper-title .cfl-icon img{width:100%;height:100%;object-fit:contain;display:block}
.cfl-upper-title-text{font-size:14px;font-weight:600;color:#666;text-transform:uppercase;letter-spacing:0.5px}
.cfl-title{margin:0 0 8px;font-size:24px;font-weight:600;color:#1a1a1a}
.cfl-sub{margin:0 0 24px;color:#666;font-size:14px}
.cfl-form{display:flex;flex-direction:column;gap:16px}
.cfl-field{display:flex;flex-direction:column;gap:6px}
.cfl-field label{font-weight:500;font-size:14px;color:#333}
.cfl-field input:not([type=checkbox]):not([type=radio]),.cfl-field select,.cfl-field textarea{width:100%;padding:10px 12px;border:1px solid #ddd;border-radius:4px;font-size:14px;font-family:inherit;transition:border-color 0.2s}
.cfl-field input:focus,.cfl-field select:focus,.cfl-field textarea:focus{outline:none;border-color:#2271b1;box-shadow:0 0 0 1px #2271b1}
.cfl-field input[type=checkbox],.cfl-field input[type=radio]{margin-right:6px}
.cfl-actions{display:flex;gap:12px;margin-top:8px}
.cfl-form button[type=submit]{padding:12px 24px;background:#2271b1;color:#fff;border:none;border-radius:4px;font-size:16px;font-weight:500;cursor:pointer;transition:background 0.2s}
.cfl-form button[type=submit]:hover{background:#135e96}
.cfl-form button[type=submit]:disabled{background:#ccc;cursor:not-allowed}
.cfl-error,.cfl-success{display:none;padding:12px 16px;border-radius:4px;margin-bottom:16px;font-size:14px}
.cfl-error{background:#f8d7da;color:#721c24;border:1px solid #f5c6cb}
.cfl-success{background:#d4edda;color:#155724;border:1px solid #c3e6cb}
fieldset.cfl-field{border:1px solid #ddd;border-radius:4px;padding:12px}
fieldset.cfl-field legend{padding:0 8px;font-weight:500;color:#333}
CSS;
    }

    /**
     * Shared JavaScript that initializes all forms on page
     */
    private function get_form_script(string $forms_config_json): string {
        return <<<JS
<script>
(()=>{
    'use strict';
    
    const formsConfig = {$forms_config_json};
    const forms = document.querySelectorAll('.cfl-form[data-cfl-id]');
    
    if (!forms.length) return;

    // Shared reCAPTCHA loader (loads once for all forms)
    let recaptchaLoaded = false;
    const loadRecaptcha = () => {
        if (recaptchaLoaded || document.querySelector('script[src*="google.com/recaptcha"]')) {
            recaptchaLoaded = true;
            return;
        }
        
        // Get siteKey from any form config
        const siteKey = Object.values(formsConfig).find(c => c.siteKey)?.siteKey;
        if (!siteKey) return;
        
        recaptchaLoaded = true;
        const script = document.createElement('script');
        script.src = `https://www.google.com/recaptcha/api.js?render=\${encodeURIComponent(siteKey)}`;
        script.async = true;
        script.defer = true;
        document.head.appendChild(script);
    };

    // Load reCAPTCHA on first user interaction
    ['click', 'touchstart', 'mousemove', 'scroll', 'keydown'].forEach(
        event => addEventListener(event, loadRecaptcha, { passive: true, once: true })
    );

    // Shared message helpers
    const showMessage = (el, msg) => {
        if (!el) return;
        el.style.display = 'block';
        el.innerHTML = msg;
    };
    
    const hideMessage = el => {
        if (!el) return;
        el.style.display = 'none';
        el.innerHTML = '';
    };

    // Promisify grecaptcha
    const grecaptchaReady = () => new Promise(resolve => {
        if (!window.grecaptcha?.ready) {
            resolve();
            return;
        }
        window.grecaptcha.ready(resolve);
    });

    // Initialize each form
    forms.forEach(form => {
        const formId = parseInt(form.dataset.cflId, 10);
        const config = formsConfig[formId];
        
        if (!config) return;

        const errorEl = form.querySelector('.cfl-error');
        const successEl = form.querySelector('.cfl-success');
        
        // Ensure submit button exists
        let btn = form.querySelector('button[type="submit"], input[type="submit"]');
        if (!btn) {
            btn = document.createElement('button');
            btn.type = 'submit';
            btn.textContent = config.buttonLabel;
            
            let actions = form.querySelector('.cfl-actions');
            if (!actions) {
                actions = document.createElement('div');
                actions.className = 'cfl-actions';
                form.appendChild(actions);
            }
            actions.appendChild(btn);
        }

        // Track form start time
        const started = Date.now();
        let startedInput = form.querySelector('input[name="_cfl_started"]');
        if (!startedInput) {
            startedInput = document.createElement('input');
            startedInput.type = 'hidden';
            startedInput.name = '_cfl_started';
            form.appendChild(startedInput);
        }
        startedInput.value = String(started);

        // Email validation on blur
        const emailInputs = form.querySelectorAll('input[type="email"]');
        emailInputs.forEach(input => {
            input.addEventListener('blur', () => {
                input.style.borderColor = input.value && !input.validity.valid ? '#dc3545' : '';
            });
        });

        // Form submission
        form.addEventListener('submit', async e => {
            e.preventDefault();
            
            hideMessage(errorEl);
            hideMessage(successEl);
            btn.disabled = true;

            const formData = new FormData(form);
            formData.append('action', 'cfl_submit');
            formData.append('form_id', formId);
            formData.append('_wpnonce', config.nonce);
            formData.append('_cfl_user_agent', navigator.userAgent || '');

            const submitForm = async token => {
                if (token) formData.append('recaptcha_token', token);

                try {
                    const response = await fetch(config.ajax, {
                        method: 'POST',
                        body: formData,
                        credentials: 'same-origin'
                    });

                    const result = await response.json();

                    if (result?.success) {
                        showMessage(successEl, config.successMessage);
                        form.reset();
                        
                        const redirect = result.data?.redirect;
                        if (redirect) {
                            setTimeout(() => window.location.href = redirect, 1500);
                        }
                    } else {
                        const msg = result?.data?.message || 'Submission failed. Please try again.';
                        showMessage(errorEl, msg);
                    }
                } catch (error) {
                    showMessage(errorEl, 'Network error. Please check your connection.');
                } finally {
                    btn.disabled = false;
                }
            };

            // Execute reCAPTCHA if available
            if (config.siteKey && window.grecaptcha?.execute) {
                try {
                    await grecaptchaReady();
                    const token = await window.grecaptcha.execute(config.siteKey, { action: 'coco_form_submit' });
                    await submitForm(token);
                } catch {
                    await submitForm('');
                }
            } else {
                await submitForm('');
            }
        });

        // Clear messages on input
        form.addEventListener('input', () => {
            hideMessage(errorEl);
            hideMessage(successEl);
        }, { passive: true });
    });
})();
</script>
JS;
    }
}