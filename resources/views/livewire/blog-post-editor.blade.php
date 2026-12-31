<div @if($loadError === '') x-data="blogEditor" @input="dirty = true" @blog-saved.window="dirty = false" @endif>
    <div class="page-header">
        <div><div class="eyebrow"><a href="{{ route('blog.index') }}">Blog</a></div><h1 class="page-title">{{ $postId ? 'Edit post' : 'New post' }}</h1><p class="page-description">For {{ $siteHost }}</p></div>
        <div class="page-actions"><a class="ui-button button button-quiet" href="{{ route('blog.index') }}">Back to posts</a>@if($status === 'publish' && ($original['link'] ?? '') !== '')<a class="ui-button button button-quiet" href="{{ $original['link'] }}" target="_blank" rel="noopener noreferrer">View on website</a>@endif</div>
    </div>
    @if($notice)<div class="notice notice-{{ $noticeTone }}" role="status">{{ $notice }}</div>@endif

    @if($loadError !== '')
        <section class="panel" style="margin-top:14px"><div class="empty-state" style="padding:48px 20px;text-align:center">{{ $loadError }}</div></section>
    @else
        <div class="blog-editor-layout">
            <section class="panel" aria-label="Post">
                <div class="panel-content">
                    <label class="field"><span class="field-label">Title *</span><input class="input blog-editor-title" wire:model="title" maxlength="200" required>@error('title')<span class="field-error">{{ $message }}</span>@enderror</label>
                    <div class="field">
                        <span class="field-label" id="blog-content-label">Content *</span>
                        @if($textSource === 'missing')<p class="help-text">The website doesn't send the text of unpublished posts, so it can't be shown here. Leave this empty to keep the text as it is. Anything you write here replaces it.</p>
                        @elseif($textSource === 'copy')<p class="help-text">This is the text last saved from here. If someone has edited it in WordPress since, change the text there instead.</p>@endif
                        <div class="blog-editor-box" wire:ignore>
                            <div class="blog-editor-toolbar" role="toolbar" aria-label="Text formatting" @mousedown="if ($event.target.closest('button')) $event.preventDefault()">
                                <div class="blog-editor-tools" x-show="mode === 'visual'">
                                    <button type="button" @click="block('h2')" :aria-pressed="(active.block === 'h2').toString()" title="Heading">H2</button>
                                    <button type="button" @click="block('h3')" :aria-pressed="(active.block === 'h3').toString()" title="Smaller heading">H3</button>
                                    @foreach([['format_bold', 'Bold', "format('bold')", 'active.bold'], ['format_italic', 'Italic', "format('italic')", 'active.italic'], ['format_list_bulleted', 'Bulleted list', "format('insertUnorderedList')", 'active.ul'], ['format_list_numbered', 'Numbered list', "format('insertOrderedList')", 'active.ol'], ['format_quote', 'Quote', "block('blockquote')", "active.block === 'blockquote'"]] as [$icon, $label, $click, $pressed])
                                        <button type="button" @click="{{ $click }}" :aria-pressed="Boolean({{ $pressed }}).toString()" aria-label="{{ $label }}" title="{{ $label }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span></button>
                                    @endforeach
                                    @foreach([['link', 'Add link', 'openLink()'], ['link_off', 'Remove link', "format('unlink')"], ['undo', 'Undo', "format('undo')"], ['redo', 'Redo', "format('redo')"]] as [$icon, $label, $click])
                                        <button type="button" @click="{{ $click }}" aria-label="{{ $label }}" title="{{ $label }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $icon }}</span></button>
                                    @endforeach
                                </div>
                                <button type="button" style="margin-left:auto" @click="toggleMode()" x-text="mode === 'visual' ? 'Edit HTML' : 'Visual editor'">Edit HTML</button>
                            </div>
                            <div class="blog-editor-link" x-show="linkOpen && mode === 'visual'" x-cloak @input.stop>
                                <input class="input" type="url" x-ref="link" x-model="linkUrl" placeholder="https://" aria-label="Link address" @keydown.enter.prevent="applyLink()" @keydown.escape="linkOpen = false">
                                <button type="button" class="ui-button button button-sm" @click="applyLink()">Add link</button><button type="button" class="ui-button button button-quiet button-sm" @click="linkOpen = false">Cancel</button>
                                <span class="help-text" x-show="linkError" x-text="linkError" aria-live="polite" style="color:var(--elite-error-ink)"></span>
                            </div>
                            <p class="help-text" x-show="mode === 'html' && blocked" x-cloak style="padding:10px 16px 0">This post has content the visual editor can't show safely, such as an embedded video, so it stays in HTML.</p>
                            <div class="blog-editor-visual" x-ref="visual" x-show="mode === 'visual'" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="blog-content-label" data-placeholder="Write your post here" @focus="document.execCommand('defaultParagraphSeparator', false, 'p')" @input="storeVisual()" @paste.prevent="paste($event)" @drop.prevent></div>
                            <textarea class="blog-editor-html" x-ref="html" x-show="mode === 'html'" x-cloak spellcheck="false" aria-label="Content as HTML" @input="store($event.target.value)"></textarea>
                        </div>
                        @error('content')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <label class="field"><span class="field-label">Excerpt</span><textarea class="textarea" rows="3" wire:model="excerpt" maxlength="1000"></textarea><span class="help-text">A short summary for lists and search results.</span>@error('excerpt')<span class="field-error">{{ $message }}</span>@enderror</label>
                </div>
            </section>

            <div style="display:grid;gap:16px">
                <section class="panel" aria-label="Publishing">
                    <div class="panel-heading"><h2>Publishing</h2><x-ui-status :status="$status ?: 'new'" :label="$status === '' ? 'Not saved' : (\App\Livewire\BlogPosts::STATUSES[$status] ?? ($status === 'future' ? 'Scheduled' : null))" /></div>
                    <div class="panel-content">
                        @if($canPublish)
                            <label class="field"><span class="field-label">Publish date</span><input class="input" type="datetime-local" wire:model="publishDate"><span class="help-text">{{ $live ? 'India time.' : 'Leave blank to publish now, or pick a later time to schedule. India time.' }}</span>@error('publishDate')<span class="field-error">{{ $message }}</span>@enderror</label>
                            <label style="display:flex;align-items:center;gap:8px;font-size:13px"><input type="checkbox" wire:model="private"> Private (only website staff can see it)</label>
                        @endif
                        @if($live && ! $canPublish)
                            <p class="help-text">This post is on the website. You need the "Publish blog posts" permission to change it.</p>
                        @else
                            <div class="blog-editor-actions" wire:loading.class="opacity-60" wire:target="save">
                                @if($live)
                                    <button type="button" class="ui-button button button-primary" wire:click="save('update')" wire:loading.attr="disabled" wire:target="save">Update post</button>
                                    <button type="button" class="ui-button button button-quiet" wire:click="save('draft')" wire:confirm="Switch to draft? The post will disappear from the website." wire:loading.attr="disabled" wire:target="save">Switch to draft</button>
                                @else
                                    @if($canPublish)<button type="button" class="ui-button button button-primary" wire:click="save('publish')" wire:confirm="Publish this post on {{ $siteHost }}?" wire:loading.attr="disabled" wire:target="save">Publish</button>
                                    @else<button type="button" class="ui-button button button-primary" wire:click="save('pending')" wire:loading.attr="disabled" wire:target="save">Send for review</button>@endif
                                    <button type="button" class="ui-button button button-quiet" wire:click="save('draft')" wire:loading.attr="disabled" wire:target="save">Save draft</button>
                                @endif
                            </div>
                            <span class="help-text" wire:loading wire:target="save">Saving to the website…</span>
                        @endif
                    </div>
                </section>
                <section class="panel" aria-label="Categories and tags">
                    <div class="panel-heading"><h2>Categories and tags</h2></div>
                    <div class="panel-content">
                        <label class="field"><span class="field-label">Categories</span><input class="input" wire:model="categories" maxlength="500" placeholder="Workplace Interiors"><span class="help-text">Separate with commas. New names are created on the website.</span>@error('categories')<span class="field-error">{{ $message }}</span>@enderror</label>
                        <label class="field"><span class="field-label">Tags</span><input class="input" wire:model="tags" maxlength="500" placeholder="facade, coordination">@error('tags')<span class="field-error">{{ $message }}</span>@enderror</label>
                    </div>
                </section>
                <section class="panel" aria-label="Featured image">
                    <div class="panel-heading"><h2>Featured image</h2></div>
                    <div class="panel-content">
                        <img class="blog-image-preview" x-show="/^https:\/\//i.test($wire.imageUrl)" x-cloak :src="/^https:\/\//i.test($wire.imageUrl) ? $wire.imageUrl : ''" alt="Featured image preview" referrerpolicy="no-referrer">
                        <label class="field"><span class="field-label">Image address</span><input class="input" type="url" wire:model="imageUrl" maxlength="2048" placeholder="https://"><span class="help-text">The website downloads a copy, so the address must be public.{{ $postId ? ' To remove the image, use WordPress.' : '' }}</span>@error('imageUrl')<span class="field-error">{{ $message }}</span>@enderror</label>
                    </div>
                </section>
            </div>
        </div>
    @endif
</div>
