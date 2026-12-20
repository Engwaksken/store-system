<?php

namespace App\Console\Commands;

use App\Models\Equipment;
use App\Models\User;
use App\Services\WorkflowNotifier;
use Illuminate\Console\Command;

/** Daily: equipment past its return date. The holder (if a user) and the home store's storekeepers are reminded. */
class EquipmentOverdueCommand extends Command
{
    protected $signature = 'cms:equipment-overdue';

    protected $description = 'Remind holders and storekeepers about equipment past its return date';

    public function handle(WorkflowNotifier $n): int
    {
        $overdue = Equipment::with('homeStore.users', 'project', 'holder')->where('status', 'checked_out')
            ->whereDate('due_on', '<', today())->orderBy('due_on')->get();
        foreach ($overdue as $e) {
            $days = (int) $e->due_on->diffInDays(today());
            $who = $e->holderLabel() ?? 'unknown';
            $body = "{$e->name} ({$e->asset_no}) was due back at {$e->homeStore->code} on {$e->due_on->format('d M Y')} ({$days} day(s) ago). "
                ."Project {$e->project?->code}, held by {$who}.";
            if ($e->holder_id) {
                $n->send(User::whereKey($e->holder_id)->get(), "Please return {$e->asset_no}", $body, route('equipment.show', $e), 'Open equipment', 'bad');
            }
            $n->send($e->homeStore->users->where('id', '!=', $e->holder_id)->values(), "Equipment overdue: {$e->asset_no}", $body, route('equipment.show', $e), 'Open equipment', 'bad');
        }
        $this->info($overdue->count().' overdue item(s) reminded.');

        return self::SUCCESS;
    }
}
