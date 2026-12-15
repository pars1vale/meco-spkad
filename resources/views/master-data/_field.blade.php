{{-- Satu field form/filter master data. $f: definisi field (MasterDataController::tampilan), $awalan: 'form' | 'filter' --}}
@php
  $id = $awalan.'_'.$f['nama'];
  $nama = $awalan === 'filter' ? 'filter['.$f['nama'].']' : $f['nama'];
  $wajib = ($f['wajib'] ?? false) && $awalan === 'form';
@endphp
<div class="{{ $awalan === 'filter' ? 'me-3 my-1 w-200px' : 'col-md-'.($f['lebar'] ?? 12).' fv-row mb-6' }}" data-field="{{ $f['nama'] }}">
  @if ($f['tipe'] === 'switch')
    <label class="form-check form-switch form-check-custom form-check-solid {{ $awalan === 'form' ? 'mt-2' : '' }}">
      <input type="hidden" name="{{ $nama }}" value="0" />
      <input class="form-check-input" type="checkbox" name="{{ $nama }}" id="{{ $id }}" value="1"
        data-bawaan="{{ ($f['bawaan'] ?? false) ? 1 : 0 }}" />
      <span class="form-check-label fw-semibold">{{ $f['label'] }}</span>
    </label>
  @else
    @if ($awalan === 'form')
      <label class="fs-6 fw-semibold mb-2 {{ $wajib ? 'required' : '' }}" for="{{ $id }}">{{ $f['label'] }}</label>
    @endif

    @if ($f['tipe'] === 'textarea')
      <textarea class="form-control form-control-solid" name="{{ $nama }}" id="{{ $id }}" rows="3"
        data-bawaan="{{ $f['bawaan'] ?? '' }}" {{ $wajib ? 'required' : '' }}></textarea>
    @elseif (in_array($f['tipe'], ['select', 'select-ajax', 'select-ajax-multi'], true))
      <select class="form-select form-select-solid" name="{{ $nama }}" id="{{ $id }}" data-md-select
        data-placeholder="{{ $awalan === 'filter' ? $f['label'] : '- Pilih -' }}" data-bawaan="{{ $f['bawaan'] ?? '' }}"
        @if ($f['tipe'] === 'select-ajax-multi') multiple @endif
        @if ($f['tipe'] !== 'select') data-sumber="{{ route($f['sumber']) }}" data-param="{{ json_encode($f['param'] ?? []) }}"
          data-filter-tetap="{{ json_encode($f['filter_tetap'] ?? []) }}" @endif
        {{ $wajib ? 'required' : '' }}>
        <option value=""></option>
        @foreach ($f['opsi'] ?? [] as $nilai => $teks)
          <option value="{{ $nilai }}">{{ $teks }}</option>
        @endforeach
      </select>
    @elseif ($f['tipe'] === 'file')
      <input class="form-control form-control-solid" type="file" name="{{ $nama }}" id="{{ $id }}" accept="{{ $f['accept'] ?? '' }}"
        {{ $wajib ? 'required' : '' }} />
      <div class="form-text" data-berkas="{{ $f['nama'] }}"></div>
    @else
      <input class="form-control form-control-solid" name="{{ $nama }}" id="{{ $id }}" data-bawaan="{{ $f['bawaan'] ?? '' }}"
        @switch($f['tipe'])
          @case('tanggal') type="date" @break
          @case('waktu') type="datetime-local" @break
          @case('number') type="number" step="any" @break
          @case('uang') type="number" step="0.01" min="0" @break
          @case('tahun') type="number" min="2000" max="2100" step="1" @break
          @case('password') type="password" autocomplete="new-password" maxlength="100" @break
          @default type="text" maxlength="{{ $f['maks'] ?? 255 }}"
        @endswitch
        placeholder="{{ $awalan === 'filter' ? $f['label'] : '' }}" {{ $wajib ? 'required' : '' }} />
    @endif

    @if ($awalan === 'form')
      <div class="invalid-feedback" data-galat="{{ $f['nama'] }}"></div>
      @isset($f['bantuan'])
        <div class="form-text">{{ $f['bantuan'] }}</div>
      @endisset
    @endif
  @endif
</div>
