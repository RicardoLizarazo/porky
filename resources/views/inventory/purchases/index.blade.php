<div
    class="container-fluid"
    x-data="{ showLoading: false }"
    @toggle-loading.window="showLoading = $event.detail"
>
    <template x-if="showLoading">
        <div
            class="position-fixed w-100 h-100 d-flex justify-content-center align-items-center"
            style="top: 0; left: 0; background: rgba(255,255,255,0.6); z-index: 9999;"
        >
            <div class="text-center">
                <div class="spinner-border text-primary" role="status"></div>
                <p class="mt-2 text-dark font-weight-bold">Cargando información...</p>
            </div>
        </div>
    </template>

    <div class="row">
        <div class="col-12">
            @include('inventory.purchases.create')
            @include('inventory.purchases.edit')
            @include('inventory.purchases._batch-merma')
            <div class="card">
                <div class="card-header">
                    <h3>Compras
                    @can('purchases.create')
                        <button @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true }));
                            $dispatch('create')"
                            class="btn btn-cef btn-cef-create"
                            title="Crear"
                            data-toggle="tooltip"
                        >
                            <i class="fas fa-plus"></i>
                        </button>
                    @endcan
                    </h3>
                </div>

                <div class="card-body">
                    <livewire:inventory.purchases-table theme="bootstrap-4" />
                </div>
            </div>
        </div>
    </div>
</div>
@push('script')
<script>
    /* =========================================================
    SELECT2 — BUSCADOR DE PROVEEDOR
    ========================================================= */

    window.initSupplierSelect2 = function (modalSelector) {
        const $outer = $(modalSelector + ' .supplier-picker-outer');
        const $select = $outer.find('.select2-supplier');

        if (!$select.length) return;

        if ($select.hasClass('select2-hidden-accessible')) {
            $select.select2('destroy');
        }

        // .attr() (no .data()) a propósito: .data() cachea el valor en
        // memoria la primera vez que se lee ese elemento y ya no se refresca
        // aunque Livewire actualice el atributo en el DOM en cada apertura
        // del modal — eso es lo que dejaba "pegado" el proveedor de la
        // primera compra que se vio.
        const isReadOnly = $outer.attr('data-readonly') == 1;
        $select.prop('disabled', isReadOnly);

        $select.select2({
            theme: 'bootstrap4',
            width: '100%',
            placeholder: 'Buscar proveedor...',
            allowClear: !isReadOnly,
            dropdownParent: $(modalSelector),
        });

        const currentId = $outer.attr('data-supplier-id');
        $select.val(currentId ? String(currentId) : null).trigger('change.select2');

        // Envía la selección a Livewire a mano — mismo patrón que el
        // autocompletado de Google Maps en Clientes (componente ignorado
        // por wire:ignore, así que no hay wire:model nativo que dispare).
        $select.off('select2:select select2:clear').on('select2:select select2:clear', function () {
            const componentEl = $outer.closest('[wire\\:id]')[0];
            if (!componentEl) return;

            const component = Livewire.find(componentEl.getAttribute('wire:id'));
            if (!component) return;

            component.set('supplier_id', $select.val() || '');
        });
    };

    document.addEventListener('livewire:init', () => {
        Livewire.on('open-create-modal', () => {
            window.dispatchEvent(new CustomEvent('toggle-loading', { detail: false }));
            $('#modal-create').modal('show');
            setTimeout(() => initSupplierSelect2('#modal-create'), 300);
        });

        Livewire.on('store', () => {
            $('#modal-create').modal('hide');
            Swal.fire({ icon: 'success', title: 'Compra guardada en borrador', showConfirmButton: false, timer: 1500 });
        });

        Livewire.on('open-edit-modal', () => {
            window.dispatchEvent(new CustomEvent('toggle-loading', { detail: false }));
            $('#modal-edit').modal('show');
            setTimeout(() => initSupplierSelect2('#modal-edit'), 300);
        });

        Livewire.on('update', () => {
            $('#modal-edit').modal('hide');
            Swal.fire({ icon: 'success', title: 'Compra actualizada correctamente', showConfirmButton: false, timer: 1500 });
        });

        Livewire.on('confirmPurchase', ({ id }) => {
            Swal.fire({
                title: '¿Confirmar esta compra?',
                text: 'El inventario y el costo promedio se actualizarán y la compra no se podrá modificar.',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, confirmar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    @this.call('confirm', id);
                }
            });
        });

        Livewire.on('confirmed', () => {
            $('#modal-edit').modal('hide');
            Swal.fire({ icon: 'success', title: 'Compra confirmada', text: 'El inventario fue actualizado.', showConfirmButton: false, timer: 2000 });
        });

        Livewire.on('confirmVoidPurchase', ({ id }) => {
            Swal.fire({
                title: '¿Anular esta compra?',
                text: 'Se revertirá el inventario: se descuenta el stock que entró y, si nada más tocó esos productos después, también se corrige el costo promedio. Solo es posible si el stock sigue disponible (no se ha vendido ni usado). Esta acción no se puede deshacer.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, anular',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    @this.call('anular', id);
                }
            });
        });

        Livewire.on('voided', () => {
            $('#modal-edit').modal('hide');
            Swal.fire({ icon: 'success', title: 'Compra anulada', text: 'El inventario fue revertido.', showConfirmButton: false, timer: 2000 });
        });

        Livewire.on('open-batch-merma-modal', () => {
            const $edit = $('#modal-edit');
            const showBatchMerma = () => $('#modal-batch-merma').modal('show');

            // Hay que esperar a que el modal de edición termine de cerrarse:
            // al terminar, Bootstrap quita "modal-open" del body. Si el de
            // mermas ya estaba abierto, se queda sin scroll propio y el scroll
            // pasa a la página de compras (se nota con muchos productos).
            if ($edit.is(':visible')) {
                $edit.one('hidden.bs.modal', showBatchMerma);
                $edit.modal('hide');
            } else {
                showBatchMerma();
            }
        });

        Livewire.on('confirmDuplicateMerma', ({ products }) => {
            Swal.fire({
                title: 'Ya existe una merma hoy para: ' + products,
                text: '¿Seguro que quieres registrar otra merma de esos productos en la misma fecha?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ffc107',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, registrarlas de todas formas',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    @this.call('storeBatchMerma', true);
                }
            });
        });

        Livewire.on('batchMermaStored', () => {
            $('#modal-batch-merma').modal('hide');
            Swal.fire({ icon: 'success', title: 'Mermas registradas correctamente', showConfirmButton: false, timer: 1500 });
        });

        Livewire.on('delete', id => {
            Swal.fire({
                title: '¿Está seguro de eliminar este borrador?',
                text: 'No podrás revertir esto',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#3085d6',
                cancelButtonColor: '#d33',
                confirmButtonText: 'Sí',
                cancelButtonText: 'No'
            }).then((result) => {
                if (result.isConfirmed) {
                    @this.call('delete', id);
                }
            });
        });

        Livewire.on('error', (message) => {
            Swal.fire({ icon: 'error', title: 'No se pudo completar la acción', text: Array.isArray(message) ? message[0] : message });
        });
    });
</script>
@endpush
