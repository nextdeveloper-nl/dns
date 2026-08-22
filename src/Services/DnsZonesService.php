<?php

namespace NextDeveloper\DNS\Services;

use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\DNS\Database\Models\DnsRecords;
use NextDeveloper\DNS\Database\Models\DnsZones;
use NextDeveloper\DNS\Jobs\SyncRuleDnsRecordsJob;
use NextDeveloper\DNS\Services\AbstractServices\AbstractDnsRecordsService;
use NextDeveloper\DNS\Services\AbstractServices\AbstractDnsZonesService;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;

/**
 * This class is responsible from managing the data for DnsZones
 *
 * Class DnsZonesService.
 *
 * @package NextDeveloper\DNS\Database\Models
 */
class DnsZonesService extends AbstractDnsZonesService
{

    // EDIT AFTER HERE - WARNING: ABOVE THIS LINE MAY BE REGENERATED AND YOU MAY LOSE CODE

    /**
     * Create the zone record, then dispatch its creation to the resolved provider
     * adapter. PowerDNS zones stay 'provisioning' until HandlePdnsAgentEventJob flips
     * them to active/failed; CloudFlare zones are updated synchronously by
     * CloudFlareProviderService::createZone() within the same request.
     */
    public static function create(array $data)
    {
        $provider = $data['provider'] ?? null;

        if ($provider === 'powerdns' && empty($data['dns_server_id'])) {
            throw new NotAllowedException('A PowerDNS zone requires dns_server_id.');
        }

        if ($provider === 'cloudflare' && empty($data['dns_provider_credential_id'])) {
            throw new NotAllowedException('A CloudFlare zone requires dns_provider_credential_id.');
        }

        if ($provider === 'ruledns' && (!empty($data['dns_server_id']) || !empty($data['dns_provider_credential_id']))) {
            throw new NotAllowedException('A RuleDNS zone uses the shared platform account and must not specify dns_server_id or dns_provider_credential_id.');
        }

        $data['status'] = $data['status'] ?? 'provisioning';

        $model = parent::create($data);

        app(DnsProviderManager::class)->createZone($model);

        if ($provider === 'ruledns') {
            // RuleDNS provisions its own default records (e.g. SOA/NS) on domain
            // creation - pull them in asynchronously so we don't add an extra
            // round trip (and failure point) to the create request itself.
            SyncRuleDnsRecordsJob::dispatch($model->uuid);
        }

        return $model->fresh();
    }

    /**
     * Deletes on the provider first, then removes the local record - if the
     * provider call throws, the zone stays around for a retry instead of the
     * platform losing track of something that's still live.
     */
    public static function delete($id)
    {
        $model = DnsZones::where('uuid', $id)->first();

        if (!$model) {
            throw new NotAllowedException(
                'We cannot find the related object to delete. ' .
                'Maybe you dont have the permission to delete this object?'
            );
        }

        app(DnsProviderManager::class)->deleteZone($model);

        return parent::delete($id);
    }

    /**
     * Reconciles the zone's records against the provider - recovers from a
     * failed/partial createZone or manual out-of-band changes.
     */
    public static function sync(string $id): DnsZones
    {
        $model = DnsZones::where('uuid', $id)->firstOrFail();

        app(DnsProviderManager::class)->syncZone($model);

        return $model->fresh();
    }

    /**
     * Pulls the zone's records straight from the provider and reconciles them
     * into local DnsRecords rows (matched on zone+name+type+content, mirroring
     * the dns_records_zone_name_type_uindex unique index) - existing rows are
     * updated via updateRaw() and new ones created via the Abstract service's
     * create() directly, both bypassing DnsRecordsService's provider dispatch
     * since these records already exist on the provider and re-pushing them
     * would be a pointless (and provider-abusive) round trip.
     */
    public static function syncRecords(string $id): DnsZones
    {
        $model = DnsZones::withoutGlobalScope(AuthorizationScope::class)
            ->where('uuid', $id)
            ->firstOrFail();

        $remoteRecords = app(DnsProviderManager::class)->listRecords($model);

        foreach ($remoteRecords as $remote) {
            $local = DnsRecords::withoutGlobalScope(AuthorizationScope::class)
                ->where('dns_zone_id', $model->id)
                ->where('name', $remote['name'])
                ->where('type', $remote['type'])
                ->where('content', $remote['content'])
                ->first();

            $attributes = [
                'external_id' => $remote['external_id'] ?? null,
                'ttl'         => $remote['ttl'] ?? 3600,
                'priority'    => $remote['priority'] ?? null,
                'tags'        => $remote['tags'] ?? [],
                'comment'     => $remote['comment'] ?? null,
                'status'      => 'active',
            ];

            if ($local) {
                AbstractDnsRecordsService::updateRaw(array_merge($attributes, ['id' => $local->uuid]));

                continue;
            }

            AbstractDnsRecordsService::create(array_merge($attributes, [
                'dns_zone_id'    => $model->id,
                'iam_account_id' => $model->iam_account_id,
                'iam_user_id'    => $model->iam_user_id,
                'name'           => $remote['name'],
                'type'           => $remote['type'],
                'content'        => $remote['content'],
            ]));
        }

        return $model->fresh();
    }

    /**
     * Fetches provider-specific ownership/delegation instructions for a zone
     * that hasn't activated yet (e.g. RuleDNS's TXT record + nameservers) -
     * fetched live from the provider, never persisted on the zone.
     */
    public static function verification(string $id): array
    {
        $model = DnsZones::where('uuid', $id)->firstOrFail();

        return app(DnsProviderManager::class)->getVerificationInstructions($model);
    }
}
