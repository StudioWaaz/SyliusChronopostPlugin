<?php

declare(strict_types=1);

namespace Waaz\SyliusChronopostPlugin\Api;

/**
 * The Chronopost account set in the configuration of the plugin. When it is, it replaces the one of the shipping
 * gateway, stored in clear text in the database.
 */
final class AccountCredentials
{
    /** The keys of the account in the configuration of the shipping gateway. */
    public const GATEWAY_KEYS = ['contractNumber', 'subAccount', 'password'];

    public function __construct(
        public readonly ?string $accountNumber = null,
        public readonly ?string $subAccount = null,
        #[\SensitiveParameter]
        public readonly ?string $password = null,
    ) {
    }

    public function isConfigured(): bool
    {
        return null !== $this->accountNumber;
    }
}
