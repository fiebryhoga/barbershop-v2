<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Booking;
use Illuminate\Support\Carbon;

class CancelUnpaidBookings extends Command
{
    /**
     * Nama dan signature dari perintah konsol.
     */
    protected $signature = 'app:cancel-unpaid-bookings';

    /**
     * Deskripsi dari perintah konsol.
     */
    protected $description = 'Membatalkan booking yang belum dibayar setelah 15 menit';

    /**
     * Jalankan logika perintah.
     */
    public function handle()
    {
        
        $timeLimit = Carbon::now()->subMinutes(15);

        
        $expiredBookings = Booking::where('booking_status', 'pending_payment')
                                  ->where('created_at', '<=', $timeLimit)
                                  ->get();

        if ($expiredBookings->isEmpty()) {
        $this->info('Tidak ada booking kedaluwarsa yang ditemukan.');
            return;
        }

        $this->info("Menemukan {$expiredBookings->count()} booking kedaluwarsa. Membatalkan...");

        
        foreach ($expiredBookings as $booking) {
            $booking->booking_status = 'cancelled';
            $booking->payment_status = 'expired'; 
            $booking->save();
            $this->line("Booking ID #{$booking->id} telah dibatalkan.");
        }

        $this->info('Proses pembatalan booking kedaluwarsa selesai.');
    }
}