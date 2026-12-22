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
            @include('inventory.mermas.create')
            @include('inventory.mermas.view')
            <div class="card">
                <div class="card-header">
                    <h3>Merma / Alistamiento
                    @can('mermas.create')
                        <button @click="window.dispatchEvent(new CustomEvent('toggle-loading', { detail: true }));
                            $dispatch('create')"
                            class="btn btn-cef btn-cef-create"
                            title="Registrar"
                            data-toggle="tooltip"
                        >
                            <i class="fas fa-plus"></i>
                        </button>
                    @endcan
                    </h3>
                </div>

                <div class="card-body">
                    <livewire:inventory.mermas-table theme="bootstrap-4" />
                </div>
            </div>
        </div>
    </div>
</div>
@push('script')
<script>
    document.addEventListener('livewire:init', () => {
        Livewire.on('open-create-modal', () => {
            window.dispatchEvent(new CustomEvent('toggle-loading', { detail: false }));
            $('#modal-create').modal('show');
        });

        Livewire.on('open-view-modal', () => {
            window.dispatchEvent(new CustomEvent('toggle-loading', { detail: false }));
            $('#modal-view').modal('show');
        });

        Livewire.on('store', () => {
            $('#modal-create').modal('hide');
            Swal.fire({ icon: 'success', title: 'Merma registrada correctamente', showConfirmButton: false, timer: 1500 });
        });

        Livewire.on('confirmDuplicateMerma', () => {
            Swal.fire({
                title: 'Ya existe una merma de este producto hoy',
                text: '¿Seguro que quieres registrar otra merma del mismo producto en la misma fecha?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#ffc107',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, registrarla de todas formas',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    @this.call('store', true);
                }
            });
        });

        Livewire.on('confirmVoid', ({ id }) => {
            Swal.fire({
                title: '¿Anular esta merma?',
                text: 'Se restituye la materia prima de origen y se descuenta lo aprovechado. Solo es posible si eso aprovechado todavía está disponible en inventario (no se ha vendido ni usado). Esta acción no se puede deshacer.',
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
            Swal.fire({ icon: 'success', title: 'Merma anulada', text: 'El inventario fue revertido.', showConfirmButton: false, timer: 2000 });
        });

        Livewire.on('error', (message) => {
            Swal.fire({ icon: 'error', title: 'No se pudo completar la acción', text: Array.isArray(message) ? message[0] : message });
        });
    });
</script>
@endpush
