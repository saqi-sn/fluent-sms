<?php
namespace Fluentsms\Providers;

abstract class BaseProvider {
    /**
     * Provider ID
     */
    protected $id;

    /**
     * Provider Name
     */
    protected $name;

    /**
     * Provider Settings
     */
    protected $settings;

    /**
     * Get provider ID
     */
    public function getId(): string {
        return $this->id;
    }

    /**
     * Get provider name
     */
    public function getName(): string {
        return $this->name;
    }

    /**
     * Get provider settings
     */
    public function getSettings(): array {
        return $this->settings;
    }

    /**
     * Set provider settings
     */
    public function setSettings(array $settings) {
        $this->settings = $settings;
    }

    /**
     * Get provider settings fields
     */
    abstract public function getSettingsFields(): array;

    /**
     * Validate provider settings
     */
    public function isConfigured(): bool {
        $settings = $this->getSettings();
        $fields = $this->getSettingsFields();
        
        foreach ($fields as $field => $config) {
            if (!empty($config['required']) && empty($settings[$field])) {
                return false;
            }
        }
        
        return true;
    }

    /**
     * Format phone number
     */
    public function formatPhoneNumber(string $number): string {
        // Remove any non-numeric characters except +
        $number = preg_replace('/[^0-9+]/', '', $number);
        
        // If number starts with 0, remove it and add country code
        if (substr($number, 0, 1) === '0') {
            $number = '98' . substr($number, 1);
        }
        
        // If number doesn't start with +, add it
        if (substr($number, 0, 1) !== '+') {
            $number = '+' . $number;
        }
        
        return $number;
    }

    /**
     * Log SMS history
     */
    public function logHistory(int $contactId, string $phoneNumber, string $patternId, array $variables, string $status, string $message = ''): bool {
        global $wpdb;

        $data = [
            'contact_id' => $contactId,
            'provider' => $this->getId(),
            'pattern_id' => $patternId,
            'phone_number' => $phoneNumber,
            'variables' => json_encode($variables),
            'status' => $status,
            'error_message' => $message,
            'created_at' => current_time('mysql')
        ];

        error_log('FluentSMS: Logging history - ' . json_encode($data));

        $result = $wpdb->insert(
            $wpdb->prefix . 'fc_sms_history',
            $data,
            [
                '%d', // contact_id
                '%s', // provider
                '%s', // pattern_id
                '%s', // phone_number
                '%s', // variables
                '%s', // status
                '%s', // error_message
                '%s'  // created_at
            ]
        );

        if ($result === false) {
            error_log('FluentSMS: Failed to log history - ' . $wpdb->last_error);
            return false;
        }

        return true;
    }

    abstract public function validateSettings(array $settings): array;

    /**
     * Send SMS
     */
    abstract public function send(string $to, string $patternId, array $variables = []): array;

    abstract public function sendDirectMessage(string $phone_number, string $message): array;

    abstract public function getPatternPlaceholders(string $pattern_code): array;
} 