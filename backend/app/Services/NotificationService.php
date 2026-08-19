<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Notification;
use App\Models\User;

class NotificationService
{
    public function create(User $user, string $type, string $title, string $message, array $data = []): Notification
    {
        return $user->inAppNotifications()->create([
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
            'is_read' => false,
        ]);
    }

    public function forEmployee(?Employee $employee, string $type, string $title, string $message, array $data = []): ?Notification
    {
        if (! $employee?->user) {
            return null;
        }

        return $this->create($employee->user, $type, $title, $message, $data);
    }
}
