<?php
namespace Fluentsms\Providers;

class IppanelProvider extends BaseProvider {
    const API_BASE = 'https://api2.ippanel.com/api/v1';

    public function __construct() {
        $this->id = 'ippanel';
        $this->name = 'IPPanel';
        $this->settings = get_option('fluentsms_settings', [])['providers'][$this->id] ?? [];
    }

    public function getSettingsFields(): array {
        return [
            'api_key' => [
                'type' => 'password',
                'label' => __('API Key', 'fluentsms'),
                'required' => true,
                'help' => __('Your API key from the IPPanel dashboard (Settings > API Keys)', 'fluentsms')
            ],
            'from' => [
                'type' => 'text',
                'label' => __('Originator Number', 'fluentsms'),
                'required' => true
            ]
        ];
    }

    public function validateSettings(array $settings): array {
        $errors = [];

        if (empty($settings['api_key'])) {
            $errors[] = __('API Key is required', 'fluentsms');
        }

        if (empty($settings['from'])) {
            $errors[] = __('Originator Number is required', 'fluentsms');
        }

        return $errors;
    }

    /**
     * Call the IPPanel REST API v1.
     */
    private function request(string $path, array $body): array {
        $settings = $this->getSettings();

        $handler = curl_init(self::API_BASE . $path);
        curl_setopt($handler, CURLOPT_CUSTOMREQUEST, 'POST');
        curl_setopt($handler, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handler, CURLOPT_TIMEOUT, 30);
        curl_setopt($handler, CURLOPT_POSTFIELDS, json_encode($body));
        curl_setopt($handler, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json',
            'apikey: ' . $settings['api_key']
        ]);

        $response = curl_exec($handler);
        $httpCode = curl_getinfo($handler, CURLINFO_HTTP_CODE);
        $error = curl_error($handler);

        curl_close($handler);

        error_log('FluentSMS: IPPanel request - ' . $path . ' - HTTP Code: ' . $httpCode);
        error_log('FluentSMS: IPPanel response - Body: ' . $response);

        if ($error) {
            error_log('FluentSMS: IPPanel curl error: ' . $error);
            return [
                'ok' => false,
                'message' => 'Curl error: ' . $error
            ];
        }

        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'ok' => false,
                'message' => 'Invalid response from provider: ' . $response
            ];
        }

        // API envelope: {status, code, data, errorMessage, meta}
        if (!empty($result['errorMessage'])) {
            return [
                'ok' => false,
                'message' => $result['errorMessage'],
                'code' => $result['code'] ?? null,
                'data' => $result
            ];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            return [
                'ok' => false,
                'message' => 'HTTP Error: ' . $httpCode . ' - ' . $response,
                'data' => $result
            ];
        }

        return [
            'ok' => true,
            'data' => $result['data'] ?? []
        ];
    }

    public function send(string $to, string $patternId, array $variables = []): array {
        $settings = $this->getSettings();

        if (!$this->isConfigured()) {
            error_log('FluentSMS: IPPanel provider not configured properly');
            return [
                'success' => false,
                'message' => 'Provider not configured properly'
            ];
        }

        try {
            $formattedNumber = $this->formatPhoneNumber($to);
            if (!$formattedNumber) {
                error_log('FluentSMS: Invalid phone number format for: ' . $to);
                return [
                    'success' => false,
                    'message' => 'Invalid phone number format'
                ];
            }

            if (empty($variables)) {
                error_log('FluentSMS: No variables provided for pattern: ' . $patternId);
                return [
                    'success' => false,
                    'message' => 'Pattern variables are required but none were provided'
                ];
            }

            $variableStrings = [];
            foreach ($variables as $key => $value) {
                $variableStrings[$key] = (string) $value;
            }

            $result = $this->request('/sms/pattern/normal/send', [
                'code' => $patternId,
                'sender' => $settings['from'],
                'recipient' => $formattedNumber,
                'variable' => $variableStrings
            ]);

            if (!$result['ok']) {
                return [
                    'success' => false,
                    'message' => $result['message'],
                    'code' => $result['code'] ?? null
                ];
            }

            return [
                'success' => true,
                'message' => 'SMS sent successfully',
                'reference_id' => $result['data']['message_id'] ?? '',
                'data' => $result['data']
            ];

        } catch (\Exception $e) {
            error_log('FluentSMS: IPPanel exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function getPatternPlaceholders(string $pattern_code): array {
        // IPPanel doesn't provide an API to get pattern details
        // We could potentially cache this information when creating templates
        return [];
    }

    public function sendDirectMessage(string $phone_number, string $message): array {
        if (!$this->isConfigured()) {
            return [
                'status' => 'failed',
                'message' => 'Provider settings are not configured properly'
            ];
        }

        $settings = $this->getSettings();

        $formattedNumber = $this->formatPhoneNumber($phone_number);
        if (!$formattedNumber) {
            error_log('FluentSMS: Invalid phone number format for: ' . $phone_number);
            return [
                'status' => 'failed',
                'message' => 'Invalid phone number format'
            ];
        }

        $result = $this->request('/sms/send/webservice/single', [
            'sender' => $settings['from'],
            'recipient' => [$formattedNumber],
            'message' => $message,
            'description' => [
                'summary' => 'FluentSMS direct message',
                'count_recipient' => '1'
            ]
        ]);

        if (!$result['ok']) {
            return [
                'status' => 'failed',
                'message' => $result['message']
            ];
        }

        return [
            'status' => 'sent',
            'message' => 'Message sent successfully',
            'reference_id' => $result['data']['message_id'] ?? ''
        ];
    }
}
