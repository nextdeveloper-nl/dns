<?php

namespace NextDeveloper\DNS\Contracts;

use NextDeveloper\DNS\Database\Models\DnsZones;

/**
 * Marks providers whose zones don't activate instantly and need an explicit
 * ownership/delegation step (RuleDNS: TXT record then NS delegation) before
 * DnsProviderManager::syncZone() can flip status to 'active'. Checked via
 * instanceof by DnsProviderManager, same as DnssecCapableInterface.
 */
interface VerificationCapableInterface
{
    /**
     * Returns the provider's current verification state and instructions for
     * the customer (e.g. TXT record name/value to add, nameservers to
     * delegate to) - fetched live, never persisted on the zone.
     */
    public function getVerificationInstructions(DnsZones $zone): array;
}
