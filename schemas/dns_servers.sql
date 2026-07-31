-- PostgreSQL

CREATE TABLE dns_servers (
    id                  bigint NOT NULL DEFAULT nextval('dns_servers_id_seq'::regclass),
    uuid                uuid DEFAULT gen_random_uuid(), -- [ro]
    iam_account_id      bigint,
    iam_user_id         bigint,
    iaas_cloud_node_id  bigint,
    hostname            text NOT NULL,
    name                text,
    role                text NOT NULL DEFAULT 'primary'::text,
    agent_uuid          uuid NOT NULL, -- [ro]
    agent_api_key       text NOT NULL, -- [ro]
    agent_version       text, -- [ro]
    pdns_version        text, -- [ro]
    agent_status        text NOT NULL DEFAULT 'unknown'::text, -- [ro]
    agent_last_seen_at  timestamp with time zone, -- [ro]
    agent_connected_at  timestamp with time zone, -- [ro]
    health              text NOT NULL DEFAULT 'unknown'::text, -- [ro]
    health_summary      text, -- [ro]
    tags                text[] NOT NULL DEFAULT '{}'::text[],
    created_at          timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          timestamp with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at          timestamp with time zone,
    CONSTRAINT dns_servers_role_check CHECK ((role = ANY (ARRAY['primary'::text, 'secondary'::text]))),
    CONSTRAINT dns_servers_pkey PRIMARY KEY (id)
);

CREATE INDEX dns_servers_agent_status_idx ON public.dns_servers USING btree (agent_status);
CREATE UNIQUE INDEX dns_servers_agent_uuid_uindex ON public.dns_servers USING btree (agent_uuid);
CREATE INDEX dns_servers_cloud_node_idx ON public.dns_servers USING btree (iaas_cloud_node_id);
CREATE INDEX dns_servers_health_idx ON public.dns_servers USING btree (health);
CREATE UNIQUE INDEX dns_servers_hostname_uindex ON public.dns_servers USING btree (hostname);
CREATE UNIQUE INDEX dns_servers_uuid_uindex ON public.dns_servers USING btree (uuid);
