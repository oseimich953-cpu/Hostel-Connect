<?php
// bank_verification_ajax.php - Complete working version
require_once 'bank_verification.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'verified' => false, 'message' => 'Invalid request method']);
    exit();
}

$bank_code = $_POST['bank_code'] ?? '';
$account_number = $_POST['account_number'] ?? '';
$account_name = $_POST['account_name'] ?? '';

if (empty($bank_code) || empty($account_number) || empty($account_name)) {
    echo json_encode([
        'success' => false, 
        'verified' => false, 
        'message' => 'All fields are required: bank, account number, and account name'
    ]);
    exit();
}

$bankVerification = new BankVerification();
$result = $bankVerification->verifyAccount($bank_code, $account_number, $account_name);

echo json_encode($result);
?>