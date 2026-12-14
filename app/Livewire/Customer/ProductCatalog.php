<?php

namespace App\Livewire\Customer;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\On;
use Livewire\Attributes\Computed;
use App\Models\Product;
use App\Models\Order;
use App\Services\CartService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class ProductCatalog extends Component
{
    use WithPagination;

    public $client;
    public $categories;
    
    public $availableOnly = false;
    public $selectedCategory = null;
    public $minPrice = 0;
    public $maxPrice = 1000000;
    public $absoluteMaxPrice = 1000000;
    public $search = '';
    public $sort = 'terbaru';
    public $startDate = '';
    public $endDate = '';

    public $allProductsCount = 0;
    public $categoryCounts = [];

    public $showModal = false;
    public $modalProduct = null;
    public $modalStartDate = '';
    public $modalEndDate = '';
    public $modalQuantity = 1;
    public $modalAvailableUnits = 0;
    public $modalErrorMessage = null;

    public function mount($client, $categories)
    {
        $this->client = $client;
        $this->categories = $categories;

        $max = Product::where('client_id', $this->client->id)->max('rental_price_per_day');
        if ($max) {
            $this->maxPrice = (int)$max;
            $this->absoluteMaxPrice = (int)$max;
        }

        $this->allProductsCount = Product::where('client_id', $this->client->id)->where('status', 'aktif')->count();

        $this->categoryCounts = Product::where('client_id', $this->client->id)
            ->where('status', 'aktif')
            ->selectRaw('category_id, count(*) as count')
            ->groupBy('category_id')
            ->pluck('count', 'category_id')
            ->toArray();
    }

    public function updatedSearch() { $this->resetPage(); }

    public function updatedSelectedCategory()
    {
        $this->search = '';
        $this->resetPage();
    }

    public function clearSearch()
    {
        $this->search = '';
        $this->resetPage();
    }
    public function updatedAvailableOnly() { $this->resetPage(); }
    public function updatedMinPrice() { $this->resetPage(); }
    public function updatedMaxPrice() { $this->resetPage(); }
    public function updatedSort() { $this->resetPage(); }

    public function updatedStartDate()
    {
        if ($this->startDate && $this->endDate && $this->endDate <= $this->startDate) {
            $this->endDate = Carbon::parse($this->startDate)->addDay()->format('Y-m-d');
        }
        $this->resetPage();
    }

    public function updatedEndDate()
    {
        if ($this->startDate && $this->endDate && $this->endDate <= $this->startDate) {
            $this->startDate = Carbon::parse($this->endDate)->subDay()->format('Y-m-d');
        }
        $this->resetPage();
    }

    public function resetFilters()
    {
        $this->reset(['availableOnly', 'selectedCategory', 'search', 'sort', 'minPrice', 'maxPrice', 'startDate', 'endDate']);
        $this->maxPrice = $this->absoluteMaxPrice;
        $this->resetPage();
    }

    public function updatedModalStartDate()
    {
        if ($this->modalStartDate && $this->modalEndDate && $this->modalEndDate <= $this->modalStartDate) {
            $this->modalEndDate = Carbon::parse($this->modalStartDate)->addDay()->format('Y-m-d');
        }
        $this->checkModalAvailability();
    }

    public function updatedModalEndDate()
    {
        if ($this->modalStartDate && $this->modalEndDate && $this->modalEndDate <= $this->modalStartDate) {
            $this->modalStartDate = Carbon::parse($this->modalEndDate)->subDay()->format('Y-m-d');
        }
        $this->checkModalAvailability();
    }

    public function openAddToCartModal($productId)
    {
        $product = Product::where('id', $productId)
            ->where('client_id', $this->client->id)
            ->where('status', 'aktif')
            ->first();

        if (! $product) {
            return;
        }

        $this->modalProduct = $product;
        $this->modalStartDate = $this->startDate ?: Carbon::now()->addDay()->format('Y-m-d');
        $this->modalEndDate = ($this->endDate && $this->endDate > $this->modalStartDate)
            ? $this->endDate
            : Carbon::parse($this->modalStartDate)->addDays(2)->format('Y-m-d');
        $this->modalErrorMessage = null;

        $this->modalAvailableUnits = $product->getAvailableUnitsForPeriod($this->modalStartDate, $this->modalEndDate);
        $this->modalQuantity = $this->modalAvailableUnits > 0 ? 1 : 1;
        $this->showModal = true;
    }

    public function checkModalAvailability()
    {
        $this->modalErrorMessage = null;
        if ($this->modalProduct && $this->modalStartDate && $this->modalEndDate) {
            $this->modalAvailableUnits = $this->modalProduct->getAvailableUnitsForPeriod($this->modalStartDate, $this->modalEndDate);
            if ($this->modalQuantity > $this->modalAvailableUnits && $this->modalAvailableUnits > 0) {
                $this->modalQuantity = $this->modalAvailableUnits;
            }
        }
    }

    public function closeAddToCartModal()
    {
        $this->showModal = false;
        $this->modalProduct = null;
        $this->modalErrorMessage = null;
    }

    public function confirmModalAddToCart()
    {
        if (! $this->modalProduct || ! $this->modalStartDate || ! $this->modalEndDate) {
            return;
        }

        $start = Carbon::parse($this->modalStartDate);
        $end = Carbon::parse($this->modalEndDate);

        if ($end->lte($start)) {
            $this->modalErrorMessage = 'Tanggal selesai sewa minimal 1 hari (H+1) setelah tanggal mulai.';
            return;
        }

        $maxUnits = $this->modalProduct->getAvailableUnitsForPeriod($start, $end);
        $this->modalAvailableUnits = $maxUnits;

        $cart = CartService::getCart();
        $hash = md5($this->modalProduct->id . $start->format('Y-m-d') . $end->format('Y-m-d'));
        $existingQty = isset($cart[$hash]) ? (int) $cart[$hash]['quantity'] : 0;

        if ($maxUnits < 1) {
            $this->modalErrorMessage = 'Stok penuh pada rentang tanggal yang dipilih. Silakan pilih tanggal lain.';
            return;
        }

        if ($this->modalQuantity < 1 || ($existingQty + $this->modalQuantity) > $maxUnits) {
            $this->modalErrorMessage = "Jumlah unit melebihi stok tersedia pada tanggal tersebut (tersisa {$maxUnits} unit).";
            return;
        }

        $durationDays = max(1, (int) $start->diffInDays($end));
        $subtotal = $this->modalProduct->rental_price_per_day * $durationDays * $this->modalQuantity;

        if (isset($cart[$hash])) {
            $cart[$hash]['quantity'] += $this->modalQuantity;
            $cart[$hash]['subtotal'] = $this->modalProduct->rental_price_per_day * $cart[$hash]['duration_days'] * $cart[$hash]['quantity'];
        } else {
            $cart[$hash] = [
                'hash' => $hash,
                'client_id' => $this->client->id,
                'product_id' => $this->modalProduct->id,
                'name' => $this->modalProduct->name,
                'price' => $this->modalProduct->rental_price_per_day,
                'deposit_fee' => $this->modalProduct->deposit_fee,
                'main_image' => $this->modalProduct->main_image,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'duration_days' => $durationDays,
                'quantity' => $this->modalQuantity,
                'subtotal' => $subtotal,
            ];
        }

        CartService::putCart($cart);
        $this->dispatch('cart-updated');
        $this->showModal = false;

        $periodStr = $start->translatedFormat('d M') . ' - ' . $end->translatedFormat('d M Y');
        session()->flash('cart_success', "{$this->modalProduct->name} berhasil ditambahkan ke keranjang ({$periodStr})!");
    }

    public function quickAddToCart($productId)
    {
        $product = Product::where('id', $productId)
            ->where('client_id', $this->client->id)
            ->where('status', 'aktif')
            ->first();

        if (!$product) {
            session()->flash('error', 'Produk tidak ditemukan.');
            return;
        }

        $start = $this->startDate ? Carbon::parse($this->startDate)->startOfDay() : now()->addDay()->startOfDay();
        $end = $this->endDate ? Carbon::parse($this->endDate)->startOfDay() : $start->copy()->addDays(1);

        if ($end->lte($start)) {
            $end = $start->copy()->addDays(1);
        }

        $durationDays = max(1, (int) $start->diffInDays($end));
        $subtotal = $product->rental_price_per_day * $durationDays;

        $availableUnits = $product->getAvailableUnitsForPeriod($start, $end);
        $cart = CartService::getCart();
        $hash = md5($product->id . $start->format('Y-m-d') . $end->format('Y-m-d'));
        $currentQty = isset($cart[$hash]) ? (int) $cart[$hash]['quantity'] : 0;

        if ($availableUnits < 1 || ($currentQty + 1) > $availableUnits) {
            session()->flash('error', "Stok {$product->name} tidak mencukupi untuk periode tanggal tersebut (tersisa {$availableUnits} unit).");
            return;
        }

        if (isset($cart[$hash])) {
            $cart[$hash]['quantity'] += 1;
            $cart[$hash]['subtotal'] = $product->rental_price_per_day * $cart[$hash]['duration_days'] * $cart[$hash]['quantity'];
        } else {
            $cart[$hash] = [
                'hash' => $hash,
                'client_id' => $this->client->id,
                'product_id' => $product->id,
                'name' => $product->name,
                'price' => $product->rental_price_per_day,
                'deposit_fee' => $product->deposit_fee,
                'main_image' => $product->main_image,
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'duration_days' => $durationDays,
                'quantity' => 1,
                'subtotal' => $subtotal,
            ];
        }

        CartService::putCart($cart);
        $this->dispatch('cart-updated');

        $periodStr = $start->translatedFormat('d M') . ' - ' . $end->translatedFormat('d M Y');
        session()->flash('cart_success', "{$product->name} berhasil ditambahkan ke keranjang ({$periodStr})!");
    }

    #[Computed]
    public function products()
    {
        $productsQuery = Product::where('client_id', $this->client->id)
            ->where('status', 'aktif')
            ->with('category');

        $start = $this->startDate && $this->endDate
            ? Carbon::parse($this->startDate)->startOfDay()
            : Carbon::now()->startOfDay();
        $end = $this->startDate && $this->endDate
            ? Carbon::parse($this->endDate)->endOfDay()
            : Carbon::now()->endOfDay();

        $productsQuery->select('products.*')
            ->withCount(['units as total_units_count' => function ($query) {
                $query->allocatable();
            }])
            ->selectRaw('(
                SELECT COALESCE(SUM(oi.quantity), 0)
                FROM order_items oi
                JOIN orders o ON o.id = oi.order_id
                WHERE oi.product_id = products.id
                  AND o.client_id = products.client_id
                  AND o.status NOT IN (\'batal\', \'dibatalkan\', \'ditolak\', \'selesai\')
                  AND o.rental_start_date <= ?
                  AND o.rental_end_date >= ?
            ) as booked_units_count', [$end, $start]);

        if ($this->availableOnly) {
            $nonAllocatableStatuses = \App\Models\EquipmentUnit::NON_ALLOCATABLE_STATUSES;
            $statusPlaceholders = implode(', ', array_fill(0, count($nonAllocatableStatuses), '?'));

            $productsQuery->whereRaw("(
                (SELECT COUNT(*) FROM equipment_units eu WHERE eu.product_id = products.id AND eu.status NOT IN ({$statusPlaceholders}) AND eu.condition = 'baik')
                -
                (SELECT COALESCE(SUM(oi.quantity), 0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.product_id = products.id AND o.client_id = products.client_id AND o.status NOT IN ('batal', 'dibatalkan', 'ditolak', 'selesai') AND o.rental_start_date <= ? AND o.rental_end_date >= ?)
            ) > 0", array_merge($nonAllocatableStatuses, [$end, $start]));
        }

        if ($this->search) {
            $likeOperator = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $productsQuery->where(function($query) use ($likeOperator) {
                $query->where('name', $likeOperator, '%' . $this->search . '%')
                      ->orWhereHas('category', function($q) use ($likeOperator) {
                          $q->where('name', $likeOperator, '%' . $this->search . '%');
                      });
            });
        }

        if ($this->selectedCategory) {
            $productsQuery->where('category_id', $this->selectedCategory);
        }

        $productsQuery->whereBetween('rental_price_per_day', [(int) $this->minPrice, (int) $this->maxPrice]);

        if ($this->sort === 'termurah') {
            $productsQuery->orderBy('rental_price_per_day', 'asc');
        } elseif ($this->sort === 'termahal') {
            $productsQuery->orderBy('rental_price_per_day', 'desc');
        } elseif ($this->sort === 'abjad') {
            $productsQuery->orderBy('name', 'asc');
        } else {
            $productsQuery->orderBy('created_at', 'desc');
        }

        $paginated = $productsQuery->paginate(9);

        $paginated->getCollection()->transform(function ($item) {
            $item->available_units_count = max(0, (int)($item->total_units_count ?? 0) - (int)($item->booked_units_count ?? 0));
            return $item;
        });

        return $paginated;
    }

    #[Computed]
    public function heroShowcase(): array
    {
        $profile = $this->client->tenantProfile;
        if ($profile && $profile->hero_showcase_mode) {
            return [
                'mode' => $profile->hero_showcase_mode,
                'product_id' => $profile->hero_featured_product_id,
            ];
        }

        return Cache::get("tenant_hero_showcase_{$this->client->id}", [
            'mode' => 'illustration',
            'product_id' => null,
        ]);
    }

    #[Computed]
    public function heroShowcaseMode(): string
    {
        return $this->heroShowcase['mode'] ?? 'illustration';
    }

    #[Computed]
    public function featuredProduct(): ?Product
    {
        if ($this->heroShowcaseMode !== 'featured') {
            return null;
        }

        $specificId = $this->heroShowcase['product_id'] ?? null;

        if ($specificId) {
            $product = Product::with(['category'])
                ->where('id', $specificId)
                ->where('client_id', $this->client->id)
                ->where('status', 'aktif')
                ->first();

            if ($product) {
                $product->available_units_count = $product->getAvailableUnitsForPeriod($this->startDate, $this->endDate);
                return $product;
            }
        }

        // Automatic mode:
        // Prioritize: has available units, has main_image, then most popular (orderItems count) or latest
        $product = Product::with(['category'])
            ->withCount(['orderItems'])
            ->where('client_id', $this->client->id)
            ->where('status', 'aktif')
            ->orderByRaw("CASE WHEN main_image IS NOT NULL AND main_image != '' THEN 0 ELSE 1 END ASC")
            ->orderBy('order_items_count', 'desc')
            ->orderBy('created_at', 'desc')
            ->first();

        if ($product) {
            $product->available_units_count = $product->getAvailableUnitsForPeriod($this->startDate, $this->endDate);
        }

        return $product;
    }

    public function render()
    {
        return view('livewire.customer.product-catalog');
    }
}
