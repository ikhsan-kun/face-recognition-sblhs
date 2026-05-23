@extends('layouts.frontend')

@section('title', 'Pemesanan Saya - Subali House')

@section('content')
@php
    $bulan=[1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'];
    $tgl=fn($d)=>$d?$d->format('d').' '.$bulan[(int)$d->format('m')].' '.$d->format('Y'):'-';
@endphp

<style>
    :root{--nav:#0d3b66;--accent:#155f9e;--line:#dbe7f3;--soft:#f4f8fc}
    .page-title{color:var(--nav);font-weight:800}
    .booking-card{border:1px solid var(--line);border-radius:22px;box-shadow:0 16px 45px rgba(13,59,102,.08);overflow:hidden}
    .btn-main{background:var(--nav);border-color:var(--nav);color:white;border-radius:999px;font-weight:700}
    .btn-main:hover{background:#092c4c;color:white}
    .btn-outline-main{border:1px solid var(--nav);color:var(--nav);border-radius:999px;font-weight:700}
    .btn-outline-main:hover{background:var(--nav);color:white}
    .price-text{color:var(--accent);font-weight:800}
</style>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="page-title"><i class="bi bi-calendar-check"></i> Pemesanan Saya</h2>
        <a href="{{ route('booking.create') }}" class="btn btn-main"><i class="bi bi-plus"></i> Booking Baru</a>
    </div>

    @if(session('success'))
        <div class="alert alert-success"><i class="bi bi-check-circle"></i> {{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger"><i class="bi bi-exclamation-triangle"></i> {{ session('error') }}</div>
    @endif

    @forelse($bookings as $booking)
        <div class="card booking-card mb-3">
            <div class="card-body">
                <div class="row align-items-center g-3">
                    <div class="col-md-2"><h4 class="mb-0">{{ $booking->room->room_number ?? '-' }}</h4></div>
                    <div class="col-md-3">
                        <p class="mb-1"><strong>Periode:</strong></p>
                        <small>{{ $tgl($booking->start_date) }} @if($booking->end_date)- {{ $tgl($booking->end_date) }}@endif</small>
                    </div>
                    <div class="col-md-2"><p class="mb-1"><strong>Durasi:</strong></p><span>{{ $booking->duration_months }} bulan</span></div>
                    <div class="col-md-2"><p class="mb-1"><strong>Total:</strong></p><span class="price-text">Rp {{ number_format($booking->total_amount,0,',','.') }}</span></div>
                    <div class="col-md-2">
                        <p class="mb-1"><strong>Status:</strong></p>
                        @if($booking->payment_status=='paid')
                            <span class="badge bg-success">Lunas</span>
                        @elseif($booking->payment_status=='pending')
                            <a href="{{ route('payment.show',$booking) }}" class="btn btn-sm btn-main">Bayar</a>
                        @else
                            <span class="badge bg-secondary">{{ $booking->payment_status }}</span>
                        @endif
                    </div>
                    <div class="col-md-1 text-end">
                        <a href="{{ route('my.booking.detail',$booking) }}" class="btn btn-sm btn-outline-main"><i class="bi bi-eye"></i></a>
                    </div>
                </div>
            </div>
        </div>
    @empty
        <div class="card booking-card">
            <div class="card-body text-center py-5">
                <i class="bi bi-inbox text-muted" style="font-size:4rem"></i>
                <h4 class="text-muted mt-3">Belum ada pemesanan</h4>
                <p class="text-muted">Ayo booking kamar kost Anda sekarang!</p>
                <a href="{{ route('booking.create') }}" class="btn btn-main"><i class="bi bi-calendar-plus"></i> Booking Sekarang</a>
            </div>
        </div>
    @endforelse

    @if($bookings->hasPages())
        <div class="d-flex justify-content-center mt-4">{{ $bookings->links() }}</div>
    @endif
</div>
@endsection