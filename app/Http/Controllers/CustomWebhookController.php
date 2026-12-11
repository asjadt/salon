<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ServicePlan;
use App\Models\BusinessSubscription;
use App\Models\JobPayment;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Http\Controllers\WebhookController;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

class CustomWebhookController extends WebhookController
{
    /**
     * Handle a Stripe webhook call with mandatory Stripe-Signature verification.
     *
     * @param  Request  $request
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handleStripeWebhook(Request $request)
    {
        $webhookSecret = (string) (config('services.stripe.webhook_secret')
            ?: config('cashier.webhook.secret')
            ?: env('STRIPE_WEBHOOK_SECRET', ''));

        if ($webhookSecret === '') {
            Log::error('Stripe webhook rejected: STRIPE_WEBHOOK_SECRET is not configured.');
            return response()->json(['message' => 'Webhook secret not configured'], 503);
        }

        $signature = (string) $request->header('Stripe-Signature', '');
        if ($signature === '') {
            return response()->json(['message' => 'Missing Stripe-Signature header'], 400);
        }

        $rawPayload = $request->getContent();

        try {
            $verifiedEvent = Webhook::constructEvent($rawPayload, $signature, $webhookSecret);
        } catch (UnexpectedValueException $e) {
            Log::warning('Stripe webhook invalid payload: ' . $e->getMessage());
            return response()->json(['message' => 'Invalid payload'], 400);
        } catch (SignatureVerificationException $e) {
            Log::warning('Stripe webhook signature verification failed: ' . $e->getMessage());
            return response()->json(['message' => 'Invalid signature'], 400);
        }

        $payload = $verifiedEvent->toArray();
        $eventType = $payload['type'] ?? null;

        Log::info('Verified Stripe Webhook Event: ' . $eventType, [
            'event_id' => $payload['id'] ?? null,
        ]);

        if ($eventType === 'checkout.session.completed' && isset($payload['data']['object'])) {
            $this->handleChargeSucceeded($payload['data']['object']);
        }

        if ($eventType === 'charge.refunded' && isset($payload['data']['object'])) {
            $charge = $payload['data']['object'];
            $paymentIntent = $charge['payment_intent'] ?? null;

            if (!empty($paymentIntent)) {
                $booking = Booking::where('payment_intent', $paymentIntent)->first();
                if ($booking) {
                    $booking->payment_status = 'refunded';
                    $booking->save();

                    JobPayment::where([
                        "booking_id" => $booking->id,
                    ])->delete();
                }
            }

            return response()->json(['status' => 'Refund handled'], 200);
        }

        return response()->json(['message' => 'Webhook received']);
    }

    /**
     * Handle payment succeeded webhook from Stripe.
     *
     * @param  array  $data
     * @return void
     */
    protected function handleChargeSucceeded($data)
    {
        $amount = !empty($data['amount_total']) ? ($data['amount_total'] / 100) : 0;
        $metadata = $data["metadata"] ?? [];

        if (!empty($metadata["our_url"]) && $metadata["our_url"] != route('stripe.webhook')) {
            return;
        }

        if (empty($metadata["booking_id"])) {
            Log::warning('Stripe checkout.session.completed missing metadata.booking_id');
            return;
        }

        JobPayment::create([
            "booking_id" => $metadata["booking_id"],
            "amount" => $amount,
        ]);

        Booking::where([
            "id" => $metadata["booking_id"]
        ])->update([
            "payment_status" => "complete",
            "payment_method" => "stripe"
        ]);


    //     $subscription = BusinessBusinessBusinessSubscription::where('business_id', $user->business->id)
    //     ->where("service_plan_id",  $user->business->service_plan_id)
    //     ->where('start_date', '<=', now()) // Start date is in the past or now
    //     ->where('end_date', '>=', now())   // End date is in the future or now
    //     ->first();

    // if ($subscription) {
    //     // If a current subscription exists, update it
    //     $subscription->amount = $paymentCharge['amount'];
    //     $subscription->paid_at = now();
    //     $subscription->save();
    // } else {
    //     // If a current subscription does not exist, create a new one
    //     $service_plan = ServicePlan::find($user->business->service_plan_id);

    //     // Create a new subscription with appropriate date conditions
    //     BusinessBusinessBusinessSubscription::create([
    //         'business_id' => $user->business->id,
    //         'service_plan_id' => $user->business->service_plan_id,
    //         'start_date' => now(),  // Assuming the subscription starts immediately upon payment
    //         'end_date' => Carbon::now()->addDays($service_plan->duration),  // Set end date based on plan duration
    //         'amount' => $paymentCharge['amount'],
    //         'paid_at' => now(),
    //         // Add other necessary fields here
    //     ]);
    // }


        // $userID = $user->id ?? null;

        // // Log the extracted data
        // Log::info('Amount: ' . $amount);
        // Log::info('Currency: ' . $currency);
        // Log::info('Customer ID: ' . $customerID);
        // Log::info('User ID: ' . $userID);

        // Process the payment charge data as needed
        // For example, you can update the user's payment information in the database
    }
}
