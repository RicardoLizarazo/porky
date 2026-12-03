<?php

namespace App\Livewire;

use Livewire\Component;
use App\Models\Order;
use App\Models\OrderDetail;
use App\Models\Product;
use App\Models\Category;
use App\Models\Customer;
use App\Models\TypeOrder;
use App\Models\StatusOrder;
use App\Models\User;
use App\Models\KitchenOrderDetail;
use App\Models\DeliveryPaymentMethod;
use App\Services\Delivery\DeliveryPayments;
use App\Services\Inventory\SalesInventorySync;
use App\Services\Picadas\PicadaComposer;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class Orders extends Component
{
    public $order_id;

    public $customer_id;
    public $type_id;
    public $status_id;
    public $payment_method;
    public $delivery_payments = [];
    public $comment;
    public $indication;
    public $delivery_user_id;

    public $category_id = null;

    public $order;
    public $items = [];

    public $customer_name;
    public $customer_phone;
    public $customer_address;
    public $type_name;
    public $status_name;
    public $status_color;
    public $delivery_name;
    public $ordered_at;

    public $details = [];

    public $subtotal = 0;
    public $total = 0;
    public $delivery_cost = 9000;
    public $packaging_total = 0;
    
    public $is_table_order = false;
    public $table_name;
    public $floor_name;
    public $waiter_name;
    public $payments = [];
    public $tip = 0;
    public $is_paid = false;
    public $cancelledItems = [];

    // Medios de pago de un domicilio (al marcarlo Entregado o para corregirlos)
    public $closing_order_id;
    public $closing_deliver = false;
    public $closing_payments = [];
    public $closing_summary = [];

    /*
    |--------------------------------------------------------------------------
    | RENDER
    |--------------------------------------------------------------------------
    */

    public function mount()
    {
        if (!Auth::user()?->can('orders.view')) {
            abort(403, 'No tienes permiso para acceder a esta secci��n.');
        }

        $this->dispatch('check-order-focus');
    }

    public function render()
    {
        return view('orders.index', [
            'customers' => Customer::pluck('name', 'id'),
            'categories' => Category::all(),
            'products' => Product::with('category')->where('is_active', true)->get()->groupBy('category.name'),
            'statuses' => StatusOrder::pluck('name', 'id'),
            'types' => TypeOrder::pluck('name', 'id'),
            'deliveryUsers' => User::pluck('name', 'id'),
            'closingMethods' => $this->closing_order_id
                ? DeliveryPaymentMethod::optionsFor(Order::find($this->closing_order_id))
                : collect(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | RESET
    |--------------------------------------------------------------------------
    */

    public function resetInput()
    {
        $this->reset([
            'order_id',
            'customer_id',
            'type_id',
            'status_id',
            'payment_method',
            'delivery_payments',
            'comment',
            'indication',
            'items',
            'order'
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CREAR
    |--------------------------------------------------------------------------
    */

    #[On('create')]
    public function create()
    {
        $this->resetInput();
        $this->dispatch('open-create-modal');
    }

    /*
    |--------------------------------------------------------------------------
    |  VER PEDIDO (FACTURA)
    |--------------------------------------------------------------------------
    */

    #[On('view-order')]
    public function viewOrder($id)
    {
        $order = Order::with([
            'customer.defaultAddress',
            'details.components.unit',
            'status',
            'type',
            'delivery',
            'user',          // mesero
            'diningTable',
            'floor',
            'payments',
        ])->findOrFail($id);
    
        $this->order_id = $order->id;
    
        $this->customer_name = $order->customer?->name;
        $this->customer_phone = $order->customer?->telephone;
        $this->customer_address = $order->customer?->full_address;
    
        $this->type_name = $order->type?->name;
        $this->status_name = $order->status_badge['name'];
        $this->status_color = $order->status_badge['color'];
    
        $this->payment_method = $order->payment_method;
        $this->delivery_payments = $order->deliveryPayments()->with('method')->get()
            ->map(fn ($p) => ['name' => $p->method?->name, 'amount' => (float) $p->amount])
            ->all();
        $this->delivery_name = $order->delivery_name;
        $this->ordered_at = optional($order->ordered_at)->format('d/m/Y H:i');
    
        $this->subtotal = $order->subtotal;
        $this->total = $order->total;
        $this->delivery_cost = $order->delivery_cost;
        $this->packaging_total = $order->packaging_total ?? 0;
    
        // CARGAR OBSERVACIONES
        $this->comment = $order->comment;
        $this->indication = $order->indication;
    
        // detalle tipo factura
        $this->details = $order->details->map(function ($item) {
            return [
                'name' => $item->product_name,
                'qty' => $item->quantity,
                'price' => $item->price,
                'subtotal' => $item->subtotal,
                'comment' => $item->comment,
                'base_price' => $item->base_price,
                'modifications' => $item->modification_lines,
            ];
        })->toArray();
        
        // ---- INFO DE MESA ----
        $this->is_table_order = ! is_null($order->table_id);
        
        $this->table_name  = $order->diningTable?->name ?? ($order->table_id ? 'Mesa ' . $order->table_id : null);
        $this->floor_name  = $order->floor?->name;
        $this->waiter_name = $order->user?->name ?? 'Sin asignar';
        
        $this->tip     = $order->tip ?? 0;
        $this->is_paid = (bool) $order->is_paid;
        
        // ---- FORMAS DE PAGO REALES ----
        $this->payments = $order->payments->map(function ($p) {
            return [
                'method' => $p->payment_method,
                'amount' => $p->amount,
            ];
        })->toArray();

        // ---- PRODUCTOS CANCELADOS (ya enviados a cocina y luego
        // eliminados del pedido) ----
        // El OrderDetail original ya no existe (se borr��), as�� que la
        // ��nica fuente de este historial es kitchen_order_details.
        $this->cancelledItems = $this->is_table_order
            ? KitchenOrderDetail::whereHas('kitchenOrder', function ($q) use ($order) {
                    $q->where('order_id', $order->id);
                })
                ->where('status', 'cancelled')
                ->with('resolvedBy')
                ->orderByDesc('ready_at')
                ->get()
                ->map(function ($item) {
                    return [
                        'product_name' => $item->product_name,
                        'quantity'     => $item->quantity,
                        'subtotal'     => $item->subtotal,
                        'cancelled_by' => $item->resolvedBy?->name,
                        'cancelled_at' => $item->ready_at
                            ? \Carbon\Carbon::parse($item->ready_at)->format('d/m/Y h:i A')
                            : '',
                    ];
                })
                ->toArray()
            : [];
    
        $this->dispatch('open-view-modal');
    }

    /*
    |--------------------------------------------------------------------------
    | EDITAR PEDIDO
    |--------------------------------------------------------------------------
    */

    #[On('edit-order')]
    public function editOrder($id)
    {
        $order = Order::with('details.components.unit')->findOrFail($id);

        $this->order_id = $order->id;
        $this->customer_id = $order->customer_id;
        $this->type_id = $order->type_id;
        $this->status_id = $order->status_id;
        $this->payment_method = $order->payment_method;
        $this->delivery_user_id = $order->delivery_user_id;
        $this->comment = $order->comment;
        $this->indication = $order->indication;
        $this->delivery_cost = $order->delivery_cost ?? 0;

        // Obtener productos
        $productIds = $order->details->pluck('product_id')->toArray();
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');

        // Una entrada por línea del pedido: puede haber varias del mismo
        // producto (picadas armadas distinto).
        $items = [];
        foreach ($order->details as $detail) {
            $product = $products[$detail->product_id] ?? null;
            $items['d' . $detail->id] = [
                'detail_id'      => $detail->id,
                'product_id'     => $detail->product_id,
                'name'           => $detail->product_name,
                'price'          => (float) ($detail->manual_price ?? $detail->price),
                'packaging_cost' => $product?->packaging_cost ?? 0,
                'qty'            => $detail->quantity,
                'is_picada'      => (bool) $product?->is_picada && !$detail->sent_to_kitchen,
                'selection'      => $detail->components->isNotEmpty()
                    ? (new PicadaComposer())->selectionFrom($detail)
                    : null,
                'modifications'  => $detail->modification_lines,
            ];
        }

        $this->items = $items;
        $this->calculateTotals();
        
        $this->dispatch('open-edit-modal');
    }

    /*
    |--------------------------------------------------------------------------
    | CAMBIAR ESTADO
    |--------------------------------------------------------------------------
    */

    #[On('change-status')]
    public function changeStatus($id, $status)
    {
        $order = Order::findOrFail($id);

        // Un domicilio se cierra eligiendo con qué pagó
        if ((int) $status === Order::STATUS_DELIVERED && $order->table_id === null) {
            $this->openCloseDelivery($order->id);
            return;
        }

        $this->applyStatus($order, (int) $status);

        $this->dispatch('refreshDatatable');
        $this->dispatch('success', message: 'Estado actualizado correctamente');
    }

    private function applyStatus(Order $order, int $status): void
    {
        $previousStatus = (int) $order->status_id;

        DB::transaction(function () use ($order, $status, $previousStatus) {
            $order->update(['status_id' => $status]);

            (new SalesInventorySync())->syncOrderStatusChange($order, $previousStatus, $status);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | MEDIOS DE PAGO DEL DOMICILIO (uno o varios, con su valor)
    |--------------------------------------------------------------------------
    */

    /** Marcar Entregado: se registra con qué pagó (puede ser con varios medios). */
    #[On('close-delivery')]
    public function openCloseDelivery($id)
    {
        $this->openPayments($id, true);
    }

    /** Corregir los medios de pago sin cambiar el estado. */
    #[On('edit-payments')]
    public function openEditPayments($id)
    {
        $this->openPayments($id, false);
    }

    private function openPayments($id, bool $deliver): void
    {
        $order = Order::with('customer')->findOrFail($id);

        if ($order->table_id !== null) {
            return;
        }

        $this->closing_order_id = $order->id;
        $this->closing_deliver = $deliver && (int) $order->status_id !== Order::STATUS_DELIVERED;
        $this->closing_payments = $order->deliveryPayments()->get()
            ->map(fn ($p) => ['method_id' => $p->delivery_payment_method_id, 'amount' => DeliveryPayments::money($p->amount)])
            ->all();
        $this->closing_summary = [
            'customer' => $order->customer?->name ?? 'Sin cliente',
            'total' => (float) $order->total,
            'status' => $order->status_badge['name'] ?? '',
        ];

        if (!$this->closing_payments) {
            $default = DeliveryPaymentMethod::default();
            $this->closing_payments = [['method_id' => $default?->id, 'amount' => DeliveryPayments::money($order->total)]];
        }

        $this->resetValidation();
        $this->dispatch('open-close-delivery-modal');
    }

    /** Agrega otro medio con lo que falta por pagar. */
    public function addPaymentLine(): void
    {
        $used = collect($this->closing_payments)->pluck('method_id')->map(fn ($id) => (int) $id);
        $next = DeliveryPaymentMethod::active()->ordered()->get()->first(fn ($m) => !$used->contains($m->id));

        $this->closing_payments[] = [
            'method_id' => $next?->id,
            'amount' => DeliveryPayments::money(max(0, $this->closingRemaining())),
        ];
    }

    public function removePaymentLine($index): void
    {
        if (count($this->closing_payments) > 1) {
            unset($this->closing_payments[$index]);
            $this->closing_payments = array_values($this->closing_payments);
        }
    }

    /** Pone en esta línea lo que falta para completar el total. */
    public function fillRemaining($index): void
    {
        if (!isset($this->closing_payments[$index])) {
            return;
        }

        $current = DeliveryPayments::parseAmount($this->closing_payments[$index]['amount']);
        $this->closing_payments[$index]['amount'] = DeliveryPayments::money(max(0, $current + $this->closingRemaining()));
    }

    /** Lo que falta (positivo) o sobra (negativo) para el total del pedido. */
    public function closingRemaining(): float
    {
        $paid = collect($this->closing_payments)->sum(fn ($l) => DeliveryPayments::parseAmount($l['amount'] ?? 0));

        return round(($this->closing_summary['total'] ?? 0) - $paid, 2);
    }

    public function confirmCloseDelivery()
    {
        $order = Order::findOrFail($this->closing_order_id);
        $error = null;

        DB::transaction(function () use ($order, &$error) {
            $error = (new DeliveryPayments())->save($order, $this->closing_payments);

            if (!$error && $this->closing_deliver) {
                $this->applyStatus($order->fresh(), Order::STATUS_DELIVERED);
            }
        });

        if ($error) {
            $this->addError('closing_payments', $error);
            return;
        }

        $summary = $order->fresh()->payment_method;
        $delivered = $this->closing_deliver;

        $this->reset(['closing_order_id', 'closing_deliver', 'closing_payments', 'closing_summary']);

        $this->dispatch('close-delivery-done');
        $this->dispatch('refreshDatatable');
        $this->dispatch('success', message: ($delivered ? 'Domicilio entregado · ' : 'Medios de pago guardados · ') . $summary);
    }

    /*
    |--------------------------------------------------------------------------
    |  ELIMINAR
    |--------------------------------------------------------------------------
    */

    #[On('confirmDeleteOrder')]
    public function deleteOrder($id)
    {
        $order = Order::with('details')->findOrFail($id);

        DB::transaction(function () use ($order) {
            (new SalesInventorySync())->reverseAllForOrder($order);

            $order->delete();
        });

        $this->dispatch('refreshDatatable');
        $this->dispatch('success', message: 'Pedido eliminado correctamente');
    }

    /*
    |--------------------------------------------------------------------------
    | MANEJO DE ITEMS
    |--------------------------------------------------------------------------
    */

    public function addProduct($productId)
    {
        $product = Product::findOrFail($productId);

        // Se suma a la línea normal del producto; nunca a una picada armada
        $key = collect($this->items)->search(
            fn ($item) => (int) $item['product_id'] === (int) $product->id && empty($item['selection'])
        );

        $items = $this->items;

        if ($key !== false) {
            $items[$key]['qty']++;
        } else {
            $items['n' . uniqid()] = $this->newItem($product);
        }

        $this->items = $items;
        $this->calculateTotals();
    }

    private function newItem(Product $product): array
    {
        return [
            'detail_id'      => null,
            'product_id'     => $product->id,
            'name'           => $product->name,
            'price'          => (float) $product->price,
            'packaging_cost' => (float) ($product->packaging_cost ?? 0),
            'qty'            => 1,
            'is_picada'      => $product->is_picada,
            'selection'      => null,
            'modifications'  => [],
        ];
    }

    public function removeItem($key)
    {
        $items = $this->items;

        if (isset($items[$key])) {
            unset($items[$key]);
        }

        $this->items = $items;
        $this->calculateTotals();
    }

    public function updateQty($key, $qty)
    {
        $items = $this->items;

        if ($qty <= 0) {
            unset($items[$key]);
        } else {
            // Asegurar que se mantienen todas las propiedades del item
            if (isset($items[$key])) {
                $items[$key]['qty'] = (int) $qty;
            }
        }

        $this->items = $items;
        $this->calculateTotals();
    }

    /*
    |--------------------------------------------------------------------------
    | PICADAS A LA MEDIDA
    |--------------------------------------------------------------------------
    */

    public function customizePicada($key)
    {
        $item = $this->items[$key] ?? null;

        if (!$item) {
            return;
        }

        $this->dispatch(
            'abrir-picada',
            productId: $item['product_id'],
            ref: (string) $key,
            selection: $item['selection'] ?? [],
            notice: $item['qty'] > 1
                ? "Hay {$item['qty']} iguales: el cambio se aplica a una sola."
                : null,
        );
    }

    #[On('picada-armada')]
    public function savePicada($productId, $ref, $selection)
    {
        $items = $this->items;

        if ($ref === null || !isset($items[$ref])) {
            return;
        }

        $product = Product::findOrFail($items[$ref]['product_id']);

        try {
            $result = (new PicadaComposer())->calculateOrFail($product, (array) $selection);
        } catch (\InvalidArgumentException $e) {
            $this->dispatch('picada-error', message: $e->getMessage());
            return;
        }

        $key = $ref;

        if ($items[$ref]['qty'] > 1) {
            $items[$ref]['qty']--;
            $key = 'n' . uniqid();
            $items[$key] = $this->newItem($product);
        }

        $items[$key]['price'] = $result['price'];
        $items[$key]['selection'] = $result['changed'] ? $result['selection'] : null;
        $items[$key]['modifications'] = $result['changed'] ? $result['modifications'] : [];
        $items[$key]['recompose'] = true;

        $this->items = $items;
        $this->calculateTotals();
    }

    /*
    |--------------------------------------------------------------------------
    | CALCULOS
    |--------------------------------------------------------------------------
    */
    public function calculateTotals()
    {
        $this->subtotal = collect($this->items)->sum(function ($item) {
            return (int)($item['price'] ?? 0) * (int)($item['qty'] ?? 0);
        });
        
        $this->packaging_total = collect($this->items)->sum(function ($item) {
            return ((int)($item['packaging_cost'] ?? 0)) * (int)($item['qty'] ?? 0);
        });
        
        $this->total = $this->subtotal + $this->packaging_total + ((int)($this->delivery_cost ?? 0));
    }

    /*
    |--------------------------------------------------------------------------
    | CREAR PEDIDO
    |--------------------------------------------------------------------------
    */

    public function store()
    {
        if (empty($this->items)) {
            $this->dispatch('error', message: 'Debe agregar productos');
            return;
        }

        $this->calculateTotals();

        $order = Order::create([
            'customer_id'   => $this->customer_id,
            //'user_id'       => auth()->id(),
            'type_id'       => $this->type_id,
            'status_id'     => 1,
            'subtotal'      => $this->subtotal,
            'packaging_total' => $this->packaging_total,
            'delivery_cost'   => $this->delivery_cost,
            'total'         => $this->total,
            'total_items'   => count($this->items),
            'comment'       => $this->comment,
            'indication'    => $this->indication,
            'ordered_at'    => now(),
        ]);

        foreach ($this->items as $item) {
            $detail = $order->details()->create([
                'product_id'   => $item['product_id'],
                'product_name' => $item['name'],
                'price'        => $item['price'],
                'quantity'     => $item['qty'],
                'subtotal'     => $item['price'] * $item['qty'],
            ]);

            $this->storePicada($detail, $item);
        }

        if ($method = DeliveryPaymentMethod::default()) {
            (new DeliveryPayments())->setSingle($order, $method);
        }

        $this->dispatch('store');
        $this->dispatch('refreshDatatable');
    }

    /*
    |--------------------------------------------------------------------------
    | ACTUALIZAR PEDIDO
    |--------------------------------------------------------------------------
    */

    /** Guarda la composición de una picada armada o cambiada en esta edición. */
    private function storePicada(OrderDetail $detail, array $item): void
    {
        if (empty($item['recompose'])) {
            return;
        }

        $composer = new PicadaComposer();

        $composer->store(
            $detail,
            $composer->calculateOrFail($detail->product, $item['selection'] ?? [])
        );
    }

    public function update()
    {
        $order = Order::findOrFail($this->order_id);

        $this->calculateTotals();

        DB::transaction(function () use ($order) {
            $order->update([
                'customer_id'     => $this->customer_id,
                'type_id'         => $this->type_id,
                'status_id'       => $this->status_id,
                'subtotal'        => $this->subtotal,
                'packaging_total' => $this->packaging_total,
                'delivery_cost'   => $this->delivery_cost,
                'total'           => $this->total,
                'total_items'     => count($this->items),
                'comment'         => $this->comment,
                'indication'      => $this->indication,
            ]);

            $sync = new SalesInventorySync();
            $previousDetails = $order->details()->get();

            // Unidades que nunca se descontaron (p. ej. pedido anterior al
            // inventario): siguen sin descontarse, sólo cuenta lo que se agregue.
            $neverDiscounted = $previousDetails
                ->reject(fn ($detail) => $sync->hasSaleMovements(OrderDetail::class, $detail->id))
                ->groupBy('product_id')
                ->map(fn ($details) => (int) $details->sum('quantity'));

            $hadDomicilioPackaging = $sync->hasSaleMovements(Order::class, $order->id);

            // Reponer lo que habían descontado y eliminar las líneas quitadas.
            // Las que siguen se conservan: guardan el contenido de la picada y
            // su relación con cocina.
            $keptIds = collect($this->items)->pluck('detail_id')->filter()->all();
            $discountedIds = [];

            foreach ($previousDetails as $detail) {
                if ($sync->hasSaleMovements(OrderDetail::class, $detail->id)) {
                    $discountedIds[] = $detail->id;
                }

                $sync->reverseAllForReference(OrderDetail::class, $detail->id);

                if (!in_array($detail->id, $keptIds)) {
                    $detail->delete();
                }
            }

            // Guardar las líneas y descontar sus cantidades
            foreach ($this->items as $item) {
                $detail = $item['detail_id'] ? $previousDetails->firstWhere('id', $item['detail_id']) : null;

                if ($detail) {
                    $unitPrice = $detail->manual_price ?? $detail->price;

                    $detail->update([
                        'quantity' => $item['qty'],
                        'subtotal' => $unitPrice * $item['qty'],
                    ]);
                } else {
                    $detail = $order->details()->create([
                        'product_id'   => $item['product_id'],
                        'product_name' => $item['name'],
                        'price'        => $item['price'],
                        'quantity'     => $item['qty'],
                        'subtotal'     => $item['price'] * $item['qty'],
                    ]);
                }

                $this->storePicada($detail, $item);

                $units = (int) $item['qty'];

                if (!in_array($detail->id, $discountedIds)) {
                    $notDiscounted = min($units, $neverDiscounted[$item['product_id']] ?? 0);
                    $neverDiscounted[$item['product_id']] = ($neverDiscounted[$item['product_id']] ?? 0) - $notDiscounted;
                    $units -= $notDiscounted;
                }

                if ($units > 0) {
                    $sync->adjustProductStock($detail, $units);
                }

                if (preg_match('/EMPAQUE=(\d+)/', $detail->comment ?? '', $matches)
                    && in_array($detail->id, $discountedIds)) {
                    $sync->syncLinePackaging($detail, min((int) $matches[1], (int) $item['qty']));
                }
            }

            if ($hadDomicilioPackaging) {
                empty($this->items)
                    ? $sync->reverseAllForReference(Order::class, $order->id)
                    : $sync->applyDomicilioPackaging($order->load('details'));
            }

            if ((int) $this->status_id === Order::STATUS_CANCELLED) {
                $sync->reverseAllForOrder($order->load('details'));
            }
        });

        // Con un solo medio, ese medio toma el nuevo total
        $paymentWarning = $order->table_id === null
            ? (new DeliveryPayments())->totalChanged($order->fresh())
            : null;

        $this->dispatch('update');
        $this->dispatch('refreshDatatable');

        $paymentWarning
            ? $this->dispatch('order-error', message: $paymentWarning)
            : $this->dispatch('success', message: 'Pedido actualizado correctamente');
    }

    public function updatedDeliveryCost($value)
    {
        $this->delivery_cost = (float) $value;
        $this->calculateTotals();
    }

    #[On('change-delivery')]
    public function changeDelivery($id, $delivery)
    {
        $order = Order::findOrFail($id);

        $order->update([
            'delivery_user_id' => $delivery
        ]);

        $this->dispatch('refreshDatatable');
        $this->dispatch('success', message: 'Domiciliario actualizado');
    }


    #[On('apply-new-filter')]
    public function applyNewFilter()
    {
        $statusNuevoId = \App\Models\StatusOrder::where('name', 'Pendiente')->value('id');

        $this->status_id = $statusNuevoId;

        $this->dispatch('refreshDatatable');
    }
}