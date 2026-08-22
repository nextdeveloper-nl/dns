-- PostgreSQL

CREATE TABLE dns_records (
    id              bigint NOT NULL DEFAULT nextval('dns_records_id_seq'::regclass),
    uuid            uuid DEFAULT gen_random_uuid(), -- [ro]
    dns_zone_id     bigint NOT NULL,
    iam_account_id  bigint NOT NULL,
    iam_user_id     bigint NOT NULL,
    type            text NOT NULL,
    name            text NOT NULL,
    content         text NOT NULL,
    external_id     text, -- [ro] provider's own record id (CloudFlare/RuleDNS); always null for PowerDNS
    ttl             integer NOT NULL DEFAULT 3600,
    priority        integer,
    is_proxied      boolean NOT NULL DEFAULT false,
    comment         text, -- RuleDNS: sent/returned on records create/update
    status          text NOT NULL DEFAULT 'provisioning'::text, -- [ro]
    last_error      text, -- [ro]
    tags            text[] NOT NULL DEFAULT '{}'::text[],
    created_at      timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at      timestamp with time zone,
    CONSTRAINT dns_records_type_check CHECK ((type = ANY (ARRAY['A'::text, 'AAAA'::text, 'CNAME'::text, 'MX'::text, 'TXT'::text, 'SRV'::text, 'NS'::text, 'CAA'::text, 'HTTPS'::text]))),
    CONSTRAINT dns_records_dns_zone_id_foreign FOREIGN KEY (dns_zone_id) REFERENCES dns_zones(id) ON DELETE CASCADE,
    CONSTRAINT dns_records_pkey PRIMARY KEY (id)
);

CREATE INDEX dns_records_dns_zone_id_idx ON public.dns_records USING btree (dns_zone_id);
CREATE INDEX dns_records_iam_account_id_idx ON public.dns_records USING btree (iam_account_id);
CREATE INDEX dns_records_status_idx ON public.dns_records USING btree (status);
CREATE UNIQUE INDEX dns_records_uuid_uindex ON public.dns_records USING btree (uuid);
CREATE UNIQUE INDEX dns_records_zone_name_type_uindex ON public.dns_records USING btree (dns_zone_id, name, type, content);
