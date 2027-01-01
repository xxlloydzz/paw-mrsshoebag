<label class="field"><span class="label">{{ $caption ?? 'Cabang' }}</span>
<select class="input" name="branch">
@if ($all ?? false)<option value="">Semua cabang</option>@endif
@foreach(config('laundry.branches') as $key=>$info)
<option value="{{ $key }}" @selected($branch === $key)>{{ $info['name'] }}</option>
@endforeach
</select></label>
