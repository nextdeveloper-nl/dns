<?php

namespace NextDeveloper\DNS\Jobs\Nats;

use Illuminate\Support\Facades\Log;
use NextDeveloper\DNS\Database\Models\DnsRecords;
use NextDeveloper\DNS\Database\Models\DnsServers;
use NextDeveloper\DNS\Database\Models\DnsZones;
use NextDeveloper\DNS\Services\DnsRecordsService;
use NextDeveloper\DNS\Services\DnsServersService;
use NextDeveloper\DNS\Services\DnsZonesService;
use NextDeveloper\Events\Database\Models\AgentCommands;
use NextDeveloper\Events\Jobs\AbstractAgentEventJob;
use NextDeveloper\IAM\Database\Scopes\AuthorizationScope;

/**
 * Dispatched by NatsListenCommand for every message received on agent.dns.*.evt.
 * Reconciles DnsZones/DnsRecords status based on pdns-agent command results -
 * this is what flips a zone/record from 'provisioning' to 'active'/'failed'
 * after PowerDnsProviderService dispatches a zone.create/record.create/etc
 * command asynchronously over NATS.
 *
 * Replaces the old always-on `dns:pdns-agent-listen` command, which was never
 * actually deployed to supervisor - this is the first time this reconciliation
 * path runs in production.
 */
class HandlePdnsAgentEventJob extends AbstractAgentEventJob
{
    protected function resolveAgentModel(string $agentUuid)
    {
        return DnsServers::withoutGlobalScope(AuthorizationScope::class)
            ->where('agent_uuid', $agentUuid)
            ->first();
    }

    protected function updateHeartbeat($model, array $payload): void
    {
        DnsServersService::updateRaw([
            'id'                 => $model->uuid,
            'agent_status'       => 'online',
            'agent_last_seen_at' => now(),
        ]);
    }

    protected function handleDomainEvent(string $type, $model, array $payload): void
    {
        Log::warning('[HandlePdnsAgentEventJob] Unhandled message type', [
            'type'       => $type,
            'agent_uuid' => $model->agent_uuid,
        ]);
    }

    /**
     * Flips the zone/record's status based on the command outcome. Delete
     * operations are logged only - by the time a delete result arrives, the
     * local row has already been removed (see DnsZonesService::delete()/
     * DnsRecordsService::delete(), which delete locally right after dispatching
     * the provider call) - reconciling a failed delete back would mean restoring
     * a soft-deleted row, deliberately left as a manual follow-up rather than
     * automated here.
     */
    protected function onCommandResult($model, ?AgentCommands $command, array $payload): void
    {
        if (!$command) {
            // Nothing to reconcile without the dispatched command's params
            // (zone_uuid/record_uuid) to key off of.
            return;
        }

        $status       = $payload['status']  ?? 'completed';
        $errorMessage = $payload['message'] ?? null;
        $params       = $command->params ?? [];
        $newStatus    = $status === 'completed' ? 'active' : 'failed';

        if (!empty($params['zone_uuid']) && in_array($command->operation, ['zone.create', 'zone.sync'], true)) {
            $zone = DnsZones::withoutGlobalScope(AuthorizationScope::class)
                ->where('uuid', $params['zone_uuid'])
                ->first();

            if ($zone) {
                DnsZonesService::updateRaw([
                    'id'         => $zone->uuid,
                    'status'     => $newStatus,
                    'last_error' => $newStatus === 'failed' ? $errorMessage : null,
                ]);
            }
        }

        if (!empty($params['record_uuid']) && in_array($command->operation, ['record.create', 'record.update'], true)) {
            $record = DnsRecords::withoutGlobalScope(AuthorizationScope::class)
                ->where('uuid', $params['record_uuid'])
                ->first();

            if ($record) {
                DnsRecordsService::updateRaw([
                    'id'         => $record->uuid,
                    'status'     => $newStatus,
                    'last_error' => $newStatus === 'failed' ? $errorMessage : null,
                ]);
            }
        }

        Log::info('[HandlePdnsAgentEventJob] Command result received', [
            'command_id' => $command->uuid,
            'operation'  => $command->operation,
            'status'     => $status,
        ]);
    }
}
