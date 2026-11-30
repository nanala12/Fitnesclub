<?php

namespace App\Console\Commands;

use App\Actions\Payments\VerifyPayUPayment;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentVerificationException;
use App\Models\Payment;
use App\Services\Payments\PayUConfiguration;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ReconcilePayUPayments extends Command
{
    protected $signature = 'payments:reconcile-payu {--payment= : Internal payment ID} {--limit=25 : Maximum payments, 1..100}';

    protected $description = 'Check pending PayU sessions without registering or charging a new transaction';

    public function handle(VerifyPayUPayment $verify): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        $id = $this->option('payment');
        if ($limit === false || ($id !== null && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false)) {
            $this->error('Podaj poprawne ID płatności i limit 1–100.');

            return self::INVALID;
        }
        try {
            PayUConfiguration::load();
        } catch (ValidationException) {
            $this->error('Konfiguracja PayU jest niedostępna.');

            return self::FAILURE;
        }
        if ($id !== null && Payment::query()->where('provider', PaymentProvider::PayU)->whereKey((int) $id)->whereNull('provider_transaction_id')->exists()) {
            $this->warn('Brak identyfikatora zamówienia PayU. Poczekaj na podpisany callback lub wyjaśnij próbę z operatorem; nie twórz ponownie płatności.');

            return self::FAILURE;
        }
        $query = Payment::query()->where('provider', PaymentProvider::PayU)->whereNotNull('provider_session_id')->whereNotNull('provider_transaction_id')
            ->whereIn('status', [PaymentStatus::Initiated, PaymentStatus::Pending, PaymentStatus::Unknown]);
        if ($id !== null) {
            $query->whereKey((int) $id);
        }
        // Oldest checked first so unresolved rows cannot starve the rest of the batch.
        $ids = $query->orderBy('verification_last_attempt_at')->orderBy('id')->limit($limit)->pluck('id');
        $errors = 0;
        foreach ($ids as $paymentId) {
            try {
                $membership = $verify->reconcile($paymentId);
                $this->line('Płatność #'.$paymentId.': '.($membership === null ? 'brak potwierdzenia opłaty' : 'opłata potwierdzona').'.');
            } catch (PaymentVerificationException $exception) {
                $errors++;
                Log::warning('PayU reconciliation not finalized.', ['payment_id' => $paymentId, 'reason' => $exception->failureCode]);
                $this->warn('Płatność #'.$paymentId.': wymaga ponowienia lub sprawdzenia.');
            }
        }

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
