@extends('layouts.admin')

@section('title', 'Kelola Face - ' . ($tenant->name ?? ''))
@section('page-title', 'Kelola Face Recognition')
@section('breadcrumb', 'Face Recognition')

@section('content')
<div class="row">
    <!-- Profile Card -->
    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-body text-center">
                @if($tenant->photo)
                    <img src="{{ asset('storage/' . $tenant->photo) }}" class="rounded-circle mb-3" 
                         width="150" height="150" style="object-fit: cover;">
                @else
                    <div class="bg-secondary rounded-circle d-inline-flex align-items-center justify-content-center mb-3" 
                         style="width: 150px; height: 150px;">
                        <i class="bi bi-person text-white" style="font-size: 5rem;"></i>
                    </div>
                @endif
                <h4>{{ $tenant->name }}</h4>
                <p class="text-muted">{{ $tenant->email }}</p>
                
                @if($tenant->room)
                    <span class="badge bg-primary mb-2">Kamar {{ $tenant->room->room_number }}</span>
                @endif
                
                <hr>
                
                <div class="text-start">
                    @if($tenant->face_encoding)
                        <div class="alert alert-success mb-2">
                            <i class="bi bi-check-circle"></i> Face Recognition Aktif
                        </div>
                    @else
                        <div class="alert alert-warning mb-2">
                            <i class="bi bi-exclamation-triangle"></i> Face belum terdaftar
                        </div>
                    @endif
                    
                    @if($tenant->rfid_code)
                        <p class="mb-1"><i class="bi bi-credit-card me-2"></i>RFID: {{ $tenant->rfid_code }}</p>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Face Management -->
    <div class="col-lg-8">
        <!-- Register/Update Face -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-camera me-2"></i>{{ $tenant->face_encoding ? 'Perbarui' : 'Daftarkan' }} Wajah</h5>
            </div>
            <div class="card-body">
                <form action="{{ route('admin.faces.retrain', $tenant) }}" method="POST" 
                      enctype="multipart/form-data" id="faceForm">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label">Upload Foto Wajah</label>
                        <input type="file" name="photo" class="form-control" accept="image/*" required>
                        <small class="text-muted">Format: JPG, PNG. Maks 2MB. Pastikan wajah terlihat jelas.</small>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-upload"></i> {{ $tenant->face_encoding ? 'Perbarui' : 'Daftarkan' }} Wajah
                    </button>
                </form>
            </div>
        </div>

        <!-- Access Logs -->
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-shield-lock me-2"></i>Log Akses Terakhir</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Metode</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($accessLogs as $log)
                            <tr>
                                <td>{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                                <td>
                                    @if($log->access_method == 'rfid')
                                        <span class="badge bg-info">RFID</span>
                                    @elseif($log->access_method == 'face')
                                        <span class="badge bg-primary">Face</span>
                                    @else
                                        <span class="badge bg-secondary">{{ $log->access_method }}</span>
                                    @endif
                                </td>
                                <td>
                                    @if($log->access_status == 'success')
                                        <span class="badge bg-success">Berhasil</span>
                                    @else
                                        <span class="badge bg-danger">Ditolak</span>
                                    @endif
                                </td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="3" class="text-center py-3">Belum ada akses</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Delete Face -->
        @if($tenant->face_encoding)
        <div class="card mt-4">
            <div class="card-header bg-danger text-white">
                <h5 class="mb-0"><i class="bi bi-exclamation-triangle me-2"></i>Zona Berbahaya</h5>
            </div>
            <div class="card-body">
                <p>Hapus data wajah akan membuat penghuni tidak bisa mengakses pintu dengan face recognition.</p>
                <form action="{{ route('admin.faces.destroy', $tenant) }}" method="POST" class="d-inline"
                      onsubmit="return confirm('Yakin hapus data wajah? Penghuni tidak bisa akses pintu dengan wajah.')">
                    @csrf
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash"></i> Hapus Data Wajah
                    </button>
                </form>
            </div>
        </div>
        @endif
    </div>
</div>
@endsection