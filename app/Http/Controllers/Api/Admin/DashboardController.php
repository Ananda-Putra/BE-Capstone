<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;

class DashboardController extends Controller
{
    public function __invoke()
    {
        return $this->success('Data dashboard ditemukan.', [
            'total_user'            => User::where('role', 'user')->count(),
            'total_event'           => Event::count(),
            'pendaftar_lunas'       => EventRegistration::where('status', 'lunas')->count(),
            'pesanan_perlu_dikirim' => Order::where('status', 'dibayar')->count(),
            'pendapatan_event'      => (int) Payment::whereNotNull('registration_id')->whereNotNull('paid_at')->sum('gross_amount'),
            'pendapatan_buku'       => (int) Payment::whereNotNull('order_id')->whereNotNull('paid_at')->sum('gross_amount'),
        ]);
    }
}
