<div>
    <div class="page-header"><div><div class="eyebrow">Elite Marketing</div><h1 class="page-title">Settings</h1><p class="page-description">Sending accounts, pacing and server setup. Saved keys are encrypted and never shown again.</p></div></div>
    @if($notice)<div class="notice notice-{{ $noticeTone }}" role="status">{{ $notice }}</div>@endif
    <div class="blog-editor-layout">
        <form wire:submit="save" style="display:grid;gap:16px">
            @foreach($groups as $title => $fields)
                <section class="panel" aria-label="{{ $title }}"><div class="panel-heading"><h2>{{ $title }}</h2></div><div class="panel-content">
                    @foreach($fields as $key => $field)
                        <div class="field"><label class="field-label" for="marketing-{{ $key }}">{{ $field['label'] }}</label>
                            <input id="marketing-{{ $key }}" class="input" style="max-width:520px" wire:model="form.{{ $key }}" @if($field['type'] === 'secret') type="password" autocomplete="new-password" placeholder="{{ $configured[$key] ? 'Saved. Leave blank to keep it' : 'Not saved yet' }}" @elseif($field['type'] === 'integer') type="number" min="{{ $field['minimum'] }}" max="{{ $field['maximum'] }}" step="1" @else type="{{ $field['type'] === 'email' ? 'email' : 'text' }}" maxlength="500" autocomplete="off" @endif>
                            <span class="help-text">{{ $field['help'] }}</span>
                            @if(($field['secret'] ?? false) && $configured[$key])<div><button type="button" class="ui-button button button-quiet button-sm" wire:click="clearSecret('{{ $key }}')" wire:confirm="Clear the saved {{ mb_strtolower($field['label']) }}? Campaigns on this channel will pause.">Clear saved value</button></div>@endif
                            @error('form.'.$key)<span class="field-error">{{ $message }}</span>@enderror</div>
                    @endforeach
                </div></section>
            @endforeach
            <div><button type="submit" class="ui-button button button-primary" wire:loading.attr="disabled">Save settings</button></div>
        </form>
        <div style="display:grid;gap:16px">
            <section class="panel" aria-label="Server setup"><div class="panel-heading"><h2>Server setup</h2></div><div class="panel-content">
                <div><x-ui-status :status="$schedulerRunning ? 'healthy' : 'failed'" :label="$schedulerRunning ? 'Background sending is running' : 'Background sending is not running'" /></div>
                @unless($schedulerRunning)<p class="help-text">Add this cron job in your hosting panel, then reload this page after a minute:</p><code class="marketing-code">{{ $cron }}</code><p class="help-text">If the host uses another PHP path, change the first part.</p>@endunless
                <div><x-ui-status :status="$whatsAppHost ? 'healthy' : 'neutral'" :label="$whatsAppHost ? 'WhatsApp address: '.$whatsAppHost : 'WhatsApp address is not set'" /></div>
                @unless($whatsAppHost)<p class="help-text">Add <code>WHATSAPP_API_URL</code> to the server's .env file, with the full https address from your WhatsApp service.</p>@endunless
                @unless($publicHttps)<p class="help-text">The site address (<code>APP_URL</code>) isn't https, so the WhatsApp service can't fetch files and unsubscribe links won't work outside this computer.</p>@endunless
            </div></section>
            <section class="panel" aria-label="Test WhatsApp"><div class="panel-heading"><h2>Test WhatsApp</h2></div><form class="panel-content" wire:submit="sendTestWhatsApp">
                <label class="field"><span class="field-label">Send a test message to</span><input class="input" type="tel" wire:model="testPhone" maxlength="30" required>@error('testPhone')<span class="field-error">{{ $message }}</span>@enderror</label>
                <div><button type="submit" class="ui-button button" @disabled(! $whatsAppReady) wire:loading.attr="disabled">Send test message</button></div>@unless($whatsAppReady)<span class="help-text">Save both keys and set the address first.</span>@endunless
            </form></section>
            <section class="panel" aria-label="Test Outlook"><div class="panel-heading"><h2>Test Outlook</h2></div><form class="panel-content" wire:submit="sendTestEmail">
                <div><button type="button" class="ui-button button" wire:click="checkMicrosoft" @disabled(! $mailReady) wire:loading.attr="disabled">Check sign-in</button></div>
                <label class="field"><span class="field-label">Send a test email to</span><input class="input" type="email" wire:model="testEmail" maxlength="254" required>@error('testEmail')<span class="field-error">{{ $message }}</span>@enderror</label>
                <div><button type="submit" class="ui-button button" @disabled(! $mailReady) wire:loading.attr="disabled">Send test email</button></div>@unless($mailReady)<span class="help-text">Save the sender and Microsoft details first.</span>@endunless
            </form></section>
        </div>
    </div>
</div>
