<?php
namespace Fluentsms\Actions;

use FluentCrm\App\Services\Funnel\BaseAction;
use FluentCrm\App\Services\Funnel\FunnelHelper;
use FluentCrm\App\Services\Helper;
use FluentCrm\App\Services\Libs\Parser\Parser;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (!class_exists('FluentCrm\App\Services\Funnel\BaseAction')) {
    return;
}

class SendSmsAction extends BaseAction
{
    public function __construct()
    {
        $this->actionName = 'send_sms';
        $this->priority = 20;
        parent::__construct();
    }

    public function getBlock()
    {
        return [
            'category'    => __('SMS', 'fluentsms'),
            'title'       => __('Send SMS', 'fluentsms'),
            'description' => __('Send an SMS to the contact', 'fluentsms'),
            'icon'        => 'fc-icon-send_sms',
            'settings'    => [
                'sms_setting' => '',
                'sms_var' => [
                    [
                        'data_key' => '',
                        'data_value' => ''
                    ]
                ]
            ]
        ];
    }

    public function getBlockFields()
    {
        return [
            'title'     => __('Send SMS', 'fluentsms'),
            'sub_title' => __('Send an SMS to the contact using pattern', 'fluentsms'),
            'fields'    => [
                'sms_setting'  => [
                    'type'        => 'input-text',
                    'label'       => __('Pattern ID', 'fluentsms'),
                    'placeholder' => __('Enter your pattern ID here...', 'fluentsms'),
                    'help'        => __('Enter the pattern ID from your SMS provider', 'fluentsms')
                ],
                'sms_var' => [
                    'label' => __('Pattern Variables', 'fluentsms'),
                    'type'  => 'text-value-multi-properties',
                    'data_key_label'   => __('Variable Name', 'fluentsms'),
                    'data_value_label' => __('Variable Value', 'fluentsms'),
                    'value_input_type' => 'text-popper',
                    'help'  => __('Add variables that will be replaced in your SMS pattern', 'fluentsms')
                ]
            ]
        ];
    }

    public function handle($subscriber, $sequence, $funnelSubscriberId, $settings)
    {
        error_log('FluentSMS Debug - Received settings: ' . json_encode($settings));
        error_log('FluentSMS Debug - Sequence settings: ' . json_encode($sequence->settings));

        $pattern_id = $sequence->settings['sms_setting'] ?? '';
        $variables = $sequence->settings['sms_var'] ?? [];

        error_log('FluentSMS Debug - Pattern ID: ' . $pattern_id);
        error_log('FluentSMS Debug - Variables: ' . json_encode($variables));

        if (!$pattern_id) {
            $this->addLog($funnelSubscriberId, 'failed', 'Pattern ID is required');
            return false;
        }

        if (!$subscriber->phone) {
            $this->addLog($funnelSubscriberId, 'failed', 'Contact does not have a phone number');
            return false;
        }

        $settings = get_option('fluentsms_settings', []);
        $provider_id = $settings['active_provider'] ?? '';
        
        if (!$provider_id) {
            $this->addLog($funnelSubscriberId, 'failed', 'No active SMS provider configured');
            return false;
        }

        $provider = \Fluentsms\Providers\ProviderManager::getInstance()->getProvider($provider_id);
        if (!$provider) {
            $this->addLog($funnelSubscriberId, 'failed', 'SMS provider not found');
            return false;
        }

        // Format phone number - just remove leading 0
        $phone_number = preg_replace('/[^0-9]/', '', $subscriber->phone);
        $phone_number = ltrim($phone_number, '0');

        if (strlen($phone_number) < 10) {
            $this->addLog($funnelSubscriberId, 'failed', 'Invalid phone number format');
            return false;
        }

        // Format variables
        $formatted_variables = [];
        $parser = new Parser();
        foreach ($variables as $variable) {
            if (!empty($variable['data_key']) && isset($variable['data_value'])) {
                $key = sanitize_text_field($variable['data_key']);
                // Parse the value using Parser class
                $value = $parser->parse($variable['data_value'], $subscriber);
                if ($value) {
                    $formatted_variables[$key] = sanitize_text_field($value);
                }
            }
        }

        error_log('FluentSMS: Sending pattern SMS - Pattern: ' . $pattern_id);
        error_log('FluentSMS: Variables: ' . json_encode($formatted_variables));

        $result = $provider->send($phone_number, $pattern_id, $formatted_variables);
        
        error_log('FluentSMS: Pattern SMS result - ' . json_encode($result));

        if ($result['success']) {
            $provider->logHistory(
                $subscriber->id,
                $phone_number,
                $pattern_id,
                $formatted_variables,
                'sent',
                isset($result['reference_id']) ? 'Ref: ' . $result['reference_id'] : 'SMS sent successfully'
            );
            
            $this->addLog(
                $funnelSubscriberId, 
                'success', 
                'SMS sent successfully' . (isset($result['reference_id']) ? ' (Ref: ' . $result['reference_id'] . ')' : '')
            );
            return true;
        }

        $provider->logHistory(
            $subscriber->id,
            $phone_number,
            $pattern_id,
            $formatted_variables,
            'failed',
            $result['message'] ?? 'Unknown error'
        );

        $this->addLog($funnelSubscriberId, 'failed', $result['message']);
        return false;
    }

    private function addLog($funnelSubscriberId, $status, $message) {
        error_log('FluentSMS: Action Log - Status: ' . $status . ', Message: ' . $message);
        do_action('fluentcrm_funnel_sequence_handle_logs', [
            'status' => $status,
            'message' => $message,
            'funnel_subscriber_id' => $funnelSubscriberId
        ]);
    }
} 