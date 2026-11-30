<?php

namespace App\Actions\Payments;

use App\Actions\Audit\RecordAudit;
use App\Actions\Memberships\IssuePaidMembership;
use App\Enums\AuditAction;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\SalesChannel;
use App\Exceptions\PaymentVerificationException;
use App\Models\Membership;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PayUClient;
use App\Services\Payments\PayUConfiguration;
use App\Services\Payments\PayUNotification;
use App\Services\Payments\PayUOrder;
use Illuminate\Support\Facades\DB;
use LogicException;
use SensitiveParameter;
use Throwable;

class VerifyPayUPayment
{
    public function __construct(private PayUClient $client, private IssuePaidMembership $memberships, private RecordAudit $audit) {}

    public function handle(#[SensitiveParameter] string $body, #[SensitiveParameter] ?string $signature): ?Membership
    {
        $this->committed();
        $settings = PayUConfiguration::load();
        $notification = PayUNotification::authenticate($body, $signature, $settings);
        $payment = Payment::query()->where('provider', PaymentProvider::PayU)->where('provider_session_id', $notification->externalId)->first();
        if ($payment === null) {
            throw new PaymentVerificationException('unknown_session');
        }

        return $this->verify($payment, $settings, $notification);
    }

    /** Trusted operator boundary; never reachable through an unscoped browser request. */
    public function reconcile(int $paymentId): ?Membership
    {
        $this->committed();
        $settings = PayUConfiguration::load();
        $payment = Payment::query()->where('provider', PaymentProvider::PayU)->findOrFail($paymentId);
        if ($payment->provider_transaction_id === null) {
            // A lost order-create response is uncertain. Do not create another remote order.
            return null;
        }

        return $this->verify($payment, $settings);
    }

    private function verify(Payment $locator, PayUConfiguration $settings, ?PayUOrder $notification = null): ?Membership
    {
        try {
            $payment = DB::transaction(function () use ($locator, $settings, $notification): Payment {
                $order = Order::query()->whereKey($locator->order_id)->lockForUpdate()->firstOrFail();
                $payment = Payment::query()->whereKey($locator->id)->lockForUpdate()->firstOrFail();
                $this->context($payment, $order, $settings);
                $notification?->matches($payment, $settings);
                if ($payment->status !== PaymentStatus::Confirmed) {
                    $payment->forceFill(['provider_transaction_id' => $payment->provider_transaction_id ?? $notification?->id,
                        'verification_attempts' => $payment->verification_attempts + 1,
                        'verification_last_attempt_at' => now('UTC'), 'verification_failure_code' => null])->save();
                }

                return $payment;
            }, 3);
            if ($payment->status === PaymentStatus::Confirmed) {
                return $this->finalize($payment, $settings, null);
            }
            $remote = $this->client->retrieve($payment->provider_transaction_id, $settings);
            $remote->matches($payment, $settings);
            if (in_array($notification?->status, ['COMPLETED', 'CANCELED'], true) && $notification->status !== $remote->status) {
                throw new PaymentVerificationException('provider_state_not_final', true);
            }

            return $this->finalize($payment, $settings, $remote);
        } catch (PaymentVerificationException $exception) {
            $this->failure($locator, $exception->failureCode);
            throw $exception;
        } catch (Throwable) {
            // Never leak SQL, customer details or HTTP credentials to callbacks/logs.
            throw new PaymentVerificationException('verification_persistence_error', true);
        }
    }

    private function finalize(Payment $locator, PayUConfiguration $settings, ?PayUOrder $remote): ?Membership
    {
        return DB::transaction(function () use ($locator, $settings, $remote): ?Membership {
            $hint = Order::query()->findOrFail($locator->order_id);
            // Preserve the established renewal lock order: source root, then target order/payment.
            if ($hint->renewal_source_membership_id !== null) {
                $source = Membership::query()->findOrFail($hint->renewal_source_membership_id);
                $root = $source->renewal_root_membership_id === null ? $source : Membership::query()->findOrFail($source->renewal_root_membership_id);
                Order::query()->whereKey($root->order_id)->lockForUpdate()->firstOrFail();
            }
            $order = Order::query()->whereKey($hint->id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($locator->id)->lockForUpdate()->firstOrFail();
            $this->context($payment, $order, $settings);
            $remote?->matches($payment, $settings);
            if ($order->renewal_source_membership_id !== $hint->renewal_source_membership_id) {
                throw new PaymentVerificationException('payment_context_mismatch');
            }
            if ($payment->status === PaymentStatus::Confirmed) {
                if ($order->status !== OrderStatus::Paid || $order->paid_at === null || $payment->confirmed_at === null) {
                    throw new PaymentVerificationException('inconsistent_confirmation');
                }

                return $this->memberships->handle($order->id, null);
            }
            if ($order->status !== OrderStatus::Pending || $order->paid_at !== null
                || $order->payments()->where('status', PaymentStatus::Confirmed)->lockForUpdate()->exists()) {
                throw new PaymentVerificationException('inconsistent_confirmation');
            }
            if ($remote?->status === 'CANCELED') {
                $payment->forceFill(['status' => PaymentStatus::Cancelled, 'verification_failure_code' => null])->save();

                return null;
            }
            if ($remote?->status !== 'COMPLETED') {
                return null;
            }
            $payment->forceFill(['status' => PaymentStatus::Confirmed, 'confirmed_at' => now('UTC'),
                'confirmed_by_user_id' => null, 'verification_failure_code' => null])->save();
            $order->forceFill(['status' => OrderStatus::Paid, 'paid_at' => now('UTC')])->save();
            $membership = $this->memberships->handle($order->id, null);
            $this->audit->handle(AuditAction::PaymentVerified, $payment->id, null,
                ['payment_status' => $locator->status->value], ['payment_status' => 'confirmed']);

            return $membership;
        }, 3);
    }

    private function context(Payment $payment, Order $order, PayUConfiguration $settings): void
    {
        if ($payment->provider !== PaymentProvider::PayU || $payment->method !== PaymentMethod::PayU
            || $order->sales_channel !== SalesChannel::Online || $order->payment_method !== PaymentMethod::PayU
            || $payment->payu_environment !== $settings->environment || $payment->payu_pos_id !== $settings->posId
            || ! is_string($payment->provider_session_id) || $payment->provider_session_id === ''
            || $payment->amount_grosz !== $order->amount_grosz || $payment->currency !== $order->currency
            || ($order->plan_snapshot['price_grosz'] ?? null) !== $order->amount_grosz || ($order->plan_snapshot['currency'] ?? null) !== $order->currency
            || $order->accepted_regulation_version_id === null || $order->regulation_accepted_at === null
            || ! in_array($order->status, [OrderStatus::Pending, OrderStatus::Paid], true)
            || ! in_array($payment->status, [PaymentStatus::Initiated, PaymentStatus::Pending, PaymentStatus::Unknown, PaymentStatus::Confirmed, PaymentStatus::Cancelled], true)) {
            throw new PaymentVerificationException('payment_context_mismatch');
        }
    }

    private function failure(Payment $locator, string $code): void
    {
        DB::transaction(function () use ($locator, $code): void {
            Order::query()->whereKey($locator->order_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($locator->id)->lockForUpdate()->firstOrFail();
            if (in_array($payment->status, [PaymentStatus::Initiated, PaymentStatus::Pending, PaymentStatus::Unknown], true)) {
                $payment->forceFill(['status' => PaymentStatus::Unknown, 'verification_failure_code' => $code])->save();
            }
        }, 3);
    }

    private function committed(): void
    {
        if (DB::transactionLevel() !== 0) {
            throw new LogicException('PayU requests require committed data outside a business transaction.');
        }
    }
}
