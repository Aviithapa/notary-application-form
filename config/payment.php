<?php

/*
| Where applicants pay their fees. Shown on the exam application form ("How to pay");
| a service can override the QR image and instructions with its own.
*/

return [
    // Image under public/
    'qr_image' => env('PAYMENT_QR_IMAGE', 'frontend/images/payment-qr-global-ime.png'),

    'bank' => env('PAYMENT_BANK', 'Global IME Bank Ltd'),
    'account_name' => env('PAYMENT_ACCOUNT_NAME', 'KA.2.10.2 AAMDANI KHATA - NEPAL NOTARY PUBLIC COUNCIL'),
    'account_number' => env('PAYMENT_ACCOUNT_NUMBER', '30104010000028'),
];
