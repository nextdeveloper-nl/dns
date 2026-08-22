<?php

namespace NextDeveloper\DNS\Services\DnsProviders\RuleDns;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use NextDeveloper\Commons\Exceptions\NotAllowedException;
use NextDeveloper\DNS\Contracts\DnsProviderInterface;
use NextDeveloper\DNS\Contracts\VerificationCapableInterface;
use NextDeveloper\DNS\Database\Models\DnsRecords;
use NextDeveloper\DNS\Database\Models\DnsZones;

/**
 * Talks directly to RuleDNS's REST API (ruledns.com) using a single
 * PlusClouds-owned account token (config('dns.ruledns.api_token')) shared
 * across every customer zone - unlike CloudFlare, there is no per-customer
 * DnsProviderCredentials row here.
 *
 * Unlike CloudFlare, a RuleDNS domain does not go active the moment it's
 * created: it starts 'pending' and only becomes 'active' once the customer
 * adds a TXT ownership record and delegates NS at their registrar, which
 * RuleDNS itself progresses through 'pending' -> 'pending_ns' -> 'active'.
 * createZone() therefore leaves the local zone 'provisioning'; syncZone()
 * (triggered on-demand via POST /dns/zones/{id}/sync, or by the scheduled
 * dns:ruledns-poll-verification command) is what advances it to 'active'.
 */
class RuleDnsProviderService implements DnsProviderInterface, VerificationCapableInterface
{
    public function createZone(DnsZones $zone): void
    {
        $payload = ['name' => $zone->name];

        if ($packageCode = config('dns.ruledns.package_code')) {
            $payload['package_code'] = $packageCode;
        }

        $response = $this->client()->post('/api/domains', $payload);

        $this->assertSuccessful($response, $zone, 'create domain');

        $data = $response->json('data');

        $zone->update([
            'external_id'    => $data['id'],
            'status'         => 'provisioning',
            'soa_primary_ns' => $data['nameservers'][0] ?? null,
            'nameservers'    => $data['nameservers'] ?? [],
        ]);
    }

    public function deleteZone(DnsZones $zone): void
    {
        if (!$zone->external_id) {
            return;
        }

        $response = $this->client()->delete("/api/domains/{$zone->external_id}");

        $this->assertSuccessful($response, $zone, 'delete domain');
    }

    public function syncZone(DnsZones $zone): void
    {
        if ($zone->status === 'active') {
            // RuleDNS is the provider's own source of truth once a domain is
            // active - nothing left to reconcile, matches CloudFlare's syncZone().
            return;
        }

        $response = $this->client()->post("/api/domains/{$zone->external_id}/verification/check");

        $this->assertSuccessful($response, $zone, 'verification check');

        if ($response->json('domain_status') === 'active') {
            $zone->update([
                'status'     => 'active',
                'last_error' => null,
            ]);
        }

        // Still pending/pending_ns is a normal outcome, not a failure - the
        // zone simply stays 'provisioning' until the customer finishes the
        // TXT/NS steps at their registrar.
    }

    public function createRecord(DnsRecords $record): void
    {
        $zone = $record->zone;

        $response = $this->client()->post("/api/domains/{$zone->external_id}/records", $this->recordPayload($record));

        $this->assertSuccessful($response, $record, 'create record');

        $record->update([
            'external_id' => $response->json('data.id'),
            'status'      => 'active',
        ]);
    }

    public function updateRecord(DnsRecords $record): void
    {
        $zone = $record->zone;

        // RuleDNS uses POST (not PATCH) for record updates.
        $response = $this->client()->post(
            "/api/domains/{$zone->external_id}/records/{$record->external_id}",
            $this->recordPayload($record)
        );

        $this->assertSuccessful($response, $record, 'update record');

        $record->update(['status' => 'active']);
    }

    public function deleteRecord(DnsRecords $record): void
    {
        if (!$record->external_id) {
            return;
        }

        $zone = $record->zone;

        $response = $this->client()->delete("/api/domains/{$zone->external_id}/records/{$record->external_id}");

        $this->assertSuccessful($response, $record, 'delete record');
    }

    public function listRecords(DnsZones $zone): array
    {
        $response = $this->client()->get("/api/domains/{$zone->external_id}/records");

        $this->assertSuccessful($response, $zone, 'list records');

        return collect($response->json('data', []))->map(fn (array $r) => [
            'external_id' => $r['id'],
            'type'        => $r['type'],
            'name'        => $r['name'],
            // RuleDNS calls the record value field "value", not "content".
            'content'     => $r['value'],
            'ttl'         => $r['ttl'],
            'priority'    => $r['priority'] ?? null,
            'tags'        => $r['tags'] ?? [],
            'comment'     => $r['comment'] ?? null,
        ])->all();
    }

    public function getVerificationInstructions(DnsZones $zone): array
    {
        $response = $this->client()->get("/api/domains/{$zone->external_id}/verification");

        $this->assertSuccessful($response, $zone, 'fetch verification instructions');

        return $response->json();
    }

    private function recordPayload(DnsRecords $record): array
    {
        return [
            'name'     => $record->name,
            'type'     => $record->type,
            'value'    => $record->content,
            'ttl'      => $record->ttl,
            'priority' => $record->priority,
            'tags'     => $record->tags ?? [],
            'comment'  => $record->comment,
        ];
    }

    private function client()
    {
        return Http::withToken(config('dns.ruledns.api_token'))
            ->baseUrl(config('dns.ruledns.api_base'))
            ->acceptJson();
    }

    /**
     * RuleDNS's response envelope isn't consistent across endpoints
     * ({"status":"success","data":{...}} on some, {"success":true,...} on
     * others, a raw object on /verification), but HTTP status and a
     * top-level "error" key on failure are - so key off those instead of a
     * per-endpoint success field like CloudFlareProviderService does.
     */
    private function assertSuccessful(Response $response, $model, string $action): void
    {
        if ($response->successful()) {
            return;
        }

        $message = $response->json('error') ?? $response->body();

        $model->update([
            'status'     => 'failed',
            'last_error' => "RuleDNS {$action} failed: {$message}",
        ]);

        throw new NotAllowedException("RuleDNS {$action} failed: {$message}");
    }
}
