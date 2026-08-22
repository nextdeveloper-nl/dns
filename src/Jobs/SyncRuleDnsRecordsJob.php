<?php

namespace NextDeveloper\DNS\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use NextDeveloper\DNS\Services\DnsZonesService;
use NextDeveloper\IAM\Helpers\UserHelper;

/**
 * Dispatched right after a RuleDNS zone is created (see DnsZonesService::create())
 * to pull whatever records RuleDNS auto-provisioned on the new domain (e.g. its
 * own default SOA/NS) into local DnsRecords rows, so the platform's view of the
 * zone matches the provider from the start instead of only catching up the next
 * time someone calls POST /dns/zones/{id}/sync-records.
 */
class SyncRuleDnsRecordsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly string $zoneUuid)
    {
    }

    public function handle(): void
    {
        UserHelper::setAdminAsCurrentUser();

        try {
            DnsZonesService::syncRecords($this->zoneUuid);
        } catch (\Throwable $e) {
            Log::error("[DNS::SyncRuleDnsRecordsJob] Failed to sync records for zone [{$this->zoneUuid}]: {$e->getMessage()}");
        }
    }
}
