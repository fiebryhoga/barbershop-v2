<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\EloquentSortable\Sortable;
use Spatie\EloquentSortable\SortableTrait;
use Illuminate\Support\Carbon;

class Booking extends Model implements Sortable
{
    use HasFactory, SortableTrait;

    public $sortable = [
        'order_column_name' => 'sort_order',
        'sort_when_creating' => true,
    ];

    protected $fillable = [
        'user_id',
        'customer_name',
        'customer_phone',
        'booking_type',
        'booking_date',
        'booking_time',
        'notes',
        'total_price',
        'queue_number',
        'sort_order',
        'shifted_by_admin',
        'arrival_status',
        'booking_status',
        'total_duration_minutes',
        'estimated_turn_time',   
    ];

    protected $casts = [
        'booking_date' => 'date',
        'booking_time' => 'datetime',
        'total_duration_minutes' => 'integer',
        'estimated_turn_time' => 'datetime',
        'shifted_by_admin' => 'boolean', 
    ];

    public function getTotalDurationMinutesAttribute(): int {
        return $this->services->sum('duration_minutes');
    }

    protected static function boot() {
        parent::boot();
        static::creating(function ($booking) {
    
            if (empty($booking->customer_name)) {
                if ($booking->booking_type === 'online' && !empty($booking->user_id)) {
                    $user = User::find($booking->user_id);
                    $booking->customer_name = $user ? $user->name : 'Registered User (Name Missing)';
                } elseif ($booking->booking_type === 'walk-in') {
                    $booking->customer_name = 'Walk-in Customer (Name Missing)';
                } else {
                    $booking->customer_name = 'Unknown Customer';
                }
            }
            if (is_null($booking->total_duration_minutes) && !empty($booking->services)) {
                $booking->total_duration_minutes = $booking->getTotalDurationMinutesAttribute();
            } elseif (is_null($booking->total_duration_minutes)) {
                $booking->total_duration_minutes = 0;
            }

            if ($booking->booking_type === 'walk-in' && is_null($booking->booking_time)) {
                $booking->booking_time = null;
            }
        });

        static::created(function($booking) {
            static::recalculateQueueNumbersAndSortOrder($booking->booking_date->toDateString());
        });

        static::updated(function($booking) {
            static::recalculateQueueNumbersAndSortOrder($booking->booking_date->toDateString());
        });
    }

    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }

    public function services(): BelongsToMany {
        return $this->belongsToMany(Service::class);
    }

    public function buildSortQuery() {
        return static::query()
            ->whereDate('booking_date', $this->booking_date)
            ->whereIn('booking_status', ['active', 'waiting', 'arrived', 'late']);
    }

    
    public static function recalculateQueueNumbersAndSortOrder(string $dateString): void { 
        $bookingsToOrder = Booking::whereDate('booking_date', $dateString)
                                ->where('payment_status', 'paid')
                                ->where('booking_status', 'active')
                                ->orderByRaw('booking_time IS NULL ASC') 
                                ->orderBy('booking_time', 'asc')         
                                ->get();
        $currentSortOrder = 1;

        foreach ($bookingsToOrder as $booking) {
            
            Booking::where('id', $booking->id)->update([
                'sort_order' => $currentSortOrder
            ]);
            $currentSortOrder++;
        }

        Booking::whereDate('booking_date', $dateString)
            ->whereIn('booking_status', ['completed', 'cancelled'])
            ->update(['sort_order' => null]);
    }

    public static function getDailyShopOpenTime(\Illuminate\Support\Carbon $date): string {
        $defaultOpenTime = \App\Models\Setting::where('key', 'default_open_time')->first();
        $isShopClosedDefault = \App\Models\Setting::where('key', 'is_barbershop_closed_default')->first();

        if ($isShopClosedDefault && $isShopClosedDefault->value === '1') {
            return '00:00:00';
        }

        return $defaultOpenTime ? \Illuminate\Support\Carbon::parse($defaultOpenTime->value)->format('H:i:s') : '09:00:00';
    }
}
