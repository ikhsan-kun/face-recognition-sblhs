@extends('layouts.admin')

@section('title', 'Face Recognition - Admin Subali House')
@section('page-title', 'Face Recognition')
@section('breadcrumb', 'Face Recognition')

@section('content')
<div class="card">
    <div class="card-header">
        <h4 class="mb-0">Daftar Wajah Terdaftar</h4>
    </div>
    <div class="card-body">
        <!-- Statistics -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="border rounded p-3 text-center">
                    <h4 class="mb-0">{{ $tenants->count() }}</h4>
                    <small class="text-muted">Wajah Terdaftar</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="border rounded p-3 text-center bg-success bg-opacity-10">
                    <h4 class="mb-0 text-success">{{ $tenants->where('face_encoding', '!=', null)->count() }}</h4>
                    <small class="text-muted">Aktif</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="border rounded p-3 text-center bg-secondary bg-opacity-10">
                    <h4 class="mb-0 text-secondary">{{ $tenants->where('face_encoding', null)->count() }}</h4>
                    <small class="text-muted">Belum Terdaftar</small>
                </div>
            </div>
        </div>

        <!-- Search -->
        <form method="GET" class="mb-4">
            <div class="input-group">
                <input type="text" name="search" class="form-control" 
                       placeholder="Cari nama penghuni..." value="{{ request('search') }}">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-search"></i> Cari
                </button>
            </div>
        </form>

        <!-- Faces Table -->
        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Foto</th>
                        <th>Nama</th>
                        <th>Kamar</th>
                        <th>Status Face</th>
                        <th>RFID</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tenants as $tenant)
                    <tr>
                        <td>
                            @if($tenant->photo)
                                <img src="{{ asset('storage/' . $tenant->photo) }}" 
                                     class="rounded-circle" width="50" height="50" style="object-fit: cover;">
                            @else
                                <div class="bg-secondary rounded-circle d-inline-flex align-items-center justify-content-center" 
                                     style="width: 50px; height: 50px;">
                                    <i class="bi bi-person text-white"></i>
                                </div>
                            @endif
                        </td>
                        <td>
                            <strong>{{ $tenant->name }}</strong>
                            <br><small class="text-muted">{{ $tenant->email }}</small>
                        </td>
                        <td>
                            @if($tenant->room)
                                <span class="badge bg-primary">{{ $tenant->room->room_number }}</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>
                            @if($tenant->face_encoding)
                                <span class="badge bg-success"><i class="bi bi-check-circle"></i> Terdaftar</span>
                            @else
                                <span class="badge bg-secondary"><i class="bi bi-x-circle"></i> Belum</span>
                            @endif
                        </td>
                        <td>
                            @if($tenant->rfid_code)
                                <span class="badge bg-info"><i class="bi bi-credit-card"></i> Ya</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                        <td>
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('admin.faces.manage', $tenant) }}" class="btn btn-primary">
                                    <i class="bi bi-person-badge"></i> Kelola
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="text-center py-4">Tidak ada data</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="d-flex justify-content-center mt-3">
            {{ $tenants->withQueryString()->links() }}
        </div>
    </div>
</div>
@endsection