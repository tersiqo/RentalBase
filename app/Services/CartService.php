<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CartService
{
    /**
     * Hasilkan hash deterministik untuk item keranjang berdasarkan produk & periode sewa.
     */
    public static function makeHash(int $productId, string $startDate, string $endDate): string
    {
        return md5($productId . $startDate . $endDate);
    }

    /**
     * Ambil seluruh item keranjang aktif.
     * Untuk user yang sudah login, menyinkronkan keranjang persisten dari database (carts & cart_items)
     * dengan session sehingga item tidak hilang setelah logout dan login kembali.
     */
    public static function getCart(): array
    {
        $sessionCart = session()->get('cart', []);
        if (! is_array($sessionCart)) {
            $sessionCart = [];
        }

        if (! Auth::check()) {
            return $sessionCart;
        }

        $userId = (int) Auth::id();
        $dbCart = self::loadFromDatabase($userId);

        // Jika session punya item tambahan (misal ditambahkan sebelum login atau dari guest),
        // gabungkan ke keranjang database tanpa menimpa item yang sudah ada di DB.
        $merged = $dbCart;
        $hasNewSessionItems = false;

        foreach ($sessionCart as $hash => $item) {
            if (! is_array($item) || empty($item['product_id']) || empty($item['start_date']) || empty($item['end_date'])) {
                continue;
            }

            $normalizedHash = self::makeHash(
                (int) $item['product_id'],
                Carbon::parse($item['start_date'])->format('Y-m-d'),
                Carbon::parse($item['end_date'])->format('Y-m-d')
            );

            if (! isset($merged[$normalizedHash])) {
                $item['hash'] = $normalizedHash;
                $merged[$normalizedHash] = $item;
                $hasNewSessionItems = true;
            }
        }

        if ($hasNewSessionItems) {
            self::syncToDatabase($userId, $merged);
        }

        session()->put('cart', $merged);

        return $merged;
    }

    /**
     * Simpan seluruh isi keranjang ke session dan (jika user login) persisten ke database.
     */
    public static function putCart(array $cart): void
    {
        session()->put('cart', $cart);

        if (Auth::check()) {
            self::syncToDatabase((int) Auth::id(), $cart);
        }
    }

    /**
     * Muat item keranjang milik user dari tabel carts & cart_items.
     */
    protected static function loadFromDatabase(int $userId): array
    {
        $carts = Cart::where('user_id', $userId)
            ->with(['items.product'])
            ->get();

        $result = [];

        foreach ($carts as $cart) {
            foreach ($cart->items as $cartItem) {
                $product = $cartItem->product;
                if (! $product) {
                    continue;
                }

                $startDate = $cartItem->start_date instanceof Carbon
                    ? $cartItem->start_date->format('Y-m-d')
                    : Carbon::parse($cartItem->start_date)->format('Y-m-d');
                $endDate = $cartItem->end_date instanceof Carbon
                    ? $cartItem->end_date->format('Y-m-d')
                    : Carbon::parse($cartItem->end_date)->format('Y-m-d');

                $durationDays = max(1, (int) ($cartItem->duration_days ?: Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate))));
                $quantity = max(1, (int) $cartItem->quantity);
                $price = (float) $product->rental_price_per_day;
                $hash = self::makeHash((int) $product->id, $startDate, $endDate);

                $result[$hash] = [
                    'hash' => $hash,
                    'client_id' => (int) $cart->client_id,
                    'product_id' => (int) $product->id,
                    'name' => $product->name,
                    'price' => $price,
                    'deposit_fee' => (float) ($product->deposit_fee ?? 0),
                    'main_image' => $product->main_image,
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'duration_days' => $durationDays,
                    'quantity' => $quantity,
                    'subtotal' => $price * $durationDays * $quantity,
                ];
            }
        }

        return $result;
    }

    /**
     * Sinkronisasi state keranjang user ke tabel carts & cart_items.
     */
    protected static function syncToDatabase(int $userId, array $cart): void
    {
        $groupedByClient = [];

        foreach ($cart as $item) {
            if (! is_array($item) || empty($item['product_id']) || empty($item['start_date']) || empty($item['end_date'])) {
                continue;
            }

            $productId = (int) $item['product_id'];
            $clientId = isset($item['client_id']) ? (int) $item['client_id'] : null;

            if (! $clientId) {
                $clientId = Product::where('id', $productId)->value('client_id');
            }

            if (! $clientId) {
                continue;
            }

            $startDate = Carbon::parse($item['start_date'])->format('Y-m-d');
            $endDate = Carbon::parse($item['end_date'])->format('Y-m-d');
            $durationDays = max(1, (int) ($item['duration_days'] ?? Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate))));
            $quantity = max(1, (int) ($item['quantity'] ?? 1));
            $price = (float) ($item['price'] ?? 0);
            $subtotal = isset($item['subtotal']) ? (float) $item['subtotal'] : ($price * $durationDays * $quantity);

            $groupedByClient[$clientId][] = [
                'product_id' => $productId,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'duration_days' => $durationDays,
                'quantity' => $quantity,
                'subtotal' => $subtotal,
            ];
        }

        DB::transaction(function () use ($userId, $groupedByClient) {
            $existingCarts = Cart::where('user_id', $userId)->get()->keyBy('client_id');

            // Hapus cart item untuk tenant yang sudah tidak ada itemnya di keranjang
            foreach ($existingCarts as $clientId => $existingCart) {
                if (! isset($groupedByClient[$clientId])) {
                    $existingCart->items()->delete();
                }
            }

            foreach ($groupedByClient as $clientId => $items) {
                $cartModel = $existingCarts->get($clientId) ?? Cart::firstOrCreate([
                    'user_id' => $userId,
                    'client_id' => $clientId,
                ]);

                $keptIds = [];

                foreach ($items as $itemData) {
                    $existingItem = CartItem::where('cart_id', $cartModel->id)
                        ->where('product_id', $itemData['product_id'])
                        ->whereDate('start_date', $itemData['start_date'])
                        ->whereDate('end_date', $itemData['end_date'])
                        ->first();

                    if ($existingItem) {
                        $existingItem->update([
                            'duration_days' => $itemData['duration_days'],
                            'quantity' => $itemData['quantity'],
                            'subtotal' => $itemData['subtotal'],
                        ]);
                        $keptIds[] = $existingItem->id;
                    } else {
                        $created = CartItem::create([
                            'cart_id' => $cartModel->id,
                            'product_id' => $itemData['product_id'],
                            'start_date' => Carbon::parse($itemData['start_date'])->startOfDay(),
                            'end_date' => Carbon::parse($itemData['end_date'])->startOfDay(),
                            'duration_days' => $itemData['duration_days'],
                            'quantity' => $itemData['quantity'],
                            'subtotal' => $itemData['subtotal'],
                        ]);
                        $keptIds[] = $created->id;
                    }
                }

                CartItem::where('cart_id', $cartModel->id)
                    ->whereNotIn('id', $keptIds)
                    ->delete();
            }
        });
    }
}
