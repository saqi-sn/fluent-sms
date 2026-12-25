<?php
/**
 * Plugin Name: Fluent SMS
 * Plugin URI: https://ravizh.agency/
 * Description: SMS integration for Fluent CRM
 * Version: 2.0.0
 * Author: Ali Sahafi
 * Author URI: https://alisahafi.com
 * License: GPL v2 or later
 * Text Domain: fluentsms
 */

defined('ABSPATH') || exit;

/**
 * Check if Fluent CRM is active
 */
function fluentsms_is_fluent_crm_active() {
    return defined('FLUENTCRM') && class_exists('FluentCrm\App\Services\Funnel\BaseAction');
}

/**
 * Show admin notice if Fluent CRM is not active
 */
function fluentsms_admin_notice_missing_fluent_crm() {
    ?>
    <div class="notice notice-error">
        <p><?php _e('Fluent SMS requires Fluent CRM plugin to be installed and activated.', 'fluentsms'); ?></p>
    </div>
    <?php
}

/**
 * Get a contact's phone number, falling back to the WooCommerce billing
 * phone usermeta when FluentCRM's own `phone` column hasn't been synced yet.
 */
function fluentsms_get_contact_phone($subscriber) {
    if (!empty($subscriber->phone)) {
        return $subscriber->phone;
    }

    if (!empty($subscriber->user_id)) {
        $billingPhone = get_user_meta($subscriber->user_id, 'billing_phone', true);
        if ($billingPhone) {
            return $billingPhone;
        }
    }

    return '';
}

/**
 * Initialize the plugin
 */
function fluentsms_init() {
    if (!fluentsms_is_fluent_crm_active()) {
        add_action('admin_notices', 'fluentsms_admin_notice_missing_fluent_crm');
        return;
    }

    // Load core files
    require_once __DIR__ . '/includes/db/migrations.php';
    
    // Load provider base and manager first
    require_once __DIR__ . '/includes/providers/base-provider.php';
    require_once __DIR__ . '/includes/providers/provider-manager.php';
    
    // Then load specific providers
    require_once __DIR__ . '/includes/providers/ippanel-provider.php';
    require_once __DIR__ . '/includes/providers/mellipayamak-provider.php';
    require_once __DIR__ . '/includes/providers/smsir-provider.php';
    require_once __DIR__ . '/includes/providers/kavenegar-provider.php';
    require_once __DIR__ . '/includes/providers/farazsms-provider.php';

    // Load actions last as they depend on providers
    require_once __DIR__ . '/includes/actions/sendsmsaction.php';

    // Initialize SMS action
    new \Fluentsms\Actions\SendSmsAction();

    // Add SMS Settings menu
    add_action('admin_menu', function() {
        add_menu_page(
            __('Fluent SMS Settings', 'fluentsms'),
            __('Fluent SMS', 'fluentsms'),
            'manage_options',
            'fluentsms-settings',
            'fluentsms_render_settings_page',
            'dashicons-email-alt',
            2  // Position right after Fluent CRM (which is typically at position 1)
        );
    });

    // Add SMS history tab to contact profile
    add_filter('fluentcrm_profile_sections', function($sections) {
        $sections['sms_history'] = [
            'name'    => 'fluentcrm_profile_extended',
            'title'   => __('SMS', 'fluentsms'),
            'handler' => 'route',
            'query'   => [
                'handler' => 'sms_history'
            ]
        ];
        return $sections;
    });

    // Register SMS history route handler
    add_filter('fluencrm_profile_section_sms_history', function($content, $subscriber) {
        global $wpdb;

        $content['heading'] = __('SMS', 'fluentsms');

        // Add send message form
        $formHtml = '<div class="fc_send_sms_form">';
        $formHtml .= '<div class="fc_box fc_box_full">';
        $formHtml .= '<div class="fc_box_header">';
        $formHtml .= '<h3>' . __('Send SMS', 'fluentsms') . '</h3>';
        $formHtml .= '</div>';
        $formHtml .= '<div class="fc_box_body">';
        $formHtml .= '<div class="fc_field_group">';
        $formHtml .= '<label class="fc_field_label">' . __('Phone Number', 'fluentsms') . '</label>';
        $formHtml .= '<div class="fc_field_input">';
        $formHtml .= '<input type="text" class="fc_input_text" value="' . esc_attr(fluentsms_get_contact_phone($subscriber)) . '" readonly>';
        $formHtml .= '</div>';
        $formHtml .= '</div>';
        $formHtml .= '<div class="fc_field_group">';
        $formHtml .= '<label class="fc_field_label">' . __('Message', 'fluentsms') . ' <span class="required">*</span></label>';
        $formHtml .= '<div class="fc_field_input">';
        $formHtml .= '<textarea name="sms_message" class="fc_input_text" rows="4" placeholder="' . esc_attr__('Enter your message here', 'fluentsms') . '"></textarea>';
        $formHtml .= '</div>';
        $formHtml .= '</div>';
        $formHtml .= '<div class="fc_field_group">';
        $formHtml .= '<button type="button" class="fc_button fc_button_primary" id="send_sms_button" data-contact-id="' . esc_attr($subscriber->id) . '">';
        $formHtml .= __('Send SMS', 'fluentsms');
        $formHtml .= '</button>';
        $formHtml .= '<span class="fc_inline_notice"></span>';
        $formHtml .= '<span class="spinner"></span>';
        $formHtml .= '</div>';
        $formHtml .= '</div>';
        $formHtml .= '</div>';
        $formHtml .= '</div>';

        // Add history table
        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}fc_sms_history WHERE contact_id = %d ORDER BY created_at DESC",
            $subscriber->id
        ));

        if (empty($history)) {
            $content['content_html'] = $formHtml . '<div class="fc_empty_state">' . __('No SMS history found for this contact', 'fluentsms') . '</div>';
            return $content;
        }

        $tableHtml = '<div class="fc_box fc_box_full mt-4">';
        $tableHtml .= '<div class="fc_box_header">';
        $tableHtml .= '<h3>' . __('SMS History', 'fluentsms') . '</h3>';
        $tableHtml .= '</div>';
        $tableHtml .= '<div class="fc_box_body p-0">';
        $tableHtml .= '<table class="fc_table"><thead><tr>';
        $tableHtml .= '<th>' . __('Date', 'fluentsms') . '</th>';
        $tableHtml .= '<th>' . __('Pattern ID', 'fluentsms') . '</th>';
        $tableHtml .= '<th>' . __('Phone Number', 'fluentsms') . '</th>';
        $tableHtml .= '<th>' . __('Status', 'fluentsms') . '</th>';
        $tableHtml .= '<th>' . __('Message', 'fluentsms') . '</th>';
        $tableHtml .= '</tr></thead><tbody>';

        foreach ($history as $item) {
            $status_class = $item->status === 'sent' ? 'fc_status_success' : 'fc_status_failed';
            $status_text = $item->status === 'sent' ? __('Sent', 'fluentsms') : __('Failed', 'fluentsms');
            
            $tableHtml .= '<tr>';
            $tableHtml .= '<td>' . date('Y-m-d H:i:s', strtotime($item->created_at)) . '</td>';
            $tableHtml .= '<td>' . esc_html($item->pattern_id ?: __('Direct', 'fluentsms')) . '</td>';
            $tableHtml .= '<td>' . esc_html($item->phone_number) . '</td>';
            $tableHtml .= '<td><span class="fc_status_pill ' . $status_class . '">' . $status_text . '</span></td>';
            $tableHtml .= '<td>' . ($item->error_message ?: __('Message sent successfully', 'fluentsms')) . '</td>';
            $tableHtml .= '</tr>';
        }

        $tableHtml .= '</tbody></table>';
        $tableHtml .= '</div>';
        $tableHtml .= '</div>';

        $content['content_html'] = $formHtml . $tableHtml;

        return $content;
    }, 10, 2);

    // Add AJAX handler for sending SMS
    add_action('wp_ajax_fluentsms_send_direct_message', function() {
        check_ajax_referer('fluentsms_ajax');

        $contact_id = intval($_POST['contact_id']);
        $message = sanitize_textarea_field($_POST['message']);

        if (!$contact_id || !$message) {
            wp_send_json_error([
                'message' => __('Please enter a message', 'fluentsms')
            ]);
        }

        $subscriber = FluentCrmApi('contacts')->getContact($contact_id);
        if (!$subscriber) {
            wp_send_json_error([
                'message' => __('Contact not found', 'fluentsms')
            ]);
        }

        $phone_number = fluentsms_get_contact_phone($subscriber);
        if (!$phone_number) {
            wp_send_json_error([
                'message' => __('Contact does not have a phone number', 'fluentsms')
            ]);
        }

        $settings = get_option('fluentsms_settings', []);
        $provider_id = $settings['active_provider'] ?? '';
        
        if (!$provider_id) {
            wp_send_json_error([
                'message' => __('No active SMS provider configured', 'fluentsms')
            ]);
        }

        $provider = \Fluentsms\Providers\ProviderManager::getInstance()->getProvider($provider_id);
        if (!$provider) {
            wp_send_json_error([
                'message' => __('SMS provider not found', 'fluentsms')
            ]);
        }

        // Format phone number before sending
        $phone_number = preg_replace('/[^0-9+]/', '', $phone_number);
        if (!$phone_number) {
            wp_send_json_error([
                'message' => __('Invalid phone number format', 'fluentsms')
            ]);
        }

        // Log the attempt
        error_log('FluentSMS: Attempting to send direct message to ' . $phone_number);
        
        $result = $provider->sendDirectMessage($phone_number, $message);
        
        error_log('FluentSMS: Send result - ' . print_r($result, true));

        $provider->logHistory($contact_id, $phone_number, '', [], $result['status'], $result['message']);

        if ($result['status'] === 'sent') {
            wp_send_json_success([
                'message' => __('Message sent successfully', 'fluentsms')
            ]);
        } else {
            wp_send_json_error([
                'message' => $result['message']
            ]);
        }
    });

    // Add necessary scripts
    add_action('admin_footer', function() {
        ?>
        <script>
        jQuery(document).ready(function($) {
            $(document).on('click', '#send_sms_button', function() {
                var button = $(this);
                var spinner = button.siblings('.spinner');
                var notice = button.siblings('.fc_inline_notice');
                var message = button.closest('.fc_box').find('textarea[name="sms_message"]').val();
                var contactId = button.data('contact-id');

                if (!message) {
                    notice.removeClass('success').addClass('error').text('<?php echo esc_js(__('Please enter a message', 'fluentsms')); ?>');
                    return;
                }

                button.prop('disabled', true);
                spinner.addClass('is-active');
                notice.removeClass('success error').text('');

                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'fluentsms_send_direct_message',
                        _ajax_nonce: '<?php echo wp_create_nonce('fluentsms_ajax'); ?>',
                        contact_id: contactId,
                        message: message
                    },
                    success: function(response) {
                        console.log('FluentSMS: Response', response);
                        if (response.success) {
                            notice.removeClass('error').addClass('success').text(response.data.message);
                            setTimeout(function() {
                                location.reload();
                            }, 1000);
                        } else {
                            notice.removeClass('success').addClass('error').text(response.data.message || '<?php echo esc_js(__('An error occurred while sending the message', 'fluentsms')); ?>');
                        }
                    },
                    error: function(xhr, status, error) {
                        console.error('FluentSMS: Error', error);
                        notice.removeClass('success').addClass('error').text('<?php echo esc_js(__('An error occurred while sending the message', 'fluentsms')); ?>');
                    },
                    complete: function() {
                        button.prop('disabled', false);
                        spinner.removeClass('is-active');
                    }
                });
            });
        });
        </script>

        <style>
        .fc_box {
            background: #fff;
            border: 1px solid #e2e2e2;
            box-shadow: 0 1px 1px rgba(0,0,0,.04);
            margin-bottom: 20px;
        }
        .fc_box_full {
            width: 100%;
        }
        .fc_box_header {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
            background: #f8f9fa;
        }
        .fc_box_header h3 {
            margin: 0;
            font-size: 16px;
            font-weight: 500;
        }
        .fc_box_body {
            padding: 20px;
        }
        .fc_box_body.p-0 {
            padding: 0;
        }
        .fc_field_group {
            margin-bottom: 20px;
        }
        .fc_field_group:last-child {
            margin-bottom: 0;
        }
        .fc_field_label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
        }
        .fc_field_input input,
        .fc_field_input textarea {
            width: 100%;
            max-width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        .fc_field_input input[readonly] {
            background: #f8f9fa;
        }
        .fc_button {
            display: inline-block;
            padding: 8px 16px;
            border: 0;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            line-height: 1.5;
        }
        .fc_button_primary {
            background: #2271b1;
            color: #fff;
        }
        .fc_button_primary:hover {
            background: #135e96;
            color: #fff;
        }
        .fc_button:disabled {
            opacity: 0.7;
            cursor: not-allowed;
        }
        .spinner {
            float: none;
            margin: 0 0 0 10px;
            vertical-align: middle;
        }
        .fc_inline_notice {
            display: inline-block;
            margin-left: 10px;
            font-size: 13px;
            line-height: 1.5;
            vertical-align: middle;
        }
        .fc_inline_notice.success {
            color: #0a7d15;
        }
        .fc_inline_notice.error {
            color: #cc1818;
        }
        .mt-4 {
            margin-top: 20px;
        }
        </style>
        <?php
    });

    // Add styles for SMS history table
    add_action('admin_head', function() {
        ?>
        <style>
        .fc_list_items {
            padding: 20px;
        }
        .fc_table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .fc_table th,
        .fc_table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        .fc_table th {
            background: #f9f9f9;
            font-weight: 500;
        }
        .fc_status_pill {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }
        .fc_status_success {
            background: #e3f3e4;
            color: #0a7d15;
        }
        .fc_status_failed {
            background: #fde8e8;
            color: #cc1818;
        }
        .fc_empty_state {
            text-align: center;
            color: #666;
            padding: 30px !important;
            background: #f9f9f9;
        }
        </style>
        <?php
    });
}

// Activation hook
function fluentsms_activate() {
    if (!fluentsms_is_fluent_crm_active()) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die(__('Fluent SMS requires Fluent CRM plugin to be installed and activated.', 'fluentsms'));
    }

    // Force create database tables
    require_once __DIR__ . '/includes/db/migrations.php';
    fluentsms_create_tables();

    // Set installed flag
    update_option('fluentsms_installed', true);

    // Set default settings if not exists
    if (!get_option('fluentsms_settings')) {
        update_option('fluentsms_settings', [
            'active_provider' => '',
            'providers' => []
        ]);
    }
}

// Deactivation hook
function fluentsms_deactivate() {
    // Remove installed flag
    delete_option('fluentsms_installed');
}

register_activation_hook(__FILE__, 'fluentsms_activate');
register_deactivation_hook(__FILE__, 'fluentsms_deactivate');

// Initialize the plugin after Fluent CRM is loaded
add_action('plugins_loaded', 'fluentsms_init');

// Also create tables on plugin load if they don't exist
add_action('plugins_loaded', function() {
    if (get_option('fluentsms_installed')) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'fc_sms_history';
        if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") != $table_name) {
            require_once __DIR__ . '/includes/db/migrations.php';
            fluentsms_create_tables();
        }
    }
});

// Render settings page
function fluentsms_render_settings_page() {
    $provider_manager = \Fluentsms\Providers\ProviderManager::getInstance();
    $settings = get_option('fluentsms_settings', []);
    
    if ($_POST && check_admin_referer('fluentsms_save_settings')) {
        $newSettings = [
            'active_provider' => sanitize_text_field($_POST['active_provider'] ?? ''),
            'providers' => []
        ];

        // Save provider-specific settings
        foreach ($provider_manager->getProviders() as $provider) {
            $id = $provider->getId();
            $providerSettings = [];
            foreach ($provider->getSettingsFields() as $field => $config) {
                $providerSettings[$field] = sanitize_text_field($_POST['providers'][$id][$field] ?? '');
            }
            $newSettings['providers'][$id] = $providerSettings;
        }

        // Validate the selected provider's settings server-side (a safety net
        // in case the browser's own validation - which only applies to the
        // visible panel - was bypassed, e.g. JS failed to load).
        $activeErrors = [];
        if ($newSettings['active_provider']) {
            $activeProviderObj = $provider_manager->getProvider($newSettings['active_provider']);
            if ($activeProviderObj) {
                $activeErrors = $activeProviderObj->validateSettings($newSettings['providers'][$newSettings['active_provider']] ?? []);
            }
        }

        if ($activeErrors) {
            echo '<div class="notice notice-error"><p>' . esc_html(implode(' ', $activeErrors)) . '</p></div>';
        } else {
            update_option('fluentsms_settings', $newSettings);
            echo '<div class="notice notice-success"><p>' . __('Settings saved successfully', 'fluentsms') . '</p></div>';
        }

        // Re-display what was submitted either way, so the user doesn't lose their input on a validation error.
        $settings = $newSettings;
    }
    
    ?>
    <div class="wrap">
        <div class="fc_app_wrapper fc_main_wrapper">
            <div class="fc_app_container">
                <div class="fc_app_content">
                    <div class="fc_app_content_inner">
                        <div class="fc_app_title">
                            <h2><?php _e('SMS Settings', 'fluentsms'); ?></h2>
                        </div>
                        
                        <div class="fc_app_content_body">
                            <form method="post" action="" class="fc_settings_form">
                                <?php wp_nonce_field('fluentsms_save_settings'); ?>
                                
                                <div class="fc_settings_panel">
                                    <div class="fc_settings_panel_header">
                                        <h3><?php _e('Active Provider', 'fluentsms'); ?></h3>
                                    </div>
                                    <div class="fc_settings_panel_body">
                                        <div class="fc_field_group">
                                            <label class="fc_field_label"><?php _e('Select Provider', 'fluentsms'); ?></label>
                                            <div class="fc_field_input">
                                                <select name="active_provider" class="fc_select">
                                                    <option value=""><?php _e('Select a provider', 'fluentsms'); ?></option>
                                                    <?php foreach ($provider_manager->getProviders() as $provider): ?>
                                                        <option value="<?php echo esc_attr($provider->getId()); ?>" <?php selected($settings['active_provider'] ?? '', $provider->getId()); ?>>
                                                            <?php echo esc_html($provider->getName()); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <?php foreach ($provider_manager->getProviders() as $provider): ?>
                                    <div class="fc_settings_panel provider_panel" id="provider_<?php echo esc_attr($provider->getId()); ?>">
                                        <div class="fc_settings_panel_header">
                                            <h3><?php echo esc_html($provider->getName()); ?> <?php _e('Settings', 'fluentsms'); ?></h3>
                                        </div>
                                        <div class="fc_settings_panel_body">
                                            <?php 
                                            $providerId = $provider->getId();
                                            $providerSettings = $settings['providers'][$providerId] ?? [];
                                            foreach ($provider->getSettingsFields() as $field => $config): 
                                            ?>
                                                <div class="fc_field_group">
                                                    <label class="fc_field_label">
                                                        <?php echo esc_html($config['label']); ?>
                                                        <?php if (!empty($config['required'])): ?>
                                                            <span class="required">*</span>
                                                        <?php endif; ?>
                                                    </label>
                                                    <div class="fc_field_input">
                                                        <input
                                                            type="<?php echo esc_attr($config['type']); ?>"
                                                            name="<?php echo esc_attr("providers[{$providerId}][{$field}]"); ?>"
                                                            value="<?php echo esc_attr($providerSettings[$field] ?? ''); ?>"
                                                            class="fc_input_text"
                                                            <?php echo !empty($config['required']) ? 'data-required="1"' : ''; ?>
                                                        >
                                                        <?php if (!empty($config['help'])): ?>
                                                            <p class="fc_field_help"><?php echo esc_html($config['help']); ?></p>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                
                                <div class="fc_settings_buttons">
                                    <button type="submit" class="fc_button fc_button_primary">
                                        <?php _e('Save Changes', 'fluentsms'); ?>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <style>
        .fc_app_wrapper {
            margin: 20px 20px 0 0;
            background: #fff;
            border: 1px solid #e2e2e2;
            box-shadow: 0 1px 1px rgba(0,0,0,.04);
            min-height: 850px;
        }
        .fc_app_title {
            padding: 20px;
            border-bottom: 1px solid #eee;
        }
        .fc_app_title h2 {
            margin: 0;
            font-size: 24px;
            font-weight: 400;
        }
        .fc_settings_panel {
            margin-bottom: 20px;
            background: #fff;
            border: 1px solid #e2e2e2;
            box-shadow: 0 1px 1px rgba(0,0,0,.04);
        }
        .fc_settings_panel_header {
            padding: 15px 20px;
            border-bottom: 1px solid #eee;
        }
        .fc_settings_panel_header h3 {
            margin: 0;
            font-size: 16px;
            font-weight: 500;
        }
        .fc_settings_panel_body {
            padding: 20px;
        }
        .fc_field_group {
            margin-bottom: 20px;
        }
        .fc_field_label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
        }
        .fc_field_input input,
        .fc_field_input select {
            width: 100%;
            max-width: 400px;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        .fc_field_help {
            margin-top: 5px;
            color: #666;
            font-style: italic;
        }
        .fc_settings_buttons {
            padding: 20px;
            background: #f9f9f9;
            border-top: 1px solid #eee;
            text-align: right;
        }
        .fc_button {
            display: inline-block;
            padding: 10px 20px;
            border: 0;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
        }
        .fc_button_primary {
            background: #2271b1;
            color: #fff;
        }
        .fc_button_primary:hover {
            background: #135e96;
            color: #fff;
        }
        .required {
            color: #dc3232;
        }
        .provider_panel {
            display: none;
        }
        .provider_panel.active {
            display: block;
        }
    </style>

    <script>
    jQuery(document).ready(function($) {
        // Show/hide provider settings based on selection.
        // Fields in hidden panels must not carry the `required` attribute -
        // browsers will silently block form submission on an empty hidden
        // required field with no visible validation message, which looks
        // exactly like clicking Save does nothing.
        function toggleProviderSettings() {
            var selectedProvider = $('select[name="active_provider"]').val();
            $('.provider_panel').removeClass('active')
                .find('[data-required="1"]').removeAttr('required');
            if (selectedProvider) {
                $('#provider_' + selectedProvider).addClass('active')
                    .find('[data-required="1"]').attr('required', 'required');
            }
        }

        // Initial state
        toggleProviderSettings();

        // On change
        $('select[name="active_provider"]').on('change', toggleProviderSettings);
    });
    </script>
    <?php
} 