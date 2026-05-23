@extends('layouts.admin')

@section('title', 'Kelola Penghuni')

@section('content')
@php
    $tenantList = isset($tenants)
        ? collect(method_exists($tenants, 'items') ? $tenants->items() : $tenants)
        : \App\Models\Tenant::whereNotIn('status', ['inactive', 'pending'])->latest()->get();

    $tenantList = $tenantList->whereNotIn('status', ['inactive', 'pending']);

    $rooms = \App\Models\Room::all()
        ->sortBy(function ($room) {
            preg_match('/\d+/', $room->room_number, $match);
            $number = isset($match[0]) ? (int) $match[0] : 999;
            $statusOrder = $room->status == 'occupied' ? 0 : 1;

            return $statusOrder . '-' . str_pad($number, 4, '0', STR_PAD_LEFT);
        });

    $activeBooking = function ($room) {
        return \App\Models\Booking::where('room_id', $room->id)
            ->whereIn('payment_status', ['paid', 'success'])
            ->latest()
            ->first();
    };
@endphp

<style>
    .page-head,.table-card{
        background:#fff;
        border:1px solid #dbe7f3;
        border-radius:15px;
        box-shadow:0 8px 22px rgba(13,59,102,.05);
    }

    .page-head{
        padding:16px;
        margin-bottom:16px;
        display:flex;
        justify-content:space-between;
        align-items:center;
        gap:12px;
        flex-wrap:wrap;
    }

    .page-title{
        font-size:18px;
        font-weight:850;
        color:#0d3b66;
        margin:0 0 4px;
    }

    .page-desc{
        font-size:12px;
        color:#6b7280;
        margin:0;
    }

    .btn-main{
        background:#0d3b66;
        border:1px solid #0d3b66;
        color:#fff;
        border-radius:10px;
        padding:8px 13px;
        font-size:12px;
        font-weight:800;
        text-decoration:none;
    }

    .btn-main:hover{
        background:#092c4c;
        color:#fff;
    }

    .table-card{
        overflow:hidden;
        margin-bottom:16px;
    }

    .table-card-head{
        padding:12px 14px;
        border-bottom:1px solid #dbe7f3;
    }

    .table-card-head h5{
        font-size:14px;
        font-weight:850;
        margin:0;
        color:#1f2937;
    }

    .btn-delete{
        background:#fff;
        border:1px solid #fecaca;
        color:#dc2626;
        border-radius:8px;
        padding:5px 9px;
        font-size:11px;
        font-weight:800;
    }

    .btn-delete:hover{
        background:#fee2e2;
        color:#b91c1c;
    }
</style>

<div class="page-head">
    <div>
        <h2 class="page-title"><i class="bi bi-people"></i> Kelola Penghuni</h2>
        <p class="page-desc">Data penghuni aktif dan data kamar Subali House.</p>
    </div>

    <a href="{{ route('admin.tenants.create') }}" class="btn-main">
        <i class="bi bi-person-plus"></i> Tambah Penghuni
    </a>
</div>

<div class="table-card">
    <div class="table-card-head">
        <h5><i class="bi bi-person-lines-fill"></i> Daftar Penghuni</h5>
    </div>

    <div class="table-responsive border-0 rounded-0">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Email</th>
                    <th>Telepon</th>
                    <th>Nomor Kartu</th>
                    <th>Status</th>
                    <th>Hapus</th>
                </tr>
            </thead>

            <tbody>
                @forelse($tenantList as $tenant)
                    <tr>
                        <td class="fw-bold">{{ $tenant->name }}</td>
                        <td>{{ $tenant->email }}</td>
                        <td>{{ $tenant->phone ?? '-' }}</td>
                        <td>{{ $tenant->rfid_code ?? $tenant->rfid_uid ?? '-' }}</td>
                        <td><span class="badge bg-success">Aktif</span></td>
                        <td>
                            <form action="{{ route('admin.tenants.destroy', $tenant) }}" method="POST" onsubmit="return confirm('Hapus penghuni ini? Akun login dan akses kartu akan dinonaktifkan.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-delete">
                                    <i class="bi bi-trash"></i> Hapus
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">Belum ada penghuni aktif.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="table-card">
    <div class="table-card-head">
        <h5><i class="bi bi-door-open"></i> Data Kamar</h5>
    </div>

    <div class="table-responsive border-0 rounded-0">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Nomor Kamar</th>
                    <th>Status</th>
                    <th>Durasi</th>
                    <th>Total Harga</th>
                    <th>Hapus</th>
                </tr>
            </thead>

            <tbody>
                @forelse($rooms as $room)
                    @php
                        $isOccupied = $room->status == 'occupied';
                        $booking = $isOccupied ? $activeBooking($room) : null;

                        $durasi = $isOccupied ? ($booking->duration_months ?? 1) : 1;
                        $totalHarga = $isOccupied
                            ? ($booking->total_amount ?? (($room->price ?? 500000) * $durasi))
                            : ($room->price ?? 500000);
                    @endphp

                    <tr>
                        <td class="fw-bold">{{ $room->room_number }}</td>

                        <td>
                            @if($isOccupied)
                                <span class="badge bg-danger">Ditempati</span>
                            @else
                                <span class="badge bg-success">Tersedia</span>
                            @endif
                        </td>

                        <td>{{ $durasi }} Bulan</td>

                        <td>Rp {{ number_format($totalHarga, 0, ',', '.') }}</td>

                        <td>
                            <form action="{{ route('admin.rooms.destroy', $room) }}" method="POST" onsubmit="return confirm('Kosongkan kamar ini? Kamar tetap muncul dan menjadi tersedia kembali.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-delete">
                                    <i class="bi bi-trash"></i> Hapus
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">Belum ada data kamar.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection