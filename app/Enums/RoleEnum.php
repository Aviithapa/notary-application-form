<?php

namespace App\Enums;

class RoleEnum
{
    const ADMIN = 'admin';
    const SUPER_ADMIN = 'super_admin';
    const APPLICANT = 'applicant';
    /** Verifies the voucher once the documents are verified. */
    const ACCOUNT = 'account';
    /** Reviews approved applications (voucher verified). */
    const SACHIV = 'sachiv';
}
