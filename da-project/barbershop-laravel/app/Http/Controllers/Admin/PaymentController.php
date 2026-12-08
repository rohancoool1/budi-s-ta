<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Order;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function confirmCash(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $payment = $this->payments->confirmCash($order, $request->user());

        if ($request->expectsJson()) {
            $order->refresh()->load('booking');

            return response()->json([
                'message' => "Pembayaran tunai transaksi #{$order->id} berhasil dikonfirmasi.",
                'order' => [
                    'id' => $order->id,
                    'status' => $order->status,
                    'payment_status' => $order->payment_status,
                    'workflow_status' => $order->workflow_status,
                    'workflow_label' => $order->workflow_label,
                ],
                'booking' => $order->booking ? [
                    'id' => $order->booking->id,
                    'status' => $order->booking->status,
                    'workflow_label' => $order->booking->workflow_label,
                ] : null,
                'payment' => [
                    'id' => $payment->id,
                    'status' => $payment->status,
                ],
            ]);
        }

        return to_route('admin.resources.edit', ['resource' => 'orders', 'record' => $order])
            ->with('success', "Pembayaran tunai transaksi #{$order->id} berhasil dikonfirmasi.");
    }

    public function confirmDeposit(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $payment = $this->payments->confirmDeposit($order, $request->user());
        $order->refresh()->load('booking');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "DP 50% transaksi #{$order->id} berhasil dikonfirmasi.",
                'order' => [
                    'id' => $order->id,
                    'status' => $order->status,
                    'payment_status' => $order->payment_status,
                    'workflow_status' => $order->workflow_status,
                    'workflow_label' => $order->workflow_label,
                ],
                'booking' => $order->booking ? [
                    'id' => $order->booking->id,
                    'status' => $order->booking->status,
                    'workflow_label' => $order->booking->workflow_label,
                ] : null,
                'payment' => ['id' => $payment->id, 'status' => $payment->status],
            ]);
        }

        return back()->with('success', "DP 50% transaksi #{$order->id} berhasil dikonfirmasi dan jadwal telah dikunci.");
    }

    public function complete(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $order = DB::transaction(function () use ($order): Order {
            $lockedOrder = Order::query()->with('booking')->lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->payment_status !== 'paid') {
                throw ValidationException::withMessages([
                    'status' => 'Transaksi hanya dapat diselesaikan setelah pembayaran dikonfirmasi lunas.',
                ]);
            }

            if ($lockedOrder->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'status' => 'Transaksi yang dibatalkan tidak dapat diselesaikan.',
                ]);
            }

            if ($lockedOrder->status !== 'completed') {
                $lockedOrder->update(['status' => 'completed']);
            }

            if ($lockedOrder->booking && $lockedOrder->booking->status !== 'completed') {
                $lockedOrder->booking->update(['status' => 'completed']);
            }

            return $lockedOrder->refresh()->load('booking');
        }, 3);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Transaksi #{$order->id} berhasil diselesaikan.",
                'order' => [
                    'id' => $order->id,
                    'status' => $order->status,
                    'payment_status' => $order->payment_status,
                    'workflow_status' => $order->workflow_status,
                    'workflow_label' => $order->workflow_label,
                ],
                'booking' => $order->booking ? [
                    'id' => $order->booking->id,
                    'status' => $order->booking->status,
                    'workflow_label' => $order->booking->workflow_label,
                ] : null,
            ]);
        }

        return back()->with('success', "Transaksi #{$order->id} berhasil diselesaikan.");
    }

    public function cancelBooking(Request $request, Order $order): RedirectResponse
    {
        $request->validate([
            'refund_confirmed' => ['nullable', 'accepted'],
        ]);

        $booking = DB::transaction(function () use ($order, $request) {
            $snapshot = Order::query()->select(['id', 'booking_id'])->whereKey($order->id)->firstOrFail();
            $booking = $snapshot->booking_id
                ? Booking::query()->whereKey($snapshot->booking_id)->lockForUpdate()->first()
                : null;
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $booking
                || $lockedOrder->booking_id !== $booking->id
                || $lockedOrder->status === 'cancelled'
                || in_array($booking->status, ['completed', 'cancelled'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya booking yang masih aktif dapat dibatalkan.',
                ]);
            }

            if (in_array($lockedOrder->payment_status, ['partial', 'paid'], true) && ! $request->boolean('refund_confirmed')) {
                throw ValidationException::withMessages([
                    'refund_confirmed' => 'Refund harus diberikan sebelum booking yang sudah DP atau lunas dibatalkan.',
                ]);
            }

            if (in_array($lockedOrder->payment_status, ['partial', 'paid'], true)) {
                $paidPayments = Payment::query()
                    ->where('order_id', $lockedOrder->id)
                    ->where('status', 'paid')
                    ->lockForUpdate()
                    ->get();

                if ($paidPayments->isEmpty()) {
                    throw ValidationException::withMessages([
                        'status' => 'Pembayaran yang dapat dikembalikan tidak ditemukan.',
                    ]);
                }

                $refundedAt = now()->toIso8601String();
                foreach ($paidPayments as $payment) {
                    $payment->update([
                        'status' => 'refunded',
                        'metadata' => [...($payment->metadata ?? []), 'refunded_at' => $refundedAt, 'refunded_by' => $request->user()->id],
                    ]);
                }

                $reason = 'Refund manual booking telah diberikan dan dikonfirmasi admin sebelum pembatalan.';
                $notes = trim(implode("\n", array_filter([$lockedOrder->notes, $reason])));
                $lockedOrder->update([
                    'payment_status' => 'refunded',
                    'notes' => $notes,
                ]);
            }

            if (! in_array($lockedOrder->payment_status, ['unpaid', 'partial', 'paid', 'refunded'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Status pembayaran booking tidak mendukung pembatalan.',
                ]);
            }

            $this->payments->cancelOrder($lockedOrder, 'Booking dan antrean dibatalkan oleh admin.');

            return $booking;
        }, 3);

        return to_route('admin.resources.edit', ['resource' => 'bookings', 'record' => $booking])
            ->with('success', 'Booking dan nomor antrean berhasil dibatalkan. Pelanggan akan diminta menghubungi admin.');
    }
}
