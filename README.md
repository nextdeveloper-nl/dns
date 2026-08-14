# NextDeveloper DNS

DNS module for the PlusClouds cloud platform - unified zone/record management
across three backends:

- **PowerDNS** (self-hosted) - managed through **pdns-agent**, a NATS-connected
  Go agent forked from `vm.agent`, talking to PowerDNS's own local REST API.
- **CloudFlare** (enterprise) - customers connect their own CloudFlare API
  token; this module calls CloudFlare's REST API v4 directly, no agent involved.
- **RuleDNS** (managed) - a single PlusClouds-owned RuleDNS account shared
  across every customer zone; this module calls RuleDNS's REST API directly,
  no agent involved. Unlike the other two, a RuleDNS zone doesn't activate
  instantly - it stays `provisioning` until the customer adds a TXT ownership
  record and delegates NS at their registrar.

All three sit behind one `DnsProviderInterface` contract, resolved per-zone by
`DnsProviderManager` based on `DnsZones.provider` - mirrors the interface +
driver + dispatcher pattern in `NextDeveloper\IAAS\Services\HypervisorsV2`.

## Resources

- `DnsServers` - individual PowerDNS instances (primary/secondary), identified
  by their pdns-agent's `agent_uuid`.
- `DnsProviderCredentials` - a customer's own CloudFlare API token, encrypted
  at rest, never exposed back through the API. RuleDNS does not use this
  table - its token is a shared platform secret in config/env instead.
- `DnsZones` - a DNS zone, backed by a `DnsServers` row (PowerDNS), a
  `DnsProviderCredentials` row (CloudFlare), or neither (RuleDNS, which uses
  the shared account) depending on `provider`.
- `DnsRecords` - A/AAAA/CNAME/MX/TXT/SRV/NS/CAA/HTTPS records within a zone.

## Command dispatch

PowerDNS operations go through the platform's existing generic agent-command
layer (`NextDeveloper\Events\Services\AgentCommandsService::dispatch('dns', ...)`
- the same mechanism vm.agent already uses, just with `agent_type = 'dns'`),
publishing to `agent.dns.{server_uuid}.cmd` over NATS. Results come back on
`agent.dns.{server_uuid}.evt` and are picked up by
`php artisan dns:pdns-agent-listen`, which flips `DnsZones`/`DnsRecords`
status from `provisioning` to `active`/`failed`.

CloudFlare and RuleDNS operations are synchronous HTTP calls - no agent, no
NATS. RuleDNS zone *activation* is the exception: it depends on the customer
completing steps outside the platform, so `dns:ruledns-poll-verification`
(scheduled every 5 minutes in the host app) periodically re-checks every
non-active RuleDNS zone and flips it to `active` once RuleDNS confirms.
