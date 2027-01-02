<div x-data="blogEditor" @input="dirty = true" @marketing-saved.window="dirty = false">
    <div class="page-header">
        <div><div class="eyebrow"><a href="{{ route('marketing.index') }}">Campaigns</a></div><h1 class="page-title">{{ $name ?: 'Untitled campaign' }}</h1><p class="page-description">{{ \App\Models\MarketingCampaign::CHANNELS[$channel] ?? '' }} draft · {{ $campaign->code }}</p></div>
        <div class="page-actions"><button type="button" class="ui-button button button-quiet" wire:click="save" wire:loading.attr="disabled">Save draft</button>@can('marketing.campaigns.send')<button type="button" class="ui-button button button-primary" wire:click="review" wire:loading.attr="disabled">Review and send</button>@endcan</div>
    </div>
    @if($notice)<div class="notice notice-{{ $noticeTone }}" role="status">{{ $notice }}</div>@endif
    @if($problems)<div class="notice notice-warning" role="alert"><strong>Fix these before sending:</strong><ul style="margin:6px 0 0;padding-left:18px;list-style:disc">@foreach($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul></div>@endif

    <div class="blog-editor-layout marketing-builder">
        <div style="display:grid;gap:16px">
            <section class="panel" aria-label="Message">
                <div class="panel-heading"><h2>Message</h2></div>
                <div class="panel-content">
                    <div class="marketing-fields">
                        <label class="field"><span class="field-label">Campaign name *</span><input class="input" wire:model="name" maxlength="150" required>@error('name')<span class="field-error">{{ $message }}</span>@enderror</label>
                        <label class="field"><span class="field-label">Contact list *</span><select class="select" wire:model.live="listId"><option value="">Choose a list</option>@foreach($lists as $list)<option value="{{ $list->id }}">{{ $list->name }}</option>@endforeach</select>@error('listId')<span class="field-error">{{ $message }}</span>@enderror<span class="help-text">{{ number_format($audienceCount) }} {{ \Illuminate\Support\Str::plural('person', $audienceCount) }} can receive this. Opt-outs are left out.</span></label>
                    </div>
                    @if($listColumns)
                        <div class="field"><span class="field-label">Insert from list</span><div class="marketing-chips">@foreach([...$listColumns, \App\Services\MarketingMessage::UNSUBSCRIBE_TAG] as $column)<button type="button" class="marketing-chip" @mousedown.prevent @click="insertTag(@js($column))">{{ $column }}</button>@endforeach</div></div>
                    @endif
                    @if($channel === 'email')
                        <label class="field"><span class="field-label">Subject *</span><input class="input" wire:model.live.debounce.600ms="subject" maxlength="200" data-tag-target>@error('subject')<span class="field-error">{{ $message }}</span>@enderror</label>
                        <div class="field">
                            <span class="field-label" id="marketing-content-label">Email *</span>
                            <div class="blog-editor-box" wire:ignore @focusout="$wire.$refresh()">
                                <div class="blog-editor-toolbar" role="toolbar" aria-label="Text formatting" @mousedown="if ($event.target.closest('button')) $event.preventDefault()">
                                    <div class="blog-editor-tools">
                                        @foreach([['format_bold', 'Bold', "format('bold')", 'active.bold'], ['format_italic', 'Italic', "format('italic')", 'active.italic'], ['format_underlined', 'Underline', "format('underline')", 'active.underline'], ['format_list_bulleted', 'Bulleted list', "format('insertUnorderedList')", 'active.ul'], ['format_list_numbered', 'Numbered list', "format('insertOrderedList')", 'active.ol']] as [$icon, $label, $click, $pressed])
                                            <button type="button" @click="{{ $click }}" :aria-pressed="Boolean({{ $pressed }}).toString()" aria-label="{{ $label }}" title="{{ $label }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span></button>
                                        @endforeach
                                        <label class="marketing-colour" title="Text colour"><span class="material-symbols-outlined" aria-hidden="true">format_color_text</span><input type="color" aria-label="Text colour" value="#802e31" @input.stop @change="colour($event.target.value)"></label>
                                        @foreach([['link', 'Add link', 'openLink()'], ['link_off', 'Remove link', "format('unlink')"], ['image', 'Add image', '$refs.imageFile.click()'], ['format_clear', 'Clear formatting', "format('removeFormat')"], ['undo', 'Undo', "format('undo')"], ['redo', 'Redo', "format('redo')"]] as [$icon, $label, $click])
                                            <button type="button" @click="{{ $click }}" aria-label="{{ $label }}" title="{{ $label }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span></button>
                                        @endforeach
                                        <input type="file" x-ref="imageFile" accept="image/png,image/jpeg,image/gif" hidden @change="uploadImage($event.target.files[0]); $event.target.value = ''">
                                        <span class="help-text" x-show="uploading" x-cloak>Adding image…</span>
                                    </div>
                                </div>
                                <div class="blog-editor-link" x-show="linkOpen" x-cloak @input.stop>
                                    <input class="input" type="url" x-ref="link" x-model="linkUrl" placeholder="https://" aria-label="Link address" @keydown.enter.prevent="applyLink()" @keydown.escape="linkOpen = false">
                                    <button type="button" class="ui-button button button-sm" @click="applyLink()">Add link</button><button type="button" class="ui-button button button-quiet button-sm" @click="linkOpen = false">Cancel</button>
                                    <span class="help-text" x-show="linkError" x-text="linkError" aria-live="polite" style="color:var(--elite-error-ink)"></span>
                                </div>
                                <div class="blog-editor-visual" style="min-height:280px" x-ref="visual" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="marketing-content-label" data-placeholder="Write your email here" @focus="document.execCommand('defaultParagraphSeparator', false, 'p')" @input="storeVisual()" @paste.prevent="paste($event)" @drop.prevent></div>
                                <textarea x-ref="html" hidden></textarea>
                            </div>
                            <span class="help-text">An unsubscribe link is added at the end of every email.</span>
                            @error('content')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                    @else
                        <label class="field"><span class="field-label">Message *</span><textarea class="textarea" rows="10" wire:model.live.debounce.600ms="content" maxlength="4000" data-tag-target></textarea><span class="help-text">Use *bold* and _italic_ as in WhatsApp. Insert the unsubscribe link so people can opt out.</span>@error('content')<span class="field-error">{{ $message }}</span>@enderror</label>
                    @endif
                </div>
            </section>

            @if($tags)
                <section class="panel" aria-label="Merge tags">
                    <div class="panel-heading"><h2>Merge tags</h2></div>
                    <div class="panel-content">
                        @foreach($tags as $index => $tag)
                            <label class="marketing-mapping" wire:key="tag-{{ $index }}-{{ $listId }}-{{ md5(mb_strtolower($tag)) }}"><span>{{ '{{'.$tag.'}'.'}' }}</span><select class="select" wire:model.live="columns.{{ $index }}"><option value="">Choose a column</option>@foreach($listColumns as $column)<option value="{{ $column }}">{{ $column }}</option>@endforeach</select></label>
                            @if(($columns[$index] ?? '') === '')<span class="field-error">Choose the list column for {{ $tag }}, or delete the tag from your message.</span>@endif
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="panel" aria-label="Files">
                <div class="panel-heading"><h2>Files</h2></div>
                <div class="panel-content">
                    @foreach($campaign->attachments as $file)
                        <div class="marketing-file" wire:key="file-{{ $file->id }}"><span class="material-symbols-outlined" aria-hidden="true">{{ str_starts_with($file->mime, 'image/') ? 'image' : 'description' }}</span><span style="flex:1;min-width:0;overflow-wrap:anywhere">{{ $file->name }} <span class="muted">{{ \Illuminate\Support\Number::fileSize($file->size) }}{{ $file->inline ? ' · in the email' : '' }}</span></span><button type="button" class="ui-button button button-quiet button-sm" wire:click="removeFile({{ $file->id }})" aria-label="Remove {{ $file->name }}">Remove</button></div>
                    @endforeach
                    <label class="field"><span class="field-label">Add a file</span><input class="input" type="file" wire:model="upload" accept=".{{ str_replace(',', ',.', \App\Services\MarketingCampaignService::FILE_TYPES[$channel] ?? '') }}"><span class="help-text">{{ $channel === 'email' ? 'PDF, Word, Excel, CSV, text, JPG or PNG. 2.5 MB in total, including images in the email.' : 'JPG, PNG, WebP, PDF, Word, Excel, CSV or text, up to 10 MB each. Extra files are sent as separate messages. Anyone with a file\'s link can open it until 7 days after the campaign ends.' }}</span><span class="help-text" wire:loading wire:target="upload">Uploading…</span>@error('upload')<span class="field-error">{{ $message }}</span>@enderror</label>
                </div>
            </section>

            <section class="panel" aria-label="Sending">
                <div class="panel-heading"><h2>Sending</h2></div>
                <div class="panel-content">
                    <label class="field"><span class="field-label">Start time</span><input class="input" type="datetime-local" wire:model="sendAt" style="max-width:260px"><span class="help-text">Leave blank to start as soon as you confirm. India time.</span>@error('sendAt')<span class="field-error">{{ $message }}</span>@enderror</label>
                    @if($channel === 'whatsapp')
                        <div class="marketing-fields">
                            @foreach([['minGap', 'Shortest gap (seconds)', 2, 600], ['maxGap', 'Longest gap (seconds)', 2, 600], ['batchSize', 'Pause after this many people', 0, 1000], ['batchMinutes', 'Pause length (minutes)', 0, 1440]] as [$property, $label, $min, $max])
                                <label class="field"><span class="field-label">{{ $label }}</span><input class="input" type="number" min="{{ $min }}" max="{{ $max }}" step="1" wire:model="{{ $property }}">@error($property)<span class="field-error">{{ $message }}</span>@enderror</label>
                            @endforeach
                        </div>
                        <span class="help-text">The gap is random between the two values. Use 0 for no pause.</span>
                    @endif
                </div>
            </section>
        </div>

        <section class="panel marketing-preview" aria-label="Preview">
            <div class="panel-heading"><h2>Preview</h2><span class="help-text">{{ $sample->address !== '' ? 'As '.$sample->address.' will see it' : 'Choose a list to see real details' }}</span></div>
            @if($channel === 'email')
                <dl class="marketing-mail-head"><dt>From</dt><dd>{{ $sender }}</dd><dt>To</dt><dd>{{ $sample->address ?: '—' }}</dd><dt>Subject</dt><dd>{{ $previewSubject ?: '—' }}</dd></dl>
                {{-- No scripts can run in this frame. Same-origin access only lets it show uploaded images. --}}
                <iframe class="marketing-mail-frame" title="Email preview" sandbox="allow-same-origin" srcdoc="{{ '<style>body{font:14px/1.6 Arial,sans-serif;margin:16px;overflow-wrap:anywhere}img{max-width:100%;height:auto}</style>'.$preview }}"></iframe>
                @if($campaign->attachments->where('inline', false)->isNotEmpty())<div class="marketing-chips" style="padding:12px 16px">@foreach($campaign->attachments->where('inline', false) as $file)<span class="marketing-chip">{{ $file->name }}</span>@endforeach</div>@endif
            @else
                @php($files = $campaign->attachments->values())
                <div class="marketing-chat">
                    @if(trim($preview) !== '' || $files->isNotEmpty())
                        @foreach($files->isEmpty() ? [null] : $files as $index => $file)
                            <div class="marketing-bubble">
                                @if($file && str_starts_with($file->mime, 'image/'))<img src="{{ $file->url(absolute: false) }}" alt="{{ $file->name }}">@elseif($file)<span class="marketing-chip">{{ $file->name }}</span>@endif
                                @if($index === 0)<div style="white-space:pre-wrap">{!! preg_replace(['/(?<!\w)\*([^*\n]+)\*(?!\w)/', '/(?<!\w)_([^_\n]+)_(?!\w)/'], ['<b>$1</b>', '<i>$1</i>'], e($preview)) !!}</div>@endif
                            </div>
                        @endforeach
                    @else<p class="help-text">Your message will appear here.</p>@endif
                </div>
            @endif
        </section>
    </div>

    @if($confirming)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/40 p-4" role="presentation" x-data @keydown.escape.window="$wire.set('confirming', false)">
            <section class="panel panel-padded w-full max-w-md space-y-4" role="alertdialog" aria-modal="true" aria-labelledby="send-title" aria-describedby="send-details">
                <h2 id="send-title" class="section-title">Send to {{ number_format($audienceCount) }} {{ \Illuminate\Support\Str::plural('person', $audienceCount) }}?</h2>
                <div id="send-details"><p>"{{ $name }}" will go out by {{ \App\Models\MarketingCampaign::CHANNELS[$channel] }} {{ $sendAt !== '' ? 'on '.\Illuminate\Support\Carbon::parse($sendAt)->format('d M Y \a\t H:i') : 'as soon as the channel is free' }}.</p><p class="help-text" style="margin-top:6px">Messages that have been sent can't be taken back.</p></div>
                <div class="flex justify-end gap-2"><button type="button" class="ui-button button button-quiet" wire:click="$set('confirming', false)" x-init="$el.focus()">Cancel</button><button type="button" class="ui-button button button-primary" wire:click="start" wire:loading.attr="disabled">{{ $sendAt !== '' ? 'Schedule campaign' : 'Start sending' }}</button></div>
            </section>
        </div>
    @endif
</div>
