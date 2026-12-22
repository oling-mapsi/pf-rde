<?php

declare(strict_types=1);

namespace App\UI\Form\Model;

final class ExternalUserRegistrationData
{
    public const ACCOUNT_TYPE_PROFESSIONAL = 'professional';
    public const ACCOUNT_TYPE_USAGER = 'usager';

    public ?string $accountType = null;
    public string $firstName = '';
    public string $lastName = '';
    public string $organizationName = '';
    public string $companySiret = '';
    public string $email = '';
    public string $postalCode = '';
    public string $postalAddress = '';
    public string $accountRequestReason = '';
    public ?string $websiteUrl = null;
    public string $password = '';
    public bool $privacyNoticeAccepted = false;
}
