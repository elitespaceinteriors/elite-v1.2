<div>
    <div class="page-header"><div><div class="eyebrow">Administration</div><h1 class="page-title">Administration settings</h1><p class="page-description">Manage typed application settings and review what is saved versus active.</p></div></div>
            @if($notice)<div class="notice {{ $noticeTone === 'success' ? 'notice-success' : ($noticeTone === 'warning' ? 'notice-warning' : '') }}" role="status">{{ $notice }}</div>@endif
    <div class="split-layout" style="margin-top:14px;align-items:start">
        <nav class="panel" aria-label="Settings groups">
            <div class="panel-heading"><h2>Settings groups</h2></div>
            <div class="panel-content" style="padding:7px;display:grid;gap:3px">
                @foreach($sections as $item)
                    <button type="button" wire:click="selectSection('{{ $item }}')" class="ui-button list-choice {{ $section === $item ? 'is-selected' : '' }}">{{ $item }}</button>
                @endforeach
                @can('administration.users-or-permissions.manage')<a class="list-choice" href="{{ route('admin.users') }}">User management</a>@endcan
                @can('administration.roles.manage')<a class="list-choice" href="{{ route('admin.roles') }}">Roles and permissions</a>@endcan
                @can('administration.system.manage')<a class="list-choice" href="{{ route('admin.queue') }}">Queue and background jobs</a><a class="list-choice" href="{{ route('admin.health') }}">System health</a>@endcan
                @can('administration.audit.view')<a class="list-choice" href="{{ route('admin.audit') }}">Audit and activity</a>@endcan
            </div>
        </nav>
        <section class="panel">
            <div class="panel-heading"><div><h2>{{ $section }}</h2><span class="help-text">Passwords and secrets are never loaded into this page.</span></div><x-ui-badge tone="info">{{ $section === 'Commercial' ? 'Application setting' : 'Saved configuration' }}</x-ui-badge></div>
            @if(count($definitions))
            <form wire:submit="save">
                <div class="panel-content" style="display:grid;gap:15px">
                    @if($section === 'Email / SMTP')
                        <div class="notice" role="note">Mail delivery settings are stored separately from environment secrets. Runtime status: {{ config('operations.mail_status', 'deployment-managed') }}. Verify the approved SMTP host, then run a connection check. Sending a test email requires a separate explicit action.</div>
                        <p class="help-text">Deployment allowlist: {{ $approvedSmtpHosts ? implode(', ', $approvedSmtpHosts) : 'not configured' }}</p>
                        @if(! $approvedSmtpHosts)<p class="help-text">Set <code>OPERATIONS_APPROVED_SMTP_HOSTS</code> in deployment configuration before enabling tests.</p>@endif
                    @elseif($section === 'Redis and caching')
                        <div class="notice" role="note">Redis remains optional. These saved values do not change sessions or queue drivers; runtime use remains deployment-managed until explicitly applied.</div>
                        <p class="help-text">Deployment allowlist: {{ $approvedRedisHosts ? implode(', ', $approvedRedisHosts) : 'not configured' }}</p>
                    @elseif($section === 'Commercial')
                        <div class="notice" role="note">Quotation issue defaults to allowing unapproved rates with a visible warning. Require approved rates before issue only if the owner policy changes.</div>
                    @endif

                    @foreach($definitions as $key => $definition)
                        @php($property = str_replace('.', '__', $key))
                        <div class="form-field">
                            <label class="field-label" for="setting-{{ $property }}">{{ $definition['label'] }}</label>
                            @if($definition['type'] === 'boolean')
                                <label style="display:flex;align-items:center;gap:9px;margin-top:6px"><input id="setting-{{ $property }}" type="checkbox" wire:model="form.{{ $property }}"><span>{{ $form[$property] ? 'Enabled' : 'Disabled' }}</span></label>
                            @elseif($definition['type'] === 'choice')
                                <select id="setting-{{ $property }}" wire:model="form.{{ $property }}" class="select" style="max-width:360px">
                                    @foreach($definition['choices'] as $choice => $label)<option value="{{ $choice }}">{{ $label }}</option>@endforeach
                                </select>
                            @elseif($definition['type'] === 'secret')
                                <input id="setting-{{ $property }}" type="password" autocomplete="new-password" wire:model="form.{{ $property }}" class="input" style="max-width:520px" placeholder="{{ $secretConfigured[$key] ?? false ? 'Configured — leave blank to keep' : 'Not configured' }}">
                                @if($secretConfigured[$key] ?? false)<button class="ui-button button button-quiet button-sm" type="button" wire:click="clearSecret('{{ $key }}')" wire:confirm="Clear this stored credential?">Clear stored credential</button>@endif
                            @elseif($definition['type'] === 'textarea')
                                <textarea id="setting-{{ $property }}" wire:model="form.{{ $property }}" class="input" rows="4" maxlength="500" style="max-width:520px;resize:vertical"></textarea>
                            @else
                                <input id="setting-{{ $property }}" type="{{ $definition['type'] === 'email' ? 'email' : ($definition['type'] === 'integer' || $definition['type'] === 'decimal' ? 'number' : 'text') }}" @if(in_array($definition['type'], ['integer','decimal'], true)) min="{{ $definition['minimum'] ?? 0 }}" max="{{ $definition['maximum'] ?? 100 }}" step="{{ $definition['type'] === 'decimal' ? '0.01' : '1' }}" @endif wire:model="form.{{ $property }}" class="input" style="max-width:520px">
                            @endif
                            <p class="help-text">{{ $definition['help'] }}</p>
                            @error('form.'.$property)<p class="field-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <div class="panel-content" style="border-top:1px solid var(--color-border);display:flex;gap:8px;justify-content:space-between;align-items:center;flex-wrap:wrap">
                    <span class="help-text">@if($section === 'Website blog')The key is stored encrypted and is never shown again.@elseif($section === 'Commercial')Commercial controls are read by the business workflow on each action.@elseif(in_array($section, ['Email / SMTP', 'Redis and caching'], true)){{ collect($saved)->contains(true) ? 'Saved values require application/worker configuration refresh; this page reports actual active configuration separately.' : 'Using deployment defaults until saved.' }}@else{{ collect($saved)->contains(true) ? 'Saved for use by future documents; existing issued snapshots are unchanged.' : 'Using the registered defaults until saved.' }}@endif</span>
                    <div style="display:flex;gap:7px"><x-ui-button type="button" variant="quiet" wire:click="restoreDefaults" wire:confirm="Remove stored overrides for this group and use registered defaults?">Restore registered defaults</x-ui-button><x-ui-button type="submit" variant="primary">Save settings</x-ui-button></div>
                </div>
            </form>
            @elseif($readOnly)
                <div class="table-wrap"><table class="data-table"><thead><tr><th>Configuration</th><th>Observed value</th><th>Classification</th></tr></thead><tbody>
                    @foreach($readOnly as [$label, $value])<tr><th scope="row">{{ $label }}</th><td>{{ $value }}</td><td>Deployment-managed / read-only</td></tr>@endforeach
                </tbody></table></div>
            @endif

            @if($section === 'Backup and maintenance')
                <div class="panel-content" style="border-top:1px solid var(--color-border);display:flex;justify-content:flex-end"><a class="ui-button button button-primary" href="{{ route('admin.backups') }}">Open backup management</a></div>
            @endif
            @if($section === 'Email / SMTP')
                <div class="panel-content" style="border-top:1px solid var(--color-border);display:grid;gap:12px">
                    <div><strong>Connection diagnostic</strong><p class="help-text">Uses only an exact deployment-allowlisted hostname, TLS with certificate validation, and a bounded timeout. It does not authenticate or send email.</p>
                        @if($checks->get('smtp'))<p class="help-text">Last check: {{ ucfirst($checks->get('smtp')->outcome) }} · {{ $checks->get('smtp')->created_at?->format('d M Y, H:i') }} · {{ $checks->get('smtp')->message }}</p>@endif
                        <x-ui-button type="button" wire:click="testSmtpConnection" wire:loading.attr="disabled">Test connection</x-ui-button>
                    </div>
                    <div><strong>Send test email</strong><p class="help-text">This sends an email only after the administrator submits this form. The recipient is not stored in settings or audit data.</p>
                        <form wire:submit="sendTestEmail" style="display:flex;gap:8px;align-items:end;flex-wrap:wrap;margin-top:8px">
                            <label><span class="field-label">Test recipient</span><input type="email" wire:model="testRecipient" class="input" autocomplete="email" required></label>
                            <x-ui-button type="submit" variant="secondary" wire:loading.attr="disabled">Send test email</x-ui-button>
                        </form>
                        @error('testRecipient')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>
            @elseif($section === 'Website blog')
                <div class="panel-content" style="border-top:1px solid var(--color-border)">
                    <strong>Check the connection</strong><p class="help-text">Save the key first. The check asks {{ parse_url((string) config('services.website_blog.url'), PHP_URL_HOST) }} whether it accepts the saved key. It does not change any posts.</p>
                    <x-ui-button type="button" wire:click="testBlog" wire:loading.attr="disabled">Check connection</x-ui-button>
                </div>
            @elseif($section === 'Redis and caching')
                <div class="panel-content" style="border-top:1px solid var(--color-border)">
                    <strong>Connection and scoped cache diagnostic</strong><p class="help-text">Uses only an exact allowlisted TLS hostname. Tests a short-lived application-prefixed write/read/delete key. It never flushes a Redis database.</p>
                    @if($checks->get('redis'))<p class="help-text">Last check: {{ ucfirst($checks->get('redis')->outcome) }} · {{ $checks->get('redis')->created_at?->format('d M Y, H:i') }} · {{ $checks->get('redis')->message }}</p>@endif
                    <x-ui-button type="button" wire:click="testRedis" wire:loading.attr="disabled">Test connection and cache</x-ui-button>
                </div>
            @endif
        </section>
    </div>
</div>
