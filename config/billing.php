<?php

return [
    'reconnection_fee' => (float) env('BILLING_RECONNECTION_FEE', 200),
    'disconnection_grace_days' => (int) env('BILLING_DISCONNECTION_GRACE_DAYS', 3),
    'payment_reference_prefix' => env('BILLING_PAYMENT_REFERENCE_PREFIX', 'PAY'),
    'payment_reference_random_length' => (int) env('BILLING_PAYMENT_REFERENCE_RANDOM_LENGTH', 6),
    'payment_reference_retry_count' => (int) env('BILLING_PAYMENT_REFERENCE_RETRY_COUNT', 5),
    'receipt_duplicate_minutes' => (int) env('BILLING_RECEIPT_DUPLICATE_MINUTES', 10),
    'payments_per_page' => (int) env('BILLING_PAYMENTS_PER_PAGE', 15),
    'account_number_prefix' => env('BILLING_ACCOUNT_NUMBER_PREFIX', 'ACC'),
    'meter_number_prefix' => env('BILLING_METER_NUMBER_PREFIX', 'MTR'),
    'number_padding_length' => (int) env('BILLING_NUMBER_PADDING_LENGTH', 6),
    'number_generation_retry_count' => (int) env('BILLING_NUMBER_GENERATION_RETRY_COUNT', 3),
    'meter_readings_per_page' => (int) env('BILLING_METER_READINGS_PER_PAGE', 15),
    'bills_per_page' => (int) env('BILLING_BILLS_PER_PAGE', 15),
    'billing_periods_per_page' => (int) env('BILLING_BILLING_PERIODS_PER_PAGE', 15),
    'users_per_page' => (int) env('BILLING_USERS_PER_PAGE', 15),
    'date_limit_years' => (int) env('BILLING_DATE_LIMIT_YEARS', 10),
    'billing_period_max_days' => (int) env('BILLING_PERIOD_MAX_DAYS', 31), // Uses 31 if BILLING_PERIOD_MAX_DAYS is not set in .env
];
