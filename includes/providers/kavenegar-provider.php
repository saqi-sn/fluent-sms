<?php
namespace Fluentsms\Providers;

class KavenegarProvider extends BaseProvider {
    public function __construct() {
        $this->id = 'kavenegar';
        $this->name = 'KaveNegar';
        $this->settings = get_option('fluentsms_settings', [])['providers'][$this->id] ?? [];
    }

    public function getSettingsFields(): array {
        return [
            'api_key' => [
                'type' => 'password',
                'label' => __('API Key', 'fluentsms'),
                'required' => true
            ],
            'sender' => [
                'type' => 'text',
                'label' => __('Sender Number', 'fluentsms'),
                'required' => true,
                'help' => __('Your dedicated sender number from KaveNegar (e.g., 10004346)', 'fluentsms')
            ]
        ];
    }

    public function validateSettings(array $settings): array {
        $errors = [];
        
        if (empty($settings['api_key'])) {
            $errors[] = __('API Key is required', 'fluentsms');
        }
        
        if (empty($settings['sender'])) {
            $errors[] = __('Sender Number is required', 'fluentsms');
        }
        
        return $errors;
    }

    /**
     * Map KaveNegar status codes to readable messages
     */
    private function mapStatusCode(int $code): string {
        $statusCodes = [
            1 => 'In sending queue',
            2 => 'Scheduled',
            4 => 'Sent to telecommunication center',
            5 => 'Sent to telecommunication center',
            6 => 'Failed',
            10 => 'Delivered',
            11 => 'Not delivered to phone',
            13 => 'Canceled',
            14 => 'Blacklisted',
            100 => 'Unknown status'
        ];
        
        return $statusCodes[$code] ?? 'Unknown status (code: ' . $code . ')';
    }

    /**
     * Map KaveNegar error codes to readable messages
     */
    private function mapErrorCode(int $code): string {
        $errorCodes = [
            400 => 'Request parameters are incorrect',
            401 => 'Account inactive or authentication failed',
            402 => 'Operation failed',
            403 => 'Access denied',
            404 => 'Not found',
            405 => 'Method not allowed',
            409 => 'Conflict with service restrictions',
            411 => 'Length required',
            412 => 'Precondition failed',
            413 => 'Request entity too large',
            414 => 'Request recipients are more than 200',
            415 => 'Unsupported media type',
            416 => 'Requested range not satisfiable',
            417 => 'Invalid date format or date has passed',
            418 => 'Insufficient account credit',
            422 => 'Data cannot be processed due to invalid characters',
            424 => 'Template not found or not approved yet',
            426 => 'This method requires advanced service',
            428 => 'Phone call verification not possible (token must be numeric)',
            431 => 'Invalid code structure (no newline, space, underline)',
            432 => 'Code parameter not found in message',
            451 => 'Request denied for legal reasons',
            500 => 'Server error',
            501 => 'Not implemented',
            503 => 'Service unavailable'
        ];
        
        return $errorCodes[$code] ?? 'Unknown error (code: ' . $code . ')';
    }

    /**
     * Format phone number for KaveNegar
     */
    public function formatPhoneNumber(string $number): string {
        // Remove any non-numeric characters
        $number = preg_replace('/[^0-9]/', '', $number);
        
        // If number starts with +98, remove it and add 0
        if (substr($number, 0, 2) === '98') {
            $number = '0' . substr($number, 2);
        }
        
        // If number doesn't start with 0, add it
        if (substr($number, 0, 1) !== '0') {
            $number = '0' . $number;
        }
        
        return $number;
    }

    public function send(string $to, string $patternId, array $variables = []): array {
        $settings = $this->getSettings();
        
        if (!$this->isConfigured()) {
            error_log('FluentSMS: KaveNegar provider not configured properly');
            return [
                'success' => false,
                'message' => 'Provider not configured properly'
            ];
        }

        try {
            // Format the phone number
            $formattedNumber = $this->formatPhoneNumber($to);
            if (!$formattedNumber) {
                error_log('FluentSMS: Invalid phone number format for: ' . $to);
                return [
                    'success' => false,
                    'message' => 'Invalid phone number format'
                ];
            }

            $api_key = $settings['api_key'];

            error_log('FluentSMS: KaveNegar sending pattern SMS - To: ' . $formattedNumber . ', Template: ' . $patternId);
            error_log('FluentSMS: KaveNegar variables: ' . json_encode($variables));

            // Prepare token parameters
            $requestParams = [
                'receptor' => $formattedNumber,
                'template' => $patternId
            ];
            
            // Convert variables array to token parameters.
            // KaveNegar's Verify Lookup API only exposes 5 token slots:
            // token, token2, token3, token10, token20 (the last two are fixed
            // slot names, not a range) - anything beyond the 5th variable is dropped.
            $tokenIndex = 0;
            $tokenKeys = ['token', 'token2', 'token3', 'token10', 'token20'];
            foreach ($variables as $key => $value) {
                if ($tokenIndex >= count($tokenKeys)) {
                    error_log('FluentSMS: KaveNegar lookup API supports max 5 variables, ignoring extra variable: ' . $key);
                    continue;
                }
                $requestParams[$tokenKeys[$tokenIndex]] = $value;
                $tokenIndex++;
            }
            
            // Build the URL with query parameters
            $url = 'https://api.kavenegar.com/v1/' . $api_key . '/verify/lookup.json';
            $url .= '?' . http_build_query($requestParams);
            
            error_log('FluentSMS: KaveNegar request URL: ' . $url);
            
            // Initialize cURL
            $curl = curl_init($url);
            
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => '',
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => 'GET'
            ]);
            
            $response = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            
            curl_close($curl);

            error_log('FluentSMS: KaveNegar response - HTTP Code: ' . $httpCode);
            error_log('FluentSMS: KaveNegar response - Body: ' . $response);
            
            if ($error) {
                error_log('FluentSMS: KaveNegar curl error: ' . $error);
                return [
                    'success' => false,
                    'message' => 'Curl error: ' . $error
                ];
            }

            // Try to parse response as JSON
            $result = json_decode($response, true);
            
            if (json_last_error() === JSON_ERROR_NONE) {
                // Check for API level errors
                if (isset($result['return']['status']) && $result['return']['status'] != 200) {
                    $errorCode = $result['return']['status'];
                    $errorMessage = $this->mapErrorCode($errorCode);
                    
                    return [
                        'success' => false,
                        'message' => $errorMessage,
                        'code' => $errorCode
                    ];
                }
                
                // Check if we have entries
                if (isset($result['entries']) && !empty($result['entries'])) {
                    $entry = $result['entries'][0];
                    $messageId = $entry['messageid'] ?? '';
                    $status = $entry['status'] ?? 0;
                    $statusText = $entry['statustext'] ?? $this->mapStatusCode($status);
                    
                    return [
                        'success' => true,
                        'message' => 'SMS sent successfully: ' . $statusText,
                        'reference_id' => (string)$messageId,
                        'data' => $entry
                    ];
                }
                
                // If we have a success code but no entries
                if (isset($result['return']['status']) && $result['return']['status'] == 200) {
                    return [
                        'success' => true,
                        'message' => 'SMS request accepted but no details returned',
                        'reference_id' => '',
                        'data' => $result
                    ];
                }
                
                // Unknown structure
                return [
                    'success' => false,
                    'message' => 'Unknown response structure',
                    'data' => $result
                ];
            }
            
            // If we can't parse as JSON, return raw response
            return [
                'success' => false,
                'message' => $response
            ];

        } catch (\Exception $e) {
            error_log('FluentSMS: KaveNegar exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function getPatternPlaceholders(string $pattern_code): array {
        // KaveNegar doesn't provide an API to get pattern details
        return [];
    }

    public function sendDirectMessage(string $phone_number, string $message): array {
        $settings = $this->getSettings();
        
        if (!$this->isConfigured()) {
            error_log('FluentSMS: KaveNegar provider not configured properly');
            return [
                'status' => 'failed',
                'message' => 'Provider not configured properly'
            ];
        }

        try {
            // Format the phone number
            $formattedNumber = $this->formatPhoneNumber($phone_number);
            if (!$formattedNumber) {
                error_log('FluentSMS: Invalid phone number format for: ' . $phone_number);
                return [
                    'status' => 'failed',
                    'message' => 'Invalid phone number format'
                ];
            }

            $api_key = $settings['api_key'];
            $sender = $settings['sender'];

            error_log('FluentSMS: KaveNegar sending direct message - To: ' . $formattedNumber);

            // Build the URL with query parameters
            $url = 'https://api.kavenegar.com/v1/' . $api_key . '/sms/send.json';
            $requestParams = [
                'receptor' => $formattedNumber,
                'message' => $message,
                'sender' => $sender
            ];
            
            $url .= '?' . http_build_query($requestParams);
            
            error_log('FluentSMS: KaveNegar direct message request URL: ' . $url);
            
            // Initialize cURL
            $curl = curl_init($url);
            
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => '',
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => 'GET'
            ]);
            
            $response = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            
            curl_close($curl);

            error_log('FluentSMS: KaveNegar direct message response - HTTP Code: ' . $httpCode);
            error_log('FluentSMS: KaveNegar direct message response - Body: ' . $response);
            
            if ($error) {
                error_log('FluentSMS: KaveNegar curl error: ' . $error);
                return [
                    'status' => 'failed',
                    'message' => 'Curl error: ' . $error
                ];
            }

            // Try to parse response as JSON
            $result = json_decode($response, true);
            
            if (json_last_error() === JSON_ERROR_NONE) {
                // Check for API level errors
                if (isset($result['return']['status']) && $result['return']['status'] != 200) {
                    $errorCode = $result['return']['status'];
                    $errorMessage = $this->mapErrorCode($errorCode);
                    
                    return [
                        'status' => 'failed',
                        'message' => $errorMessage,
                        'code' => $errorCode
                    ];
                }
                
                // Check if we have entries
                if (isset($result['entries']) && !empty($result['entries'])) {
                    $entry = $result['entries'][0];
                    $messageId = $entry['messageid'] ?? '';
                    $status = $entry['status'] ?? 0;
                    $statusText = $entry['statustext'] ?? $this->mapStatusCode($status);
                    $cost = $entry['cost'] ?? 0;
                    
                    return [
                        'status' => 'sent',
                        'message' => 'Message sent: ' . $statusText,
                        'reference_id' => (string)$messageId,
                        'cost' => $cost
                    ];
                }
                
                // If we have a success code but no entries
                if (isset($result['return']['status']) && $result['return']['status'] == 200) {
                    return [
                        'status' => 'sent',
                        'message' => 'Message request accepted but no details returned',
                        'reference_id' => ''
                    ];
                }
                
                // Unknown structure
                return [
                    'status' => 'failed',
                    'message' => 'Unknown response structure',
                    'data' => $result
                ];
            }
            
            // If we can't parse as JSON, return raw response
            return [
                'status' => 'failed',
                'message' => $response
            ];

        } catch (\Exception $e) {
            error_log('FluentSMS: KaveNegar exception: ' . $e->getMessage());
            return [
                'status' => 'failed',
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get status message from status code
     */
    public function getStatusMessage(int $statusCode): string {
        return $this->mapStatusCode($statusCode);
    }
} 