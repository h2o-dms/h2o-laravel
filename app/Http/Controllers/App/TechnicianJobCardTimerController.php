<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\JobCards\TechnicianJobCardAccess;
use App\JobCards\TechnicianTimerManager;
use App\Models\User;
use App\Notifications\UserNotificationPublisher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class TechnicianJobCardTimerController extends Controller
{
    public function __invoke(
        Request $request,
        int $jobCard,
        TechnicianJobCardAccess $access,
        TechnicianTimerManager $timers,
        UserNotificationPublisher $notifications,
    ): RedirectResponse {
        $technician = $request->user();
        abort_unless($technician?->operationalRole() === 'technician', 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['start', 'pause', 'complete'])],
        ]);
        $jobCard = $access->find($technician, $jobCard);
        $timers->update($jobCard, $technician, $data['action']);

        if ($data['action'] === 'complete') {
            $jobCard->jobCardLogs()->create([
                'user' => $technician->name,
                'event' => 'Technician completed work',
                'date' => now('UTC'),
                'new_data' => json_encode(['technician_id' => $technician->getKey()], JSON_THROW_ON_ERROR),
                'updated_data' => '{}',
                'dealer_id' => $technician->dealer_id,
            ]);
            User::query()
                ->where('dealer_id', $technician->dealer_id)
                ->where('status', 'active')
                ->whereKeyNot($technician->getKey())
                ->get()
                ->filter(fn (User $user): bool => $user->hasOperationalPermission([
                    'service advisor',
                    'service manager',
                ]))
                ->each(fn (User $user) => $notifications->publish(
                    $user,
                    'job_card_technician_completed',
                    "Technician work completed on job #{$jobCard->number}",
                    trim("{$technician->name}: {$jobCard->registration} {$jobCard->vehicle_make} {$jobCard->vehicle_model}"),
                    route('app.job-cards.show', $jobCard),
                    [
                        'job_card_id' => (int) $jobCard->getKey(),
                        'technician_id' => (int) $technician->getKey(),
                    ],
                ));

            return redirect()->route('app.technician.job-cards.index')
                ->with('status', "Job card #{$jobCard->number} marked complete for you.");
        }

        return back()->with('status', $data['action'] === 'start' ? 'Timer started.' : 'Timer paused.');
    }
}
