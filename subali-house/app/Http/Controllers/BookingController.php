<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class BookingController extends Controller
{
    public function index()
    {
        $bookings = Booking::with(['tenant', 'room'])->latest()->paginate(10);
        return view('admin.bookings.index', compact('bookings'));
    }

    public function create(Request $request)
    {
        $rooms = Room::all()->sortBy(function ($room) {
            preg_match('/\d+/', $room->room_number, $match);
            return isset($match[0]) ? (int) $match[0] : 999;
        });

        $selectedRoom = $request->filled('room_id') ? Room::find($request->room_id) : null;

        return view('frontend.booking.create', compact('rooms', 'selectedRoom'));
    }

    public function store(Request $request)
    {
        $user = Auth::user();

        if (!$user) {
            return redirect()->route('login');
        }

        $validated = $request->validate([
            'room_id' => 'required|exists:rooms,id',
            'start_date' => 'required|date',
            'duration_months' => 'required|integer|min:1|max:12',
            'payment_method' => 'required|in:qris,dana,shopeepay,gopay',
        ]);

        $booking = null;
        $successData = [];

        DB::transaction(function () use ($validated, $user, &$booking, &$successData) {
            $room = Room::findOrFail($validated['room_id']);

            $roomStillOccupied = Booking::where('room_id', $room->id)
                ->whereIn('payment_status', ['paid', 'success', 'settlement'])
                ->whereDate('start_date', '<=', now())
                ->where(function ($query) {
                    $query->whereNull('end_date')
                        ->orWhereDate('end_date', '>=', now());
                })
                ->exists();

            if ($roomStillOccupied) {
                throw ValidationException::withMessages([
                    'room_id' => 'Kamar ini sudah ditempati. Silakan pilih kamar lain.',
                ]);
            }

            $tenant = Tenant::where('email', $user->email)->first();

            if (!$tenant) {
                $tenant = new Tenant();
                $tenant->name = $user->name;
                $tenant->email = $user->email;
                $tenant->phone = $user->phone ?? '-';
                $tenant->status = 'active';
                $tenant->save();
            } else {
                $tenant->name = $user->name;
                $tenant->email = $user->email;
                $tenant->phone = $tenant->phone ?: ($user->phone ?? '-');
                $tenant->status = 'active';
                $tenant->save();
            }

            $startDate = Carbon::parse($validated['start_date']);
            $endDate = $startDate->copy()->addMonthsNoOverflow((int) $validated['duration_months']);
            $price = $room->price ?? 500000;
            $totalAmount = $price * (int) $validated['duration_months'];

            $booking = new Booking();
            $booking->tenant_id = $tenant->id;
            $booking->room_id = $room->id;
            $booking->booking_date = now();
            $booking->start_date = $startDate;
            $booking->end_date = $endDate;
            $booking->duration_months = (int) $validated['duration_months'];
            $booking->total_amount = $totalAmount;
            $booking->payment_method = $validated['payment_method'];
            $booking->payment_status = 'paid';
            $booking->status = 'active';
            $booking->save();

            if (Schema::hasColumn('rooms', 'status')) {
                $room->status = 'occupied';
                $room->save();
            }

            $this->assignAccessCard($tenant, $room);

            if (class_exists(Payment::class)) {
    $payment = new Payment();
    $payment->booking_id = $booking->id;
    $payment->amount = $totalAmount;
    $payment->payment_method = $validated['payment_method'];
    $payment->payment_status = 'success';
    $payment->paid_at = now();
    $payment->save();
}

            $successData = [
                'booking_id' => $booking->id,
                'room_id' => $room->id,
                'room_number' => $room->room_number,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'duration_months' => (int) $validated['duration_months'],
                'total_amount' => $totalAmount,
                'access_card_number' => $tenant->access_card_number,
            ];
        });

        session([
            'last_success_booking_id' => $booking->id,
            'last_success_booking_data' => $successData,
        ]);

        return redirect()->route('booking.success', ['booking' => $booking->id]);
    }

    public function success(Booking $booking)
    {
        $booking->load(['room', 'tenant']);

        if (!Auth::check()) {
            return redirect()->route('login');
        }

        return view('frontend.booking.success', compact('booking'));
    }

    private function assignAccessCard(Tenant $tenant, ?Room $room = null): void
    {
        if (!Schema::hasColumn('tenants', 'access_card_number')) {
            return;
        }

        $roomNumber = $this->getRoomNumber($room) ?? 1;

        $tenant->access_card_number = $roomNumber;

        if (Schema::hasColumn('tenants', 'rfid_code')) {
            $tenant->rfid_code = $this->generateCardCode($roomNumber);
        }

        $tenant->status = 'active';
        $tenant->save();
    }

    private function getRoomNumber(?Room $room): ?int
    {
        if (!$room || empty($room->room_number)) {
            return null;
        }

        preg_match('/\d+/', $room->room_number, $match);

        return isset($match[0]) ? (int) $match[0] : null;
    }

    private function generateCardCode(int $cardNumber): string
    {
        if ($cardNumber === 1) {
            return '95 0D 02 07';
        }

        do {
            $code = strtoupper(
                str_pad(dechex(random_int(0, 255)), 2, '0', STR_PAD_LEFT) . ' ' .
                str_pad(dechex(random_int(0, 255)), 2, '0', STR_PAD_LEFT) . ' ' .
                str_pad(dechex(random_int(0, 255)), 2, '0', STR_PAD_LEFT) . ' ' .
                str_pad(dechex(random_int(0, 255)), 2, '0', STR_PAD_LEFT)
            );
        } while (Tenant::where('rfid_code', $code)->exists());

        return $code;
    }

    public function show(Booking $booking)
    {
        return view('admin.bookings.show', compact('booking'));
    }

    public function edit(Booking $booking)
    {
        return view('admin.bookings.edit', compact('booking'));
    }

    public function update(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,confirmed,cancelled',
        ]);

        $booking->update($validated);

        return redirect()->route('admin.bookings.index')
            ->with('success', 'Booking updated successfully');
    }

    public function destroy(Booking $booking)
    {
        $booking->room->update(['status' => 'available']);
        $booking->delete();

        return redirect()->route('admin.bookings.index')
            ->with('success', 'Booking deleted successfully');
    }

    public function approve(Booking $booking)
    {
        $booking->update(['payment_status' => 'paid']);
        $booking->room->update(['status' => 'occupied']);
        $booking->tenant->update(['status' => 'active']);

        $this->assignAccessCard($booking->tenant, $booking->room);

        return back()->with('success', 'Booking approved successfully');
    }

    public function reject(Booking $booking)
    {
        $booking->update(['payment_status' => 'cancelled']);
        $booking->room->update(['status' => 'available']);

        return back()->with('success', 'Booking rejected');
    }

    public function cancel(Booking $booking)
    {
        $booking->update(['payment_status' => 'cancelled']);
        $booking->room->update(['status' => 'available']);

        return back()->with('success', 'Booking cancelled');
    }

    public function myBookings()
    {
        return $this->userHistory();
    }

    public function userHistory()
    {
        $user = Auth::user();

        if (!$user) {
            return redirect()->route('login')->with('error', 'Silakan login terlebih dahulu');
        }

        $tenant = Tenant::where('email', $user->email)->first();

        $bookings = $tenant
            ? Booking::where('tenant_id', $tenant->id)->with('room')->latest()->paginate(10)
            : Booking::whereRaw('1 = 0')->with('room')->latest()->paginate(10);

        return view('frontend.booking.history', compact('bookings'));
    }

    public function bookingDetail(Booking $booking)
    {
        return $this->userShow($booking);
    }

    public function userShow(Booking $booking)
    {
        $tenant = Tenant::where('email', Auth::user()->email)->firstOrFail();

        if ($booking->tenant_id !== $tenant->id) {
            abort(403);
        }

        return view('frontend.booking.show', compact('booking'));
    }

    public function extendBooking(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'duration_months' => 'required|integer|min:1|max:12',
        ]);

        $tenant = Tenant::where('email', Auth::user()->email)->firstOrFail();

        if ($booking->tenant_id !== $tenant->id) {
            abort(403);
        }

        if (!in_array($booking->payment_status, ['paid', 'success', 'settlement'])) {
            return back()->with('error', 'Hanya booking yang sudah lunas yang bisa ditambah bulan.');
        }

        $durationMonths = (int) $validated['duration_months'];
        $room = $booking->room;
        $startDate = $booking->end_date && $booking->end_date->isFuture()
            ? $booking->end_date->copy()
            : now();

        $newBooking = Booking::create([
            'booking_date' => now(),
            'tenant_id' => $tenant->id,
            'room_id' => $booking->room_id,
            'start_date' => $startDate,
            'end_date' => $startDate->copy()->addMonths($durationMonths),
            'duration_months' => $durationMonths,
            'total_amount' => ($room->price ?? 500000) * $durationMonths,
            'payment_status' => 'pending',
        ]);

        return redirect()->route('payment.show', $newBooking)
            ->with('success', 'Silakan selesaikan pembayaran untuk menambah masa sewa.');
    }
}