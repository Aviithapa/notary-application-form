<?php

namespace App\Enums;

class RoleEnum
{
    const ADMIN = 'admin';
    const SUPER_ADMIN = 'super_admin';
    const APPLICANT = 'applicant';
    /** Checks the payment of approved applications. */
    const ACCOUNT = 'account';
    /** Reviews applications approved by account. */
    const SACHIV = 'sachiv';
}
