<?php

namespace Tests\Feature;

use App\Enums\CashRegisterMovementType;
use App\Enums\InventoryMovementType;
use App\Enums\PaymentMethod;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\StoreProduct;
use App\Models\User;
use App\Services\CashRegisterShiftService;
use App\Services\InventoryService;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashRegisterMovementApiTest extends TestCase
{
    use RefreshDatabase;

    private int $productNumber = 0;

    public function test_cash_in_and_out_are_audited_and_included_in_shift_reconciliation(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $offer = $this->createOffer($store, '2.50');
        $this->receiveStock($offer, '5.000');
        $cashier = $this->createCashier($store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $shiftBase = "/api/v1/stores/{$store->slug}/cash-register-shifts";
        $salesPath = "/api/v1/stores/{$store->slug}/pos/sales";

        $shift = $this->withToken($token)
            ->postJson($shiftBase, ['opening_cash' => '100.00'])
            ->assertCreated();
        $shiftId = $shift->json('data.id');

        $this->withToken($token)
            ->postJson($salesPath, [
                'payment_method' => PaymentMethod::Cash->value,
                'cash_received' => '10.00',
                'items' => [['product_id' => $offer->product_id, 'quantity' => '2.000']],
            ])
            ->assertCreated()
            ->assertJsonPath('data.total', '5.00');

        $this->withToken($token)
            ->postJson("{$shiftBase}/{$shiftId}/movements", [
                'type' => CashRegisterMovementType::CashIn->value,
                'amount' => '20.00',
                'reason' => 'Reforco de troco',
                'reference' => 'SUP-101',
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', CashRegisterMovementType::CashIn->value)
            ->assertJsonPath('data.amount', '20.00')
            ->assertJsonPath('data.actor.id', $cashier->id);

        $this->withToken($token)
            ->postJson("{$shiftBase}/{$shiftId}/movements", [
                'type' => CashRegisterMovementType::CashOut->value,
                'amount' => '5.00',
                'reason' => 'Retirada para deposito',
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', CashRegisterMovementType::CashOut->value);

        $this->withToken($token)
            ->getJson("{$shiftBase}/{$shiftId}/movements?type=cash_in")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.reference', 'SUP-101');

        $this->withToken($token)
            ->postJson("{$shiftBase}/{$shiftId}/close", ['closing_cash' => '119.25'])
            ->assertOk()
            ->assertJsonPath('data.expected_cash', '120.00')
            ->assertJsonPath('data.cash_difference', '-0.75');

        $this->assertDatabaseHas('cash_register_movements', [
            'cash_register_shift_id' => $shiftId,
            'actor_id' => $cashier->id,
            'type' => CashRegisterMovementType::CashIn->value,
            'amount' => '20.00',
            'reason' => 'Reforco de troco',
            'reference' => 'SUP-101',
        ]);
        $this->assertDatabaseCount('cash_register_movements', 2);
    }

    public function test_cash_out_cannot_exceed_the_available_drawer_balance(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $cashier = $this->createCashier($store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $basePath = "/api/v1/stores/{$store->slug}/cash-register-shifts";
        $shift = $this->withToken($token)
            ->postJson($basePath, ['opening_cash' => '10.00'])
            ->assertCreated();
        $movementsPath = "{$basePath}/{$shift->json('data.id')}/movements";

        $this->withToken($token)
            ->postJson($movementsPath, [
                'type' => CashRegisterMovementType::CashOut->value,
                'amount' => '10.01',
                'reason' => 'Sangria acima do saldo',
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'Cash out cannot exceed the expected drawer balance.');

        $this->withToken($token)
            ->postJson($movementsPath, [
                'type' => CashRegisterMovementType::CashOut->value,
                'amount' => '10.00',
                'reason' => 'Sangria do saldo total',
            ])
            ->assertCreated();

        $this->withToken($token)
            ->postJson($movementsPath, [
                'type' => CashRegisterMovementType::CashOut->value,
                'amount' => '0.01',
                'reason' => 'Sangria sem saldo',
            ])
            ->assertStatus(409);

        $this->assertDatabaseCount('cash_register_movements', 1);
    }

    public function test_drawer_movement_requires_a_positive_amount_and_a_reason(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $cashier = $this->createCashier($store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $basePath = "/api/v1/stores/{$store->slug}/cash-register-shifts";
        $shift = $this->withToken($token)
            ->postJson($basePath, ['opening_cash' => '10.00'])
            ->assertCreated();
        $movementsPath = "{$basePath}/{$shift->json('data.id')}/movements";

        $this->withToken($token)
            ->postJson($movementsPath, [
                'type' => CashRegisterMovementType::CashIn->value,
                'amount' => '1.00',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->withToken($token)
            ->postJson($movementsPath, [
                'type' => CashRegisterMovementType::CashIn->value,
                'amount' => '0.00',
                'reason' => 'Valor invalido',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');

        $this->assertDatabaseCount('cash_register_movements', 0);
    }

    public function test_cashier_cannot_record_a_movement_for_another_cashiers_shift(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $shiftOwner = $this->createCashier($store);
        $otherCashier = $this->createCashier($store);
        $shift = app(CashRegisterShiftService::class)->open($store, $shiftOwner, '10.00');
        $token = $otherCashier->createToken('other-cashier')->plainTextToken;

        $this->withToken($token)
            ->postJson("/api/v1/stores/{$store->slug}/cash-register-shifts/{$shift->id}/movements", [
                'type' => CashRegisterMovementType::CashIn->value,
                'amount' => '5.00',
                'reason' => 'Tentativa indevida',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('cash_register_movements', 0);
    }

    public function test_closed_shift_rejects_cash_movements(): void
    {
        $this->seed(AccessControlSeeder::class);
        $store = $this->createStore('central');
        $cashier = $this->createCashier($store);
        $token = $cashier->createToken('cashier')->plainTextToken;
        $basePath = "/api/v1/stores/{$store->slug}/cash-register-shifts";
        $shift = $this->withToken($token)
            ->postJson($basePath, ['opening_cash' => '10.00'])
            ->assertCreated();
        $shiftId = $shift->json('data.id');

        $this->withToken($token)
            ->postJson("{$basePath}/{$shiftId}/close", ['closing_cash' => '10.00'])
            ->assertOk();

        $this->withToken($token)
            ->postJson("{$basePath}/{$shiftId}/movements", [
                'type' => CashRegisterMovementType::CashIn->value,
                'amount' => '5.00',
                'reason' => 'Depois do fechamento',
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'This cash register shift is already closed.');

        $this->assertDatabaseCount('cash_register_movements', 0);
    }

    private function createStore(string $slug): Store
    {
        return Store::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'is_active' => true,
        ]);
    }

    private function createOffer(Store $store, string $price): StoreProduct
    {
        $number = ++$this->productNumber;
        $category = Category::create([
            'name' => 'Category '.$number,
            'slug' => 'category-'.$number,
            'is_active' => true,
        ]);
        $product = Product::create([
            'category_id' => $category->id,
            'sku' => sprintf('SKU-%04d', $number),
            'name' => 'Product '.$number,
            'slug' => 'product-'.$number,
            'unit' => 'unit',
            'is_active' => true,
        ]);

        return StoreProduct::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'price' => $price,
            'is_active' => true,
        ]);
    }

    private function receiveStock(StoreProduct $offer, string $quantity): void
    {
        app(InventoryService::class)->recordMovement(
            $offer,
            InventoryMovementType::Receipt,
            $quantity,
            reference: 'test-receipt',
        );
    }

    private function createCashier(Store $store): User
    {
        $cashier = User::factory()->create();
        $role = Role::query()->where('slug', 'attendant')->firstOrFail();
        $cashier->roles()->attach($role->id, ['store_id' => $store->id]);

        return $cashier;
    }
}
