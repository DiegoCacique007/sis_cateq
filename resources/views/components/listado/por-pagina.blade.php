{{-- Selector «Por página» de los listados (10/25/50/100). --}}
@props(['valor' => 25, 'opciones' => [10, 25, 50, 100]])
<div class="col-6 col-md-4 col-lg-2">
    <label for="per_page" class="form-label small fw-semibold mb-1">Por página</label>
    <select id="per_page" name="per_page" class="form-select">
        @foreach($opciones as $tamano)
            <option value="{{ $tamano }}" @selected((int) $valor === $tamano)>{{ $tamano }}</option>
        @endforeach
    </select>
</div>
