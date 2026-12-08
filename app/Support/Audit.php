<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes the audit log: a database row (readable online with "audit:read")
 * plus a line in the `admin` log file. Never pass secrets in the context.
 */
class Audit
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function record(string $action, Model|string|null $subject = null, array $context = [], ?User $by = null): void
    {
        $request = request();
        $by ??= $request->user();

        $row = [
            'user_id' => $by?->id,
            'user_name' => $by?->name,
            'action' => mb_substr($action, 0, 100),
            'subject_type' => $subject instanceof Model ? class_basename($subject) : null,
            'subject_id' => $subject instanceof Model ? $subject->getKey() : null,
            'subject_label' => $this->label($subject),
            'context' => $context ?: null,
            'ip' => $request->ip(),
        ];

        Log::channel('admin')->info($action, array_filter([
            'type' => $row['subject_type'], 'id' => $row['subject_id'], 'subject' => $row['subject_label'],
        ]) + $context + ['by' => $by?->email, 'ip' => $row['ip']]);

        // The log must never break the action it records (e.g. before the table exists during an update).
        try {
            AuditLog::create($row);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function label(Model|string|null $subject): ?string
    {
        if (is_string($subject)) {
            return mb_substr($subject, 0, 255);
        }

        if (! $subject) {
            return null;
        }

        foreach (['number', 'name', 'email', 'label', 'subject', 'key'] as $attribute) {
            $value = $subject->getAttributes()[$attribute] ?? null;
            if (is_string($value) && $value !== '') {
                return mb_substr($value, 0, 255);
            }
        }

        return null;
    }
}
