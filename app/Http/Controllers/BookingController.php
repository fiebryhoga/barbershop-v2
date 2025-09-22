<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Service;
use App\Models\DefaultOperatingHour;
use App\Models\SpecialOperatingHour;
use App\Models\RefundRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon; 
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Midtrans\Snap;
use Midtrans\Config;


class BookingController extends Controller
{
    protected static function getShopHoursForDate(Carbon $date): object
    {
        $date = $date->setTimezone(config('app.timezone'));
        $defaultHours = DefaultOperatingHour::where('day_of_week', $date->dayOfWeek)->first();
        if ($defaultHours) {
            return (object) [
                'is_closed' => $defaultHours->is_closed,
                'open_time' => $defaultHours->open_time ? Carbon::parse($date->toDateString() . ' ' . $defaultHours->open_time->format('H:i:s'), config('app.timezone')) : null,
                'close_time' => $defaultHours->close_time ? Carbon::parse($date->toDateString() . ' ' . $defaultHours->close_time->format('H:i:s'), config('app.timezone')) : null,
            ];
        }
        return (object) [
            'is_closed' => true,
            'open_time' => null,
            'close_time' => null,
        ];
    }

    /**
     * API endpoint untuk mendapatkan jam operasional toko
     */
    public function getShopHours(Request $request)
    {
        $date = Carbon::parse($request->date, config('app.timezone'));
        $shopHours = self::getShopHoursForDate($date);
        return response()->json([
            'is_closed' => $shopHours->is_closed,
            'open_time' => $shopHours->open_time ? $shopHours->open_time->format('H:i') : null,
            'close_time' => $shopHours->close_time ? $shopHours->close_time->format('H:i') : null,
        ]);
    }

    /**
     * Tampilkan form booking baru.
     */
    public function create(): \Illuminate\View\View | \Illuminate\Http\RedirectResponse {
        $services = Service::all(['id', 'name', 'price', 'duration_minutes']);
        $loggedInUser = Auth::user();

        if ($loggedInUser) {
            $ongoingBooking = Booking::where('user_id', $loggedInUser->id)
                                            ->whereIn('booking_status', ['active', 'pending_payment'])
                                            ->first();
            if ($ongoingBooking) {
                
                if ($ongoingBooking->booking_status === 'active') {
                    return redirect()->route('booking.show', $ongoingBooking->id)
                        ->with('error', 'Anda sudah memiliki booking aktif. Mohon selesaikan booking sebelumnya.');
                }
                if ($ongoingBooking->booking_status === 'pending_payment') {
                    return redirect()->route('booking.history')
                        ->with('info', 'Anda memiliki tagihan yang belum dibayar. Silakan lanjutkan pembayaran dari riwayat booking Anda.');
                }
            }
        }
        return view('booking.create', [
            'services' => $services,
            'minBookingDate' => Carbon::today(config('app.timezone'))->format('Y-m-d'),
            'loggedInUser' => $loggedInUser,
        ]);
    }

    /**
     * Simpan booking baru ke database.
     */
    public function store(Request $request): \Illuminate\View\View | \Illuminate\Http\RedirectResponse {
        $user = Auth::user();
        if ($user) {
            $ongoingBooking = Booking::where('user_id', $user->id)
                ->whereIn('booking_status', ['active', 'pending_payment'])
                ->exists();  
            if ($ongoingBooking) {
                return back()->with('error', 'Anda sudah memiliki booking aktif atau tagihan yang belum dibayar.');
            }
        }
                   
        $customerNameRules = ['string', 'max:255'];
        if (!$user) {
            $customerNameRules[] = 'required';
            $customerNameRules[] = function ($attribute, $value, \Closure $fail) {
                $existingWalkin = Booking::where('customer_name', $value)
                                                ->where('booking_type', 'walk-in')
                                                ->whereIn('booking_status', ['active', 'pending_payment']) 
                                                ->exists();
                if ($existingWalkin) {
                    $fail('Pelanggan walk-in dengan nama ini sudah memiliki booking yang sedang berjalan.');
                }
            };
        } else {
            $customerNameRules[] = 'nullable';
        }
        $rules = [
            'selectedServices' => ['required', 'array', 'min:1'],
            'selectedServices.*' => ['exists:services,id'],
            'booking_date' => ['required', 'date', 'after_or_equal:today'],
            'booking_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:500'],
            'customer_name' => $customerNameRules,
            'customer_phone' => ['nullable', 'string', 'max:255'],
        ];

        $request->validate($rules + [
            'booking_date' => [
                'required', 'date', 'after_or_equal:today',
                function ($attribute, $value, $fail) {
                    $date = Carbon::parse($value, config('app.timezone'));
                    $shopHours = self::getShopHoursForDate($date);
                    if ($shopHours->is_closed) {
                        $fail('Barbershop tutup pada tanggal ini.');
                    }
                },
            ],

            'booking_time' => [
                'nullable', 'date_format:H:i',
                function ($attribute, $value, \Closure $fail) use ($request) {
                if (!$value) return;
                    $selectedDate = Carbon::parse($request->booking_date, config('app.timezone'));
                    $inputTime = $value ? Carbon::parse($value) : null;
                    $dateTimeInput = $inputTime ? $selectedDate->copy()->setTime($inputTime->hour, $inputTime->minute, $inputTime->second) : null;
                    $shopHours = self::getShopHoursForDate($selectedDate);

                    if ($shopHours->is_closed) {
                        $fail('Barbershop tutup pada tanggal ini.');
                        return;
                    }
                    if ($dateTimeInput) {
                        if ($shopHours->open_time && $shopHours->close_time) {
                            if (!$dateTimeInput->between($shopHours->open_time, $shopHours->close_time, true)) {
                                $fail("Jam booking harus antara {$shopHours->open_time->format('H:i')} dan {$shopHours->close_time->format('H:i')}.");
                            }
                        } else {
                            $fail('Jam operasional tidak ditemukan untuk tanggal ini. Mohon atur di pengaturan Jadwal Default.');
                        }

                        if ($selectedDate->isToday() && $dateTimeInput->lt(Carbon::now(config('app.timezone')))) {
                            $fail('Jam booking tidak bisa di masa lalu.');
                        }
                    }
                    if ($dateTimeInput) {
                        $existingBookingAtSameTime = Booking::where('booking_date', $selectedDate->toDateString())
                                                    ->whereTime('booking_time', $dateTimeInput->toTimeString())
                                                    ->whereIn('booking_status', ['active', 'pending_payment']) 
                                                    ->exists();
                if ($existingBookingAtSameTime) {
                    $fail('Sudah ada booking atau tagihan untuk jam ini. Mohon pilih waktu lain.');
                }
                    }
                },
            ],
        ]);
            $services = Service::find($request->selectedServices);
            $totalPrice = $services->sum('price');
            $totalDurationMinutes = $services->sum('duration_minutes');

            $bookingData = [
                'booking_type' => $user ? 'online' : 'walk-in',
                'user_id' => $user ? $user->id : null,
                'customer_name' => $user ? $user->name : $request->customer_name,
                'customer_phone' => $user ? (Auth::user()->phone ?? null) : $request->customer_phone,
                'booking_date' => $request->booking_date,
                'booking_time' => $request->booking_time ? Carbon::parse($request->booking_time)->format('H:i:s') : null,
                'total_price' => $totalPrice,
                'total_duration_minutes' => $totalDurationMinutes,
                'notes' => $request->notes,
                
                'booking_status' => 'pending_payment', 
                'payment_status' => 'pending',        
                'arrival_status' => 'pending',        
            ];
            $booking = null;
            DB::transaction(function () use ($bookingData, $request, &$booking) {
            $booking = Booking::create($bookingData);
            $booking->services()->attach($request->selectedServices);
        });

        $orderId = 'ORDER-' . $booking->id . '-' . now()->timestamp;
        $booking->midtrans_order_id = $orderId; 
        $booking->save();

        \Midtrans\Config::$serverKey = config('midtrans.server_key');
        \Midtrans\Config::$isProduction = config('midtrans.is_production');
        \Midtrans\Config::$isSanitized = true;
        \Midtrans\Config::$is3ds = true;

        $snapPayload = [
            'transaction_details' => [
            'order_id' => $orderId, 
            'gross_amount' => (int) $booking->total_price,
        ],
            'customer_details' => [
                'first_name' => $booking->customer_name,
                'phone' => $booking->customer_phone,
            ],
            'callbacks' => [
                'finish' => route('payment.success', $booking->id),
            ],
        ];

        $snapToken = Snap::getSnapToken($snapPayload);
        $booking->snap_token = $snapToken;
        $booking->save();

        return view('booking.payment', [
            'snapToken' => $snapToken,
            'booking' => $booking,
        ]);  
    }

    

    /**
     * Tampilkan detail booking (untuk pelanggan).
     */
    public function show(Booking $booking): \Illuminate\View\View {
        if (Auth::user() && Auth::user()->id !== $booking->user_id && Auth::user()->role !== 'admin') {
            abort(403, 'Unauthorized action.');
        }

        $booking->load('services');
        $queuePosition = '-';
        $estimatedWaitTime = 'Tidak tersedia'; 

        if ($booking->booking_status === 'active' && $booking->payment_status === 'paid'){
            Booking::recalculateQueueNumbersAndSortOrder($booking->booking_date->toDateString());
            $booking->refresh(); 
            $queuePosition = $booking->sort_order ?? '-';

            if ($booking->booking_time) {
                $scheduledTime = Carbon::parse($booking->booking_date->toDateString() . ' ' . $booking->booking_time->format('H:i:s'), config('app.timezone'));
                $now = Carbon::now(config('app.timezone'));

                if ($scheduledTime->greaterThan($now)) {
                    $diffInMinutes = $now->diffInMinutes($scheduledTime);
                    $hours = floor($diffInMinutes / 60);
                    $minutes = $diffInMinutes % 60;
                    $estimatedWaitTime = '';
                    if ($hours > 0) {
                        $estimatedWaitTime .= $hours . ' jam ';
                    }
                    $estimatedWaitTime .= $minutes . ' menit lagi';
                } else {
                    $estimatedWaitTime = 'Sekarang atau sudah lewat'; 
                }
            } else {
                
                $estimatedWaitTime = 'Tidak tersedia untuk walk-in';
            }  
        }

        return view('booking.show', [
            'booking' => $booking,
            'queuePosition' => $queuePosition,
            'estimatedWaitTime' => $estimatedWaitTime,
        ]);
    }

    /**
     * Tampilkan form edit booking.
     */
    public function edit(Booking $booking): \Illuminate\View\View | \Illuminate\Http\RedirectResponse {
        if (Auth::user() && Auth::user()->id !== $booking->user_id && Auth::user()->role !== 'admin') {
            abort(403, 'Anda tidak diizinkan mengedit booking ini.');
        }
        if ($booking->booking_status !== 'active') {
            return redirect()->route('booking.show', $booking->id)->with('error', 'Booking ini tidak dapat diedit karena statusnya tidak aktif.');
        }

        $services = Service::all(['id', 'name', 'price', 'duration_minutes']);
        
        return view('booking.edit', [
            'booking' => $booking->load('services'), 
            'services' => $services,
            'minBookingDate' => Carbon::today(config('app.timezone'))->format('Y-m-d'),
        ]);
    }

    /**
     * Update booking yang ada.
     */
    public function update(Request $request, Booking $booking): \Illuminate\Http\RedirectResponse {
        if (Auth::user() && Auth::user()->id !== $booking->user_id && Auth::user()->role !== 'admin') {
            abort(403, 'Anda tidak diizinkan memperbarui booking ini.');
        }
        if ($booking->booking_status !== 'active') {
            return redirect()->route('booking.show', $booking->id)->with('error', 'Booking ini tidak dapat diupdate karena statusnya tidak aktif.');
        }

        $rules = [
            'selectedServices' => ['required', 'array', 'min:1'],
            'selectedServices.*' => ['exists:services,id'],
            'booking_date' => ['required', 'date', 'after_or_equal:today'],
            'booking_time' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        $request->validate($rules + [
            'booking_date' => [
                'required', 'date', 'after_or_equal:today',
                function ($attribute, $value, \Closure $fail) {
                    $date = Carbon::parse($value, config('app.timezone'));
                    $shopHours = self::getShopHoursForDate($date);
                    if ($shopHours->is_closed) {
                        $fail('Barbershop tutup pada tanggal ini.');
                    }
                },
            ],
            'booking_time' => [
                'nullable', 'date_format:H:i',
                function ($attribute, $value, \Closure $fail) use ($request, $booking) {
                    $selectedDate = Carbon::parse($request->booking_date, config('app.timezone'));
                    $inputTime = $value ? Carbon::parse($value) : null;
                    $dateTimeInput = $inputTime ? $selectedDate->copy()->setTime($inputTime->hour, $inputTime->minute, $inputTime->second) : null;
                    $shopHours = self::getShopHoursForDate($selectedDate);

                    if ($shopHours->is_closed) {
                        $fail('Barbershop tutup pada tanggal ini.');
                        return;
                    }
                    if ($dateTimeInput) {
                        if ($shopHours->open_time && $shopHours->close_time) {
                            if (!$dateTimeInput->between($shopHours->open_time, $shopHours->close_time, true)) {
                                            $fail("Jam booking harus antara {$shopHours->open_time->format('H:i')} dan {$shopHours->close_time->format('H:i')}.");
                                }
                        } else {
                            $fail('Jam operasional tidak ditemukan untuk tanggal ini. Mohon atur di pengaturan Jadwal Default.');
                        }
                        if ($selectedDate->isToday() && $dateTimeInput->lt(Carbon::now(config('app.timezone')))) {
                            $fail('Jam booking tidak bisa di masa lalu.');
                        }
                    }
                    if ($dateTimeInput) {
                        $existingBookingAtSameTime = Booking::where('booking_date', $selectedDate->toDateString())
                                                            ->whereTime('booking_time', $dateTimeInput->toTimeString())
                                                            ->where('booking_status', 'active')
                                                            ->where('id', '!=', $booking->id)
                                                            ->exists();
                        if ($existingBookingAtSameTime) {
                            $fail('Sudah ada booking aktif pada tanggal dan jam ini. Mohon pilih waktu lain.');
                        }
                    }
                },
            ],
        ]);

        $services = Service::find($request->selectedServices);
        $totalPrice = $services->sum('price');
        $totalDurationMinutes = $services->sum('duration_minutes');
        $bookingData = [
            'booking_date' => $request->booking_date,
            'booking_time' => $request->booking_time ? Carbon::parse($request->booking_time)->format('H:i:s') : null,
            'total_price' => $totalPrice,
            'total_duration_minutes' => $totalDurationMinutes,
            'notes' => $request->notes,
        ];
        
        DB::transaction(function () use ($booking, $bookingData, $request) {
            $booking->update($bookingData);
            $booking->services()->sync($request->selectedServices);
            Booking::recalculateQueueNumbersAndSortOrder($booking->booking_date->toDateString());
        });

        return redirect()->route('booking.show', $booking->id)->with('success', 'Booking berhasil diperbarui!');
    }

    /**
     * Batalkan booking pelanggan.
     */
        public function destroy(Booking $booking): \Illuminate\Http\RedirectResponse{
            if (Auth::user()->id !== $booking->user_id && Auth::user()->role !== 'admin') {
                abort(403, 'Anda tidak diizinkan membatalkan booking ini.');
            }
            if ($booking->booking_status !== 'pending_payment') {
                return redirect()->route('booking.history')
                    ->with('error', 'Booking yang sudah aktif tidak bisa dibatalkan langsung, silakan ajukan refund.');
            }

            $booking->update([
                'booking_status' => 'cancelled',
                'payment_status' => 'cancelled', 
                'arrival_status' => 'cancelled',
            ]);

            return redirect()->route('booking.history')->with('success', 'Tagihan booking Anda berhasil dibatalkan.');
        }

    /**
     * Tampilkan riwayat booking pelanggan.
     */
    public function history(): \Illuminate\View\View {
        $user = Auth::user();
        
        if (!$user) {
            return redirect()->route('login');
        }

        $bookings = Booking::where('user_id', $user->id)
                           ->orderBy('booking_date', 'desc')
                           ->orderBy('created_at', 'desc')
                           ->with('services')
                           ->get();

        return view('booking.history', [
            'bookings' => $bookings,
        ]);
    }

    public function paymentSuccess(Booking $booking) {
    
        $booking->payment_status = 'paid';
        $booking->save();
        Booking::recalculateQueueNumbersAndSortOrder($booking->booking_date->toDateString());
        $booking->refresh();
        if (!$booking->queue_number) {
            $lastQueueNumber = Booking::where('booking_date', $booking->booking_date)
                                        ->where('booking_status', 'active')
                                        ->where('payment_status', 'paid')
                                        ->max('queue_number');
            $booking->queue_number = $lastQueueNumber ? $lastQueueNumber + 1 : 1;
            $booking->sort_order = $booking->queue_number;
            $booking->save();
        }

        return redirect()->route('booking.show', $booking->id)->with('success', 'Pembayaran berhasil. Anda telah mendapat nomor antrean.');
    }


    public function pay(Booking $booking) {
        if ($booking->payment_status !== 'unpaid') {
            return redirect()->back()->with('error', 'Booking ini sudah dibayar.');
        }

        $params = [
            'transaction_details' => [
                'order_id' => 'BOOK-' . $booking->id,
                'gross_amount' => $booking->total_price,
            ],
            'customer_details' => [
                'first_name' => $booking->customer_name,
                'email' => $booking->customer_email ?? 'dummy@email.com',
            ],
        ];

        \Config::set('midtrans.server_key', env('MIDTRANS_SERVER_KEY'));
        \Config::set('midtrans.client_key', env('MIDTRANS_CLIENT_KEY'));
        \Config::set('midtrans.is_production', env('MIDTRANS_IS_PRODUCTION', false));
        \Config::set('midtrans.sanitize', true);
        \Config::set('midtrans.use_3ds', true);
        \Config::set('midtrans.server_key', config('midtrans.server_key'));
        \Config::set('midtrans.client_key', config('midtrans.client_key'));

        \Midtrans\Config::$serverKey = config('midtrans.server_key');
        \Midtrans\Config::$isProduction = config('midtrans.is_production');
        \Midtrans\Config::$isSanitized = config('midtrans.sanitize');
        \Midtrans\Config::$is3ds = config('midtrans.use_3ds');

        $snapToken = Snap::getSnapToken($params);

        return view('booking.payment', compact('booking', 'snapToken'));
    }


    public function submitRefund(Request $request, $id) {
        
        $request->validate([
            'refund_reason' => 'required|string|min:10',
            'contact_whatsapp' => 'required|string|min:10|max:15',
            'refund_method' => 'required|string',
            'account_number' => 'required|string|min:5|max:25',
        ]);

        $booking = Booking::findOrFail($id);

        

        $booking->update([
            'refund_status' => 'requested',
            'refund_reason' => $request->refund_reason,
        ]);

        
        RefundRequest::create([
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'reason' => $request->refund_reason,
            'status' => 'pending',
            'contact_whatsapp' => $request->contact_whatsapp,
            'refund_method' => $request->refund_method,
            'account_number' => $request->account_number,
        ]);

        return redirect()->route('booking.show', $booking->id)
            ->with('success', 'Permintaan refund berhasil dikirim.');
    }

    public function showRefundForm($id)
    {
        $booking = Booking::findOrFail($id);

        if ($booking->payment_status !== 'paid') {
            return redirect()->back()->with('error', 'Booking belum dibayar dan tidak bisa direfund.');
        }

        return view('booking.refund-form', compact('booking'));
    }

    public function getBookingStatusJson(Booking $booking) {
    
        if (auth()->id() !== $booking->user_id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }
    
        $queuePosition = '-';
        $estimatedWaitTime = 'Tidak tersedia';

        if ($booking->booking_status === 'active' && $booking->payment_status === 'paid') {
            
            $booking->refresh(); 
            $queuePosition = $booking->sort_order ?? '-';
            
            
            if ($booking->booking_time) {
                $scheduledTime = Carbon::parse($booking->booking_date->toDateString() . ' ' . $booking->booking_time->format('H:i:s'));
                $now = Carbon::now();
                if ($scheduledTime->greaterThan($now)) {
                    $estimatedWaitTime = $now->diffForHumans($scheduledTime, true) . ' lagi';
                } else {
                    $estimatedWaitTime = 'Sekarang atau sudah lewat';
                }
            } else {
                $estimatedWaitTime = 'Tidak tersedia untuk walk-in';
            }
        }

        return response()->json([
            'queue_position' => $queuePosition,
            'estimated_wait_time' => $estimatedWaitTime,
            'booking_status' => ucfirst($booking->booking_status),
            'arrival_status' => ucfirst($booking->arrival_status),
            'booking_time'        => $booking->booking_time ? $booking->booking_time->format('H:i') : '-',

        ]);
    }
}