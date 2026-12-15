<div
    class="container-fluid"
    x-data="{ showLoading: false }"
    @toggle-loading.window="showLoading = $event.detail"
>
    {{-- Spinner --}}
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
            @include('orders.edit')
            @include('orders.view')
            @include('orders.close-delivery')
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
                    <h3 class="mb-0">Pedidos</h3>

                    {{-- Cierre del día de domicilios para la térmica --}}
                    <form action="{{ route('delivery-close.print') }}" method="GET" target="_blank"
                          class="form-inline mt-2 mt-md-0" style="gap:.4rem;">
                        <input type="date" name="date" value="{{ now()->toDateString() }}"
                               class="form-control form-control-sm" title="Día del cierre">
                        <button type="submit" class="btn btn-sm btn-outline-dark">
                            <i class="fas fa-print mr-1"></i> Imprimir cierre de domicilios
                        </button>
                    </form>
                </div>

                <div class="card-body">
                    <livewire:orders-table theme="bootstrap-4" />
                </div>
            </div>        
        </div>
    </div>
</div>
@push('css')
<style>
    .dropdown-item.disabled {
        pointer-events: none;
        opacity: 0.6;
    }

    .btn-outline-primary {
        transition: all .2s ease;
    }

    .btn-outline-primary:hover {
        transform: scale(1.02);
    }

    /* Barra de la tabla: buscador + filtros en línea + columnas/paginación */
    .orders-toolbar {
        gap: .75rem;
    }

    .orders-filters {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: .4rem;
        width: 100%;
    }

    .orders-filters__item {
        flex: 1 1 130px;
    }

    .orders-filters__item label {
        margin-bottom: .25rem !important;
        font-size: .75rem;
        font-weight: 600;
        line-height: 1;
        color: #6c757d;
    }

    .orders-filters__item .input-group {
        margin-bottom: 0 !important;
    }

    @media (min-width: 768px) {
        .orders-toolbar {
            align-items: flex-end;
        }

        .orders-toolbar > div:first-child {
            flex: 1 1 0;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: .4rem;
            min-width: 0;
        }

        .orders-toolbar > div:last-child {
            flex: 0 0 auto;
        }

        /* Los contenedores "desaparecen" para que buscador y filtros compartan la misma fila */
        .orders-toolbar > div:first-child > .input-group:not(:first-child),
        .orders-filters {
            display: contents;
        }

        .orders-toolbar > div:first-child > .input-group:first-child {
            flex: 1 1 155px;
            width: auto;
            max-width: 260px;
        }

        .orders-filters__item {
            flex: 1 1 98px;
            max-width: 180px;
        }

        .orders-filters__item--date {
            flex-basis: 122px;
        }

        .orders-toolbar .form-control {
            height: 34px;
            padding: .25rem .4rem;
            font-size: .85rem;
        }

        .orders-filters__clear {
            height: 34px;
            padding: 0 .6rem;
        }
    }
</style>
@endpush

@push('script')
<script>
        document.addEventListener('livewire:init', () => {
            Livewire.on('open-edit-modal', () => {
                window.dispatchEvent(new CustomEvent('toggle-loading', { detail: false }));
                $("#modal-edit").modal();
            });

            Livewire.on('update', () => {
            	$('#modal-edit').modal('hide');
                Swal.fire({
                  icon: 'success',
                  title: 'Registro actualizado correctamente',
                  showConfirmButton: false,
                  timer: 1500
                })
            });

            Livewire.on('open-close-delivery-modal', () => {
                window.dispatchEvent(new CustomEvent('toggle-loading', { detail: false }));
                $('#modal-close-delivery').modal();
            });

            Livewire.on('close-delivery-done', () => {
                $('#modal-close-delivery').modal('hide');
            });

            Livewire.on('open-view-modal', () => {
                window.dispatchEvent(new CustomEvent('toggle-loading', { detail: false }));
                $("#modal-view").modal();
            });

            Livewire.on('deleteOrder', id => {
                Swal.fire({
                    title: '¿Eliminar pedido?',
                    text: "No podrás revertir esto",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Sí',
                    cancelButtonText: 'No'
                }).then((result) => {
                    if (result.isConfirmed) {
                        Livewire.dispatch('confirmDeleteOrder', id);
                    }
                });
            });

            Livewire.on('success', event => {
                Swal.fire({
                    icon: 'success',
                    title: event.message,
                    timer: 1500,
                    showConfirmButton: false
                });
            });

            Livewire.on('order-error', event => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: event.message
                });
            });

            Livewire.on('check-order-focus', () => {
                let orderId = localStorage.getItem('order_focus_id');
                let filter  = localStorage.getItem('order_filter');

                if (filter === 'nuevo') {
                    Livewire.dispatch('apply-new-filter');
                }

                if (orderId) {
                    setTimeout(() => {
                        Livewire.dispatch('view-order', { id: orderId });
                        localStorage.removeItem('order_focus_id');
                    }, 500);
                }

                localStorage.removeItem('order_filter');
            });
        });     
    </script>
@endpush