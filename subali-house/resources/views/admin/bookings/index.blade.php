@extends('layouts.admin')

@section('title', 'Kelola Pemesanan')

@section('content')
@php
    $bookingList = isset($bookings)
        ? collect(method_exists($bookings, 'items') ? $bookings->items() : $bookings)
        : \App\Models\Booking::with(['tenant', 'room'])->latest()->get();

    $bulan = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];

    $formatTanggal = function ($date) use ($bulan) {
        if (!$date) return '-';
        $date = \Carbon\Carbon::parse($date);
        return $date->format('d') . ' ' . $bulan[(int) $date->format('m')] . ' ' . $date->format('Y');
    };

    $statusPembayaran = function ($status) {
        if (in_array($status, ['paid', 'success', 'settlement'])) {
            return '<span class="badge bg-success">Lunas</span>';
        }

        if (in_array($status, ['failed', 'failure', 'expired', 'cancelled', 'deny'])) {
            return '<span class="badge bg-danger">Gagal</span>';
        }

        return '-';
    };
@endphp

<style>
    .page-head,
    .table-card {
        background: #fff;
        border: 1px solid #dbe7f3;
        border-radius: 15px;
        box-shadow: 0 8px 22px rgba(13,59,102,.05);
    }

    .page-head {
        padding: 16px;
        margin-bottom: 16px;
    }

    .page-title {
        font-size: 18px;
        font-weight: 850;
        color: #0d3b66;
        margin: 0 0 4px;
    }

    .page-desc {
        font-size: 12px;
        color: #6b7280;
        margin: 0;
    }

    .table-card {
        overflow: hidden;
    }

    .table-card-head {
        padding: 12px 14px;
        border-bottom: 1px solid #dbe7f3;
    }

    .table-card-head h5 {
        font-size: 14px;
        font-weight: 850;
        color: #1f2937;
        margin: 0;
    }
</style>

<div class="page-head">
    <h2 class="page-title"><i class="bi bi-calendar-check"></i> Kelola Pemesanan</h2>
    <p class="page-desc">Daftar pemesanan kamar Subali House.</p>
</div>

<div class="table-card">
    <div class="table-card-head">
        <h5><i class="bi bi-list-check"></i> Daftar Pemesanan</h5>
    </div>

    <div class="table-responsive border-0 rounded-0">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Penghuni</th>
                    <th>Kamar</th>
                    <th>Tanggal Pesan</th>
                    <th>Periode</th>
                    <th>Durasi</th>
                    <th>Total</th>
                    <th>Status Pembayaran</th>
                </tr>
            </thead>

            <tbody>
                @forelse($bookingList as $booking)
                    <tr>
                        <td class="fw-bold">{{ $booking->tenant->name ?? '-' }}</td>
                        <td>{{ $booking->room->room_number ?? '-' }}</td>
                        <td>{{ $formatTanggal($booking->booking_date ?? $booking->created_at) }}</td>
                        <td>
                            {{ $formatTanggal($booking->start_date) }}
                            <br>
                            <small class="text-muted">s/d {{ $formatTanggal($booking->end_date) }}</small>
                        </td>
                        <td>{{ $booking->duration_months ?? 1 }} Bulan</td>
                        <td class="fw-bold">Rp {{ number_format($booking->total_amount ?? 0, 0, ',', '.') }}</td>
                        <td>{!! $statusPembayaran($booking->payment_status ?? null) !!}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-muted py-4">Belum ada data pemesanan.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if(isset($bookings) && method_exists($bookings, 'links'))
        <div class="p-3">
            {{ $bookings->links() }}
        </div>
    @endif
</div>
@endsection