<?php

namespace App\Services;

final class SettingsCatalog
{
    /** @return array<string, array{group:string,label:string,type:string,default:mixed,secret?:bool,choices?:array<string,string>,minimum?:int,maximum?:int,help:string}> */
    public static function definitions(): array
    {
        return [
            'company.name' => ['group' => 'My Company', 'label' => 'Company name', 'type' => 'string', 'default' => 'Elite Space Interiors', 'help' => 'Company name shown on newly generated documents.'],
            'company.address' => ['group' => 'My Company', 'label' => 'Company address', 'type' => 'textarea', 'default' => '', 'help' => 'Enter each address line separately. Shown on newly generated documents.'],
            'company.phone' => ['group' => 'My Company', 'label' => 'Company phone', 'type' => 'string', 'default' => '', 'help' => 'Contact phone shown on quotation and other document exports.'],
            'company.email' => ['group' => 'My Company', 'label' => 'Company email', 'type' => 'email', 'default' => '', 'help' => 'Contact email shown on quotation and other document exports.'],
            'company.website' => ['group' => 'My Company', 'label' => 'Company website', 'type' => 'string', 'default' => '', 'help' => 'Company website shown on quotation and other document exports.'],
            'company.gstin' => ['group' => 'My Company', 'label' => 'GSTIN', 'type' => 'string', 'default' => '', 'help' => 'Company GST registration shown on quotation and other document exports.'],
            'commercial.default_tax_percent' => ['group' => 'Commercial', 'label' => 'Default tax percentage', 'type' => 'decimal', 'default' => '0.00', 'help' => 'Proposal only; tax policy must be confirmed before applying to new quotations.'],
            'commercial.allow_self_approval' => ['group' => 'Commercial', 'label' => 'Allow preparers to approve their own quotations', 'type' => 'boolean', 'default' => false, 'help' => 'Defaults to off. Enable only after approval policy is finalized.'],
            'commercial.require_approved_rates_for_issue' => ['group' => 'Commercial', 'label' => 'Block quotation issue while any rate is unapproved', 'type' => 'boolean', 'default' => false, 'help' => 'When off, issue remains allowed and the quote workflow must warn clearly about pending or historical rates.'],
            'email.enabled' => ['group' => 'Email / SMTP', 'label' => 'SMTP enabled', 'type' => 'boolean', 'default' => false, 'help' => 'Saved state; mail transport is deployment-managed until runtime application is enabled.'],
            'email.host' => ['group' => 'Email / SMTP', 'label' => 'SMTP host', 'type' => 'string', 'default' => '', 'help' => 'Host must be included in OPERATIONS_APPROVED_SMTP_HOSTS.'],
            'email.port' => ['group' => 'Email / SMTP', 'label' => 'SMTP port', 'type' => 'integer', 'default' => 587, 'minimum' => 1, 'maximum' => 65535, 'help' => 'Use an organization-approved mail endpoint.'],
            'email.username' => ['group' => 'Email / SMTP', 'label' => 'SMTP username', 'type' => 'string', 'default' => '', 'help' => 'Credential is stored encrypted.'],
            'email.password' => ['group' => 'Email / SMTP', 'label' => 'SMTP password', 'type' => 'secret', 'default' => null, 'secret' => true, 'help' => 'Leave blank to preserve the existing secret; it is never returned to the browser.'],
            'email.encryption' => ['group' => 'Email / SMTP', 'label' => 'Transport security', 'type' => 'choice', 'default' => 'starttls', 'choices' => ['starttls' => 'STARTTLS', 'tls' => 'Implicit TLS'], 'help' => 'Cleartext SMTP is not offered.'],
            'email.from_address' => ['group' => 'Email / SMTP', 'label' => 'From email address', 'type' => 'email', 'default' => '', 'help' => 'Used only by an applied mail transport.'],
            'email.from_name' => ['group' => 'Email / SMTP', 'label' => 'From display name', 'type' => 'string', 'default' => 'Elite Space Interiors', 'help' => 'Used only by an applied mail transport.'],
            'email.reply_to' => ['group' => 'Email / SMTP', 'label' => 'Reply-to address', 'type' => 'email', 'default' => '', 'help' => 'Optional reply address.'],
            'email.timeout' => ['group' => 'Email / SMTP', 'label' => 'Connection timeout (seconds)', 'type' => 'integer', 'default' => 5, 'minimum' => 1, 'maximum' => 10, 'help' => 'Hard-capped to keep diagnostics bounded.'],
            'redis.enabled' => ['group' => 'Redis and caching', 'label' => 'Redis enabled', 'type' => 'boolean', 'default' => false, 'help' => 'Saved state; active connection remains deployment-managed until applied and tested.'],
            'redis.cache_enabled' => ['group' => 'Redis and caching', 'label' => 'Use Redis for cache', 'type' => 'boolean', 'default' => false, 'help' => 'Does not change session or queue drivers.'],
            'redis.host' => ['group' => 'Redis and caching', 'label' => 'Redis host', 'type' => 'string', 'default' => '', 'help' => 'Host must be included in OPERATIONS_APPROVED_REDIS_HOSTS.'],
            'redis.scheme' => ['group' => 'Redis and caching', 'label' => 'Redis connection security', 'type' => 'choice', 'default' => 'tls', 'choices' => ['tls' => 'TLS'], 'help' => 'Only TLS is available for admin diagnostics.'],
            'redis.port' => ['group' => 'Redis and caching', 'label' => 'Redis port', 'type' => 'integer', 'default' => 6379, 'minimum' => 1, 'maximum' => 65535, 'help' => 'Use an organization-approved Redis endpoint.'],
            'redis.username' => ['group' => 'Redis and caching', 'label' => 'Redis ACL username', 'type' => 'string', 'default' => '', 'help' => 'Optional ACL username.'],
            'redis.password' => ['group' => 'Redis and caching', 'label' => 'Redis password', 'type' => 'secret', 'default' => null, 'secret' => true, 'help' => 'Leave blank to preserve the existing secret.'],
            'redis.database' => ['group' => 'Redis and caching', 'label' => 'Redis database index', 'type' => 'integer', 'default' => 0, 'minimum' => 0, 'maximum' => 15, 'help' => 'Application-scoped database index.'],
            'redis.cache_database' => ['group' => 'Redis and caching', 'label' => 'Redis cache database index', 'type' => 'integer', 'default' => 1, 'minimum' => 0, 'maximum' => 15, 'help' => 'Application-scoped cache index.'],
            'redis.prefix' => ['group' => 'Redis and caching', 'label' => 'Key prefix', 'type' => 'string', 'default' => 'elite_mboq:', 'help' => 'Never use FLUSHALL; only application-owned keys may be cleared.'],
            'redis.timeout' => ['group' => 'Redis and caching', 'label' => 'Connection timeout (seconds)', 'type' => 'integer', 'default' => 2, 'minimum' => 1, 'maximum' => 5, 'help' => 'Hard-capped to keep diagnostics bounded.'],
            'blog.api_key' => ['group' => 'Website blog', 'label' => 'Website blog API key', 'type' => 'secret', 'default' => null, 'secret' => true, 'help' => 'Copy the key from the blog API page in WordPress. Leave blank to keep the saved key.'],
            'marketing.whatsapp_app_key' => ['group' => 'Elite Marketing', 'label' => 'WhatsApp app key', 'type' => 'secret', 'default' => null, 'secret' => true, 'help' => 'From your WhatsApp service. Leave blank to keep the saved key.'],
            'marketing.whatsapp_auth_key' => ['group' => 'Elite Marketing', 'label' => 'WhatsApp auth key', 'type' => 'secret', 'default' => null, 'secret' => true, 'help' => 'From your WhatsApp service. Leave blank to keep the saved key.'],
            'marketing.country_code' => ['group' => 'Elite Marketing', 'label' => 'Default country code', 'type' => 'integer', 'default' => 91, 'minimum' => 1, 'maximum' => 999, 'help' => 'Added to 10-digit phone numbers.'],
            'marketing.min_gap_seconds' => ['group' => 'Elite Marketing', 'label' => 'Shortest gap between WhatsApp recipients (seconds)', 'type' => 'integer', 'default' => 5, 'minimum' => 2, 'maximum' => 600, 'help' => 'Each gap is picked at random between the shortest and longest.'],
            'marketing.max_gap_seconds' => ['group' => 'Elite Marketing', 'label' => 'Longest gap between WhatsApp recipients (seconds)', 'type' => 'integer', 'default' => 30, 'minimum' => 2, 'maximum' => 600, 'help' => 'Must not be shorter than the shortest gap.'],
            'marketing.batch_size' => ['group' => 'Elite Marketing', 'label' => 'Pause after this many WhatsApp recipients', 'type' => 'integer', 'default' => 0, 'minimum' => 0, 'maximum' => 1000, 'help' => 'Counts every attempt, including failed ones. Use 0 for no pause.'],
            'marketing.batch_minutes' => ['group' => 'Elite Marketing', 'label' => 'Length of that pause (minutes)', 'type' => 'integer', 'default' => 0, 'minimum' => 0, 'maximum' => 1440, 'help' => 'Use 0 for no pause.'],
            'marketing.sender_email' => ['group' => 'Elite Marketing', 'label' => 'Outlook sender mailbox', 'type' => 'email', 'default' => 'greetings@elitespaceinteriors.com', 'help' => 'Campaign emails are sent from this mailbox.'],
            'marketing.graph_tenant_id' => ['group' => 'Elite Marketing', 'label' => 'Microsoft tenant ID', 'type' => 'string', 'default' => '', 'help' => 'From the separate app registration made for campaign email.'],
            'marketing.graph_client_id' => ['group' => 'Elite Marketing', 'label' => 'Microsoft client ID', 'type' => 'string', 'default' => '', 'help' => 'From the same app registration.'],
            'marketing.graph_client_secret' => ['group' => 'Elite Marketing', 'label' => 'Microsoft client secret', 'type' => 'secret', 'default' => null, 'secret' => true, 'help' => 'Leave blank to keep the saved secret.'],
            'security.audit_retention_days' => ['group' => 'Security and audit', 'label' => 'Audit retention (days)', 'type' => 'integer', 'default' => 730, 'minimum' => 90, 'maximum' => 3650, 'help' => 'Retention cleanup is not scheduled until an explicit maintenance policy is configured.'],
        ];
    }
}
