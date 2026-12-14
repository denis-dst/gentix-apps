<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\TicketCategory;
use App\Models\Transaction;
use App\Services\WagoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PublicEventPaymentFinalizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_paid_webhooks_do_not_create_duplicate_tickets(): void
    {
        [$event, $category] = $this->createEventAndCategory();
        $transaction = Transaction::create([
            'tenant_id' => $event->tenant_id,
            'event_id' => $event->id,
            'ticket_category_id' => $category->id,
            'quantity' => 2,
            'reference_no' => 'TX-WEBHOOK-IDEMPOTENT',
            'customer_name' => 'Test Buyer',
            'customer_email' => 'buyer@example.com',
            'customer_phone' => '628123456789',
            'total_amount' => 100000,
            'payment_status' => 'pending',
            'payment_method' => 'WAGO',
            'payment_reference' => json_encode([
                'notif_email' => false,
                'notif_wa' => false,
            ]),
        ]);

        $payload = [
            'order_id' => $transaction->reference_no,
            'status' => 'SUCCESS',
        ];

        $this->postJson(route('wago.notification'), $payload)->assertOk();
        $this->postJson(route('wago.notification'), $payload)->assertOk();

        $this->assertSame(2, Ticket::where('transaction_id', $transaction->id)->count());
        $this->assertSame(2, $category->fresh()->sold_count);
        $this->assertSame('paid', $transaction->fresh()->payment_status);
    }

    public function test_payment_gateway_request_runs_after_checkout_transaction_commits(): void
    {
        [$event, $category] = $this->createEventAndCategory();

        $transactionLevelBeforeRequest = DB::transactionLevel();
        $wagoService = \Mockery::mock(WagoService::class);
        $wagoService->shouldReceive('createPayment')
            ->once()
            ->andReturnUsing(function () use ($transactionLevelBeforeRequest) {
                $this->assertSame($transactionLevelBeforeRequest, DB::transactionLevel());

                return [
                    'success' => true,
                    'payment_url' => 'https://payments.example/checkout',
                ];
            });
        $this->app->instance(WagoService::class, $wagoService);

        $response = $this->postJson(route('checkout.process', $event->slug), [
            'ticket_category_id' => $category->id,
            'quantity' => 1,
            'name' => 'Test Buyer',
            'email' => 'buyer@example.com',
            'phone' => '08123456789',
            'nik' => '1234567890123456',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('redirect_url', 'https://payments.example/checkout');
    }

    private function createEventAndCategory(): array
    {
        $tenant = Tenant::create([
            'name' => 'Payment Test Tenant',
            'slug' => 'payment-test-tenant',
            'email' => 'tenant@example.com',
            'status' => 'active',
        ]);

        $event = Event::create([
            'tenant_id' => $tenant->id,
            'name' => 'Payment Test Event',
            'slug' => 'payment-test-event',
            'type' => 'concert',
            'event_start_date' => now()->addDays(5),
            'event_end_date' => now()->addDays(6),
            'venue' => 'Test Venue',
            'status' => 'published',
        ]);

        $category = TicketCategory::create([
            'tenant_id' => $tenant->id,
            'event_id' => $event->id,
            'name' => 'General Admission',
            'price' => 100000,
            'quota' => 100,
            'is_active' => true,
        ]);

        return [$event, $category];
    }
}
