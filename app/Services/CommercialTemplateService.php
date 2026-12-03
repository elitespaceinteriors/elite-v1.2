<?php

namespace App\Services;

use App\Models\CommercialTemplate;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CommercialTemplateService
{
    public function list(User $actor): array
    {
        $this->assertAdmin($actor);
        return CommercialTemplate::query()->orderByDesc('is_default')->orderBy('name')->get()->all();
    }

    public function save(User $actor, array $data, ?CommercialTemplate $template = null): CommercialTemplate
    {
        $this->assertAdmin($actor);
        $validated = validator($data, [
            'name' => ['required', 'string', 'max:120', Rule::unique('commercial_templates', 'name')->ignore($template?->id)],
            'terms' => ['nullable', 'string', 'max:20000'],
            'inclusions' => ['nullable', 'string', 'max:20000'],
            'exclusions' => ['nullable', 'string', 'max:20000'],
            'is_default' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ])->validate();
        if ($validated['is_default'] && ! $validated['is_active']) throw ValidationException::withMessages(['is_default' => 'An inactive template cannot be the default.']);

        return DB::transaction(function () use ($actor, $validated, $template): CommercialTemplate {
            if ($validated['is_default']) CommercialTemplate::query()->where('id', '!=', $template?->id ?? 0)->update(['is_default' => false]);
            $record = $template ? CommercialTemplate::query()->lockForUpdate()->findOrFail($template->id) : new CommercialTemplate();
            $before = $template?->only(['name', 'terms', 'inclusions', 'exclusions', 'is_default', 'is_active']) ?? [];
            $record->fill($validated);
            if (! $template) $record->created_by = $actor->id;
            $record->updated_by = $actor->id;
            $record->save();
            if (class_exists(AuditLogger::class)) app(AuditLogger::class)->record($template ? 'commercial_template.updated' : 'commercial_template.created', $record, $before, $record->only(['name', 'terms', 'inclusions', 'exclusions', 'is_default', 'is_active']));
            return $record->refresh();
        });
    }

    public function setActive(User $actor, CommercialTemplate $template, bool $active): CommercialTemplate
    {
        $this->assertAdmin($actor);
        if (! $active && $template->is_default) throw ValidationException::withMessages(['template' => 'Choose another default template before deactivating this one.']);
        $before = $template->only(['is_active']);
        $template->is_active = $active;
        $template->updated_by = $actor->id;
        $template->save();
        if (class_exists(AuditLogger::class)) app(AuditLogger::class)->record('commercial_template.activation_changed', $template, $before, $template->only(['is_active']));
        return $template->refresh();
    }

    private function assertAdmin(User $actor): void
    {
        if (! $actor->hasPermission('administration.system.manage')) throw new AuthorizationException('You may not manage commercial templates.');
    }
}
