{{-- Tombol hapus dengan konfirmasi. Variabel: $action (url), $name (nama data) --}}
<form method="POST" action="{{ $action }}" onsubmit="return confirm('Hapus {{ addslashes($name) }}? Data yang dihapus tidak bisa dikembalikan.')">
    @csrf @method('DELETE')
    <button class="btn-text btn-danger text-sm" type="submit">Hapus</button>
</form>
