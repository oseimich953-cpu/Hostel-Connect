<?php
// bank_verification.php - Complete working version

// Load environment variables if not already loaded
if (!function_exists('env')) {
    function env($key, $default = null) {
        return $_ENV[$key] ?? getenv($key) ?: $default;
    }
}

class BankVerification {
    
    // Correct Paystack bank codes for Ghana (from API response)
    private $banks = [
        'GCB' => ['name' => 'GCB Bank Limited', 'paystack_code' => '040100', 'min' => 10, 'max' => 14],
        'ACCESS' => ['name' => 'Access Bank', 'paystack_code' => '280100', 'min' => 10, 'max' => 14],
        'STANBIC' => ['name' => 'Stanbic Bank Ghana Limited', 'paystack_code' => '190100', 'min' => 10, 'max' => 14],
        'SCB' => ['name' => 'Standard Chartered Bank Ghana Limited', 'paystack_code' => '020100', 'min' => 10, 'max' => 14],
        'FIDELITY' => ['name' => 'Fidelity Bank Ghana Limited', 'paystack_code' => '240100', 'min' => 10, 'max' => 14],
        'GTBANK' => ['name' => 'Guaranty Trust Bank (Ghana) Limited', 'paystack_code' => '230100', 'min' => 10, 'max' => 14],
        'ZENITH' => ['name' => 'Zenith Bank Ghana', 'paystack_code' => '120100', 'min' => 10, 'max' => 14],
        'CALBANK' => ['name' => 'CalBank PLC', 'paystack_code' => '140100', 'min' => 10, 'max' => 14],
        'ADB' => ['name' => 'Agricultural Development Bank Plc', 'paystack_code' => '080100', 'min' => 10, 'max' => 14],
        'FBN' => ['name' => 'FBNBank Ghana Limited', 'paystack_code' => '200100', 'min' => 10, 'max' => 14],
        'FAB' => ['name' => 'First Atlantic Bank Limited', 'paystack_code' => '170100', 'min' => 10, 'max' => 14],
        'NIB' => ['name' => 'National Investment Bank Limited', 'paystack_code' => '050100', 'min' => 10, 'max' => 14],
        'PRUDENTIAL' => ['name' => 'Prudential Bank Limited', 'paystack_code' => '180100', 'min' => 10, 'max' => 14],
        'REPUBLIC' => ['name' => 'Republic Bank (Ghana) PLC', 'paystack_code' => '110100', 'min' => 10, 'max' => 14],
        'UMB' => ['name' => 'Universal Merchant Bank Ghana Limited', 'paystack_code' => '100100', 'min' => 10, 'max' => 14],
        'ABSA' => ['name' => 'Absa Bank Ghana Limited', 'paystack_code' => '030100', 'min' => 10, 'max' => 14],
        'BOA' => ['name' => 'Bank of Africa Ghana', 'paystack_code' => '210100', 'min' => 10, 'max' => 14],
        'ECOBANK' => ['name' => 'Ecobank Ghana Limited', 'paystack_code' => '130100', 'min' => 10, 'max' => 14],
        'SG' => ['name' => 'Société Générale Ghana Limited', 'paystack_code' => '090100', 'min' => 10, 'max' => 14],
        'UBA' => ['name' => 'United Bank for Africa Ghana Limited', 'paystack_code' => '060100', 'min' => 10, 'max' => 14]
    ];
    
    private $paystack_secret;
    
    public function __construct() {
        // Try to get Paystack secret from different sources
        $this->paystack_secret = '';
        
        // Check if config/database.php is loaded
        if (defined('PAYSTACK_SECRET_KEY')) {
            $this->paystack_secret = PAYSTACK_SECRET_KEY;
        }
        
        // Check environment
        if (empty($this->paystack_secret) && function_exists('env')) {
            $this->paystack_secret = env('PAYSTACK_SECRET_KEY', '');
        }
        
        // Check if .env file exists and load it directly
        if (empty($this->paystack_secret) && file_exists(__DIR__ . '/.env')) {
            $lines = file(__DIR__ . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                if (strpos(trim($line), '#') === 0) continue;
                if (strpos($line, '=') !== false) {
                    list($key, $value) = explode('=', $line, 2);
                    if (trim($key) === 'PAYSTACK_SECRET_KEY') {
                        $this->paystack_secret = trim($value);
                        break;
                    }
                }
            }
        }
        
        // Hardcoded fallback (remove in production)
        if (empty($this->paystack_secret)) {
            $this->paystack_secret = "sk_test_25a4c6b10edb34dac40ca49091177ef4e5f305a4";
        }
    }
    
    public function getBanks() {
        return $this->banks;
    }
    
    /**
     * Verify account using Paystack API with correct bank codes
     */
    public function verifyWithPaystack($bank_code, $account_number) {
        if (empty($this->paystack_secret)) {
            return ['error' => 'Paystack API key not configured'];
        }
        
        // Get Paystack bank code
        if (!isset($this->banks[$bank_code])) {
            return ['error' => 'Invalid bank selected'];
        }
        
        $paystack_bank_code = $this->banks[$bank_code]['paystack_code'];
        
        // Clean account number
        $account_number = preg_replace('/[^0-9]/', '', $account_number);
        
        // Make API request to resolve account
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => "https://api.paystack.co/bank/resolve?account_number={$account_number}&bank_code={$paystack_bank_code}",
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer {$this->paystack_secret}",
                "Content-Type: application/json"
            ]
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code === 200) {
            $result = json_decode($response, true);
            if ($result && $result['status'] === true) {
                return [
                    'success' => true,
                    'verified' => true,
                    'account_name' => $result['data']['account_name'],
                    'bank_name' => $this->banks[$bank_code]['name'],
                    'account_number' => $account_number,
                    'message' => "✓ Account verified successfully!"
                ];
            }
        }
        
        // Parse error message
        $error_msg = "Unable to verify account. Please check the account number.";
        if ($http_code === 422) {
            $result = json_decode($response, true);
            if (isset($result['message'])) {
                $error_msg = $result['message'];
            }
        }
        
        return ['error' => $error_msg];
    }
    
    /**
     * Main verification method
     */
    public function verifyAccount($bank_code, $account_number, $account_name) {
        // Clean inputs
        $account_number = preg_replace('/[^0-9]/', '', $account_number);
        $account_name = trim($account_name);
        
        // Basic validation
        if (empty($bank_code)) {
            return ['success' => false, 'verified' => false, 'message' => 'Please select a bank'];
        }
        
        if (empty($account_number)) {
            return ['success' => false, 'verified' => false, 'message' => 'Please enter account number'];
        }
        
        if (strlen($account_number) < 10 || strlen($account_number) > 14) {
            return [
                'success' => false, 
                'verified' => false, 
                'message' => 'Account number must be between 10-14 digits. You entered ' . strlen($account_number) . ' digits.'
            ];
        }
        
        if (empty($account_name)) {
            return ['success' => false, 'verified' => false, 'message' => 'Please enter account name'];
        }
        
        if (strlen($account_name) < 3) {
            return ['success' => false, 'verified' => false, 'message' => 'Account name must be at least 3 characters'];
        }
        
        // Try Paystack API verification
        $api_result = $this->verifyWithPaystack($bank_code, $account_number);
        
        if (isset($api_result['success']) && $api_result['success'] === true) {
            // Check if provided name matches API returned name
            $api_name = strtoupper(preg_replace('/[^A-Za-z]/', '', $api_result['account_name']));
            $provided_name = strtoupper(preg_replace('/[^A-Za-z]/', '', $account_name));
            
            if ($api_name === $provided_name) {
                return [
                    'success' => true,
                    'verified' => true,
                    'account_name' => $api_result['account_name'],
                    'bank_name' => $api_result['bank_name'],
                    'message' => "✓ Account fully verified! Name matches bank records."
                ];
            } else {
                return [
                    'success' => true,
                    'verified' => false,
                    'account_name' => $api_result['account_name'],
                    'bank_name' => $api_result['bank_name'],
                    'message' => "⚠ Name mismatch! Bank records show: '{$api_result['account_name']}'. You entered: '{$account_name}'"
                ];
            }
        }
        
        // Fallback to manual verification with warning
        return [
            'success' => true,
            'verified' => 'manual',
            'account_name' => $account_name,
            'bank_name' => $this->banks[$bank_code]['name'],
            'message' => "⚠ Could not verify automatically. Please confirm with the landlord that '{$account_name}' is the correct account name for this {$this->banks[$bank_code]['name']} account ending in " . substr($account_number, -4) . "."
        ];
    }
}
?>