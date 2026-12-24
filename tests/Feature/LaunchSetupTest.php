<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class LaunchSetupTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Password (at least 10 characters, with letters and numbers)';

    public function test_demo_catalog_can_be_seeded_again_without_overwriting_edits(): void
    {
        $this->seed(DemoCatalogSeeder::class);
        $tables = ['users', 'categories', 'products', 'product_variants', 'shipping_methods'];
        $counts = array_map(fn (string $table) => $this->app['db']->table($table)->count(), $tables);
        Product::where('legacy_id', 'demo-001')->update(['price' => 999]);

        $this->seed(DemoCatalogSeeder::class);

        $this->assertSame($counts, array_map(fn (string $table) => $this->app['db']->table($table)->count(), $tables));
        $this->assertDatabaseHas('products', ['legacy_id' => 'demo-001', 'price' => 999]);
        $this->assertDatabaseMissing('users', ['role' => 'admin']);
        $this->get('/')->assertOk()->assertSee('山形手沖濾杯');
    }

    public function test_demo_catalog_does_not_attach_products_to_a_members_account(): void
    {
        User::create(['name' => 'Member', 'account' => 'demo-seller', 'password' => 'Password123', 'role' => 'customer']);

        try {
            $this->seed(DemoCatalogSeeder::class);
            $this->fail('Seeding should stop.');
        } catch (RuntimeException) {
            $this->assertDatabaseCount('products', 0);
        }
    }

    public function test_administrator_is_created_with_a_prompted_password(): void
    {
        $this->artisan('shopping:create-admin', ['account' => 'boss'])
            ->expectsQuestion(self::PASSWORD, 'Str0ngPassword')
            ->expectsQuestion('Confirm password', 'Str0ngPassword')
            ->assertSuccessful();

        $admin = User::where('account', 'boss')->firstOrFail();
        $this->assertSame(['admin', 'active'], [$admin->role, $admin->status]);
        $this->assertTrue(Hash::check('Str0ngPassword', $admin->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.created', 'auditable_id' => $admin->id]);
    }

    public function test_administrator_requires_a_strong_confirmed_password_and_a_free_account(): void
    {
        User::create(['name' => 'Taken', 'account' => 'taken', 'password' => 'Password123', 'role' => 'customer']);

        foreach ([['boss', 'short1', 'short1'], ['boss', 'Str0ngPassword', 'different1'], ['boss', null, null], ['taken', 'Str0ngPassword', 'Str0ngPassword']] as [$account, $password, $confirmation]) {
            $this->artisan('shopping:create-admin', ['account' => $account])
                ->expectsQuestion(self::PASSWORD, $password)
                ->expectsQuestion('Confirm password', $confirmation)
                ->doesntExpectOutputToContain('validation.')
                ->assertFailed();
        }

        $this->assertDatabaseMissing('users', ['role' => 'admin']);
    }

    public function test_checkout_is_limited_per_member(): void
    {
        $first = User::create(['name' => 'A', 'account' => 'a', 'password' => 'Password123', 'role' => 'customer', 'status' => 'active']);
        $second = User::create(['name' => 'B', 'account' => 'b', 'password' => 'Password123', 'role' => 'customer', 'status' => 'active']);

        $this->actingAs($first);
        foreach (range(1, 5) as $ignored) {
            $this->post(route('checkout.store'))->assertRedirect();
        }
        $this->post(route('checkout.store'))->assertTooManyRequests();
        $this->actingAs($second)->post(route('checkout.store'))->assertRedirect();
    }
}
