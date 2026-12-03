<div class="container-fluid">
    @include('restaurante.delivery-payment-methods.form', ['mode' => 'create'])
    @include('restaurante.delivery-payment-methods.form', ['mode' => 'edit'])

    <div class="card">
        <div class="card-header">
            <h3>
                Medios de pago de domicilios

                @can('delivery-payment-methods.create')
                    <button class="btn btn-cef btn-cef-create" wire:click="$dispatch('create')">
                        <i class="fas fa-plus"></i>
                    </button>
                @endcan
            </h3>
        </div>

        <div class="card-body">
            <p class="text-muted mb-2">
                Son las opciones que aparecen al marcar un domicilio como <strong>Entregado</strong>.
                Cada pedido queda con el medio con el que se pagó.
            </p>
            <livewire:delivery-payment-methods-table theme="bootstrap-4"/>
        </div>
    </div>
</div>

@push('script')
<script>
    document.addEventListener('livewire:init', () => {
        const done = (title) => Swal.fire({ icon: 'success', title, showConfirmButton: false, timer: 1500 });

        Livewire.on('open-create-modal', () => {
            window.dispatchEvent(new CustomEvent('toggle-loading', { detail: false }));
            $('#modal-create').modal();
        });

        Livewire.on('store', () => {
            $('#modal-create').modal('hide');
            done('Registro creado correctamente');
        });

        Livewire.on('open-edit-modal', () => {
            window.dispatchEvent(new CustomEvent('toggle-loading', { detail: false }));
            $('#modal-edit').modal();
        });

        Livewire.on('update', () => {
            $('#modal-edit').modal('hide');
            done('Registro actualizado correctamente');
        });

        Livewire.on('method-error', (event) => {
            Swal.fire({ icon: 'warning', title: 'No se pudo', text: event.message });
        });
    });
</script>
@endpush
