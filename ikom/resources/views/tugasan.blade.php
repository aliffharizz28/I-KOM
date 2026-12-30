@extends('layouts.appikom')

@section('title', '- Tugasan')

@section('content')
<link rel="stylesheet" href="{{ asset('css/styleTugasan.css') }}?v={{ filemtime(public_path('css/styleTugasan.css')) }}">

@if (Auth::user()->fld_user_role == 2)
<div class="tugasan-wrapper">

    @if(session('success'))
        <div class="alert-success">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="alert-danger">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="alert-danger">
            <ul style="margin: 0; padding-left: 20px;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Header Actions -->
    <div id="tugasanHeader" class="list-header">
        <button class="btn-submit btn-submit-auto" onclick="showCreateForm()">
            <i class="fas fa-plus"></i> Tambah Tugasan
        </button>
    </div>

    <!-- Data List -->
    <div class="glass-effect table-container" id="tugasanList">
        @if($tugasans->count() > 0)
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Tajuk</th>
                    <th>Tarikh Tutup</th>
                    <th>Status</th>
                    <th class="col-tindakan">Tindakan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($tugasans as $tgs)
                <tr>
                    <td>
                        <a href="javascript:void(0)" onclick="showDetails({{ $tgs->fld_tgs_id }}, {{ json_encode($tgs->fld_tgs_nama) }}, {{ json_encode($tgs->fld_tgs_desc) }}, '{{ \Carbon\Carbon::parse($tgs->fld_tgs_tarikh)->format('d M Y') }}', '{{ $tgs->penghantaran_count }}', '{{ $tgs->fld_tgs_file ? route('file.tugasan', $tgs->fld_tgs_file) : '' }}', '{{ $tgs->fld_tgs_status }}', '{{ $tgs->fld_tgs_jenis }}')" class="title-link">
                            <strong>{{ $tgs->fld_tgs_nama }}</strong>
                        </a>
                    </td>
                    <td class="date-text">{{ \Carbon\Carbon::parse($tgs->fld_tgs_tarikh)->format('d M Y') }}</td>
                    <td>
                        <div class="status-badge-container">
                            <span class="status-badge {{ $tgs->fld_tgs_status == 'Aktif' ? 'status-aktif' : 'status-tidak-aktif' }}">
                                {{ $tgs->fld_tgs_status }}
                            </span>
                            <span class="status-badge {{ $tgs->is_published ? 'status-aktif' : 'status-tidak-aktif' }}">
                                {{ $tgs->is_published ? 'Disiarkan' : 'Disembunyikan' }}
                            </span>
                        </div>
                    </td>
                    <td>
                        <!-- Edit Button -->
                        <button type="button" title="Kemaskini" onclick="showEditForm({{ $tgs->fld_tgs_id }}, {{ json_encode($tgs->fld_tgs_nama) }}, {{ json_encode($tgs->fld_tgs_desc) }}, '{{ $tgs->fld_tgs_tarikh }}', '{{ $tgs->fld_tgs_jenis }}')" class="btn-action-edit">
                            <i class="fas fa-edit"></i>
                        </button>
                        <!-- Toggle Publish Button -->
                        <form action="{{ route('tugasan.togglePublish', $tgs->fld_tgs_id) }}" method="POST" class="inline-form" onsubmit="return confirm('Adakah anda pasti untuk menukar status siaran tugasan ini?');">
                            @csrf
                            <button type="submit" title="{{ $tgs->is_published ? 'Sembunyikan' : 'Siarkan' }}" class="{{ $tgs->is_published ? 'btn-action-hide' : 'btn-action-publish' }}">
                                <i class="fas {{ $tgs->is_published ? 'fa-eye-slash' : 'fa-eye' }}"></i>
                            </button>
                        </form>
                        <!-- Delete Button -->
                        <form action="{{ route('tugasan.delete', $tgs->fld_tgs_id) }}" method="POST" class="inline-form" onsubmit="return confirm('Adakah anda pasti untuk memadam tugasan ini?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" title="Padam" class="btn-action-delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
        @else
        <div class="empty-state">
            <i class="fas fa-folder-open fa-3x"></i>
            <p>Tiada tugasan yang direkodkan setakat ini.</p>
        </div>
        @endif
    </div>

    <!-- Hidden Form (Create/Edit) -->
    <div class="glass-effect section-container" id="tugasanFormSection">
        <button type="button" onclick="hideForm()" class="btn-close-section">
            <i class="fas fa-times"></i>
        </button>
        
        <h2 id="formTitle" class="section-title"><i class="fas fa-file-alt"></i> Tambah Tugasan</h2>

        <form id="tugasanForm" action="{{ route('tugasan.store') }}" method="POST" enctype="multipart/form-data" class="tugasan-form">
            @csrf
            <input type="hidden" name="_method" id="formMethod" value="POST">

            <div class="form-group">
                <label for="tugasan_title"><i class="fas fa-heading"></i> Tajuk Tugasan</label>
                <input type="text" id="tugasan_title" name="tugasan_title" class="form-control" placeholder="Cth: Pembangunan Prototaip Web" required>
            </div>

            <div class="form-group">
                <label for="tugasan_desc"><i class="fas fa-align-left"></i> Penerangan Tugasan</label>
                <textarea id="tugasan_desc" name="tugasan_desc" class="form-control" rows="5" placeholder="Sila berikan penerangan terperinci tentang kehendak tugasan ini..." required></textarea>
            </div>

            <div class="form-row">
                <div class="form-group half-width">
                    <label class="label-jenis-tugasan"><i class="fas fa-users"></i> Jenis Tugasan</label>
                    <div class="jenis-tugasan-container">
                        <label class="jenis-tugasan-label">
                            <input type="radio" name="tugasan_jenis" id="jenis_individu" value="Individu" required checked> Individu
                        </label>
                        <label class="jenis-tugasan-label">
                            <input type="radio" name="tugasan_jenis" id="jenis_berkumpulan" value="Berkumpulan" required> Berkumpulan
                        </label>
                    </div>
                </div>
                
                <div class="form-group half-width">
                    <label for="due_date"><i class="fas fa-calendar-alt"></i> Tarikh Tutup</label>
                    <input type="date" id="due_date" name="due_date" class="form-control" required>
                </div>
            </div>

            <div class="form-group">
                <label for="tugasan_file"><i class="fas fa-paperclip"></i> Lampiran (Pilihan)</label>
                <input type="file" id="tugasan_file" name="tugasan_file" class="form-control file-input">
            </div>

            <div class="form-actions">
                <button type="submit" class="btn-submit" id="submitBtnText">
                    <i class="fas fa-paper-plane"></i> Hantar Tugasan
                </button>
                <button type="button" class="btn-reset" onclick="hideForm()">
                    <i class="fas fa-times-circle"></i> Batal
                </button>
            </div>
        </form>
    </div>

    <!-- Hidden Details Section -->
    <div class="glass-effect section-container" id="tugasanDetailsSection">
        <button type="button" onclick="hideDetails()" class="btn-close-section">
            <i class="fas fa-times"></i>
        </button>
        
        <h2 id="detailTitle" class="section-title"><i class="fas fa-tasks"></i> Maklumat Tugasan</h2>

        <div class="detail-panel">
            <h3>Penerangan</h3>
            <p id="detailDesc"></p>
        </div>

        <div class="detail-panel-row">
            <div class="detail-panel-small">
                <span class="detail-label"><i class="fas fa-calendar-alt"></i> Tarikh Tutup</span>
                <strong id="detailDate" class="detail-value"></strong>
            </div>
            <div class="detail-panel-small">
                <span class="detail-label"><i class="fas fa-users"></i> Jenis</span>
                <strong id="detailJenis" class="detail-value"></strong>
            </div>
            <div class="detail-panel-small">
                <span class="detail-label"><i class="fas fa-user-check"></i> Menghantar</span>
                <strong id="detailCount" class="detail-value-large">0</strong>
            </div>
            <div class="detail-panel-small">
                <span class="detail-label"><i class="fas fa-info-circle"></i> Status</span>
                <strong id="detailStatus"></strong>
            </div>
        </div>

        <div id="detailFileWrapper" class="detail-panel-small detail-file-wrapper-custom" style="display:none;">
            <span class="detail-label"><i class="fas fa-paperclip"></i> Lampiran Fail</span>
            <a id="detailFileLink" href="#" target="_blank" class="file-download-link">
                <i class="fas fa-download"></i> Muat Turun Lampiran
            </a>
        </div>

        <!-- Action Button row -->
        <div class="detail-panel-row detail-panel-row-custom">
            <div class="detail-panel-small detail-panel-small-custom">
                <a id="btnSemakTugasan" href="{{ url('/semakanTugasan') }}" class="btn-submit btn-semak-tugasan-link">
                    <i class="fas fa-check-double"></i> Semak Tugasan Pelajar
                </a>
            </div>
        </div>
    </div>

</div>

<script>
    // Variables holding the original POST route
    const storeRoute = "{{ route('tugasan.store') }}";
    
    function showCreateForm() {
        document.getElementById('tugasanList').style.display = 'none';
        document.getElementById('tugasanHeader').style.display = 'none';
        document.getElementById('tugasanDetailsSection').style.display = 'none';
        document.getElementById('tugasanFormSection').style.display = 'block';
        
        // Reset form to default Add mode
        document.getElementById('tugasanForm').reset();
        document.getElementById('jenis_individu').checked = true;
        document.getElementById('tugasanForm').action = storeRoute;
        document.getElementById('formMethod').disabled = true; // Remove _method for POST
        document.getElementById('formTitle').innerHTML = '<i class="fas fa-file-alt"></i> Tambah Tugasan';
        document.getElementById('submitBtnText').innerHTML = '<i class="fas fa-paper-plane"></i> Hantar Tugasan';
    }

    function showEditForm(id, title, desc, date, jenis) {
        document.getElementById('tugasanList').style.display = 'none';
        document.getElementById('tugasanHeader').style.display = 'none';
        document.getElementById('tugasanDetailsSection').style.display = 'none';
        document.getElementById('tugasanFormSection').style.display = 'block';
        
        // Populate inputs
        document.getElementById('tugasan_title').value = title;
        document.getElementById('tugasan_desc').value = desc;
        document.getElementById('due_date').value = date;
        
        if (jenis === 'Individu') {
            document.getElementById('jenis_individu').checked = true;
        } else if (jenis === 'Berkumpulan') {
            document.getElementById('jenis_berkumpulan').checked = true;
        }
        
        // Set update mode parameters
        document.getElementById('tugasanForm').action = "{{ url('/tugasan') }}/" + id;
        document.getElementById('formMethod').disabled = false;
        document.getElementById('formMethod').value = 'PUT';
        
        document.getElementById('formTitle').innerHTML = '<i class="fas fa-edit"></i> Kemaskini Tugasan';
        document.getElementById('submitBtnText').innerHTML = '<i class="fas fa-save"></i> Simpan Perubahan';
    }

    function showDetails(id, title, desc, date, count, path, status, jenis) {
        document.getElementById('tugasanList').style.display = 'none';
        document.getElementById('tugasanHeader').style.display = 'none';
        document.getElementById('tugasanFormSection').style.display = 'none';
        document.getElementById('tugasanDetailsSection').style.display = 'block';

        document.getElementById('detailTitle').innerHTML = '<i class="fas fa-tasks"></i> ';
        document.getElementById('detailTitle').append(title);
        document.getElementById('detailDesc').textContent = desc;
        document.getElementById('detailDate').textContent = date;
        document.getElementById('detailJenis').textContent = jenis;
        document.getElementById('detailCount').textContent = count;
        
        // Update URL for "Semak Tugasan Pelajar"
        document.getElementById('btnSemakTugasan').href = "{{ url('/semakanTugasan') }}/" + id;
        
        const badge = document.createElement('span');
        badge.className = 'status-badge ' + (status === 'Aktif' ? 'status-aktif' : 'status-tidak-aktif');
        badge.textContent = status;
        document.getElementById('detailStatus').replaceChildren(badge);

        if (path) {
            document.getElementById('detailFileWrapper').style.display = 'block';
            document.getElementById('detailFileLink').href = path;
        } else {
            document.getElementById('detailFileWrapper').style.display = 'none';
        }
    }

    function hideForm() {
        document.getElementById('tugasanFormSection').style.display = 'none';
        document.getElementById('tugasanList').style.display = 'block';
        document.getElementById('tugasanHeader').style.display = 'flex';
    }

    function hideDetails() {
        document.getElementById('tugasanDetailsSection').style.display = 'none';
        document.getElementById('tugasanList').style.display = 'block';
        document.getElementById('tugasanHeader').style.display = 'flex';
    }
</script>
@endif

@endsection
