<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditService
{
    private const IGNORED_FIELDS = [
        'created_at',
        'updated_at',
        'deleted_at',
        'password',
        'remember_token',
        'token_hash',
        'last_used_at',
        'clicks_count',
        'responses_count',
    ];

    private ?string $overrideAction = null;

    public function withAction(string $action, callable $callback): mixed
    {
        $previous = $this->overrideAction;
        $this->overrideAction = $action;

        try {
            return $callback();
        } finally {
            $this->overrideAction = $previous;
        }
    }

    public function recordCreated(Model $model): void
    {
        if (!$this->shouldLog()) {
            return;
        }

        $newValues = $this->filterAttributes($model->getAttributes());
        if ($newValues === []) {
            return;
        }

        $this->writeEntry(
            action: $this->overrideAction ?? 'created',
            model: $model,
            oldValues: null,
            newValues: $newValues
        );
    }

    public function recordUpdated(Model $model): void
    {
        if (!$this->shouldLog()) {
            return;
        }

        $changes = $this->filterAttributes($model->getChanges());
        if ($changes === []) {
            return;
        }

        $oldValues = [];
        $newValues = [];

        foreach ($changes as $field => $newValue) {
            $oldValue = $model->getOriginal($field);
            if ($oldValue === $newValue) {
                continue;
            }
            $oldValues[$field] = $this->normalizeValue($oldValue);
            $newValues[$field] = $this->normalizeValue($newValue);
        }

        if ($newValues === []) {
            return;
        }

        $this->writeEntry(
            action: $this->overrideAction ?? 'updated',
            model: $model,
            oldValues: $oldValues,
            newValues: $newValues
        );
    }

    public function recordDeleted(Model $model): void
    {
        if (!$this->shouldLog()) {
            return;
        }

        $oldValues = $this->filterAttributes($model->getOriginal());

        $this->writeEntry(
            action: $this->overrideAction ?? 'deleted',
            model: $model,
            oldValues: $oldValues !== [] ? $oldValues : null,
            newValues: null
        );
    }

    private function shouldLog(): bool
    {
        $user = Auth::user();

        return $user !== null && $user->isAdmin();
    }

    private function writeEntry(string $action, Model $model, ?array $oldValues, ?array $newValues): void
    {
        $request = request();

        AuditLog::query()->create([
            'user_id' => Auth::id(),
            'ip_address' => $request?->ip(),
            'action' => $action,
            'entity_type' => class_basename($model),
            'entity_id' => (int) $model->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'created_at' => now()->utc(),
        ]);
    }

    private function filterAttributes(array $attributes): array
    {
        $filtered = [];

        foreach ($attributes as $key => $value) {
            if (in_array($key, self::IGNORED_FIELDS, true)) {
                continue;
            }
            $filtered[$key] = $this->normalizeValue($value);
        }

        return $filtered;
    }

    private function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return $value;
    }
}
