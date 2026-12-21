<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\ChatConversation;
use App\Models\Order;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileNotificationInboxTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->branch = Branch::create(['name' => 'Main Branch', 'location' => 'Kampala']);
    }

    private function user(string $role, array $permissions = []): User
    {
        foreach ($permissions as $permission) {
            RolePermission::firstOrCreate(['role' => $role, 'permission_key' => $permission]);
        }
        $user = User::create([
            'name' => ucfirst($role), 'email' => Str::lower(Str::random(10)).'@example.com',
            'password' => 'password', 'role' => $role, 'branch_id' => $this->branch->id,
        ]);
        Sanctum::actingAs($user);

        return $user;
    }

    private function order(string $number = 'ORD-1'): Order
    {
        return Order::create([
            'order_id' => $number, 'order_number' => $number, 'customer_name' => 'Jane Akello', 'phone' => '0700',
            'delivery_location' => 'Kampala', 'branch_id' => $this->branch->id, 'payment_method' => 'cash',
            'payment_status' => 'pending', 'total_amount' => 25000, 'discount' => 0, 'amount_paid' => 0,
            'balance_amount' => 25000, 'status' => 'pending', 'delivery_fee' => 0, 'subtotal' => 25000,
        ]);
    }

    private function chat(): ChatConversation
    {
        $conversation = ChatConversation::create(['first_name' => 'Peter', 'last_name' => 'Okello', 'phone' => '0701', 'email' => 'peter@example.com', 'status' => 'open']);
        $conversation->messages()->create(['sender_type' => 'customer', 'message' => 'Is it in stock?', 'is_read' => false]);
        $conversation->messages()->create(['sender_type' => 'customer', 'message' => 'Hello again', 'is_read' => false]);

        return $conversation;
    }

    public function test_staff_bell_lists_pending_orders_and_chats(): void
    {
        $order = $this->order();
        $conversation = $this->chat();
        $this->user('manager', ['manage_orders', 'manage_chats']);

        $this->getJson('/api/mobile/notifications/inbox')->assertOk()
            ->assertJsonPath('counts.orders', 1)
            ->assertJsonPath('counts.chats', 2)
            ->assertJsonPath('orders.0.id', $order->id)
            ->assertJsonPath('orders.0.order_number', 'ORD-1')
            ->assertJsonPath('orders.0.customer_name', 'Jane Akello')
            ->assertJsonPath('orders.0.notification_version', 1)
            ->assertJsonCount(1, 'chats')
            ->assertJsonPath('chats.0.conversation_id', $conversation->id)
            ->assertJsonPath('chats.0.name', 'Peter Okello')
            ->assertJsonPath('chats.0.unread', 2);

        $this->getJson('/api/mobile/customer/notifications/unread-count')->assertOk()
            ->assertJsonPath('count', 0)
            ->assertJsonPath('total', 3);

        // Reading the order drops it from the bell; a stale version is refused.
        $this->postJson("/api/mobile/notifications/orders/{$order->id}/read", ['notification_version' => 9])->assertStatus(409);
        $this->postJson("/api/mobile/notifications/orders/{$order->id}/read", ['notification_version' => 1])->assertOk()
            ->assertJsonPath('counts.orders', 0);

        // Opening the chat (as the app does) marks it read.
        $this->getJson("/api/mobile/staff/chats/{$conversation->id}")->assertOk();
        $this->getJson('/api/mobile/notifications/inbox')->assertOk()
            ->assertJsonCount(0, 'orders')->assertJsonCount(0, 'chats')
            ->assertJsonPath('counts.total', 0);
    }

    public function test_staff_without_permission_see_no_orders_or_chats(): void
    {
        $order = $this->order();
        $this->chat();
        $this->user('cashier', ['manage_sales']);

        $this->getJson('/api/mobile/notifications/inbox')->assertOk()
            ->assertJsonCount(0, 'orders')->assertJsonCount(0, 'chats');
        $this->postJson("/api/mobile/notifications/orders/{$order->id}/read", ['notification_version' => 1])->assertForbidden();
    }

    public function test_customers_get_no_staff_lists(): void
    {
        $this->order();
        $this->chat();
        $this->user('customer');

        $this->getJson('/api/mobile/notifications/inbox')->assertOk()
            ->assertJsonCount(0, 'orders')->assertJsonCount(0, 'chats');
    }
}
