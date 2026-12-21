<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\NotificationInbox;
use App\Models\Order;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The app bell's pending orders and customer chats, the same ones the
 * website's bell shows (see NotificationInbox). Staff only: customers keep
 * their own notification list. Opening a chat in the app marks it read
 * (Staff\ChatController::show); orders are marked read here.
 */
class NotificationInboxController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $counts = NotificationInbox::counts($user);

        if ($user->role === 'customer' || ! $user->role) {
            return response()->json(['counts' => $counts, 'orders' => [], 'chats' => []]);
        }

        $orders = NotificationInbox::unreadOrders($user)
            ->latest('orders.updated_at')->orderByDesc('orders.id')->limit(30)->get()
            ->map(fn (Order $order) => [
                'id' => (int) $order->getKey(),
                'order_number' => $order->order_number ?? $order->order_id ?? ('Order #'.$order->getKey()),
                'customer_name' => $order->customer_name,
                'status' => $order->status,
                'status_label' => $order->stageLabel(),
                'total_amount' => (float) $order->total_amount,
                'notification_version' => (int) $order->notification_version,
                'updated_at' => $order->updated_at?->toISOString(),
            ])->values();

        // One row per conversation: its latest unread customer message and how many are unread.
        $chats = NotificationInbox::unreadChats($user)
            ->latest('chat_messages.created_at')->orderByDesc('chat_messages.id')->limit(200)->get()
            ->groupBy('conversation_id')
            ->map(function ($messages) {
                /** @var ChatMessage $latest */
                $latest = $messages->first();

                return [
                    'conversation_id' => (int) $latest->conversation_id,
                    'name' => trim($latest->conversation?->first_name.' '.$latest->conversation?->last_name)
                        ?: ($latest->conversation?->email ?: 'Customer'),
                    'message' => $latest->message,
                    'unread' => $messages->count(),
                    'created_at' => $latest->created_at?->toISOString(),
                ];
            })->values()->take(30);

        return response()->json(['counts' => $counts, 'orders' => $orders, 'chats' => $chats]);
    }

    public function readOrder(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate(['notification_version' => ['required', 'integer', 'min:1']]);
        abort_unless(NotificationInbox::canManageOrders($request->user()), 403);

        try {
            return response()->json(NotificationInbox::markOrderRead($request->user(), $order, (int) $data['notification_version']));
        } catch (HttpResponseException $e) {
            // 409: the order changed since it was listed; the app just reloads.
            return response()->json(json_decode($e->getResponse()->getContent(), true), $e->getResponse()->getStatusCode());
        }
    }
}
