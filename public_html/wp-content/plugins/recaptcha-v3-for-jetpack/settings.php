<?php
/**
 * Settings page for reCAPTCHA V3 for Jetpack plugin.
 *
 * This file builds the entire admin settings page under Settings > reCAPTCHA for Jetpack.
 * It uses the WordPress Settings API to display fields, handle saving, show logs, and give instructions.
 * Every section is explained below with heavy comments so any developer can follow the code line by line.
 *
 * @since 1.0
 * @updated 1.11 Added debug mode checkbox.
 * @updated 1.12 Added "Loading Conditions" section with radio options and dynamic show/hide.
 * @updated 1.13 Added checkbox for WooCommerce registration protection (including My Account page).
 * @updated 1.15 Improved table header to clearly include "WooCommerce Registration" because registration attempts have been logged as type 'woo_registration' since 1.13.
 * @updated 1.17 Added checkbox to skip reCAPTCHA for logged-in users.
 */

// Prevent direct access to the settings file.
if (!defined('ABSPATH')) {
    exit;
}

// Function to render the settings page.
function recaptchaforjetpack_settings_page() {
    // Ensure the user has permission to access the page.
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'reCAPTCHA-v3-for-jetpack'));
    }
    ?>
    <div class="wrap">
        <div class="jp-settings-container">
            <?php // Screen-reader accessible title ?>
            <h1 class="screen-reader-text"><?php esc_html_e('reCAPTCHA for Jetpack v3 settings page', 'reCAPTCHA-v3-for-jetpack'); ?></h1>
            <h2 class="jp-settings__section-title"><?php esc_html_e('reCAPTCHA for Jetpack v3 settings', 'reCAPTCHA-v3-for-jetpack'); ?></h2>
           
            <?php // Display settings errors for key validation feedback ?>
            <?php settings_errors('recaptchaforjetpack_settings'); ?>
           
            <?php // Settings form for reCAPTCHA configuration ?>
            <form id="jp-settings-recaptcha" class="jp-form-settings-card" method="post" action="options.php">
                <?php
                settings_fields('recaptchaforjetpack_settings_group');
                do_settings_sections('recaptchaforjetpack_settings_group');
                ?>
                <div class="dops-card dops-section-header is-compact">
                    <div class="dops-section-header__label">
                        <span class="dops-section-header__label-text"><?php esc_html_e('Configuration', 'reCAPTCHA-v3-for-jetpack'); ?></span>
                    </div>
                </div>
                <div class="jp-form-settings-group">
                    <div class="dops-card">
                        <p><strong><?php esc_html_e('Total Submissions:', 'reCAPTCHA-v3-for-jetpack'); ?></strong> <?php echo esc_html(get_option('recaptchaforjetpack_total_submissions', 0)); ?></p>
                       
                        <?php // Site key input field ?>
                        <div class="components-base-control">
                            <label class="components-base-control__label" for="recaptchaforjetpack_recaptcha_site_key"><?php esc_html_e('reCAPTCHA Site Key', 'reCAPTCHA-v3-for-jetpack'); ?></label>
                            <input type="text" name="recaptchaforjetpack_recaptcha_site_key" id="recaptchaforjetpack_recaptcha_site_key" value="<?php echo esc_attr(get_option('recaptchaforjetpack_recaptcha_site_key')); ?>" class="regular-text" />
                        </div>
                       
                        <?php // Secret key input field ?>
                        <div class="components-base-control">
                            <label class="components-base-control__label" for="recaptchaforjetpack_recaptcha_secret_key"><?php esc_html_e('reCAPTCHA Secret Key', 'reCAPTCHA-v3-for-jetpack'); ?></label>
                            <input type="text" name="recaptchaforjetpack_recaptcha_secret_key" id="recaptchaforjetpack_recaptcha_secret_key" value="<?php echo esc_attr(get_option('recaptchaforjetpack_recaptcha_secret_key')); ?>" class="regular-text" />
                        </div>
                       
                        <?php // Score threshold slider ?>
                        <div class="components-base-control">
                            <label class="components-base-control__label" for="recaptchaforjetpack_recaptcha_score"><?php esc_html_e('Score Threshold', 'reCAPTCHA-v3-for-jetpack'); ?></label>
                            <input type="range" name="recaptchaforjetpack_recaptcha_score" id="recaptchaforjetpack_recaptcha_score" min="0.0" max="1.0" step="0.1" value="<?php echo esc_attr(get_option('recaptchaforjetpack_recaptcha_score', '0.5')); ?>" oninput="this.nextElementSibling.value = this.value" />
                            <output><?php echo esc_attr(get_option('recaptchaforjetpack_recaptcha_score', '0.5')); ?></output>
                            <span class="jp-form-toggle-explanation"><?php esc_html_e('0.0 (lenient) to 1.0 (strict). Default: 0.5. Applies to all forms.', 'reCAPTCHA-v3-for-jetpack'); ?></span>
                            <p class="jp-form-toggle-explanation"><?php
                                echo wp_kses(
                                    __('Note: Auto-filling forms/comments can cause low scores (mimics bots). Fill manually for best results.', 'reCAPTCHA-v3-for-jetpack'),
                                    ['a' => ['href' => [], 'target' => []], 'br' => []]
                                );
                            ?></p>
                        </div>
                       
                        <?php // Debug Mode checkbox ?>
                        <div class="components-base-control">
                            <input type="hidden" name="recaptchaforjetpack_debug_mode" value="0" />
                            <label class="components-base-control__label" for="recaptchaforjetpack_debug_mode">
                                <input type="checkbox" name="recaptchaforjetpack_debug_mode" id="recaptchaforjetpack_debug_mode" value="1" <?php checked(1, get_option('recaptchaforjetpack_debug_mode')); ?> />
                                <?php esc_html_e('Enable Debug Mode (console logs)', 'reCAPTCHA-v3-for-jetpack'); ?>
                            </label>
                            <p class="jp-form-toggle-explanation"><?php esc_html_e('Enable for debugging; disable for production.', 'reCAPTCHA-v3-for-jetpack'); ?></p>
                        </div>

                        <?php // Skip logged-in users checkbox ?>
                        <div class="components-base-control">
                            <input type="hidden" name="recaptchaforjetpack_skip_logged_in" value="0" />
                            <label class="components-base-control__label" for="recaptchaforjetpack_skip_logged_in">
                                <input type="checkbox" name="recaptchaforjetpack_skip_logged_in" id="recaptchaforjetpack_skip_logged_in" value="1" <?php checked(1, get_option('recaptchaforjetpack_skip_logged_in')); ?> />
                                <?php esc_html_e('Skip reCAPTCHA for all logged-in users', 'reCAPTCHA-v3-for-jetpack'); ?>
                            </label>
                            <p class="jp-form-toggle-explanation"><?php esc_html_e('Useful for membership sites where only guests need protection. Logged-in users will bypass reCAPTCHA on forms, comments, and WooCommerce registration.', 'reCAPTCHA-v3-for-jetpack'); ?></p>
                        </div>
                       
                        <?php // WooCommerce checkbox (same fix for consistency) ?>
                        <div class="components-base-control">
                            <input type="hidden" name="recaptchaforjetpack_enable_on_woo_registration" value="0" />
                            <label class="components-base-control__label" for="recaptchaforjetpack_enable_on_woo_registration">
                                <input type="checkbox" name="recaptchaforjetpack_enable_on_woo_registration" id="recaptchaforjetpack_enable_on_woo_registration" value="1" <?php checked(1, get_option('recaptchaforjetpack_enable_on_woo_registration', '1')); ?> />
                                <?php esc_html_e('Enable on WooCommerce Registration (including My Account page)', 'reCAPTCHA-v3-for-jetpack'); ?>
                            </label>
                            <p class="jp-form-toggle-explanation"><?php esc_html_e('Protects the WooCommerce "Create an account" form and the registration tab on the [woocommerce_my_account] page from bot spam.', 'reCAPTCHA-v3-for-jetpack'); ?></p>
                        </div>
                    </div>
                </div>
               
                <?php // Loading conditions section ?>
                <div class="dops-card dops-section-header is-compact">
                    <div class="dops-section-header__label">
                        <span class="dops-section-header__label-text"><?php esc_html_e('Loading Conditions', 'reCAPTCHA-v3-for-jetpack'); ?></span>
                    </div>
                </div>
                <div class="jp-form-settings-group">
                    <div class="dops-card">
                        <p class="jp-form-toggle-explanation"><?php esc_html_e('Control where reCAPTCHA loads for better performance.', 'reCAPTCHA-v3-for-jetpack'); ?></p>
                        <?php $loading_option = get_option('recaptchaforjetpack_loading_option', 'all_pages'); ?>
                       
                        <div class="components-base-control">
                            <label><input type="radio" name="recaptchaforjetpack_loading_option" value="all_pages" <?php checked('all_pages', $loading_option); ?> /> <?php esc_html_e('Load on all pages (recommended)', 'reCAPTCHA-v3-for-jetpack'); ?></label>
                        </div>
                       
                        <div class="components-base-control">
                            <label><input type="radio" name="recaptchaforjetpack_loading_option" value="specific_types" <?php checked('specific_types', $loading_option); ?> /> <?php esc_html_e('Load only on specific page types', 'reCAPTCHA-v3-for-jetpack'); ?></label>
                            <?php $conditionals = (array) get_option('recaptchaforjetpack_conditionals', []); ?>
                            <div style="margin-left: 20px; <?php echo ($loading_option !== 'specific_types') ? 'display: none;' : ''; ?>" id="specific_types_options">
                                <label><input type="checkbox" name="recaptchaforjetpack_conditionals[]" value="front_page" <?php checked(in_array('front_page', $conditionals)); ?> /> Front Page</label><br>
                                <label><input type="checkbox" name="recaptchaforjetpack_conditionals[]" value="single" <?php checked(in_array('single', $conditionals)); ?> /> Single Posts</label><br>
                                <label><input type="checkbox" name="recaptchaforjetpack_conditionals[]" value="page" <?php checked(in_array('page', $conditionals)); ?> /> Pages</label><br>
                                <label><input type="checkbox" name="recaptchaforjetpack_conditionals[]" value="category" <?php checked(in_array('category', $conditionals)); ?> /> Category Archives</label><br>
                                <label><input type="checkbox" name="recaptchaforjetpack_conditionals[]" value="archive" <?php checked(in_array('archive', $conditionals)); ?> /> Other Archives</label><br>
                                <label><input type="checkbox" name="recaptchaforjetpack_conditionals[]" value="search" <?php checked(in_array('search', $conditionals)); ?> /> Search Results</label><br>
                                <label><input type="checkbox" name="recaptchaforjetpack_conditionals[]" value="404" <?php checked(in_array('404', $conditionals)); ?> /> 404 Page</label><br>
                            </div>
                        </div>
                       
                        <div class="components-base-control">
                            <label><input type="radio" name="recaptchaforjetpack_loading_option" value="specific_slugs" <?php checked('specific_slugs', $loading_option); ?> /> <?php esc_html_e('Load only on specific page slugs', 'reCAPTCHA-v3-for-jetpack'); ?></label>
                            <div style="margin-left: 20px; <?php echo ($loading_option !== 'specific_slugs') ? 'display: none;' : ''; ?>" id="specific_slugs_options">
                                <input type="text" name="recaptchaforjetpack_enabled_slugs" value="<?php echo esc_attr(get_option('recaptchaforjetpack_enabled_slugs', '')); ?>" class="regular-text" />
                                <p class="jp-form-toggle-explanation"><?php esc_html_e('Comma-separated slugs (e.g. contact,about-us)', 'reCAPTCHA-v3-for-jetpack'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
               
                <p class="submit">
                    <?php submit_button(null, 'dops-button is-compact is-primary', 'submit', false); ?>
                </p>
            </form>
            <?php // Submission logs display ?>
            <form class="jp-form-settings-card">
                <div class="dops-card dops-section-header is-compact">
                    <div class="dops-section-header__label">
                        <span class="dops-section-header__label-text"><?php esc_html_e('Last 20 Submissions (Forms, Comments, WooCommerce Registration, and Settings)', 'reCAPTCHA-v3-for-jetpack'); ?></span>
                    </div>
                </div>
                <div class="jp-form-settings-group">
                    <div class="dops-card">
                        <table class="wp-list-table widefat fixed striped">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Timestamp', 'reCAPTCHA-v3-for-jetpack'); ?></th>
                                    <th><?php esc_html_e('Type', 'reCAPTCHA-v3-for-jetpack'); ?></th>
                                    <th><?php esc_html_e('Score', 'reCAPTCHA-v3-for-jetpack'); ?></th>
                                    <th><?php esc_html_e('Result', 'reCAPTCHA-v3-for-jetpack'); ?></th>
                                    <th><?php esc_html_e('Message', 'reCAPTCHA-v3-for-jetpack'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $log = get_option('recaptchaforjetpack_submission_log', []);
                                if (is_array($log)) {
                                    foreach ($log as $entry) {
                                        echo '<tr>';
                                        echo '<td>' . esc_html($entry['timestamp']) . '</td>';
                                        echo '<td>' . esc_html(ucfirst($entry['type'])) . '</td>';
                                        echo '<td>' . esc_html($entry['score']) . '</td>';
                                        echo '<td>' . ($entry['success'] ? esc_html__('Success', 'reCAPTCHA-v3-for-jetpack') : esc_html__('Spam', 'reCAPTCHA-v3-for-jetpack')) . '</td>';
                                        echo '<td>' . (isset($entry['message']) ? esc_html($entry['message']) : '-') . '</td>';
                                        echo '</tr>';
                                    }
                                }
                                if (empty($log)) {
                                    echo '<tr><td colspan="5">' . esc_html__('No submissions logged yet.', 'reCAPTCHA-v3-for-jetpack') . '</td></tr>';
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>
            <?php // How to Get Keys section ?>
            <form class="jp-form-settings-card">
                <div class="dops-card dops-section-header is-compact">
                    <div class="dops-section-header__label">
                        <span class="dops-section-header__label-text"><?php esc_html_e('How to Get reCAPTCHA Keys', 'reCAPTCHA-v3-for-jetpack'); ?></span>
                    </div>
                </div>
                <div class="jp-form-settings-group">
                    <div class="dops-card">
                        <ol>
                            <li><?php esc_html_e('Visit the ', 'reCAPTCHA-v3-for-jetpack'); ?><a href="https://www.google.com/recaptcha/admin/create" target="_blank"><?php esc_html_e('Google reCAPTCHA admin page', 'reCAPTCHA-v3-for-jetpack'); ?></a><?php esc_html_e(' to register a new site.', 'reCAPTCHA-v3-for-jetpack'); ?></li>
                            <li><?php esc_html_e('Sign in with your Google account.', 'reCAPTCHA-v3-for-jetpack'); ?></li>
                            <li><?php esc_html_e('Click the “+” button to add a new site.', 'reCAPTCHA-v3-for-jetpack'); ?></li>
                            <li><?php esc_html_e('Enter a label for your site (e.g., “My WordPress Site”).', 'reCAPTCHA-v3-for-jetpack'); ?></li>
                            <li><?php esc_html_e('Select “reCAPTCHA v3” as the reCAPTCHA type.', 'reCAPTCHA-v3-for-jetpack'); ?></li>
                            <li><?php esc_html_e('Add your domain (e.g., “example.com”) under “Domains”. Use “localhost” for local testing.', 'reCAPTCHA-v3-for-jetpack'); ?></li>
                            <li><?php esc_html_e('Accept Google’s Terms of Service and click “Submit” to generate keys.', 'reCAPTCHA-v3-for-jetpack'); ?></li>
                            <li><?php esc_html_e('Copy the Site Key and Secret Key into the configuration fields above.', 'reCAPTCHA-v3-for-jetpack'); ?></li>
                        </ol>
                        <p class="jp-form-toggle-explanation"><?php esc_html_e('Tip: Test your forms and comments after saving. Adjust the score threshold if too many legitimate submissions fail.', 'reCAPTCHA-v3-for-jetpack'); ?></p>
                        <p class="jp-form-toggle-explanation"><?php esc_html_e('Scoring: Submit a form or comment—verify scores in Google reCAPTCHA Admin Console ', 'reCAPTCHA-v3-for-jetpack'); ?><a href="https://www.google.com/recaptcha/admin" target="_blank">https://www.google.com/recaptcha/admin</a><?php esc_html_e('.', 'reCAPTCHA-v3-for-jetpack'); ?></p>
                        <p class="jp-form-toggle-explanation"><?php esc_html_e('Contact support at ', 'reCAPTCHA-v3-for-jetpack'); ?><a href="https://schwarttzy.com/contact-me/" target="_blank"><?php esc_html_e('schwarttzy.com/contact-me/', 'reCAPTCHA-v3-for-jetpack'); ?></a><?php esc_html_e(' or via the ', 'reCAPTCHA-v3-for-jetpack'); ?><a href="https://wordpress.org/support/plugin/recaptcha-v3-for-jetpack/" target="_blank"><?php esc_html_e('WordPress.org support forum', 'reCAPTCHA-v3-for-jetpack'); ?></a><?php esc_html_e(' for help.', 'reCAPTCHA-v3-for-jetpack'); ?></p>
                    </div>
                </div>
            </form><?php do_action('recaptchaforjetpack_settings_section'); ?>
        </div>
    </div>
    <?php // Footer with plugin information ?>
    <div class="jp-footer">
        <div class="jp-footer__container">
            <footer class="jp-dashboard-footer is-lg" aria-label="Jetpack">
                <ul>
                    <li><?php echo esc_html__('Version ', 'reCAPTCHA-v3-for-jetpack') . esc_html(RECAPTCHAFORJETPACK_VERSION) . esc_html__(' | By ', 'reCAPTCHA-v3-for-jetpack'); ?><a href="https://schwarttzy.com/product/recaptcha-for-jetpack/"><?php echo esc_html__('Schwarttzy', 'reCAPTCHA-v3-for-jetpack'); ?></a></li>
                    <li><a href="https://schwarttzy.com/product/recaptcha-for-jetpack/" aria-label="<?php esc_attr_e('Visit plugin site for reCAPTCHA for Jetpack', 'reCAPTCHA-v3-for-jetpack'); ?>"><?php esc_html_e('Visit plugin site', 'reCAPTCHA-v3-for-jetpack'); ?></a></li>
                    <li><?php esc_html_e('For issues, contact me at ', 'reCAPTCHA-v3-for-jetpack'); ?><a href="https://schwarttzy.com/contact-me/" target="_blank"><?php esc_html_e('schwarttzy.com/contact-me/', 'reCAPTCHA-v3-for-jetpack'); ?></a><?php esc_html_e(' or via the ', 'reCAPTCHA-v3-for-jetpack'); ?><a href="https://wordpress.org/support/plugin/recaptcha-v3-for-jetpack/" target="_blank"><?php esc_html_e('WordPress.org support forum', 'reCAPTCHA-v3-for-jetpack'); ?></a></li>
                </ul>
            </footer>
        </div>
    </div>
    <?php // JavaScript to show/hide conditional options based on radio selection ?>
    <script type="text/javascript">
        document.addEventListener('DOMContentLoaded', function() {
            const radios = document.querySelectorAll('input[name="recaptchaforjetpack_loading_option"]');
            const typesOptions = document.getElementById('specific_types_options');
            const slugsOptions = document.getElementById('specific_slugs_options');

            // Run immediately on page load so saved options are visible
            function toggleOptions() {
                const selectedValue = document.querySelector('input[name="recaptchaforjetpack_loading_option"]:checked').value;
                typesOptions.style.display = (selectedValue === 'specific_types') ? 'block' : 'none';
                slugsOptions.style.display = (selectedValue === 'specific_slugs') ? 'block' : 'none';
            }

            toggleOptions();  // ← Immediate execution

            // Also listen for future changes
            radios.forEach(radio => {
                radio.addEventListener('change', toggleOptions);
            });
        });
    </script>
    <?php
}
?>