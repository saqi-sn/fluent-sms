<?php
namespace Fluentsms\Providers;

class MellipayamakProvider extends BaseProvider {
    public function __construct() {
        $this->id = 'mellipayamak';
        $this->name = 'MelliPayamak';
        $this->settings = get_option('fluentsms_settings', [])['providers'][$this->id] ?? [];
    }

    public function getSettingsFields(): array {
        return [
            'username' => [
                'type' => 'text',
                'label' => __('Username', 'fluentsms'),
                'required' => true
            ],
            'password' => [
                'type' => 'password',
                'label' => __('Password', 'fluentsms'),
                'required' => true
            ],
            'from' => [
                'type' => 'text',
                'label' => __('From Number (for direct messages)', 'fluentsms'),
                'required' => true,
                'help' => __('Your dedicated number from MelliPayamak (e.g., 5000...)', 'fluentsms')
            ]
        ];
    }

    public function validateSettings(array $settings): array {
        $errors = [];
        
        if (empty($settings['username'])) {
            $errors[] = __('Username is required', 'fluentsms');
        }
        
        if (empty($settings['password'])) {
            $errors[] = __('Password is required', 'fluentsms');
        }
        
        if (empty($settings['from'])) {
            $errors[] = __('From Number is required for direct messages', 'fluentsms');
        }
        
        return $errors;
    }

    /**
     * Format phone number specifically for MelliPayamak
     * Expects format like 09372513330 (no country code)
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
            error_log('FluentSMS: MelliPayamak provider not configured properly');
            return [
                'success' => false,
                'message' => 'Provider not configured properly'
            ];
        }

        try {
            // Format the phone number for MelliPayamak
            $formattedNumber = $this->formatPhoneNumber($to);
            if (!$formattedNumber) {
                error_log('FluentSMS: Invalid phone number format for: ' . $to);
                return [
                    'success' => false,
                    'message' => 'Invalid phone number format'
                ];
            }

            $username = $settings['username'];
            $password = $settings['password'];
            $bodyId = $patternId;

            error_log('FluentSMS: MelliPayamak sending pattern SMS - To: ' . $formattedNumber . ', Pattern: ' . $patternId);
            error_log('FluentSMS: MelliPayamak variables: ' . json_encode($variables));

            // Convert variables array to sequential array for MelliPayamak
            $variablesArray = array_values($variables);
            
            // Initialize SOAP client
            ini_set("soap.wsdl_cache_enabled", "0");
            $soapClient = new \SoapClient(
                "https://api.payamak-panel.com/post/Send.asmx?wsdl",
                ["encoding" => "UTF-8"]
            );
            
            // Prepare data for SOAP request
            $data = [
                "username" => $username,
                "password" => $password,
                "text" => $variablesArray,
                "to" => $formattedNumber,
                "bodyId" => $bodyId
            ];
            
            error_log('FluentSMS: MelliPayamak SOAP request data: ' . json_encode($data));
            
            // Make SOAP request
            $result = $soapClient->SendByBaseNumber($data)->SendByBaseNumberResult;
            error_log('FluentSMS: MelliPayamak SOAP response: ' . $result);
            
            // Check if result is a success message
            if (is_numeric($result) && $result > 0) {
                return [
                    'success' => true,
                    'message' => 'SMS sent successfully',
                    'reference_id' => (string)$result
                ];
            }
            
            // Handle error cases
            return [
                'success' => false,
                'message' => 'Error from MelliPayamak: ' . $result
            ];

        } catch (\Exception $e) {
            error_log('FluentSMS: MelliPayamak exception: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function getPatternPlaceholders(string $pattern_code): array {
        // MelliPayamak doesn't provide an API to get pattern variables
        // Return an empty array as mentioned
        return [];
    }

    public function sendDirectMessage(string $phone_number, string $message): array {
        $settings = $this->getSettings();
        
        if (!$this->isConfigured()) {
            error_log('FluentSMS: MelliPayamak provider not configured properly');
            return [
                'status' => 'failed',
                'message' => 'Provider not configured properly'
            ];
        }

        try {
            // Format the phone number for MelliPayamak
            $formattedNumber = $this->formatPhoneNumber($phone_number);
            if (!$formattedNumber) {
                error_log('FluentSMS: Invalid phone number format for: ' . $phone_number);
                return [
                    'status' => 'failed',
                    'message' => 'Invalid phone number format'
                ];
            }

            $username = $settings['username'];
            $password = $settings['password'];
            $from = $settings['from'];

            error_log('FluentSMS: MelliPayamak sending direct message - To: ' . $formattedNumber);

            // Prepare request data
            $data = [
                'username' => $username,
                'password' => $password,
                'to' => $formattedNumber,
                'from' => $from,
                'text' => $message
            ];
            
            $post_data = http_build_query($data);
            $handle = curl_init('https://rest.payamak-panel.com/api/SendSMS/SendSMS');
            
            curl_setopt($handle, CURLOPT_HTTPHEADER, [
                'content-type' => 'application/x-www-form-urlencoded'
            ]);
            curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($handle, CURLOPT_TIMEOUT, 30);
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, $post_data);
            
            $response = curl_exec($handle);
            $httpCode = curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $error = curl_error($handle);
            
            curl_close($handle);

            error_log('FluentSMS: MelliPayamak direct message response - HTTP Code: ' . $httpCode);
            error_log('FluentSMS: MelliPayamak direct message response - Body: ' . $response);
            
            if ($error) {
                error_log('FluentSMS: MelliPayamak curl error: ' . $error);
                return [
                    'status' => 'failed',
                    'message' => 'Curl error: ' . $error
                ];
            }

            // Try to parse response as JSON
            $result = json_decode($response, true);
            
            if (json_last_error() === JSON_ERROR_NONE && isset($result['Value']) && $result['Value'] > 0) {
                return [
                    'status' => 'sent',
                    'message' => 'Message sent successfully',
                    'reference_id' => (string)$result['Value']
                ];
            }
            
            // If we can't determine success, return error with raw response.
            // The API's error field is `StrRetStatus` (e.g. "InvalidData"), not `RetMessage`.
            return [
                'status' => 'failed',
                'message' => is_array($result) ? ($result['StrRetStatus'] ?? 'Unknown error') : $response
            ];

        } catch (\Exception $e) {
            error_log('FluentSMS: MelliPayamak exception: ' . $e->getMessage());
            return [
                'status' => 'failed',
                'message' => $e->getMessage()
            ];
        }
    }
} 