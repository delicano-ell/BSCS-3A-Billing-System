<?php

namespace App\Rules;

class CustomerPhoneNumber
{
    public const REGEX = '/^09\d{9}$/';

    public const MESSAGE = 'Phone number must be 11 digits and start with 09 (example: 09171234567).';
}
