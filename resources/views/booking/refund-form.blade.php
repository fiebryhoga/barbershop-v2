@extends('layouts.app')
@section('title', 'Refund Booking')
@section('content')
<div class="min-h-screen flex items-center justify-center bg-gray-900 py-12 px-4 sm:px-6 lg:px-8">
    <div class="w-full max-w-lg bg-gray-800 rounded-lg shadow-lg overflow-hidden">
        <div class="bg-red-600 text-white text-lg font-bold px-6 py-4">
            Form Permintaan Refund
        </div>
        <div class="px-6 py-6">
            {{-- ... Detail booking ... --}}

            <form action="{{ route('booking.refund.submit', $booking->id) }}" method="POST">
                @csrf

                {{-- ALASAN REFUND --}}
                <div class="mb-4">
                    <label for="refund_reason" class="block text-white font-medium mb-1">Alasan Refund <span class="text-red-400">*</span></label>
                    <textarea name="refund_reason" id="refund_reason" rows="3" class="w-full rounded-md bg-gray-700 text-white p-3 focus:outline-none focus:ring-2 focus:ring-red-500 @error('refund_reason') border border-red-500 @enderror" required>{{ old('refund_reason') }}</textarea>
                    @error('refund_reason')
                        <p class="text-sm text-red-400 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div class="border-t border-gray-700 my-4"></div>

                <h4 class="text-lg font-semibold text-white mb-2">Detail Pengembalian Dana</h4>

                {{-- NOMOR WHATSAPP --}}
                <div class="mb-4">
                    <label for="contact_whatsapp" class="block text-white font-medium mb-1">Nomor WhatsApp Aktif <span class="text-red-400">*</span></label>
                    <input type="tel" name="contact_whatsapp" id="contact_whatsapp" value="{{ old('contact_whatsapp', Auth::user()->phone) }}" class="w-full rounded-md bg-gray-700 text-white p-3 focus:outline-none focus:ring-2 focus:ring-red-500 @error('contact_whatsapp') border border-red-500 @enderror" placeholder="Contoh: 081234567890" required>
                    @error('contact_whatsapp')
                        <p class="text-sm text-red-400 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                {{-- METODE REFUND --}}
                <div class="mb-4">
                    <label for="refund_method" class="block text-white font-medium mb-1">Metode Pengembalian <span class="text-red-400">*</span></label>
                    <select name="refund_method" id="refund_method" class="w-full rounded-md bg-gray-700 text-white p-3 focus:outline-none focus:ring-2 focus:ring-red-500 @error('refund_method') border border-red-500 @enderror" required>
                        <option value="">-- Pilih Metode --</option>
                        <optgroup label="Bank">
                            <option value="BCA" @selected(old('refund_method') == 'BCA')>BCA</option>
                            <option value="BRI" @selected(old('refund_method') == 'BRI')>BRI</option>
                            <option value="Mandiri" @selected(old('refund_method') == 'Mandiri')>Mandiri</option>
                            <option value="BNI" @selected(old('refund_method') == 'BNI')>BNI</option>
                        </optgroup>
                        <optgroup label="E-Wallet">
                            <option value="ShopeePay" @selected(old('refund_method') == 'ShopeePay')>ShopeePay</option>
                            <option value="Gopay" @selected(old('refund_method') == 'Gopay')>Gopay</option>
                            <option value="DANA" @selected(old('refund_method') == 'DANA')>DANA</option>
                            <option value="OVO" @selected(old('refund_method') == 'OVO')>OVO</option>
                        </optgroup>
                    </select>
                    @error('refund_method')
                        <p class="text-sm text-red-400 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                {{-- NOMOR REKENING / E-WALLET --}}
                <div class="mb-6">
                    <label for="account_number" class="block text-white font-medium mb-1">Nomor Rekening / E-Wallet <span class="text-red-400">*</span></label>
                    <input type="text" name="account_number" id="account_number" value="{{ old('account_number') }}" class="w-full rounded-md bg-gray-700 text-white p-3 focus:outline-none focus:ring-2 focus:ring-red-500 @error('account_number') border border-red-500 @enderror" placeholder="Masukkan nomor sesuai metode pilihan Anda" required>
                    @error('account_number')
                        <p class="text-sm text-red-400 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white py-2 px-4 rounded font-semibold transition">
                        Kirim Permintaan Refund
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection