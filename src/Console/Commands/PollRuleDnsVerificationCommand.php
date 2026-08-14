<?php

namespace NextDeveloper\DNS\Console\Commands;

use Illuminate\Console\Command;
use NextDeveloper\DNS\Database\Models\DnsZones;
use NextDeveloper\DNS\Services\DnsZonesService;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Advances RuleDNS zones that are still waiting on TXT ownership / NS
 * delegation - RuleDNS itself only progresses a domain from pending to
 * active once the customer completes those steps at their registrar, so
 * this command re-checks every non-active RuleDNS zone on a schedule
 * instead of requiring the customer/UI to call POST /dns/zones/{id}/sync
 * manually. Scheduled in plusclouds.api.v4's app/Console/Kernel.php.
 */
class PollRuleDnsVerificationCommand extends Command
{
    protected $signature = 'dns:ruledns-poll-verification';

    protected $description = 'Polls pending RuleDNS zones and flips them to active once RuleDNS confirms verification';

    public function handle(): int
    {
        UserHelper::setAdminAsCurrentUser();

        $zones = DnsZones::where('provider', 'ruledns')
            ->where('status', '!=', 'active')
            ->get();

        $this->info("Checking {$zones->count()} pending RuleDNS zone(s)...");

        foreach ($zones as $zone) {
            try {
                DnsZonesService::sync($zone->uuid);
            } catch (\Throwable $e) {
                $this->error("Failed to sync zone [{$zone->uuid}] {$zone->name}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
