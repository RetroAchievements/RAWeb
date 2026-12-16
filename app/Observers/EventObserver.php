<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Event;

class EventObserver
{
    public function saved(Event $raEvent): void
    {
        if ($raEvent->wasChanged('active_until')) {
            $raEvent->achievements()->where(function ($query) use ($raEvent) {
                $query->whereNull('active_until');

                $oldDate = $raEvent->getOriginal('active_until');
                if ($oldDate != null) {
                    $query->orWhere('active_until', '>=', $oldDate);
                }
            })
            ->update(['active_until' => $raEvent->active_until]);
        }

        if ($raEvent->wasChanged('active_from')) {
            $raEvent->achievements()->where(function ($query) use ($raEvent) {
                $query->whereNull('active_from');

                $oldDate = $raEvent->getOriginal('active_from');
                if ($oldDate != null) {
                    $query->orWhere('active_from', '<=', $oldDate);
                }
            })
            ->update(['active_from' => $raEvent->active_from]);
        }
    }
}
