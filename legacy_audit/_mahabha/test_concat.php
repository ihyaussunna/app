<?php
$donor = [
    'receipt_no' => null,
    'donor_name' => 'Test',
    'donor_phone' => null,
    'donor_whatsapp' => null,
    'donor_address' => 'Place',
    'receiver_name' => 'Rec',
    'month_plan' => null,
    'status' => null
];
$donor_blob = str_replace(array("\r", "\n"), ' ', strtolower($donor['receipt_no'].' '.$donor['donor_name'].' '.$donor['donor_phone'].' '.$donor['donor_whatsapp'].' '.$donor['donor_address'].' '.$donor['receiver_name'].' '.($donor['month_plan'] ?? '').' '.($donor['status'] ?? '')));
echo "Success: " . $donor_blob;
