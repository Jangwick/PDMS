<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Support\AuditContext;
use Illuminate\Database\Eloquent\Model;

class AuditLogObserver
{
    public function created(Model $model): void
    {
        $this->log($model, 'created', null, $this->redact($model->getAttributes()));
    }

    public function updated(Model $model): void
    {
        $old = $model->getOriginal();
        $new = $model->getAttributes();

        // An archived_at transition is an archive/restore, not a plain edit;
        // the reason travels in new_values because archive_reason is a column.
        $action = 'updated';
        if (array_key_exists('archived_at', $model->getChanges())) {
            $action = $model->archived_at === null ? 'restored' : 'archived';
        }

        $this->log($model, $action, $this->redact($old), $this->redact($new));
    }

    public function deleted(Model $model): void
    {
        $this->log($model, 'deleted', $this->redact($model->getAttributes()), null);
    }

    private function log(Model $model, string $action, ?array $old, ?array $new): void
    {
        if ($model instanceof AuditLog) {
            return;
        }

        AuditLog::create([
            'user_id' => AuditContext::getUserId(),
            'action' => $action,
            'entity_type' => $model->getTable(),
            'entity_id' => $model->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => AuditContext::getIp(),
            'user_agent' => AuditContext::getUserAgent(),
            'status' => 'success',
            'method' => AuditContext::getMethod() ?? 'CLI',
            'description' => ucfirst($action).' '.class_basename($model).' #'.$model->getKey(),
            'metadata' => [
                'event' => 'eloquent',
            ],
        ]);
    }

    private function redact(array $data): array
    {
        $sensitive = ['password', 'password_confirmation', 'remember_token'];

        foreach ($sensitive as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '[REDACTED]';
            }
        }

        return $data;
    }
}
