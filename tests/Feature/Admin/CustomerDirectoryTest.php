<?php

use App\Actions\Payments\ConfirmReceptionPayment;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(DatabaseMigrations::class);

beforeEach(function () {
    config(['inertia.ssr.enabled' => false]);
    Queue::fake();
    Mail::fake();
    Http::preventStrayRequests();
    $this->admin = User::factory()->admin()->create();
});

afterEach(function () {
    DB::table('document_deliveries')->delete();
    DB::table('memberships')->delete();
});

function directoryOrder(array $attributes = []): Order
{
    $order = Order::factory()->paidAtReception()->create(['status' => 'pending', 'paid_at' => null, ...$attributes]);
    app(ConfirmReceptionPayment::class)->handle(test()->admin, $order);

    return $order->fresh();
}

test('customer accounts include unverified suspended and non purchasing customers without exposing staff or secrets', function () {
    $customer = User::factory()->create(['name' => 'Alicja Klientka']);
    User::factory()->unverified()->create(['name' => 'Beata Klientka']);
    User::factory()->suspended()->create(['name' => 'Celina Klientka']);
    User::factory()->employee()->create(['name' => 'Pracownik Zespołu']);
    $this->actingAs($this->admin)->get(route('admin.customers.index'))->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page->component('admin/customers/Index')->where('tab', 'accounts')->where('customers.total', 3)
            ->where('customers.data.0.id', $customer->id)->where('customers.data.0.membershipsCount', 0)
            ->where('customers.data.1.verified', false)->where('customers.data.2.suspended', true)
            ->missing('customers.data.0.password')->missing('customers.data.0.remember_token')->missing('customers.data.0.two_factor_secret')->where('guestOrders', null));
});

test('customer profile includes explicit holder and purchaser links and never claims matching guest contacts', function () {
    $customer = User::factory()->create();
    $own = directoryOrder(['purchaser_user_id' => $customer->id, 'holder_user_id' => $customer->id]);
    $gift = directoryOrder(['purchaser_user_id' => $customer->id, 'holder_user_id' => null]);
    $received = directoryOrder(['purchaser_user_id' => null, 'holder_user_id' => $customer->id]);
    $guest = directoryOrder(['purchaser_user_id' => null, 'holder_user_id' => null, 'holder_email' => $customer->email, 'purchaser_email' => $customer->email,
        'holder_phone' => $customer->phone, 'purchaser_phone' => $customer->phone]);
    $this->actingAs($this->admin)->get(route('admin.customers.show', $customer->id))->assertInertia(fn (Assert $page) => $page
        ->component('admin/customers/Show')->where('customer.id', $customer->id)->where('customer.membershipsCount', 2)->where('customer.ordersCount', 2)
        ->where('orders.total', 3)->where('orders.data.0.reference', $received->public_reference)->where('orders.data.1.reference', $gift->public_reference)
        ->where('orders.data.2.reference', $own->public_reference)->missing('customer.password'));
    $this->get(route('admin.customers.index', ['tab' => 'guests']))->assertInertia(fn (Assert $page) => $page
        ->where('customers', null)->where('guestOrders.total', 3)->where('guestOrders.data.0.reference', $guest->public_reference)
        ->where('guestOrders.data.0.holderHasAccount', false)->where('guestOrders.data.0.purchaserHasAccount', false));
    expect($guest->fresh()->purchaser_user_id)->toBeNull()->and($guest->fresh()->holder_user_id)->toBeNull();
    Mail::assertNothingSent();
});

test('admin search uses session state normalizes national phone and escapes wildcard characters', function () {
    $customer = User::factory()->create(['first_name' => 'Antek', 'last_name' => 'Testowy', 'phone' => '+48555334333', 'email' => 'antek@example.test']);
    User::factory()->employee()->create(['name' => 'Antek Pracownik']);
    $this->actingAs($this->admin)->post(route('admin.customers.search'), ['query' => '555 334 333', 'tab' => 'accounts'])->assertRedirect(route('admin.customers.index', ['tab' => 'accounts']));
    $this->get(route('admin.customers.index'))->assertInertia(fn (Assert $page) => $page->where('customers.total', 1)->where('customers.data.0.id', $customer->id));
    foreach (['Antek Testowy', 'antek@example.test'] as $term) {
        $this->post(route('admin.customers.search'), ['query' => $term, 'tab' => 'accounts'])->assertRedirect();
        $this->get(route('admin.customers.index'))->assertInertia(fn (Assert $page) => $page->where('customers.total', 1));
    }
    $this->post(route('admin.customers.search'), ['query' => '%', 'tab' => 'accounts'])->assertRedirect();
    $this->get(route('admin.customers.index'))->assertInertia(fn (Assert $page) => $page->where('customers.total', 0));
    $this->post(route('admin.customers.search'), ['query' => '', 'tab' => 'accounts'])->assertRedirect();
    $this->get(route('admin.customers.index'))->assertInertia(fn (Assert $page) => $page->where('search', '')->where('customers.total', 1));
});

test('guest search finds complete holder names and keeps separate purchases for duplicated contacts', function () {
    Order::factory()->count(2)->create(['holder_first_name' => 'Jan', 'holder_last_name' => 'Kowalski', 'holder_phone' => '+48555334333']);
    Order::factory()->create(['holder_first_name' => 'Inna', 'holder_last_name' => 'Osoba']);
    $this->actingAs($this->admin)->post(route('admin.customers.search'), ['query' => 'Jan Kowalski', 'tab' => 'guests'])->assertRedirect();
    $this->get(route('admin.customers.index', ['tab' => 'guests']))->assertInertia(fn (Assert $page) => $page->where('guestOrders.total', 2));
    $this->post(route('admin.customers.search'), ['query' => '555 334 333', 'tab' => 'guests'])->assertRedirect();
    $this->get(route('admin.customers.index', ['tab' => 'guests']))->assertInertia(fn (Assert $page) => $page->has('guestOrders.data', 2));
});

test('customer and guest lists paginate and reject invalid filters', function () {
    $customers = User::factory()->count(21)->create();
    Order::factory()->count(21)->create();
    $this->actingAs($this->admin)->get(route('admin.customers.index'))->assertInertia(fn (Assert $page) => $page->has('customers.data', 20)->where('customers.total', 21));
    $this->get(route('admin.customers.index', ['page' => 2]))->assertInertia(fn (Assert $page) => $page->has('customers.data', 1));
    $this->get(route('admin.customers.index', ['tab' => 'guests']))->assertInertia(fn (Assert $page) => $page->has('guestOrders.data', 20)->where('guestOrders.total', 21));
    $this->get(route('admin.customers.index', ['tab' => 'guests', 'page' => 2]))->assertInertia(fn (Assert $page) => $page->has('guestOrders.data', 1));
    $this->get(route('admin.customers.index', ['page' => 0]))->assertSessionHasErrors('page');
    $this->get(route('admin.customers.index', ['tab' => 'staff']))->assertSessionHasErrors('tab');
    $this->post(route('admin.customers.search'), ['query' => str_repeat('x', 201), 'tab' => 'accounts'])->assertSessionHasErrors('query');
    $this->get(route('admin.customers.show', $this->admin->id))->assertNotFound();
    $this->get(route('admin.customers.show', $customers->first()->id))->assertOk();
});

test('customer directory endpoints reject guests customers employees suspended and unverified admins', function (string $role) {
    $customer = User::factory()->create();
    $actor = match ($role) {
        'customer' => $customer, 'employee' => User::factory()->employee()->create(),
        'suspended' => User::factory()->admin()->suspended()->create(), 'unverified' => User::factory()->admin()->unverified()->create(), default => null,
    };
    if ($actor !== null) {
        $this->actingAs($actor);
    }
    foreach ([['get', route('admin.customers.index')], ['get', route('admin.customers.index', ['tab' => 'guests'])],
        ['get', route('admin.customers.show', $customer->id)], ['post', route('admin.customers.search')]] as [$method, $url]) {
        if ($actor !== null) {
            $this->actingAs($actor);
        }
        $response = $this->$method($url, ['query' => 'test', 'tab' => 'accounts']);
        in_array($role, ['guest', 'unverified'], true) ? $response->assertRedirect() : $response->assertForbidden();
    }
})->with(['guest', 'customer', 'employee', 'suspended', 'unverified']);
