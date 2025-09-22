<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Midtrans\Config;
use Midtrans\Notification;
use Throwable;

class PaymentController extends Controller
{
    public function __construct() {
        Config::$serverKey = config('midtrans.server_key');
        Config::$isProduction = config('midtrans.is_production');
    }

    /**
     * Handler untuk webhook (Payment Notification URL) dari Midtrans.
     */
    public function handleCallback(Request $request) {
        Log::info('Webhook Diterima:', $request->all());

        try {
            $notification = new Notification();
            
            $status = $notification->transaction_status;
            $orderId = $notification->order_id;

            Log::info("Notifikasi untuk Order ID: $orderId, Status: $status");

            $booking = Booking::where('midtrans_order_id', $orderId)->first();

            if (!$booking) {
                Log::error('Booking TIDAK DITEMUKAN untuk order_id: ' . $orderId);
                return response()->json(['message' => 'Booking not found'], 404);
            }
            if ($booking->payment_status === 'paid') {
                Log::info('Booking sudah lunas sebelumnya. Tidak ada aksi.', ['order_id' => $orderId]);
                return response()->json(['message' => 'Booking has already been paid.']);
            }
            if ($status == 'settlement' || $status == 'capture') {
                $this->assignQueueNumber($booking);
            } elseif (in_array($status, ['deny', 'expire', 'cancel'])) {
                $booking->booking_status = 'cancelled';
                $booking->payment_status = $status === 'expire' ? 'expired' : 'failed';
                $booking->save();
            }
            
            Log::info('Notifikasi berhasil diproses.', ['order_id' => $orderId]);
            return response()->json(['message' => 'Payment status updated successfully.']);

        } catch (Throwable $e) {
            Log::error('Error saat proses webhook: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
            report($e);
            return response()->json(['message' => 'Error processing notification.'], 500);
        }
    }

    /**
     * Handler untuk halaman redirect (finish) setelah user selesai bayar.
     */
    public function paymentSuccess($bookingId) {
        $booking = Booking::findOrFail($bookingId);
        return redirect()->route('booking.show', $booking->id)
            ->with('success', 'Pembayaran sedang diproses! Status antrean Anda akan segera diperbarui.');
    }

    /**
     * Method terpusat untuk memberikan nomor antrean.
     */
    private function assignQueueNumber(Booking $booking) {
        if ($booking->payment_status === 'paid') {
            return;
        }

        try {
            DB::transaction(function () use ($booking) {
                $paidBookingsCount = Booking::where('booking_date', $booking->booking_date)
                                            ->where('payment_status', 'paid')
                                            ->lockForUpdate() 
                                            ->count();

                $nextSequence = $paidBookingsCount + 1;
                $booking->payment_status = 'paid';
                $booking->booking_status = 'active';
                $booking->arrival_status = 'waiting';
                $bookingDateFormatted = \Carbon\Carbon::parse($booking->booking_date)->format('dm');
                $prefix = 'BB-' . $bookingDateFormatted . '-';
                $booking->queue_number = $prefix . str_pad($nextSequence, 2, '0', STR_PAD_LEFT);
                $booking->sort_order = $nextSequence;
                $booking->save();

                Log::info('Berhasil memberikan nomor antrean.', ['booking_id' => $booking->id, 'queue' => $booking->queue_number]);

            }, 5); 
            
        } catch (\Throwable $e) {
            Log::error('GAGAL memberikan nomor antrean untuk booking ID: ' . $booking->id, [
                'message' => $e->getMessage(),
            ]);
            report($e);
        }
}
}