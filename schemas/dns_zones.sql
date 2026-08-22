-- PostgreSQL

CREATE TABLE dns_zones (
    id                          bigint NOT NULL DEFAULT nextval('dns_zones_id_seq'::regclass),
    uuid                        uuid DEFAULT gen_random_uuid(), -- [ro]
    iam_account_id              bigint NOT NULL,
    iam_user_id                 bigint NOT NULL,
    name                        text NOT NULL,
    provider                    text NOT NULL, -- [ro][label:"Cannot be changed after zone creation"]
    external_id                 text, -- [ro] provider's own zone/domain id (CloudFlare zone id, RuleDNS domain id); always null for PowerDNS
    dns_server_id               bigint,
    dns_provider_credential_id  bigint,
    soa_primary_ns              text,
    nameservers                 text[] NOT NULL DEFAULT '{}'::text[], -- [ro] full nameserver list returned by the provider (RuleDNS: on domains create/get/list)
    soa_admin_email             text,
    soa_serial                  bigint, -- [ro]
    soa_refresh                 integer NOT NULL DEFAULT 10800,
    soa_retry                   integer NOT NULL DEFAULT 3600,
    soa_expire                  integer NOT NULL DEFAULT 604800,
    soa_ttl                     integer NOT NULL DEFAULT 3600,
    is_dnssec_enabled           boolean NOT NULL DEFAULT false,
    dnssec_ds_records           text[] NOT NULL DEFAULT '{}'::text[], -- [ro]
    status                      text NOT NULL DEFAULT 'provisioning'::text, -- [ro]
    last_error                  text, -- [ro]
    tags                        text[] NOT NULL DEFAULT '{}'::text[],
    created_at                  timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at                  timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at                  timestamp with time zone,
    CONSTRAINT dns_zones_provider_check CHECK ((provider = ANY (ARRAY['powerdns'::text, 'cloudflare'::text, 'ruledns'::text]))),
    CONSTRAINT dns_zones_provider_ref_check CHECK ((((provider = 'powerdns'::text) AND (dns_server_id IS NOT NULL) AND (dns_provider_credential_id IS NULL)) OR ((provider = 'cloudflare'::text) AND (dns_provider_credential_id IS NOT NULL) AND (dns_server_id IS NULL)) OR ((provider = 'ruledns'::text) AND (dns_server_id IS NULL) AND (dns_provider_credential_id IS NULL)))),
    CONSTRAINT dns_zones_dns_provider_credential_id_foreign FOREIGN KEY (dns_provider_credential_id) REFERENCES dns_provider_credentials(id),
    CONSTRAINT dns_zones_dns_server_id_foreign FOREIGN KEY (dns_server_id) REFERENCES dns_servers(id),
    CONSTRAINT dns_zones_pkey PRIMARY KEY (id)
);

CREATE INDEX dns_zones_dns_server_id_idx ON public.dns_zones USING btree (dns_server_id);
CREATE INDEX dns_zones_iam_account_id_idx ON public.dns_zones USING btree (iam_account_id);
CREATE UNIQUE INDEX dns_zones_name_uindex ON public.dns_zones USING btree (name);
CREATE INDEX dns_zones_provider_idx ON public.dns_zones USING btree (provider);
CREATE INDEX dns_zones_status_idx ON public.dns_zones USING btree (status);
CREATE UNIQUE INDEX dns_zones_uuid_uindex ON public.dns_zones USING btree (uuid);
