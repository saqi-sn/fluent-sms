<?php
namespace Fluentsms\Providers;

class SmsirProvider extends BaseProvider {
    public function __construct() {
        $this->id = 'smsir';
        $this->name = 'SMS.IR';
        $this->settings = get_option('fluentsms_settings', [])['providers'][$this->id] ?? [];
    }

    public function getSettingsFields(): array {
        return [
            'api_key' => [
                'type' => 'password',
                'label' => __('API Key', 'fluentsms'),
                'required' => true
            ],
            'line_number' => [
                'type' => 'text',
                'label' => __('Line Number (for direct messages)', 'fluentsms'),
                'required' => true,
                'help' => __('Your dedicated line number from SMS.IR (e.g., 300000000000)', 'fluentsms')
            ]
        ];
    }

    public function validateSettings(array $settings): array {
        $errors = [];
        
        if (empty($settings['api_key'])) {
            $errors[] = __('API Key is required', 'fluentsms');
        }
        
        if (empty($settings['line_number'])) {
            $errors[] = __('Line Number is required for direct messages', 'fluentsms');
        }
        
        return $errors;
    }

    /**
     * Map SMS.IR status codes to readable messages
     */
    private function mapStatusCode(int $code): string {
        $statusCodes = [
            0 => 'System error occurred, please contact support',
            1 => 'Success',
            10 => 'Invalid API key',
            11 => 'API key is inactive',
            12 => 'API key is IP-restricted',
            13 => 'User account is inactive',
            14 => 'User account is suspended',
            20 => 'Request rate limit exceeded',
            101 => 'Invalid line number',
            102 => 'Insufficient credit',
            103 => 'Message text is empty',
            104 => 'Invalid mobile number(s)',
            105 => 'Too many mobile numbers (max 100)',
            106 => 'Too many messages (max 100)',
            107 => 'Mobile list is empty',
            108 => 'Message list is empty',
            109 => 'Invalid send time',
            110 => 'Number of mobile numbers and messages don\'t match',
            111 => 'No send record found with this ID',
            112 => 'No record found to delete',
            113 => 'Template not found',
            114 => 'Parameter value length exceeds limit (25 characters)',
            115 => 'Mobile number(s) are in blacklist',
            116 => 'Parameter name cannot be empty',
            117 => 'Message text is not approved',
            118 => 'Too many messages',
            119 => 'Upgrade your plan to use custom templates',
            123 => 'Sender line needs activation'
        ];
        
        return $statusCodes[$code] ?? 'Unknown error (code: ' . $code . ')';
    }

    /**
     * Map SMS.IR delivery status codes to readable messages
     */
    private function mapDeliveryStatus(int $code): string {
        $deliveryStatuses = [
            1 => 'Delivered to phone',
            2 => 'Not delivered to phone',
            3 => 'Processing by telecom',
            4 => 'Not delivered to telecom',
            5 => 'Delivered to telecom',
            6 => 'Error',
            7 => 'Blacklisted'
        ];
        
        return $deliveryStatuses[$code] ?? 'Unknown delivery status (code: ' . $code . ')';
    }

    /**
     * Format phone number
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
            error_log('FluentSMS: SMS.IR provider not configured properly');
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

            error_log('FluentSMS: SMS.IR sending pattern SMS - To: ' . $formattedNumber . ', Pattern: ' . $patternId);
            error_log('FluentSMS: SMS.IR variables: ' . json_encode($variables));

            // Convert variables from associative array to named parameters
            $parameters = [];
            foreach ($variables as $key => $value) {
                $parameters[] = [
                    'name' => strtoupper($key),
                    'value' => (string)$value
                ];
            }
            
            // Prepare request data
            $request_data = [
                'mobile' => $formattedNumber,
                'templateId' => $patternId,
                'parameters' => $parameters
            ];
            
            error_log('FluentSMS: SMS.IR request data: ' . json_encode($request_data));
            
            // Initialize cURL
            $curl = curl_init();
            
            curl_setopt_array($curl, [
                CURLOPT_URL => 'https://api.sms.ir/v1/send/verify',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => '',
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS => json_encode($request_data),
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Accept: text/plain',
                    'x-api-key: ' . $api_key
                ]
            ]);
            
            $response = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            
            curl_close($curl);

            error_log('FluentSMS: SMS.IR response - HTTP Code: ' . $httpCode);
            error_log('FluentSMS: SMS.IR response - Body: ' . $response);
            
            if ($error) {
                error_log('FluentSMS: SMS.IR curl error: ' . $error);
                return [
                    'success' => false,
                    'message' => 'Curl error: ' . $error
                ];
            }

            // Try to parse response as JSON
            $result = json_decode($response, true);
            
            if (json_last_error() === JSON_ERROR_NONE) {
                if (isset($result['status']) && $result['status'] == 1) {
                    return [
                        'success' => true,
                        'message' => 'SMS sent successfully',
                        'reference_id' => $result['data']['messageId'] ?? '',
                        'data' => $result['data'] ?? []
                    ];
                }
                
                // Improved error handling with status code mapping
                $statusCode = $result['status'] ?? 0;
                $errorMessage = $this->mapStatusCode($statusCode);
                
                return [
                    'success' => false,
                    'message' => $errorMessage,
                    'code' => $statusCode,
                    'data' => $result
                ];
            }
            
            // If we can't parse as JSON, return raw response
            return [
                'success' => false,
                'message' => $response
            ];

        } catch (\Exception $e) {
            error_log('FluentSMS: SMS.IR exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function getPatternPlaceholders(string $pattern_code): array {
        // SMS.IR doesn't provide an API to get pattern details
        return [];
    }

    public function sendDirectMessage(string $phone_number, string $message): array {
        $settings = $this->getSettings();
        
        if (!$this->isConfigured()) {
            error_log('FluentSMS: SMS.IR provider not configured properly');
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
            $line_number = $settings['line_number'];

            error_log('FluentSMS: SMS.IR sending direct message - To: ' . $formattedNumber);

            // Prepare request data
            $request_data = [
                'lineNumber' => (int)$line_number,
                'messageText' => $message,
                'mobiles' => [$formattedNumber],
                'sendDateTime' => null
            ];
            
            error_log('FluentSMS: SMS.IR direct message request data: ' . json_encode($request_data));
            
            // Initialize cURL
            $curl = curl_init();
            
            curl_setopt_array($curl, [
                CURLOPT_URL => 'https://api.sms.ir/v1/send/bulk',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_ENCODING => '',
                CURLOPT_MAXREDIRS => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS => json_encode($request_data),
                CURLOPT_HTTPHEADER => [
                    'X-API-KEY: ' . $api_key,
                    'Content-Type: application/json'
                ]
            ]);
            
            $response = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            
            curl_close($curl);

            error_log('FluentSMS: SMS.IR direct message response - HTTP Code: ' . $httpCode);
            error_log('FluentSMS: SMS.IR direct message response - Body: ' . $response);
            
            if ($error) {
                error_log('FluentSMS: SMS.IR curl error: ' . $error);
                return [
                    'status' => 'failed',
                    'message' => 'Curl error: ' . $error
                ];
            }

            // Try to parse response as JSON
            $result = json_decode($response, true);
            
            if (json_last_error() === JSON_ERROR_NONE) {
                if (isset($result['status']) && $result['status'] == 1) {
                    // Check if we have message IDs in the response
                    $messageId = '';
                    if (isset($result['data']['messageIds']) && is_array($result['data']['messageIds']) && !empty($result['data']['messageIds'])) {
                        $messageId = (string)$result['data']['messageIds'][0];
                    } elseif (isset($result['data']['packId'])) {
                        $messageId = $result['data']['packId'];
                    }
                    
                    return [
                        'status' => 'sent',
                        'message' => 'Message sent successfully',
                        'reference_id' => $messageId,
                        'cost' => $result['data']['cost'] ?? 0
                    ];
                }
                
                // Improved error handling with status code mapping
                $statusCode = $result['status'] ?? 0;
                $errorMessage = $this->mapStatusCode($statusCode);
                
                return [
                    'status' => 'failed',
                    'message' => $errorMessage,
                    'code' => $statusCode,
                    'data' => $result
                ];
            }
            
            // If we can't parse as JSON, return raw response
            return [
                'status' => 'failed',
                'message' => $response
            ];

        } catch (\Exception $e) {
            error_log('FluentSMS: SMS.IR exception: ' . $e->getMessage());
            return [
                'status' => 'failed',
                'message' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Get delivery status message from status code
     */
    public function getDeliveryStatusMessage(int $statusCode): string {
        return $this->mapDeliveryStatus($statusCode);
    }
} 