<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\User;
use App\Support\OrderSummary;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class CustomerController extends Controller
{
    public function index(Request $request, OrderSummary $summary): Response
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['tab' => ['sometimes', 'string', 'in:accounts,guests'], 'page' => ['sometimes', 'integer', 'min:1']]);
        $tab = $data['tab'] ?? 'accounts';
        $search = (string) $request->session()->get('admin_customer_search', '');
        $customers = null;
        $guests = null;
        if ($tab === 'accounts') {
            $query = User::query()->where('role', UserRole::Customer);
            if ($search !== '') {
                $pattern = $this->pattern($search);
                $query->where(fn (Builder $matches): Builder => $matches
                    ->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("email LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhere('phone', PhoneNumber::normalize($search)));
            }
            $customers = $query->select(['id', 'name', 'email', 'phone', 'email_verified_at', 'suspended_at', 'created_at'])
                ->withCount(['memberships', 'orders'])->orderBy('name')->orderBy('id')->paginate(20)->appends(['tab' => $tab])
                ->through(fn (User $customer): array => $this->account($customer));
        } else {
            $query = Order::query()->where(fn (Builder $guests): Builder => $guests->whereNull('holder_user_id')->orWhereNull('purchaser_user_id'));
            if ($search !== '') {
                $query->where(function (Builder $matches) use ($search): void {
                    $matches->where('holder_phone', PhoneNumber::normalize($search))->orWhere('purchaser_phone', PhoneNumber::normalize($search));
                    foreach (['holder', 'purchaser'] as $person) {
                        $matches->orWhereRaw($person."_email LIKE ? ESCAPE '!'", [$this->pattern($search)])
                            ->orWhere(function (Builder $name) use ($search, $person): void {
                                foreach (explode(' ', $search) as $word) {
                                    $name->where(fn (Builder $part): Builder => $part
                                        ->whereRaw($person."_first_name LIKE ? ESCAPE '!'", [$this->pattern($word)])
                                        ->orWhereRaw($person."_last_name LIKE ? ESCAPE '!'", [$this->pattern($word)]));
                                }
                            });
                    }
                });
            }
            $guests = $query->with(['payments', 'membership'])->orderByDesc('id')->paginate(20)->appends(['tab' => $tab])
                ->through(fn (Order $order): array => $this->purchase($order, $summary));
        }

        return $this->page('admin/customers/Index', ['tab' => $tab, 'search' => $search, 'customers' => $customers, 'guestOrders' => $guests]);
    }

    public function search(Request $request): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $data = $request->validate(['query' => ['nullable', 'string', 'max:200'], 'tab' => ['required', 'string', 'in:accounts,guests']]);
        $term = preg_replace('/\s+/u', ' ', trim($data['query'] ?? '')) ?? '';
        $request->session()->put('admin_customer_search', $term);

        return to_route('admin.customers.index', ['tab' => $data['tab']]);
    }

    public function show(int $customer, Request $request, OrderSummary $summary): Response
    {
        $this->authorizeAdmin($request);
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $account = User::query()->where('role', UserRole::Customer)->withCount(['memberships', 'orders'])->findOrFail($customer);
        $orders = Order::query()->where(fn (Builder $owned): Builder => $owned->where('holder_user_id', $account->id)->orWhere('purchaser_user_id', $account->id))
            ->with(['payments', 'membership'])->orderByDesc('id')->paginate(15);

        return $this->page('admin/customers/Show', ['customer' => $this->account($account),
            'orders' => $orders->through(fn (Order $order): array => $this->purchase($order, $summary))]);
    }

    private function authorizeAdmin(Request $request): void
    {
        Gate::forUser($request->user()->fresh())->authorize('access-admin-panel');
    }

    private function pattern(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }

    /** @return array<string, mixed> */
    private function account(User $customer): array
    {
        return ['id' => $customer->id, 'name' => $customer->name, 'email' => $customer->email, 'phone' => $customer->phone,
            'verified' => $customer->hasVerifiedEmail(), 'suspended' => $customer->isSuspended(), 'createdAt' => $customer->created_at?->toISOString(),
            'membershipsCount' => (int) $customer->getAttribute('memberships_count'), 'ordersCount' => (int) $customer->getAttribute('orders_count'),
            'showUrl' => route('admin.customers.show', $customer->id, absolute: false),
            'saleUrl' => route('staff.memberships.create', ['account_id' => $customer->id], absolute: false)];
    }

    /** @return array<string, mixed> */
    private function purchase(Order $order, OrderSummary $summary): array
    {
        return [...$summary->make($order, false, true),
            'holderName' => $order->holder_first_name.' '.$order->holder_last_name,
            'purchaserName' => $order->getAttribute('purchaser_first_name').' '.$order->getAttribute('purchaser_last_name'),
            'holderPhone' => $order->holder_phone, 'purchaserPhone' => $order->purchaser_phone,
            'holderHasAccount' => $order->holder_user_id !== null, 'purchaserHasAccount' => $order->purchaser_user_id !== null,
            'showUrl' => route('admin.sales.show', $order->public_reference, absolute: false),
            'handlingUrl' => route('staff.memberships.show', $order->public_reference, absolute: false)];
    }

    /** @param array<string, mixed> $props */
    private function page(string $name, array $props): Response
    {
        Inertia::encryptHistory();
        $response = Inertia::render($name, $props)->toResponse(request());
        $response->headers->add(['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow']);

        return $response;
    }
}
