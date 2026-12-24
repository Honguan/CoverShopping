<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuestModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['commerce.guest_mode' => true]);
    }

    public function test_visitor_can_browse_and_use_the_cart_with_a_showcase_notice(): void
    {
        $product = $this->product();

        $this->get('/')->assertOk()->assertSee('作品展示，不出貨')->assertDontSee(route('register'))->assertDontSee(route('login'));
        $this->get(route('catalog.show', $product))->assertOk()->assertSee('作品展示，不出貨');
        $this->post(route('cart.items.store'), ['product_id' => $product->id, 'quantity' => 2])->assertRedirect(route('cart.index'));
        $this->assertDatabaseHas('cart_items', ['product_id' => $product->id, 'quantity' => 2, 'user_id' => null]);
        $this->withCookie(config('session.cookie'), CartItem::firstOrFail()->session_id)->get(route('cart.index'))
            ->assertOk()->assertSee('展示模式未開放此功能')->assertDontSee(route('login'));
    }

    public function test_direct_requests_cannot_register_or_reset_a_password(): void
    {
        $this->get(route('register'))->assertForbidden();
        $this->post(route('register.store'), [
            'name' => 'X', 'account' => 'sneaky', 'password' => 'Password123', 'password_confirmation' => 'Password123',
        ])->assertForbidden();
        $this->assertDatabaseCount('users', 0);

        $this->get(route('password.request'))->assertForbidden();
        $this->post(route('password.email'), ['email' => 'a@example.com'])->assertForbidden();
        $this->get(route('password.reset', 'token'))->assertForbidden();
        $this->post(route('password.update'), [])->assertForbidden();
    }

    public function test_checkout_payment_reviews_and_questions_are_closed_even_for_administrators(): void
    {
        config(['payment.gateway' => 'ecpay']);
        $product = $this->product();
        $this->post(route('checkout.store'))->assertRedirect(route('login'));

        $admin = $this->user('admin', 'admin');
        CartItem::create(['user_id' => $admin->id, 'product_id' => $product->id, 'quantity' => 1]);
        $order = Order::create(['number' => 'GUEST-1', 'user_id' => $admin->id, 'subtotal' => 100, 'total' => 100]);

        $this->actingAs($admin)->post(route('checkout.store'))->assertForbidden();
        $this->post(route('orders.pay', $order))->assertForbidden();
        $this->post(route('questions.store', $product), ['question' => 'Hello?'])->assertForbidden();
        $this->post(route('reviews.store', $product), ['rating' => 5])->assertForbidden();
        $this->get(route('cart.index'))->assertOk()->assertDontSee(route('checkout.store'));
        $this->get(route('catalog.show', $product))->assertOk()->assertDontSee(route('questions.store', $product));

        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('product_questions', 0);
        $this->assertDatabaseCount('product_reviews', 0);
    }

    public function test_only_administrators_can_sign_in(): void
    {
        $this->user('buyer');
        $this->user('seller', 'seller');
        $this->user('admin', 'admin');

        foreach (['buyer', 'seller'] as $account) {
            $this->post(route('login.store'), ['account' => $account, 'password' => 'Password123'])->assertSessionHasErrors('account');
            $this->assertGuest();
        }

        $this->get(route('login'))->assertOk()->assertDontSee(route('password.request'));
        $this->post(route('login.store'), ['account' => 'admin', 'password' => 'Password123'])->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_existing_member_sessions_end_when_guest_mode_is_turned_on(): void
    {
        $this->actingAs($this->user('buyer'))->get(route('orders.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_turning_guest_mode_off_restores_the_store(): void
    {
        config(['commerce.guest_mode' => false]);
        $product = $this->product();

        $this->get('/')->assertDontSee('作品展示，不出貨')->assertSee(route('register'));
        $this->post(route('register.store'), [
            'name' => 'Buyer', 'account' => 'buyer', 'password' => 'Password123', 'password_confirmation' => 'Password123',
        ])->assertRedirect(route('catalog.index'));
        $buyer = User::where('account', 'buyer')->firstOrFail();
        CartItem::create(['user_id' => $buyer->id, 'product_id' => $product->id, 'quantity' => 1]);
        $this->actingAs($buyer)->post(route('checkout.store'))->assertRedirect(route('orders.index'));
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_privacy_page_matches_the_mode_in_every_locale(): void
    {
        $keys = array_keys(require lang_path('zh_TW/privacy.php'));

        foreach (array_keys(config('app.supported_locales')) as $locale) {
            $this->assertSame($keys, array_keys(require lang_path("{$locale}/privacy.php")));
            config(['commerce.guest_mode' => true]);
            $this->get("/locale/{$locale}");
            $this->get(route('privacy'))->assertOk()
                ->assertSee(__('privacy.admin_title', locale: $locale))
                ->assertDontSee(__('privacy.member_title', locale: $locale))
                ->assertDontSee(':days')->assertDontSee(':minutes');
            config(['commerce.guest_mode' => false]);
            $this->get(route('privacy'))->assertOk()->assertSee(__('privacy.member_title', locale: $locale));
        }
    }

    private function user(string $account, string $role = 'customer'): User
    {
        return User::create(['name' => $account, 'account' => $account, 'password' => 'Password123', 'role' => $role, 'status' => 'active']);
    }

    private function product(): Product
    {
        return Product::create(['seller_id' => $this->user('owner', 'seller')->id, 'name' => 'Shown', 'price' => 100, 'inventory' => 5, 'status' => 'active']);
    }
}
