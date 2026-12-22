<div class="container-fluid">

    <div class="alert alert-info">
        Costo real de cada plato, calculado con el costo promedio vigente de sus ingredientes (reventa vinculada
        o ficha técnica cargada). Los pendientes se ordenan por defecto según cuántas veces se han vendido sin
        afectar inventario, para cargar primero los que más se venden.
    </div>

    <div class="card">
        <div class="card-header">
            <h3>Costo de Platos</h3>
        </div>
        <div class="card-body">
            <livewire:inventory.dish-costs-table theme="bootstrap-4" />
        </div>
    </div>

</div>
