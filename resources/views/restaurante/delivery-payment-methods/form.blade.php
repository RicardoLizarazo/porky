{{-- Modal de crear/editar. $mode: create | edit --}}
<div class="modal fade" id="modal-{{ $mode }}" tabindex="-1" wire:ignore.self>
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h4 class="modal-title">
                    <i class="fas fa-wallet mr-2"></i>
                    {{ $mode === 'create' ? 'Nuevo medio de pago' : 'Editar medio de pago' }}
                </h4>
                <button type="button" class="close text-white" data-dismiss="modal">
                    <span>&times;</span>
                </button>
            </div>

            <form wire:submit.prevent="{{ $mode === 'create' ? 'store' : 'update' }}">
                <div class="modal-body">

                    <div class="form-group">
                        <label class="font-weight-bold">Nombre</label>
                        <input type="text"
                               class="form-control @error('name') is-invalid @enderror"
                               placeholder="Ej: Nequi"
                               maxlength="60"
                               wire:model.defer="name">
                        @error('name') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        @if($mode === 'edit')
                            <small class="text-muted">Si lo renombras, los pedidos que ya lo tienen quedan con el nombre nuevo.</small>
                        @endif
                    </div>

                    <div class="form-group">
                        <label class="font-weight-bold">Orden</label>
                        <input type="number" min="0" max="999"
                               class="form-control @error('sort_order') is-invalid @enderror"
                               wire:model.defer="sort_order">
                        @error('sort_order') <span class="invalid-feedback">{{ $message }}</span> @enderror
                        <small class="text-muted">Posición en la que aparece al cerrar un domicilio. El primero activo es el que se asigna a los pedidos nuevos.</small>
                    </div>

                    <div class="custom-control custom-switch">
                        <input type="checkbox" class="custom-control-input" id="active_{{ $mode }}" wire:model.defer="is_active">
                        <label class="custom-control-label" for="active_{{ $mode }}">Activo</label>
                    </div>
                    <small class="text-muted">Inactivo: no aparece para elegir, pero los pedidos que ya lo tienen lo conservan.</small>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-cef btn-cef-cancel" data-dismiss="modal">
                        <i class="fas fa-times mr-1"></i> Cancelar
                    </button>

                    <button type="submit" class="btn btn-cef btn-cef-create">
                        <span wire:loading.remove wire:target="store,update">
                            <i class="fas fa-save mr-1"></i> Guardar
                        </span>
                        <span wire:loading wire:target="store,update">
                            <span class="spinner-border spinner-border-sm"></span> Guardando...
                        </span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
