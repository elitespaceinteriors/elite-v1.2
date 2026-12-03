<div>
    <div class="page-header"><div><div class="eyebrow">Administration · Security</div><h1 class="page-title">Audit and activity</h1><p class="page-description">Append-only history of security, commercial and configuration changes. Sensitive fields are redacted before storage.</p></div></div>
    <section class="panel" style="margin-top:14px">
        <div class="panel-content" style="display:flex;gap:8px;flex-wrap:wrap;align-items:end">
            <label class="form-field"><span class="field-label">Search action or record</span><input class="form-control" type="search" wire:model.live.debounce.300ms="search" placeholder="Action, type or record ID"></label>
            <label class="form-field"><span class="field-label">Action</span><select class="form-control" wire:model.live="action"><option value="">All actions</option>@foreach($actions as $item)<option value="{{ $item }}">{{ $item }}</option>@endforeach</select></label>
            <label class="form-field"><span class="field-label">From</span><input class="form-control" type="date" wire:model.live="from"></label>
            <label class="form-field"><span class="field-label">To</span><input class="form-control" type="date" wire:model.live="to"></label>
        </div>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Record</th><th>Changes</th></tr></thead><tbody>
            @forelse($events as $event)
                <tr><td>{{ $event->created_at?->format('d M Y, H:i:s') }}</td><td>{{ $event->actor?->name ?? 'System / deleted account' }}</td><td><span class="mono">{{ $event->action }}</span></td><td>{{ $event->subject_type ? class_basename($event->subject_type).' · '.$event->subject_id : '—' }}</td><td><details><summary>View sanitized details</summary><div style="max-width:520px;white-space:pre-wrap;overflow-wrap:anywhere"><strong>Before</strong> {{ json_encode($event->before_values ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}<br><strong>After</strong> {{ json_encode($event->after_values ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}<br><strong>Metadata</strong> {{ json_encode($event->metadata ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</div></details></td></tr>
            @empty<tr><td colspan="5"><div class="empty-state">No audit events match these filters.</div></td></tr>@endforelse
        </tbody></table></div>
        <div class="panel-content">{{ $events->links() }}</div>
    </section>
</div>
