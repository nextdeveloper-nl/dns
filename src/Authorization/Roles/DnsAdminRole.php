<?php

namespace NextDeveloper\DNS\Authorization\Roles;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use NextDeveloper\IAM\Authorization\Roles\AbstractRole;
use NextDeveloper\IAM\Authorization\Roles\IAuthorizationRole;
use NextDeveloper\IAM\Database\Models\Users;

class DnsAdminRole extends AbstractRole implements IAuthorizationRole
{
    public const NAME = 'dns-admin';

    public const LEVEL = 100;

    public const DESCRIPTION = 'DNS administrator with full access to all DNS objects across all accounts.';

    public const DB_PREFIX = 'dns';

    /**
     * Admin sees everything — no additional WHERE conditions applied.
     */
    public function apply(Builder $builder, Model $model)
    {
        //  No restrictions for admin
    }

    public function checkPrivileges(?Users $users = null)
    {
        //
    }

    public function getModule()
    {
        return 'dns';
    }

    public function allowedOperations(): array
    {
        return [
            // Servers — PowerDNS infrastructure management
            'dns_servers:read',
            'dns_servers:create',
            'dns_servers:update',
            'dns_servers:delete',

            // Provider credentials
            'dns_provider_credentials:read',
            'dns_provider_credentials:create',
            'dns_provider_credentials:update',
            'dns_provider_credentials:delete',

            // Zones
            'dns_zones:read',
            'dns_zones:create',
            'dns_zones:update',
            'dns_zones:delete',

            // Records
            'dns_records:read',
            'dns_records:create',
            'dns_records:update',
            'dns_records:delete',
        ];
    }

    public function getLevel(): int
    {
        return self::LEVEL;
    }

    public function getDescription(): string
    {
        return self::DESCRIPTION;
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function canBeApplied(mixed $column): bool
    {
        if (self::DB_PREFIX === '*') {
            return true;
        }

        if (Str::startsWith($column, self::DB_PREFIX)) {
            return true;
        }

        return false;
    }

    public function getDbPrefix()
    {
        return self::DB_PREFIX;
    }

    public function checkRules(Users $_users): bool
    {
        return true;
    }
}
