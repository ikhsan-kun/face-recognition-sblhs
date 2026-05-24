<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Room;
use App\Models\Tenant;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\MidtransService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    protected MidtransService $midtransService;

    public function __construct(MidtransService $midtransService)
    {
        $this->midtransService = $midtransService;
    }

    /**
     * Display payment page
     */
    public function show(Booking $booking)
    {
        $booking->load(['tenant', 'room']);
        
        // Check if user owns this booking
        if (Auth::check()) {
            $tenant = Tenant::where('email', Auth::user()->email)->first();
            if ($tenant && $booking->tenant_id !== $tenant->id) {
                abort(403, 'Unauthorized access to payment.');
            }
        }

        $midtransClientKey = $this->midtransService->getClientKey();
        $eWallets = $this->midtransService->getAvailableEWallets();

        return view('frontend.payment.index', compact(
            'booking',
            'midtransClientKey',
            'eWallets'
        ));
    }

    /**
     * Get Snap Token
     */
    public function getSnapToken(Request $request, Booking $booking)
    {
        try {
            $result = $this->midtransService->createSnapToken($booking);
            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error creating Snap token: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Payment callback (redirect from Midtrans)
     */
    public function callback(Request $request)
    {
        $orderId = $request->get('order_id');
        
        if (!$orderId) {
            return redirect()->route('home')
                ->with('error', 'Invalid payment callback.');
        }

        $booking = Booking::where('midtrans_order_id', $orderId)->first();

        if (!$booking) {
            return redirect()->route('home')
                ->with('error', 'Booking not found.');
        }

        // Check transaction status
        $result = $this->midtransService->getTransactionStatus($orderId);

        if ($result['success']) {
            $status = $result['status'];
            
            switch ($status) {
                case 'settlement':
                case 'capture':
                    return redirect()->route('booking.success', $booking)
                        ->with('success', 'Pembayaran berhasil! Selamat, Anda resmi menjadi penghuni Subali House.');
                    
                case 'pending':
                    return redirect()->route('payment.show', $booking)
                        ->with('info', 'Pembayaran masih pending. Silakan selesaikan pembayaran.');
                    
                case 'expire':
                    $booking->update(['payment_status' => Booking::PAYMENT_EXPIRED]);
                    return redirect()->route('payment.show', $booking)
                        ->with('error', 'Pembayaran expired. Silakan lakukan pemesanan ulang.');
                    
                case 'cancel':
                case 'deny':
                    $booking->update(['payment_status' => Booking::PAYMENT_CANCELLED]);
                    return redirect()->route('payment.show', $booking)
                        ->with('error', 'Pembayaran dibatalkan.');
                    
                default:
                    return redirect()->route('payment.show', $booking);
            }
        }

        return redirect()->route('payment.show', $booking)
            ->with('error', 'Gagal memverifikasi pembayaran.');
    }

    /**
     * Payment notification (webhook from Midtrans)
     */
    public function notification(Request $request)
    {
        $notification = $request->all();
        
        if (empty($notification)) {
            return response()->json(['success' => false], 400);
        }

        $result = $this->midtransService->processNotification($notification);
        return response()->json($result);
    }

    /**
     * Manual payment confirmation
     */
    public function confirmation(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'payment_method' => 'required|string',
            'transaction_id' => 'required|string',
            'amount' => 'required|numeric',
        ]);

        try {
            DB::beginTransaction();

            // Verify amount matches
            if ($validated['amount'] != $booking->total_amount) {
                return redirect()->back()
                    ->with('error', 'Jumlah pembayaran tidak sesuai.');
            }

            // Create payment record
            Payment::create([
                'booking_id' => $booking->id,
                'amount' => $validated['amount'],
                'payment_method' => $validated['payment_method'],
                'payment_status' => Payment::STATUS_SUCCESS,
                'transaction_id' => $validated['transaction_id'],
                'paid_at' => now(),
            ]);

            // Update booking status
            $booking->update([
                'payment_status' => Booking::PAYMENT_PAID,
                'payment_date' => now(),
            ]);

            // Update room status
            $booking->room->update(['status' => Room::STATUS_OCCUPIED]);

            // Update tenant status
            $booking->tenant->update(['status' => Tenant::STATUS_ACTIVE]);

            DB::commit();

            return redirect()->route('booking.success', $booking)
                ->with('success', 'Konfirmasi pembayaran berhasil! Selamat, Anda resmi menjadi penghuni Subali House.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    // ==================== ADMIN METHODS ====================

    /**
     * Display all payments (Admin)
     */
    public function index(Request $request)
    {
        $query = Payment::with(['booking.tenant', 'booking.room']);

        // Filter by status
        if ($request->has('payment_status')) {
            $query->where('payment_status', $request->payment_status);
        }

        // Filter by date range
        if ($request->has('date_from')) {
            $query->whereDate('paid_at', '>=', $request->date_from);
        }
        if ($request->has('date_to')) {
            $query->whereDate('paid_at', '<=', $request->date_to);
        }

        $payments = $query->orderBy('created_at', 'desc')->paginate(15);

        return view('admin.payments.index', compact('payments'));
    }

    /**
     * Display payment detail (Admin)
     */
    public function showPayment(Payment $payment)
    {
        $payment->load(['booking.tenant', 'booking.room']);
        return view('admin.payments.show', compact('payment'));
    }

    /**
     * Confirm payment manually (Admin)
     */
    public function confirm(Payment $payment)
    {
        try {
            DB::beginTransaction();

            $payment->update([
                'payment_status' => Payment::STATUS_SUCCESS,
                'paid_at' => now(),
            ]);

            // Update booking
            $booking = $payment->booking;
            $booking->update([
                'payment_status' => Booking::PAYMENT_PAID,
                'payment_date' => now(),
            ]);

            // Update room
            $booking->room->update(['status' => Room::STATUS_OCCUPIED]);

            // Update tenant
            $booking->tenant->update(['status' => Tenant::STATUS_ACTIVE]);

            DB::commit();

            return redirect()->back()
                ->with('success', 'Pembayaran berhasil dikonfirmasi.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    /**
     * Reject payment (Admin)
     */
    public function reject(Payment $payment)
    {
        try {
            DB::beginTransaction();

            $payment->update([
                'payment_status' => Payment::STATUS_FAILED,
            ]);

            // Update booking
            $booking = $payment->booking;
            $booking->update([
                'payment_status' => Booking::PAYMENT_PENDING,
            ]);

            DB::commit();

            return redirect()->back()
                ->with('success', 'Pembayaran berhasil ditolak.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }

    /**
 * Process payment
 */
public function process(Request $request, Booking $booking)
{
    // Simulate payment success
    $booking->update([
        'payment_status' => 'paid',
        'payment_date' => Carbon::now(),
    ]);
    
    // Update room status
    $booking->room->update(['status' => 'occupied']);
    
    // Redirect ke halaman success
    return redirect()->route('user.bookings')->with('success', 'Pembayaran berhasil! Kamar telah aktif.');
}
}