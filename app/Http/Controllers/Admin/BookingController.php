<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\BookingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RescheduleBookingRequest;
use App\Http\Requests\Admin\StaffBookingRequest;
use App\Models\Appointment;
use App\Models\Court;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BookingController extends Controller
{
    public function __construct(protected BookingService $bookings)
    {
        // pass
    }

    public function index(Request $request): View
    {
        $filter = in_array($request->query('filter'), ['verify', 'upcoming', 'cancelled', 'all'], true)
            ? $request->query('filter')
            : 'upcoming';

        $query = Appointment::query()->with(['court', 'user']);

        match ($filter) {
            'verify' => $query->awaitingVerification(),
            'upcoming' => $query->notCancelled()->upcoming(),
            'cancelled' => $query->where('status', AppointmentStatus::Cancelled->value),
            default => null,
        };

        $bookings = $query
            ->orderBy('effective_datetime', in_array($filter, ['verify', 'upcoming'], true) ? 'asc' : 'desc')
            ->paginate(20)
            ->withQueryString();

        $verifyCount = Appointment::query()->awaitingVerification()->count();

        return view('admin.bookings.index', compact('bookings', 'filter', 'verifyCount'));
    }

    // Booking form for walk-ins and phone/Messenger bookings. The schedule can pre-fill court, date and hour.
    public function create(Request $request): View
    {
        return view('admin.bookings.create', [
            'courts' => Court::query()->active()->orderBy('id')->get(),
            'paymentMethods' => PaymentMethod::cases(),
            'selected' => $request->only(['court', 'date', 'hour']),
        ]);
    }

    public function store(StaffBookingRequest $request): RedirectResponse
    {
        $court = Court::query()->findOrFail($request->integer('court_id'));

        try {
            // One transaction, so a walk-in account is not left behind when the slot turns out to be taken.
            $booking = DB::transaction(fn () => $this->bookings->book(
                $court,
                $this->findOrCreateCustomer($request),
                $request->startsAt(),
                $request->integer('hours'),
                PaymentMethod::from($request->input('payment_method')),
                $request->input('notes'),
                asStaff: true,
                paymentStatus: $request->boolean('paid') ? PaymentStatus::Paid : PaymentStatus::Unpaid,
            ));
        } catch (BookingException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.bookings.index')
            ->with('success', __('Booking :code saved.', ['code' => $booking->reference_code]));
    }

    // Move a booking to another court or time. The price is recalculated.
    public function edit(Appointment $appointment): View
    {
        return view('admin.bookings.edit', [
            'booking' => $appointment->load(['court', 'user']),
            'courts' => Court::query()->active()->orderBy('id')->get(),
        ]);
    }

    public function update(RescheduleBookingRequest $request, Appointment $appointment): RedirectResponse
    {
        $court = Court::query()->findOrFail($request->integer('court_id'));

        try {
            $this->bookings->reschedule($appointment, $court, $request->startsAt(), $request->integer('hours'), $request->input('notes'));
        } catch (BookingException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.bookings.index')
            ->with('success', __('Booking :code moved.', ['code' => $appointment->reference_code]));
    }

    // The owner checked the GCash payment (or collected cash).
    public function confirm(Appointment $appointment): RedirectResponse
    {
        try {
            $this->bookings->confirmPayment($appointment);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Booking :code confirmed.', ['code' => $appointment->reference_code]));
    }

    public function cancel(Appointment $appointment): RedirectResponse
    {
        try {
            $this->bookings->cancel($appointment, byStaff: true);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Booking :code cancelled.', ['code' => $appointment->reference_code]));
    }

    /**
     * Customers are matched by mobile number. Someone new gets an account with a random
     * password; they can ask the owner for access later (see the register page message).
     */
    protected function findOrCreateCustomer(StaffBookingRequest $request): User
    {
        $customer = User::query()->firstOrNew(['mobile_number' => $request->input('customer_mobile')]);

        if (! $customer->exists) {
            $customer->fill([
                'first_name' => $request->input('customer_first_name'),
                'last_name' => $request->input('customer_last_name'),
                'password_hash' => Str::random(40),
            ])->save();
        }

        return $customer;
    }
}
