<?php

namespace App\Observers;

use App\Services\AuditService;
use Illuminate\Database\Eloquent\Model;

class AuditableObserver
{
    public function __construct(
        private readonly AuditService $auditService
    ) {}

    public function created(Model $model): void
    {
        $this->auditService->recordCreated($model);
    }

    public function updated(Model $model): void
    {
        $this->auditService->recordUpdated($model);
    }

    public function deleted(Model $model): void
    {
        $this->auditService->recordDeleted($model);
    }
}
