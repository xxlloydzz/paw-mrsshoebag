{{-- Pesan setelah aksi & pesan error validasi --}}
@if (session('success'))
    <p class="flash flash-ok" role="status">{{ session('success') }}</p>
@endif

@if (session('wa_link'))
    <div class="flash flash-info flex flex-wrap items-center justify-between gap-3" role="status">
        <span>Kirim juga konfirmasi ke WhatsApp customer, pesannya sudah terisi.</span>
        <a class="btn-quiet min-h-11" href="{{ session('wa_link') }}" target="_blank" rel="noopener">Kirim WhatsApp</a>
    </div>
@endif

@if (session('error'))
    <p class="flash flash-stop" role="alert">{{ session('error') }}</p>
@endif

@if ($errors->any())
    <div class="flash flash-stop" role="alert">
        <strong>Ada data yang perlu diperbaiki:</strong>
        <ul class="mt-1 list-disc pl-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
