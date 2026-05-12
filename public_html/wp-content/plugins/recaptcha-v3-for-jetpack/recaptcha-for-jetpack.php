<?php
/*
 * Plugin Name: reCAPTCHA V3 for Jetpack
 * Plugin URI: https://schwarttzy.com/product/recaptcha-for-jetpack/
 * Description: Adds Google reCAPTCHA v3 to Jetpack contact forms, comments, and WooCommerce registration to prevent spam in block-based themes, with detailed submission stats and automatic spam folder handling.
 * Version: 1.17
 * Author: Schwarttzy
 * Author URI: https://schwarttzy.com/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: reCAPTCHA-v3-for-jetpack
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.9
 * Requires PHP: 7.0
 */

// Prevent direct access to this file for security.
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants — version is now hardcoded for performance (no disk I/O on every page load).
define('RECAPTCHAFORJETPACK_VERSION', '1.17');
define('RECAPTCHAFORJETPACK_PLUGIN_DIR', plugin_dir_path(__FILE__)); // Plugin directory path.
define('RECAPTCHAFORJETPACK_PLUGIN_BASENAME', plugin_basename(__FILE__)); // Plugin basename for hooks.

global $recaptchaforjetpack_score;
$recaptchaforjetpack_score = null; // Stores reCAPTCHA score for form/email processing.

/**
 * Enqueues Google reCAPTCHA v3 and custom JavaScript for frontend forms and comments.
 *
 * Loads scripts only on the frontend when a valid site key is configured.
 *
 * @since 1.0
 * @updated 1.11 Added 'debugMode' to localized script for toggling console logs.
 * @updated 1.12 Added conditional loading based on user settings for page types and slugs.
 * @updated 1.13 Added WooCommerce registration form support to stop bot account creation.
 * @updated 1.14 Explicit support for the [woocommerce_my_account] shortcode page (expanded selector).
 * @updated 1.15 Added class_exists('WooCommerce') safety check.
 * @updated 1.17 Added option to skip reCAPTCHA for all logged-in users.
 */
function recaptchaforjetpack_enqueue_recaptcha() {
    // Retrieve and sanitize the reCAPTCHA site key from settings.
    $site_key = sanitize_text_field(get_option('recaptchaforjetpack_recaptcha_site_key'));
    if (!$site_key) {
        return; // Exit if no site key is set.
    }

    // Check loading conditions from settings
    $loading_option = get_option('recaptchaforjetpack_loading_option', 'all_pages'); // Default to 'all_pages'.
    $conditionals = (array) get_option('recaptchaforjetpack_conditionals', []); // Array of selected page types.
    $enabled_slugs = sanitize_text_field(get_option('recaptchaforjetpack_enabled_slugs', '')); // Comma-separated slugs.

    // Determine if we should load based on selected option.
    $should_load = false;

    if ($loading_option === 'all_pages') {
        $should_load = true; // Load everywhere.
    } elseif ($loading_option === 'specific_types') {
        // Check against selected conditional tags.
        if (
            (in_array('front_page', $conditionals) && is_front_page()) ||
            (in_array('single', $conditionals) && is_single()) ||
            (in_array('page', $conditionals) && is_page()) ||
            (in_array('category', $conditionals) && is_category()) ||
            (in_array('archive', $conditionals) && is_archive()) ||
            (in_array('search', $conditionals) && is_search()) ||
            (in_array('404', $conditionals) && is_404()) ||
            // Added: Support for WooCommerce registration when the option is enabled
            (in_array('woo_registration', $conditionals) && class_exists('WooCommerce') && is_account_page())
        ) {
            $should_load = true;
        }
    } elseif ($loading_option === 'specific_slugs') {
        // Check against comma-separated slugs.
        if ($enabled_slugs) {
            // Added: array_filter removes empty elements caused by trailing commas
            $slugs_array = array_filter(array_map('trim', explode(',', $enabled_slugs)));
            $current_slug = get_post_field('post_name', get_the_ID());
            // Added: Ensure $current_slug exists before checking (prevents false positives on 404s)
            if ($current_slug && in_array($current_slug, $slugs_array, true)) {
                $should_load = true;
            }
        }
    }
    if (!$should_load) {
        return; // Exit if conditions not met.
    }

    // Load scripts only on frontend pages.
    if (!is_admin()) {
        // Enqueue Google reCAPTCHA v3 script with the site key.
        wp_enqueue_script(
            'recaptcha',
            'https://www.google.com/recaptcha/api.js?render=' . esc_attr($site_key),
            [],
            '3.0',
            ['strategy' => 'defer']
        );

        // Enqueue custom script for handling reCAPTCHA on forms/comments.
        wp_enqueue_script(
            'recaptchaforjetpack-recaptcha',
            plugin_dir_url(__FILE__) . 'js/recaptcha.js',
            ['recaptcha'],
            RECAPTCHAFORJETPACK_VERSION,
            ['strategy' => 'defer']
        );

        // Pass site key and debug mode to JavaScript for secure form/comment submission and conditional logging.
        wp_localize_script('recaptchaforjetpack-recaptcha', 'recaptchaforjetpackRecaptcha', [
            'siteKey'   => esc_attr($site_key),
            'debugMode' => get_option('recaptchaforjetpack_debug_mode') ? '1' : '0'  // String for strict JS === "1" checks
        ]);
    }
}
add_action('wp_enqueue_scripts', 'recaptchaforjetpack_enqueue_recaptcha');

/**
 * Enqueues CSS for the plugin’s settings page in the WordPress admin.
 *
 * Loads styles only on the plugin’s settings page for a consistent admin UI.
 *
 * @since 1.0
 * @param string $hook The current admin page hook.
 */
function recaptchaforjetpack_enqueue_settings_styles($hook) {
    if ($hook !== 'settings_page_recaptchaforjetpack-settings') {
        return; // Exit if not on the settings page.
    }

    // Enqueue settings-specific CSS.
    wp_enqueue_style(
        'recaptchaforjetpack-settings-css',
        plugin_dir_url(__FILE__) . 'recaptcha-for-jetpack.css',
        [],
        RECAPTCHAFORJETPACK_VERSION
    );
}
add_action('admin_enqueue_scripts', 'recaptchaforjetpack_enqueue_settings_styles');

/**
 * Verifies reCAPTCHA v3 for Jetpack forms and marks failed submissions as spam.
 *
 * Checks the reCAPTCHA token and score, updates the Feedback CPT post to 'spam' if verification fails,
 * and halts processing with an error message. Mimics Akismet’s direct post status update approach.
 *
 * @since 1.0
 * @updated 1.17 Added skip for logged-in users if the option is enabled.
 * @param int $post_id The ID of the Feedback CPT post created by Jetpack.
 * @param array $all_values All form submission values.
 * @param array $extra_values Extra form submission values.
 */
function recaptchaforjetpack_verify_recaptcha_before_send($post_id, $all_values, $extra_values) {
    global $recaptchaforjetpack_score;

    // Skip reCAPTCHA entirely for logged-in users if the option is enabled
    if (get_option('recaptchaforjetpack_skip_logged_in') && is_user_logged_in()) {
        return;
    }

    // Retrieve and sanitize reCAPTCHA settings.
    $site_key = sanitize_text_field(get_option('recaptchaforjetpack_recaptcha_site_key'));
    $secret_key = sanitize_text_field(get_option('recaptchaforjetpack_recaptcha_secret_key'));
    $score_threshold = floatval(get_option('recaptchaforjetpack_recaptcha_score', '0.5'));

    // Check if reCAPTCHA keys are configured.
    if (!$site_key || !$secret_key) {
        recaptchaforjetpack_mark_as_spam($post_id, 'reCAPTCHA is not configured.');
        wp_die(esc_html__('reCAPTCHA is not configured.', 'reCAPTCHA-v3-for-jetpack'));
    }

    // Get the reCAPTCHA response token from the form.
    $response = isset($_POST['g-recaptcha-response']) ? sanitize_text_field(wp_unslash($_POST['g-recaptcha-response'])) : '';

    // Handle missing reCAPTCHA response.
    if (empty($response)) {
        $message = esc_html__('Please complete the reCAPTCHA.', 'reCAPTCHA-v3-for-jetpack');
        if (current_user_can('manage_options')) {
            // Provide debug info for admins.
            $message .= '<br><br><strong>' . esc_html__('Debug Info:', 'reCAPTCHA-v3-for-jetpack') . '</strong> ' .
                        esc_html__('No reCAPTCHA response received. Check browser console for recaptchaforjetpack logs. Site Key: ', 'reCAPTCHA-v3-for-jetpack') .
                        esc_attr($site_key) . '<br>' .
                        esc_html__('Ensure recaptcha.js is loaded and form has class "contact-form" or "wp-block-jetpack-contact-form".', 'reCAPTCHA-v3-for-jetpack');
        }
        recaptchaforjetpack_mark_as_spam($post_id, $message);
        wp_die(wp_kses_post($message));
    }

    // Verify the reCAPTCHA token with Google’s API.
    $verify = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
        'body' => [
            'secret' => $secret_key,
            'response' => $response
        ]
    ]);

    // Prevent fatal error if the HTTP request itself fails (DNS, firewall, Google down, etc.)
    if (is_wp_error($verify)) {
        error_log('reCAPTCHA for Jetpack: Server-level request failed - ' . $verify->get_error_message());
        wp_die(esc_html__('reCAPTCHA verification server is unreachable. Please try again later.', 'reCAPTCHA-v3-for-jetpack'));
    }

    $result_body = json_decode(wp_remote_retrieve_body($verify), true);
    $form_id = isset($_POST['contact-form-id']) ? sanitize_text_field(wp_unslash($_POST['contact-form-id'])) : 'unknown';

    // Check if reCAPTCHA verification failed or score is below threshold.
    if (!isset($result_body['success']) || !$result_body['success'] || (isset($result_body['score']) && $result_body['score'] < $score_threshold)) {
        $recaptchaforjetpack_score = $result_body['score'] ?? 0.0;
        $message = sprintf(
            esc_html__('reCAPTCHA verification failed. Score: %1$s (Threshold: %2$s). Auto-filling the form (e.g., using browser autofill or password managers) can mimic bot behavior, resulting in a low score. Try filling out the form manually and resubmit. If issues persist, contact the site administrator.', 'reCAPTCHA-v3-for-jetpack'),
            esc_html($recaptchaforjetpack_score),
            esc_html($score_threshold)
        );
        if (current_user_can('manage_options')) {
            // Provide detailed debug info for admins, including auto-fill warning.
            $message .= '<br><br><strong>' . esc_html__('Debug Info:', 'reCAPTCHA-v3-for-jetpack') . '</strong> ' .
                        sprintf(
                            esc_html__('Verification failed. Success: %1$s, Score: %2$s, Threshold: %3$s. Note: Auto-filling forms can lead to low scores, resembling bot activity.', 'reCAPTCHA-v3-for-jetpack'),
                            esc_html($result_body['success'] ? 'true' : 'false'),
                            esc_html($recaptchaforjetpack_score),
                            esc_html($score_threshold)
                        );
        }
        recaptchaforjetpack_mark_as_spam($post_id, $message);
        wp_die(wp_kses_post($message));
    } else {
        // Verification succeeded; store the score.
        $recaptchaforjetpack_score = $result_body['score'];
        // Log the successful submission.
        recaptchaforjetpack_log_submission('form', $recaptchaforjetpack_score, true, 'Form ID: ' . esc_html($form_id));
    }
}
add_action('grunion_pre_message_sent', 'recaptchaforjetpack_verify_recaptcha_before_send', 10, 3);

/**
 * Appends reCAPTCHA score to Jetpack form submission emails.
 *
 * Backward compatible with Jetpack's new HTML email format (string body).
 * Appends cleanly at the end of the message so the score always appears
 * in the email you shared with tables/metadata.
 *
 * @since 1.0
 * @updated 1.15 Handles both old array and new string format from Jetpack.
 * @param mixed $mail_values The mail values (array in old Jetpack, string in new).
 * @return mixed Modified mail values/string with reCAPTCHA score appended.
 */
function recaptchaforjetpack_append_recaptcha_score_to_email($mail_values) {
    global $recaptchaforjetpack_score;
    if ($recaptchaforjetpack_score === null) {
        return $mail_values;
    }

    $score_text = "\n\n" . esc_html__('reCAPTCHA Score: ', 'reCAPTCHA-v3-for-jetpack') . esc_html($recaptchaforjetpack_score);

    if (is_array($mail_values)) {
        // Old Jetpack style - array with 'body' or 'message' key.
        if (isset($mail_values['body'])) {
            $mail_values['body'] .= $score_text;
        } elseif (isset($mail_values['message'])) {
            $mail_values['message'] .= $score_text;
        }
    } else {
        // New Jetpack style - plain string (HTML email body).
        $mail_values .= $score_text;
    }

    return $mail_values;
}
add_filter('contact_form_message', 'recaptchaforjetpack_append_recaptcha_score_to_email');

/**
 * Displays reCAPTCHA score on form success page for admins.
 *
 * Appends the score to the success message if the user is an admin.
 *
 * @since 1.0
 * @param string $message The success message.
 * @return string Modified success message with score for admins.
 */
function recaptchaforjetpack_display_score_on_success($message) {
    global $recaptchaforjetpack_score;
    if (current_user_can('manage_options') && $recaptchaforjetpack_score !== null) {
        $message .= '<p>' . esc_html__('reCAPTCHA Score: ', 'reCAPTCHA-v3-for-jetpack') . esc_html($recaptchaforjetpack_score) . '</p>';
    }
    return $message;
}
add_filter('grunion_contact_form_success_message', 'recaptchaforjetpack_display_score_on_success');

/**
 * Marks a Jetpack Feedback CPT post as spam.
 *
 * Updates the post status to 'spam' and logs the action.
 *
 * @since 1.7
 * @param int $post_id The Feedback CPT post ID.
 * @param string $message Optional debug message.
 */
function recaptchaforjetpack_mark_as_spam($post_id, $message = '') {
    wp_update_post(['ID' => $post_id, 'post_status' => 'spam']);
    recaptchaforjetpack_log_submission('form', 0, false, $message);
}

/**
 * Verifies reCAPTCHA for comments before processing.
 *
 * Checks the reCAPTCHA token and score for comments, marking as spam if below threshold.
 * Skips verification for users with moderate_comments capability to allow admin quick replies.
 *
 * @since 1.6
 * @updated 1.12 Added skip for users with moderate_comments capability to fix admin quick reply issues.
 * @updated 1.17 Added skip for logged-in users if the new option is enabled.
 * @param array $comment_data Comment data.
 * @return array|WP_Error Comment data or error if verification fails.
 */
function recaptchaforjetpack_verify_comment_recaptcha($comment_data) {
    // Skip reCAPTCHA for logged-in users if the option is enabled
    if (get_option('recaptchaforjetpack_skip_logged_in') && is_user_logged_in()) {
        return $comment_data;
    }
    
    // Skip reCAPTCHA check for logged-in users with moderation capabilities (e.g., admins replying quickly).
    if (current_user_can('moderate_comments')) {
        return $comment_data;
    }

    $site_key = sanitize_text_field(get_option('recaptchaforjetpack_recaptcha_site_key'));
    $secret_key = sanitize_text_field(get_option('recaptchaforjetpack_recaptcha_secret_key'));
    $score_threshold = floatval(get_option('recaptchaforjetpack_recaptcha_score', '0.5'));

    if (!$site_key || !$secret_key) {
        return new WP_Error('recaptcha_config_error', esc_html__('reCAPTCHA is not configured.', 'reCAPTCHA-v3-for-jetpack'));
    }

    $response = isset($_POST['g-recaptcha-response']) ? sanitize_text_field(wp_unslash($_POST['g-recaptcha-response'])) : '';

    if (empty($response)) {
        $message = esc_html__('Please complete the reCAPTCHA.', 'reCAPTCHA-v3-for-jetpack');
        if (current_user_can('manage_options')) {
            $message .= '<br>' . esc_html__('Debug: No response received. Check console.', 'reCAPTCHA-v3-for-jetpack');
        }
        return new WP_Error('recaptcha_missing', $message);
    }

    $verify = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
        'body' => [
            'secret' => $secret_key,
            'response' => $response
        ]
    ]);
    
    // Prevent fatal error if the HTTP request itself fails (DNS, firewall, Google down, etc.)
    if (is_wp_error($verify)) {
        error_log('reCAPTCHA for Jetpack: Server-level request failed - ' . $verify->get_error_message());
        wp_die(esc_html__('reCAPTCHA verification server is unreachable. Please try again later.', 'reCAPTCHA-v3-for-jetpack'));
    }

    $result_body = json_decode(wp_remote_retrieve_body($verify));

    if (!$result_body->success || $result_body->score < $score_threshold) {
        $score = $result_body->score ?? 0;
        $message = sprintf(
            esc_html__('reCAPTCHA failed. Score: %1$s (Threshold: %2$s).', 'reCAPTCHA-v3-for-jetpack'),
            esc_html($score),
            esc_html($score_threshold)
        );
        if (current_user_can('manage_options')) {
            $message .= '<br>' . sprintf(esc_html__('Debug: Success: %1$s, Score: %2$s.', 'reCAPTCHA-v3-for-jetpack'), esc_html($result_body->success ? 'true' : 'false'), esc_html($score));
        }
        recaptchaforjetpack_log_submission('comment', $score, false, $message);
        return new WP_Error('recaptcha_failed', $message);
    } else {
        recaptchaforjetpack_log_submission('comment', $result_body->score, true, 'Successful comment.');
        return $comment_data;
    }
}
add_filter('preprocess_comment', 'recaptchaforjetpack_verify_comment_recaptcha');

/**
 * Verifies reCAPTCHA for WooCommerce registration.
 *
 * Checks the token and score during registration, adding an error if below threshold.
 *
 * @since 1.13
 * @updated 1.16 Added step-by-step error_log for debugging where the hook fails.
 * @param WP_Error $errors Registration errors.
 * @param string $username Username.
 * @param string $email Email.
 * @return WP_Error Errors with reCAPTCHA failure added if needed.
 */
function recaptchaforjetpack_verify_woo_registration($errors, $username, $email) {
    if (!class_exists('WooCommerce') || !get_option('recaptchaforjetpack_enable_on_woo_registration', true)) {
        error_log('reCAPTCHA for Jetpack: Woo verification skipped - Woo not active or setting disabled.');
        return $errors; // Skip if WooCommerce not active or setting disabled.
    }

    $site_key = sanitize_text_field(get_option('recaptchaforjetpack_recaptcha_site_key'));
    $secret_key = sanitize_text_field(get_option('recaptchaforjetpack_recaptcha_secret_key'));
    $score_threshold = floatval(get_option('recaptchaforjetpack_recaptcha_score', '0.5'));

    if (!$site_key || !$secret_key) {
        error_log('reCAPTCHA for Jetpack: Step 3 - Keys missing or invalid.');
        $errors->add('recaptcha_config_error', esc_html__('reCAPTCHA is not configured.', 'reCAPTCHA-v3-for-jetpack'));
        recaptchaforjetpack_log_submission('woo_registration', 0, false, 'reCAPTCHA not configured.');
        return $errors;
    }

    $response = isset($_POST['g-recaptcha-response']) ? sanitize_text_field(wp_unslash($_POST['g-recaptcha-response'])) : '';

    if (empty($response)) {
        error_log('reCAPTCHA for Jetpack: Step 4 - Missing reCAPTCHA response token.');
        $message = esc_html__('Please complete the reCAPTCHA.', 'reCAPTCHA-v3-for-jetpack');
        if (current_user_can('manage_options')) {
            $message .= '<br>' . esc_html__('Debug: No response received. Check console.', 'reCAPTCHA-v3-for-jetpack');
        }
        $errors->add('recaptcha_missing', $message);
        recaptchaforjetpack_log_submission('woo_registration', 0, false, 'Missing response.');
        return $errors;
    }
    error_log('reCAPTCHA for Jetpack: Step 4 - Response token present.');

    $verify = wp_remote_post('https://www.google.com/recaptcha/api/siteverify', [
        'body' => [
            'secret' => $secret_key,
            'response' => $response
        ]
    ]);
    
    // Prevent fatal error if the HTTP request itself fails (DNS, firewall, Google down, etc.)
    if (is_wp_error($verify)) {
        error_log('reCAPTCHA for Jetpack: Server-level request failed - ' . $verify->get_error_message());
        wp_die(esc_html__('reCAPTCHA verification server is unreachable. Please try again later.', 'reCAPTCHA-v3-for-jetpack'));
    }

    $result_body = json_decode(wp_remote_retrieve_body($verify), true);
    error_log('reCAPTCHA for Jetpack: Step 5 - API response received.');

    if (!isset($result_body['success']) || !$result_body['success'] || (isset($result_body['score']) && $result_body['score'] < $score_threshold)) {
        $score = $result_body['score'] ?? 0.0;
        error_log('reCAPTCHA for Jetpack: Step 6 - Verification failed. Score: ' . $score);
        $message = sprintf(
            esc_html__('reCAPTCHA failed. Score: %1$s (Threshold: %2$s).', 'reCAPTCHA-v3-for-jetpack'),
            esc_html($score),
            esc_html($score_threshold)
        );
        if (current_user_can('manage_options')) {
            $message .= '<br>' . sprintf(esc_html__('Debug: Success: %1$s, Score: %2$s.', 'reCAPTCHA-v3-for-jetpack'), esc_html($result_body['success'] ? 'true' : 'false'), esc_html($score));
        }
        $errors->add('recaptcha_failed', $message);
        recaptchaforjetpack_log_submission('woo_registration', $score, false, $message);
    } else {
        $score = $result_body['score'];
        error_log('reCAPTCHA for Jetpack: Step 6 - Verification succeeded. Score: ' . $score);
        recaptchaforjetpack_log_submission('woo_registration', $score, true, 'Successful registration.');
    }

    return $errors;
}
add_filter('woocommerce_registration_errors', 'recaptchaforjetpack_verify_woo_registration', 10, 3);

/**
 * Logs a submission for stats and last 20 entries.
 *
 * Updates total submissions, type-specific stats, average scores, and logs the entry.
 *
 * @since 1.0
 * @param string $type Submission type ('form', 'comment', 'settings', 'woo_registration').
 * @param float $score reCAPTCHA score.
 * @param bool $success Whether the submission was successful.
 * @param string $message Optional message for the log.
 */
function recaptchaforjetpack_log_submission($type, $score, $success, $message = '') {
    // Update total submissions count.
    $total = intval(get_option('recaptchaforjetpack_total_submissions', 0)) + 1;
    update_option('recaptchaforjetpack_total_submissions', $total);

    // Update type-specific stats.
    $stats = get_option('recaptchaforjetpack_submission_stats', recaptchaforjetpack_get_default_submission_stats());
    if (isset($stats[$type])) {
        if ($success) {
            $stats[$type]['success']++;
        } else {
            $stats[$type]['spam']++;
        }
        $stats[$type]['scores'][] = $score;
        // Keep only last 20 scores for average calculation.
        $stats[$type]['scores'] = array_slice($stats[$type]['scores'], -20);
    }
    update_option('recaptchaforjetpack_submission_stats', $stats);

    // Log the last 20 submissions.
    $log = get_option('recaptchaforjetpack_submission_log', []);
    array_unshift($log, [
        'timestamp' => current_time('mysql'),
        'type' => $type,
        'score' => $score,
        'success' => $success,
        'message' => $message
    ]);
    $log = array_slice($log, 0, 20);
    update_option('recaptchaforjetpack_submission_log', $log);
}

/**
 * Returns default submission stats structure.
 *
 * @since 1.5
 * @return array Default stats array.
 */
function recaptchaforjetpack_get_default_submission_stats() {
    return [
        'form' => ['spam' => 0, 'success' => 0, 'scores' => []],
        'comment' => ['spam' => 0, 'success' => 0, 'scores' => []],
        'settings' => ['spam' => 0, 'success' => 0, 'scores' => []],
        'woo_registration' => ['spam' => 0, 'success' => 0, 'scores' => []]
    ];
}

/**
 * Registers plugin settings using the WordPress Settings API.
 *
 * Adds fields for reCAPTCHA keys, score threshold, and debug mode.
 *
 * @since 1.0
 * @updated 1.11 Added 'recaptchaforjetpack_debug_mode' for toggling console logs.
 * @updated 1.12 Added 'recaptchaforjetpack_loading_option' and 'recaptchaforjetpack_conditionals' for conditional loading.
 * @updated 1.13 Added 'recaptchaforjetpack_enable_on_woo_registration' for WooCommerce bot protection.
 * @updated 1.17 Added skip logged-in users checkbox.
 */
function recaptchaforjetpack_register_settings_fields() {
    // Register the two reCAPTCHA keys with custom sanitization that includes validation and user feedback.
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_recaptcha_site_key', 'recaptchaforjetpack_sanitize_keys');
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_recaptcha_secret_key', 'recaptchaforjetpack_sanitize_keys');

    // Register the score threshold with a custom sanitizer that ensures it's a float between 0.1 and 1.0.
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_recaptcha_score', 'recaptchaforjetpack_sanitize_score');

    // Register debug mode checkbox (uses hidden input + sanitizer to allow turning it off).
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_debug_mode', 'recaptchaforjetpack_sanitize_checkbox');

    // Register the main loading option (all_pages, specific_types, or specific_slugs).
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_loading_option', 'sanitize_text_field');

    // Register the array of conditional page types (front_page, single, page, etc.).
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_conditionals', 'recaptchaforjetpack_sanitize_array');

    // Register the comma-separated list of specific page slugs.
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_enabled_slugs', 'sanitize_text_field');

    // Register the WooCommerce registration protection checkbox.
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_enable_on_woo_registration', 'recaptchaforjetpack_sanitize_checkbox');

    // Register the option to skip reCAPTCHA for logged-in users.
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_skip_logged_in', 'recaptchaforjetpack_sanitize_checkbox');

    // Register internal stats counters (these are updated by the plugin code, not directly by the user).
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_total_submissions', 'intval');
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_submission_stats', 'recaptchaforjetpack_sanitize_submission_stats');
    register_setting('recaptchaforjetpack_settings_group', 'recaptchaforjetpack_submission_log', 'recaptchaforjetpack_sanitize_submission_log');
}
add_action('admin_init', 'recaptchaforjetpack_register_settings_fields');

/**
 * Sanitizes reCAPTCHA keys and provides validation feedback.
 *
 * Validates key format (40 characters, alphanumeric with hyphens/underscores) and logs save attempts.
 *
 * @since 1.10
 * @param string $value The input key value.
 * @return string Sanitized key.
 */
function recaptchaforjetpack_sanitize_keys($value) {
    $value = sanitize_text_field($value);
    $site_key = sanitize_text_field(get_option('recaptchaforjetpack_recaptcha_site_key'));
    $secret_key = sanitize_text_field(get_option('recaptchaforjetpack_recaptcha_secret_key'));

    if (empty($site_key) || empty($secret_key)) {
        add_settings_error(
            'recaptchaforjetpack_settings',
            'keys_missing',
            esc_html__('Please provide both a Site Key and a Secret Key to save reCAPTCHA settings.', 'reCAPTCHA-v3-for-jetpack'),
            'error'
        );
        recaptchaforjetpack_log_submission('settings', 0, false, 'Missing reCAPTCHA keys.');
        return $value;
    }

    if (!preg_match('/^[0-9a-zA-Z_-]{40}$/', $site_key) || !preg_match('/^[0-9a-zA-Z_-]{40}$/', $secret_key)) {
        add_settings_error(
            'recaptchaforjetpack_settings',
            'keys_format_invalid',
            wp_kses(
                __('The reCAPTCHA keys you entered are not in the known correct format for reCAPTCHA v3. Each key is expected be exactly 40 characters long and contain only letters, numbers, hyphens (-), or underscores (_). Common issues include copying partial keys, adding extra spaces, or using keys from reCAPTCHA v2 or another service.<br><br>To fix this:<br>1. Visit the Google reCAPTCHA admin console at <a href="https://www.google.com/recaptcha/admin" target="_blank">https://www.google.com/recaptcha/admin</a>.<br>2. Sign in with your Google account and select your reCAPTCHA v3 site (or create a new one).<br>3. Ensure you select "reCAPTCHA v3" as the type when generating keys.<br>4. Copy the full Site Key and Secret Key exactly as provided, without extra spaces or characters.<br>5. Paste them into the fields below and save again.<br>6. After saving, test a Jetpack form or comment to confirm the keys work.<br><br>For help, see Google’s reCAPTCHA setup guide: <a href="https://developers.google.com/recaptcha/docs/v3" target="_blank">https://developers.google.com/recaptcha/docs/v3</a> or contact support at <a href="https://schwarttzy.com/contact-me/" target="_blank">https://schwarttzy.com/contact-me/</a>.', 'reCAPTCHA-v3-for-jetpack'),
                ['a' => ['href' => [], 'target' => []], 'br' => []]
            ),
            'error'
        );
        recaptchaforjetpack_log_submission('settings', 0, false, 'Invalid reCAPTCHA key format.');
        return $value;
    }

    add_settings_error(
        'recaptchaforjetpack_settings',
        'keys_saved',
        wp_kses(
            __('Your reCAPTCHA v3 keys have been saved successfully. The keys passed the following checks:<br>1. Both a Site Key and a Secret Key were provided.<br>2. Each key is exactly 40 characters long and contains only letters, numbers, hyphens (-), or underscores (_), matching the format required for reCAPTCHA v3.<br><br>To confirm the keys are working:<br>- Submit a Jetpack contact form or comment on your site. The reCAPTCHA v3 script will verify user interactions and assign a score (0.0–1.0).<br>- Check the "Last 20 Submissions" table below for the submission’s score and status (Success or Spam). A score above your threshold (default 0.5) indicates a successful verification.<br>- If issues occur, verify the keys in the Google reCAPTCHA admin console at <a href="https://www.google.com/recaptcha/admin" target="_blank">https://www.google.com/recaptcha/admin</a>. or consult the setup guide at <a href="https://developers.google.com/recaptcha/docs/v3" target="_blank">https://developers.google.com/recaptcha/docs/v3</a>.<br>- For further assistance, contact support at <a href="https://schwarttzy.com/contact-me/" target="_blank">https://schwarttzy.com/contact-me/</a> or the WordPress.org support forum at <a href="https://wordpress.org/support/plugin/recaptcha-v3-for-jetpack/" target="_blank">https://wordpress.org/support/plugin/recaptcha-v3-for-jetpack/</a>.', 'reCAPTCHA-v3-for-jetpack'),
            ['a' => ['href' => [], 'target' => []], 'br' => []]
        ),
        'success'
    );
    recaptchaforjetpack_log_submission('settings', 0, true, 'reCAPTCHA keys saved, pending form test.');

    return $value;
}

/**
 * Sanitizes the reCAPTCHA score setting.
 *
 * Ensures the score is a float between 0.1 and 1.0, defaulting to 0.5 if invalid.
 *
 * @since 1.0
 * @param mixed $value The input value.
 * @return float Sanitized score.
 */
function recaptchaforjetpack_sanitize_score($value) {
    $value = floatval($value);
    return ($value >= 0.1 && $value <= 1.0) ? $value : 0.5;
}

/**
 * Sanitizes a checkbox value for debug mode.
 *
 * @since 1.11
 * @param mixed $value The input value.
 * @return bool True if checked, false otherwise.
 */
function recaptchaforjetpack_sanitize_checkbox($value) {
    return (bool) $value;
}

/**
 * Sanitizes an array (e.g., for conditionals).
 *
 * Ensures values are sanitized text fields.
 *
 * @since 1.12
 * @param mixed $value The input array.
 * @return array Sanitized array.
 */
function recaptchaforjetpack_sanitize_array($value) {
    if (!is_array($value)) {
        return [];
    }
    return array_map('sanitize_text_field', $value);
}

/**
 * Sanitizes submission statistics data.
 *
 * Ensures stats are structured correctly with non-negative integers and valid scores.
 *
 * @since 1.0
 * @param mixed $value The input stats.
 * @return array Sanitized stats.
 */
function recaptchaforjetpack_sanitize_submission_stats($value) {
    $default = recaptchaforjetpack_get_default_submission_stats();
    if (!is_array($value)) {
        return $default;
    }
    foreach (['form', 'comment', 'settings', 'woo_registration'] as $type) {
        if (!isset($value[$type]) || !is_array($value[$type]) || !isset($value[$type]['spam']) || !isset($value[$type]['success']) || !isset($value[$type]['scores']) || !is_array($value[$type]['scores'])) {
            $value[$type] = $default[$type];
        } else {
            $value[$type]['spam'] = intval($value[$type]['spam']) >= 0 ? intval($value[$type]['spam']) : 0;
            $value[$type]['success'] = intval($value[$type]['success']) >= 0 ? intval($value[$type]['success']) : 0;
            $value[$type]['scores'] = array_filter((array) $value[$type]['scores'], 'is_numeric');
        }
    }
    return $value;
}

/**
 * Sanitizes the submission log.
 *
 * Limits logs to 20 entries with sanitized fields for security.
 *
 * @since 1.0
 * @param mixed $value The input log.
 * @return array Sanitized log.
 */
function recaptchaforjetpack_sanitize_submission_log($value) {
    if (!is_array($value)) {
        return [];
    }
    $sanitized = [];
    foreach ($value as $entry) {
        if (is_array($entry) && isset($entry['timestamp']) && isset($entry['type']) && isset($entry['score']) && isset($entry['success'])) {
            $sanitized[] = [
                'timestamp' => sanitize_text_field($entry['timestamp']),
                'type' => sanitize_text_field($entry['type']),
                'score' => floatval($entry['score']),
                'success' => (bool) $entry['success'],
                'message' => isset($entry['message']) ? sanitize_text_field($entry['message']) : ''
            ];
        }
    }
    return array_slice($sanitized, 0, 20);
}

/**
 * Adds the plugin’s settings page to the WordPress admin menu.
 *
 * Creates a menu item under Settings for configuring reCAPTCHA options.
 *
 * @since 1.0
 */
function recaptchaforjetpack_register_settings() {
    add_options_page(
        esc_html__('reCAPTCHA for Jetpack Settings', 'reCAPTCHA-v3-for-jetpack'),
        esc_html__('reCAPTCHA for Jetpack', 'reCAPTCHA-v3-for-jetpack'),
        'manage_options',
        'recaptchaforjetpack-settings',
        'recaptchaforjetpack_settings_page'
    );
}
add_action('admin_menu', 'recaptchaforjetpack_register_settings');

/**
 * Adds action links to the Plugins page for settings, support, and rating.
 *
 * Includes links to the settings page, support contact page, and WordPress.org review page.
 *
 * @since 1.8
 * @param array $links Existing action links.
 * @return array Modified action links.
 */
function recaptchaforjetpack_add_action_links($links) {
    $settings_link = '<a href="' . admin_url('options-general.php?page=recaptchaforjetpack-settings') . '">' . esc_html__('Settings', 'reCAPTCHA-v3-for-jetpack') . '</a>';
    $support_link = '<a href="https://schwarttzy.com/contact-me/" target="_blank">' . esc_html__('Support', 'reCAPTCHA-v3-for-jetpack') . '</a>';
    $rate_link = '<a href="https://wordpress.org/support/plugin/recaptcha-v3-for-jetpack/reviews/#new-post" target="_blank">' . esc_html__('Rate this plugin', 'reCAPTCHA-v3-for-jetpack') . '</a>';
    array_unshift($links, $settings_link, $support_link, $rate_link);
    return $links;
}
add_filter('plugin_action_links_' . RECAPTCHAFORJETPACK_PLUGIN_BASENAME, 'recaptchaforjetpack_add_action_links');

/**
 * Checks for the settings.php file and displays an error if missing.
 *
 * Loads the settings page logic if the file exists.
 */
if (!file_exists(RECAPTCHAFORJETPACK_PLUGIN_DIR . 'settings.php')) {
    add_action('admin_notices', function() {
        echo '<div class="error"><p>' . esc_html__('reCAPTCHA for Jetpack: settings.php not found.', 'reCAPTCHA-v3-for-jetpack') . '</p></div>';
    });
} else {
    require_once RECAPTCHAFORJETPACK_PLUGIN_DIR . 'settings.php';
}
?>