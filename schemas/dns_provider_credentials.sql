-- PostgreSQL

CREATE TABLE dns_provider_credentials (
    id                     bigint NOT NULL DEFAULT nextval('dns_provider_credentials_id_seq'::regclass),
    uuid                   uuid DEFAULT gen_random_uuid(), -- [ro]
    iam_account_id         bigint NOT NULL,
    iam_user_id            bigint NOT NULL,
    provider               text NOT NULL,
    api_token_enc          text NOT NULL, -- [ro]
    cloudflare_account_id  text,
    name                   text,
    status                 text NOT NULL DEFAULT 'active'::text,
    last_verified_at       timestamp with time zone, -- [ro]
    last_verify_error      text, -- [ro]
    tags                   text[] NOT NULL DEFAULT '{}'::text[],
    created_at             timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at             timestamp with time zone,
    CONSTRAINT dns_provider_credentials_provider_check CHECK ((provider = 'cloudflare'::text)),
    CONSTRAINT dns_provider_credentials_pkey PRIMARY KEY (id)
);

CREATE INDEX dns_provider_credentials_iam_account_idx ON public.dns_provider_credentials USING btree (iam_account_id);
CREATE INDEX dns_provider_credentials_provider_idx ON public.dns_provider_credentials USING btree (provider);
CREATE UNIQUE INDEX dns_provider_credentials_uuid_uindex ON public.dns_provider_credentials USING btree (uuid);
