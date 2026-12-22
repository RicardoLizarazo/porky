{{-- Buscador de proveedor con Select2. Select2 inyecta su propio widget
     junto al <select> original (como hermano en el DOM) — por eso el
     wire:ignore va en un DIV que envuelve TODO eso, no solo en el select;
     si no, Livewire borra el widget inyectado en cada re-render.
     El contenedor de afuera (data-supplier-id/data-readonly) SÍ se
     actualiza normal, y de ahí el script en index.blade.php lee el valor
     vigente cada vez que se abre el modal para resincronizar Select2.
     La selección se envía a Livewire a mano (component.set), el mismo
     patrón que ya usa el autocompletado de Google Maps en Clientes. --}}
<div class="supplier-picker-outer"
     data-supplier-id="{{ $supplier_id }}"
     data-readonly="{{ ($readOnly ?? false) ? '1' : '0' }}">
    <div wire:ignore>
        <select class="form-control select2-supplier @error('supplier_id') is-invalid @enderror">
            <option value="">Seleccione...</option>
            @foreach($suppliers as $supplier)
                <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
            @endforeach
        </select>
    </div>
</div>
