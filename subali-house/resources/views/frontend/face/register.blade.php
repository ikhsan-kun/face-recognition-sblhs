@extends('layouts.frontend')

@section('title', 'Daftarkan Wajah - Subali House')

@section('content')
<style>
    :root {
        --nav: #0d3b66;
        --accent: #155f9e;
        --soft: #f4f8fc;
        --line: #dbe7f3;
        --dark: #1f2937;
        --muted: #6b7280;
    }

    .face-card {
        border: 1px solid var(--line);
        border-radius: 24px;
        box-shadow: 0 18px 50px rgba(13, 59, 102, 0.08);
        overflow: hidden;
    }

    .face-header {
        background: linear-gradient(135deg, var(--nav), var(--accent));
        color: white;
        padding: 22px 26px;
    }

    .face-icon {
        color: var(--nav);
        font-size: 4rem;
    }

    .form-control {
        border: 1px solid rgba(13, 59, 102, 0.35);
        border-radius: 14px;
        padding: 12px 14px;
    }

    .form-control:focus {
        border-color: var(--nav);
        box-shadow: 0 0 0 0.2rem rgba(13, 59, 102, 0.14);
    }

    .tips-box {
        background: var(--soft);
        border: 1px solid var(--line);
        border-radius: 18px;
        color: var(--dark);
    }

    .btn-main {
        background: var(--nav);
        border-color: var(--nav);
        color: white;
        border-radius: 999px;
        font-weight: 700;
    }

    .btn-main:hover {
        background: #092c4c;
        border-color: #092c4c;
        color: white;
    }

    .btn-outline-main {
        border: 1px solid var(--nav);
        color: var(--nav);
        border-radius: 999px;
        font-weight: 700;
    }

    .btn-outline-main:hover {
        background: var(--nav);
        color: white;
    }

    #previewImg {
        max-width: 200px;
        max-height: 200px;
        object-fit: cover;
        border: 3px solid var(--line);
    }
</style>

<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-6">
            <div class="card face-card">
                <div class="face-header">
                    <h4 class="mb-0"><i class="bi bi-camera"></i> Daftar Wajah</h4>
                </div>

                <div class="card-body p-4">
                    @if(session('success'))
                        <div class="alert alert-success">
                            <i class="bi bi-check-circle"></i> {{ session('success') }}
                        </div>
                    @endif

                    @if(session('error'))
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle"></i> {{ session('error') }}
                        </div>
                    @endif

                    @if(!$hasValidPayment)
                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle"></i>
                            <strong>Anda belum bisa mendaftarkan wajah.</strong>
                            <p class="mb-0">Silakan selesaikan pembayaran terlebih dahulu.</p>
                        </div>
                    @elseif($hasRegisteredFace)
                        <div class="alert alert-info">
                            <i class="bi bi-info-circle"></i>
                            <strong>Wajah Anda sudah terdaftar!</strong>
                            <p class="mb-0">Anda bisa menggunakan face recognition untuk akses pintu.</p>
                        </div>

                        <div class="text-center">
                            <a href="{{ route('profile') }}" class="btn btn-outline-main px-4">
                                <i class="bi bi-arrow-left"></i> Kembali ke Profil
                            </a>
                        </div>
                    @else
                        <div class="text-center mb-4">
                            <i class="bi bi-person-badge face-icon"></i>
                            <h5 class="mt-2 fw-bold">Scan Wajah Anda</h5>
                            <p class="text-muted">Pastikan wajah Anda terlihat jelas dan lighting cukup</p>
                        </div>

                        <form action="{{ route('face.store') }}" method="POST" enctype="multipart/form-data">
                            @csrf

                            <div class="mb-3">
                                <label class="form-label fw-bold">Upload Foto Wajah</label>
                                <input type="file" name="photo" class="form-control" accept="image/*" required id="photoInput" onchange="previewImage(this)">
                                <small class="text-muted">Format: JPG, PNG. Maks 2MB. Pastikan wajah terlihat jelas.</small>
                            </div>

                            <div class="mb-3 text-center" id="previewContainer" style="display: none;">
                                <img id="previewImg" src="" alt="Preview" class="rounded">
                            </div>

                            <div class="tips-box p-3 mb-3">
                                <strong>Tips:</strong>
                                <ul class="mb-0">
                                    <li>Pastikan pencahayaan cukup</li>
                                    <li>Jangan gunakan kacamata hitam</li>
                                    <li>Hadap kamera secara langsung</li>
                                    <li>Jangan gunakan foto yang sudah diedit</li>
                                </ul>
                            </div>

                            <button type="submit" class="btn btn-main w-100 py-2">
                                <i class="bi bi-check-circle"></i> Daftar Wajah
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function previewImage(input) {
    if (input.files && input.files[0]) {
        var reader = new FileReader();

        reader.onload = function(e) {
            document.getElementById('previewImg').src = e.target.result;
            document.getElementById('previewContainer').style.display = 'block';
        }

        reader.readAsDataURL(input.files[0]);
    }
}
</script>
@endpush