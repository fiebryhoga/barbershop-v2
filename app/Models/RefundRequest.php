<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RefundRequest extends Model
{
    use HasFactory;

    protected $fillable = [
    'booking_id',
    'user_id',
    'reason',
    'status',
    'contact_whatsapp',
    'refund_method',
    'account_number',
];

    public function booking() {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    public function user() {
        return $this->belongsTo(User::class);
    }
}
