<?php

namespace App\Http\Controllers\Payments;

use App\Actions\Payments\VerifyPayUPayment;
use App\Exceptions\PaymentVerificationException;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PayUNotificationController extends Controller
{
    public function __invoke(Request $request, VerifyPayUPayment $verify): Response
    {
        if (strlen($request->getContent()) > 65536) {
            return response('Rejected', 413)->header('Cache-Control', 'no-store');
        }
        try {
            $verify->handle($request->getContent(), $request->header('OpenPayu-Signature'));

            return response('OK', 200)->header('Cache-Control', 'no-store');
        } catch (PaymentVerificationException $exception) {
            Log::warning('PayU notification not finalized.', ['reason' => $exception->failureCode]);

            return response($exception->retryable ? 'Retry later' : 'Rejected', $exception->retryable ? 503 : 400)->header('Cache-Control', 'no-store');
        } catch (ValidationException) {
            return response('Retry later', 503)->header('Cache-Control', 'no-store');
        }
    }
}
