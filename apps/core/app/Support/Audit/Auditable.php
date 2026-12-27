<?php

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Automatically records created, updated, and deleted audit log entries for a model.
 * Uses getRawOriginal() so encrypted attributes are never decrypted unnecessarily before redaction.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            /** @var array<string, mixed> $attributes */
            $attributes = method_exists($model, 'auditExclude')
                ? array_diff_key($model->getAttributes(), array_flip($model->auditExclude()))
                : $model->getAttributes();

            /** @var list<string> $extraRedact */
            $extraRedact = method_exists($model, 'auditRedact') ? $model->auditRedact() : [];

            app(AuditLogger::class)->record('created', $model, null, $attributes, null, $extraRedact);
        });

        static::updated(function (Model $model): void {
            $excluded = method_exists($model, 'auditExclude') ? $model->auditExclude() : [];
            $changes = array_diff_key($model->getChanges(), array_flip($excluded));

            if ($changes === []) {
                return;
            }

            $before = [];
            foreach (array_keys($changes) as $key) {
                $before[$key] = $model->getRawOriginal($key);
            }

            /** @var list<string> $extraRedact */
            $extraRedact = method_exists($model, 'auditRedact') ? $model->auditRedact() : [];

            app(AuditLogger::class)->record('updated', $model, $before, $changes, null, $extraRedact);
        });

        static::deleted(function (Model $model): void {
            $excluded = method_exists($model, 'auditExclude') ? $model->auditExclude() : [];
            /** @var array<string, mixed> $rawOriginal */
            $rawOriginal = $model->getRawOriginal();
            $before = array_diff_key($rawOriginal, array_flip($excluded));

            /** @var list<string> $extraRedact */
            $extraRedact = method_exists($model, 'auditRedact') ? $model->auditRedact() : [];

            app(AuditLogger::class)->record('deleted', $model, $before, null, null, $extraRedact);
        });
    }

    /**
     * @return list<string>
     */
    public function auditExclude(): array
    {
        return ['updated_at'];
    }

    /**
     * @return list<string>
     */
    public function auditRedact(): array
    {
        return [];
    }
}
