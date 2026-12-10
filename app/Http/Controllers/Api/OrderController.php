<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    private function respond(bool $success, string $message, $data, int $status)
    {
        return response()->json([
            'success' => $success,
            'message' => $message,
            'data'    => $data,
        ], $status);
    }

    private function relations(): array
    {
        return ['item.images', 'buyer:id,name,phone', 'seller:id,name,phone'];
    }

    // GET /api/orders?role=buyer|seller : riwayat pembelian atau penjualan
    public function index(Request $request)
    {
        $request->validate([
            'role' => 'required|in:buyer,seller',
        ]);

        $column = $request->role === 'seller' ? 'seller_id' : 'buyer_id';

        $orders = Order::with($this->relations())
            ->where($column, $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->respond(true, 'Daftar pesanan', $orders, 200);
    }

    // POST /api/items/{id}/order : pembeli mengajukan pesanan
    public function store(Request $request, $id)
    {
        $validated = $request->validate([
            'note' => 'nullable|string|max:255',
        ]);

        $user = $request->user();

        [$status, $message, $order] = DB::transaction(function () use ($id, $user, $validated) {
            $item = Item::lockForUpdate()->find($id);

            if (!$item) {
                return [404, 'Barang tidak ditemukan', null];
            }
            if ((int) $item->seller_id === (int) $user->id) {
                return [403, 'Anda tidak bisa membeli barang sendiri', null];
            }
            if ($item->status !== 'tersedia') {
                return [409, 'Barang sedang tidak tersedia', null];
            }

            $order = Order::create([
                'item_id'   => $item->id,
                'buyer_id'  => $user->id,
                'seller_id' => $item->seller_id,
                'price'     => $item->price,
                'status'    => 'diajukan',
                'note'      => $validated['note'] ?? null,
            ]);

            $item->update(['status' => 'dipesan']);

            return [201, 'Pesanan berhasil diajukan', $order];
        });

        if ($order) {
            $order->load($this->relations());
        }

        return $this->respond($status === 201, $message, $order, $status);
    }

    // Perpindahan status yang dipakai accept, reject, cancel, dan complete
    private function transition(
        Request $request,
        $id,
        string $actor,      // 'seller' atau 'buyer'
        string $from,       // status yang diizinkan
        string $to,         // status pesanan baru
        ?string $itemStatus, // status barang baru (null = tidak diubah)
        string $successMessage
    ) {
        $user = $request->user();

        [$status, $message, $order] = DB::transaction(
            function () use ($id, $user, $actor, $from, $to, $itemStatus, $successMessage) {
                $order = Order::lockForUpdate()->find($id);

                if (!$order) {
                    return [404, 'Pesanan tidak ditemukan', null];
                }

                $ownerId = $actor === 'seller' ? $order->seller_id : $order->buyer_id;
                if ((int) $ownerId !== (int) $user->id) {
                    return [403, 'Anda tidak berhak mengubah pesanan ini', null];
                }

                if ($order->status !== $from) {
                    return [409, "Pesanan berstatus {$order->status}, tidak bisa diproses", null];
                }

                $order->update(['status' => $to]);

                if ($itemStatus !== null) {
                    Item::where('id', $order->item_id)->update(['status' => $itemStatus]);
                }

                return [200, $successMessage, $order];
            }
        );

        if ($order) {
            $order->load($this->relations());
        }

        return $this->respond($status === 200, $message, $order, $status);
    }

    // PUT /api/orders/{id}/accept : penjual menerima
    public function accept(Request $request, $id)
    {
        return $this->transition($request, $id, 'seller', 'diajukan', 'diproses', null, 'Pesanan diterima');
    }

    // PUT /api/orders/{id}/reject : penjual menolak, barang tersedia lagi
    public function reject(Request $request, $id)
    {
        return $this->transition($request, $id, 'seller', 'diajukan', 'ditolak', 'tersedia', 'Pesanan ditolak');
    }

        // PUT /api/orders/{id}/cancel : batal. Pembeli saat 'diajukan';
    // pembeli atau penjual saat 'diproses'. Barang tersedia lagi.
    public function cancel(Request $request, $id)
    {
        $user = $request->user();

        [$status, $message, $order] = DB::transaction(function () use ($id, $user) {
            $order = Order::lockForUpdate()->find($id);

            if (!$order) {
                return [404, 'Pesanan tidak ditemukan', null];
            }

            $isBuyer  = (int) $order->buyer_id === (int) $user->id;
            $isSeller = (int) $order->seller_id === (int) $user->id;

            if (!$isBuyer && !$isSeller) {
                return [403, 'Anda tidak berhak mengubah pesanan ini', null];
            }

            $allowed = ($order->status === 'diajukan' && $isBuyer)
                || $order->status === 'diproses';

            if (!$allowed) {
                return [409, "Pesanan berstatus {$order->status}, tidak bisa dibatalkan", null];
            }

            $order->update(['status' => 'dibatalkan']);
            Item::where('id', $order->item_id)->update(['status' => 'tersedia']);

            return [200, 'Pesanan dibatalkan', $order];
        });

        if ($order) {
            $order->load($this->relations());
        }

        return $this->respond($status === 200, $message, $order, $status);
    }
    
    // PUT /api/orders/{id}/complete : penjual menandai selesai, barang terjual
    public function complete(Request $request, $id)
    {
        return $this->transition($request, $id, 'seller', 'diproses', 'selesai', 'terjual', 'Pesanan selesai');
    }
}