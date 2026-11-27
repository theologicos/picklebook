<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OpenPlayEntryStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Court;
use App\Models\OpenPlayEntry;
use App\Models\OpenPlaySession;
use App\Support\Business;
use Carbon\CarbonInterface;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Business $business): View
    {
        $today = today();
        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $today->copy()->endOfMonth();

        $bookedToday = Appointment::query()->notCancelled()->onDate($today);
        $hoursBooked = (int) (clone $bookedToday)->sum('duration_hours');
        $hoursAvailable = Court::query()->active()->count() * count($business->bookableHours());

        // Open play also keeps a court busy for its whole time slot.
        $openPlayHours = (int) OpenPlaySession::query()
            ->notCancelled()
            ->where('starts_at', '>=', $today->copy()->startOfDay())
            ->where('starts_at', '<', $today->copy()->addDay()->startOfDay())
            ->get()
            ->sum(fn (OpenPlaySession $session) => (int) $session->starts_at->diffInHours($session->ends_at));

        $stats = [
            'bookings_today' => (clone $bookedToday)->count(),
            'hours_today' => $hoursBooked,
            'open_play_hours_today' => $openPlayHours,
            'utilization' => $hoursAvailable > 0 ? (int) round(($hoursBooked + $openPlayHours) / $hoursAvailable * 100) : 0,
            'revenue_today' => (int) Appointment::query()->collected()->onDate($today)->sum('total_amount')
                + $this->openPlayCollected($today->copy()->startOfDay(), $today->copy()->endOfDay()),
            'revenue_month' => (int) Appointment::query()->collected()
                ->whereBetween('effective_datetime', [$monthStart, $monthEnd])
                ->sum('total_amount')
                + $this->openPlayCollected($monthStart, $monthEnd),
            'to_verify' => Appointment::query()->awaitingVerification()->count(),
        ];

        return view('admin.dashboard', compact('stats'));
    }

    // Open play fees actually received for sessions in this period (players who left keep their row for refunds, so skip them).
    protected function openPlayCollected(CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) OpenPlayEntry::query()
            ->where('payment_status', PaymentStatus::Paid->value)
            ->where('status', '!=', OpenPlayEntryStatus::Left->value)
            ->whereHas('session', fn ($q) => $q->notCancelled()->whereBetween('starts_at', [$from, $to]))
            ->sum('amount');
    }
}
