<?php
namespace Fluentsms\Providers;

class FarazSMSProvider extends BaseProvider {
    const API_BASE = 'https://api.farazsms.com';

    public function __construct() {
        $this->id = 'farazsms';
        $this->name = 'FarazSMS';
        $this->settings = get_option('fluentsms_settings', [])['providers'][$this->id] ?? [];
    }

    public function getSettingsFields(): array {
        return [
            'api_key' => [
                'type' => 'password',
                'label' => __('API Key', 'fluentsms'),
                'required' => true,
                'help' => __('Your API key from the FarazSMS panel. Website: https://farazsms.com — Docs: https://docs.farazsms.com', 'fluentsms')
            ],
            'sender' => [
                'type' => 'text',
                'label' => __('Sender / Line Number', 'fluentsms'),
                'required' => true,
                'help' => __('Your dedicated sender / line number from FarazSMS (e.g., 50002178584000)', 'fluentsms')
            ]
        ];
    }

    public function validateSettings(array $settings): array {
        $errors = [];

        if (empty($settings['api_key'])) {
            $errors[] = __('API Key is required', 'fluentsms');
        }

        if (empty($settings['sender']) && empty($settings['line_number'])) {
            $errors[] = __('Sender / Line Number is required', 'fluentsms');
        }

        return $errors;
    }

    /**
     * Format phone number for FarazSMS (09XXXXXXXXX).
     */
    public function formatPhoneNumber(string $number): string {
        // Remove any non-numeric characters
        $number = preg_replace('/[^0-9]/', '', $number);

        // If number starts with 98, convert to local 0-prefixed form
        if (substr($number, 0, 2) === '98') {
            $number = '0' . substr($number, 2);
        }

        // If number doesn't start with 0, add it
        if ($number !== '' && substr($number, 0, 1) !== '0') {
            $number = '0' . $number;
        }

        return $number;
    }

    /**
     * Map FarazSMS HTTP status codes to readable messages
     */
    private function mapHttpStatus(int $code): string {
        $statusCodes = [
            400 => 'Request parameters are incorrect',
            401 => 'Authentication failed or API key is invalid',
            403 => 'Access denied',
            404 => 'Resource not found',
            422 => 'Validation failed',
            429 => 'Request rate limit exceeded',
            500 => 'Server error',
            503 => 'Service unavailable'
        ];

        return $statusCodes[$code] ?? 'Unknown error (HTTP ' . $code . ')';
    }

    /**
     * Map FarazSMS send / delivery status values to readable messages
     */
    private function mapDeliveryStatus(string $status): string {
        $deliveryStatuses = [
            'init' => 'Initialized',
            'pending-approval' => 'Pending approval',
            'insufficient-balance' => 'Insufficient account credit',
            'cancelled' => 'Canceled',
            'rejected' => 'Rejected',
            'not-started' => 'Not started',
            'in-queue' => 'In sending queue',
            'sent' => 'Sent to telecommunication center',
            'delivered' => 'Delivered',
            'send-failure' => 'Send failed',
            'delivery-failure' => 'Not delivered to phone',
            'delivery-undetermined' => 'Delivery status undetermined',
            'system-error' => 'System error',
            'blacklist' => 'Blacklisted'
        ];

        return $deliveryStatuses[$status] ?? 'Unknown status (' . $status . ')';
    }

    /**
     * Get status message from a FarazSMS status value
     */
    public function getStatusMessage(string $status): string {
        return $this->mapDeliveryStatus($status);
    }

    /**
     * Resolve the configured sender / line number.
     */
    private function getSender(): string {
        $settings = $this->getSettings();
        return (string) ($settings['sender'] ?? $settings['line_number'] ?? '');
    }

    /**
     * Normalize pattern attributes to a JSON object of string values.
     */
    private function normalizeAttributes(array $variables) {
        if (empty($variables)) {
            return new \stdClass();
        }

        $attributes = [];
        foreach ($variables as $key => $value) {
            $attributes[(string) $key] = (string) $value;
        }

        return $attributes;
    }

    /**
     * Call the FarazSMS REST API.
     */
    private function request(string $method, string $path, ?array $body = null): array {
        $settings = $this->getSettings();
        $api_key = $settings['api_key'] ?? '';

        $curl = curl_init();
        $options = [
            CURLOPT_URL => self::API_BASE . $path,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => [
                'Api-Key: ' . $api_key,
                'Content-Type: application/json',
                'Accept: application/json'
            ]
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($body);
        }

        curl_setopt_array($curl, $options);

        $response = curl_exec($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);

        curl_close($curl);

        error_log('FluentSMS: FarazSMS request - ' . $method . ' ' . $path . ' - HTTP Code: ' . $httpCode);
        error_log('FluentSMS: FarazSMS response - Body: ' . $response);

        if ($error) {
            error_log('FluentSMS: FarazSMS curl error: ' . $error);
            return [
                'ok' => false,
                'http_code' => $httpCode,
                'message' => 'Curl error: ' . $error
            ];
        }

        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'ok' => false,
                'http_code' => $httpCode,
                'message' => $response !== false && $response !== '' ? $response : $this->mapHttpStatus($httpCode)
            ];
        }

        $apiStatus = $result['status'] ?? '';
        if ($httpCode < 200 || $httpCode >= 300 || $apiStatus === 'error') {
            return [
                'ok' => false,
                'http_code' => $httpCode,
                'message' => $this->extractErrorMessage($result, $httpCode, (string) $response),
                'data' => $result
            ];
        }

        if ($apiStatus !== '' && $apiStatus !== 'success') {
            return [
                'ok' => false,
                'http_code' => $httpCode,
                'message' => $this->extractErrorMessage($result, $httpCode, (string) $response),
                'data' => $result
            ];
        }

        return [
            'ok' => true,
            'http_code' => $httpCode,
            'data' => $result['data'] ?? $result,
            'raw' => $result
        ];
    }

    /**
     * Extract a readable error message from a FarazSMS API response.
     */
    private function extractErrorMessage(array $result, int $httpCode, string $raw): string {
        if (!empty($result['message']) && is_string($result['message'])) {
            return $result['message'];
        }

        if (!empty($result['messages'])) {
            if (is_string($result['messages'])) {
                return $result['messages'];
            }

            if (is_array($result['messages'])) {
                $parts = [];
                array_walk_recursive($result['messages'], function ($value) use (&$parts) {
                    if (is_string($value) && $value !== '') {
                        $parts[] = $value;
                    }
                });
                if (!empty($parts)) {
                    return implode(' ', $parts);
                }
            }
        }

        if ($httpCode >= 400) {
            return $this->mapHttpStatus($httpCode);
        }

        return $raw !== '' ? $raw : 'Unknown error';
    }

    /**
     * Extract a send reference ID from a FarazSMS success payload.
     */
    private function extractReferenceId($data): string {
        if (is_array($data) && isset($data['id'])) {
            return (string) $data['id'];
        }

        if (is_numeric($data)) {
            return (string) $data;
        }

        return '';
    }

    public function send(string $to, string $patternId, array $variables = []): array {
        if (!$this->isConfigured()) {
            error_log('FluentSMS: FarazSMS provider not configured properly');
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

            $sender = $this->getSender();

            error_log('FluentSMS: FarazSMS sending pattern SMS - To: ' . $formattedNumber . ', Pattern: ' . $patternId);
            error_log('FluentSMS: FarazSMS variables: ' . json_encode($variables));

            $request_data = [
                'code' => $patternId,
                'attributes' => $this->normalizeAttributes($variables),
                'recipient' => $formattedNumber,
                'line_number' => $sender,
                'number_format' => 'english'
            ];

            error_log('FluentSMS: FarazSMS request data: ' . json_encode($request_data));

            $result = $this->request('POST', '/ws/v1/sms/pattern', $request_data);

            if (!$result['ok']) {
                return [
                    'success' => false,
                    'message' => $result['message'],
                    'code' => $result['http_code'] ?? null,
                    'data' => $result['data'] ?? []
                ];
            }

            $data = $result['data'] ?? [];
            $deliveryStatus = is_array($data) ? ($data['status'] ?? '') : '';
            $statusText = $deliveryStatus !== '' ? $this->mapDeliveryStatus($deliveryStatus) : 'SMS sent successfully';

            return [
                'success' => true,
                'message' => 'SMS sent successfully: ' . $statusText,
                'reference_id' => $this->extractReferenceId($data),
                'data' => $data
            ];

        } catch (\Exception $e) {
            error_log('FluentSMS: FarazSMS exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function getPatternPlaceholders(string $pattern_code): array {
        if (!$this->isConfigured() || $pattern_code === '') {
            return [];
        }

        try {
            $result = $this->request('GET', '/ws/v1/patterns/' . rawurlencode($pattern_code));
            if (!$result['ok'] || !is_array($result['data'])) {
                return [];
            }

            $placeholders = [];
            $attributes = $result['data']['attributes'] ?? [];
            if (is_array($attributes)) {
                foreach ($attributes as $attribute) {
                    if (is_array($attribute) && !empty($attribute['var'])) {
                        $placeholders[] = (string) $attribute['var'];
                    } elseif (is_string($attribute) && $attribute !== '') {
                        $placeholders[] = $attribute;
                    }
                }
            }

            if (empty($placeholders) && !empty($result['data']['text']) && is_string($result['data']['text'])) {
                if (preg_match_all('/%([A-Za-z0-9_]+)%/', $result['data']['text'], $matches)) {
                    $placeholders = array_values(array_unique($matches[1]));
                }
            }

            return $placeholders;
        } catch (\Exception $e) {
            error_log('FluentSMS: FarazSMS pattern placeholders exception: ' . $e->getMessage());
            return [];
        }
    }

    public function sendDirectMessage(string $phone_number, string $message): array {
        if (!$this->isConfigured()) {
            error_log('FluentSMS: FarazSMS provider not configured properly');
            return [
                'status' => 'failed',
                'message' => 'Provider not configured properly'
            ];
        }

        try {
            $formattedNumber = $this->formatPhoneNumber($phone_number);
            if (!$formattedNumber) {
                error_log('FluentSMS: Invalid phone number format for: ' . $phone_number);
                return [
                    'status' => 'failed',
                    'message' => 'Invalid phone number format'
                ];
            }

            $sender = $this->getSender();

            error_log('FluentSMS: FarazSMS sending direct message - To: ' . $formattedNumber);

            $request_data = [
                'text' => $message,
                'recipients' => [$formattedNumber],
                'line_number' => $sender,
                'number_format' => 'english'
            ];

            error_log('FluentSMS: FarazSMS direct message request data: ' . json_encode($request_data));

            $result = $this->request('POST', '/ws/v1/sms/simple', $request_data);

            if (!$result['ok']) {
                return [
                    'status' => 'failed',
                    'message' => $result['message'],
                    'code' => $result['http_code'] ?? null,
                    'data' => $result['data'] ?? []
                ];
            }

            $data = $result['data'] ?? [];
            $deliveryStatus = is_array($data) ? ($data['status'] ?? '') : '';
            $statusText = $deliveryStatus !== '' ? $this->mapDeliveryStatus($deliveryStatus) : 'Message sent successfully';

            return [
                'status' => 'sent',
                'message' => 'Message sent: ' . $statusText,
                'reference_id' => $this->extractReferenceId($data),
                'cost' => is_array($data) ? ($data['cost'] ?? 0) : 0
            ];

        } catch (\Exception $e) {
            error_log('FluentSMS: FarazSMS exception: ' . $e->getMessage());
            return [
                'status' => 'failed',
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Get FarazSMS account balance
     */
    public function getBalance(): array {
        if (empty($this->getSettings()['api_key'])) {
            return [
                'success' => false,
                'message' => 'API Key is required'
            ];
        }

        try {
            $result = $this->request('GET', '/ws/v1/account/balance');

            if (!$result['ok']) {
                return [
                    'success' => false,
                    'message' => $result['message'],
                    'code' => $result['http_code'] ?? null,
                    'data' => $result['data'] ?? []
                ];
            }

            $data = is_array($result['data']) ? $result['data'] : [];

            return [
                'success' => true,
                'message' => 'Balance retrieved successfully',
                'balance' => $data['balanceAmount'] ?? 0,
                'balance_count' => $data['balanceCount'] ?? 0,
                'data' => $data
            ];
        } catch (\Exception $e) {
            error_log('FluentSMS: FarazSMS balance exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }
}
