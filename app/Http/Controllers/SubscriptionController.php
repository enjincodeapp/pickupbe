<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use NoopStudios\LaravelRevenueCat\Facades\RevenueCat;

class SubscriptionController extends Controller
{
    /**
     * The RevenueCat entitlement identifier that unlocks premium access.
     */
    private const PREMIUM_ENTITLEMENT = 'premium';

    /**
     * Check the authenticated user's subscription status via RevenueCat.
     *
     * GET /api/subscription/status
     */
    public function status(Request $request): JsonResponse
    {
        try {
            $entitlement = $this->fetchActiveEntitlement($request->user());

            return response()->json([
                'is_premium' => $entitlement !== null,
                'plan' => $entitlement['plan'] ?? null,
                'expires_at' => $entitlement['expires_at'] ?? null,
            ]);
        } catch (\Exception $e) {
            // If RevenueCat API fails, default to non-premium rather than granting access.
            return response()->json([
                'is_premium' => false,
                'plan' => null,
                'expires_at' => null,
                'error' => 'Could not verify subscription status.',
            ]);
        }
    }

    /**
     * Verify a purchase directly against RevenueCat and persist the verified
     * state locally. The client tells us which product/transaction it just
     * bought purely as an audit trail — access is only granted based on what
     * RevenueCat itself reports as active for this user, never on the
     * client's say-so.
     *
     * POST /api/subscription/verify
     */
    public function verify(Request $request): JsonResponse
    {
        $request->validate([
            'product_id' => 'nullable|string|max:255',
            'transaction_id' => 'nullable|string|max:255',
        ]);

        $user = $request->user();

        try {
            $entitlement = $this->fetchActiveEntitlement($user);
        } catch (\Exception $e) {
            return response()->json([
                'verified' => false,
                'is_premium' => false,
                'message' => 'Could not reach RevenueCat to verify this subscription. Please try again shortly.',
            ], 503);
        }

        if ($entitlement === null) {
            // RevenueCat disagrees with the client — do not trust the purchase.
            Subscription::where('user_id', $user->id)->update(['status' => 'expired']);

            return response()->json([
                'verified' => true,
                'is_premium' => false,
                'message' => 'RevenueCat reports no active subscription for this account.',
            ]);
        }

        $subscription = Subscription::updateOrCreate(
            ['user_id' => $user->id],
            [
                'plan' => $entitlement['plan'],
                'status' => 'active',
                'expires_at' => $entitlement['expires_at'],
                'store_product_id' => $request->input('product_id'),
                'store_transaction_id' => $request->input('transaction_id'),
                'revenuecat_verified_at' => now(),
            ]
        );

        return response()->json([
            'verified' => true,
            'is_premium' => true,
            'plan' => $subscription->plan,
            'expires_at' => $subscription->expires_at,
        ]);
    }

    /**
     * Ask RevenueCat which entitlements are actually active for this user
     * right now — the source of truth for access, independent of anything
     * the client claims.
     *
     * @return array{plan: string, expires_at: ?string}|null
     */
    private function fetchActiveEntitlement(User $user): ?array
    {
        $appUserId = (string) $user->id;

        $response = RevenueCat::getCustomerActiveEntitlements($appUserId);
        $items = $response['items'] ?? [];

        if (empty($items)) {
            return null;
        }

        // Prefer an exact match on our entitlement identifier; fall back to
        // the first active entitlement since this project only has one.
        $active = collect($items)->first(
            fn (array $item) => in_array(self::PREMIUM_ENTITLEMENT, [$item['entitlement_id'] ?? null, $item['lookup_key'] ?? null], true)
        ) ?? $items[0];

        return [
            'plan' => $active['entitlement_id'] ?? $active['lookup_key'] ?? self::PREMIUM_ENTITLEMENT,
            'expires_at' => $this->parseRevenueCatTimestamp($active['expires_date'] ?? $active['expires_at'] ?? null),
        ];
    }

    /**
     * RevenueCat's v2 API returns date fields as millisecond-epoch integers
     * rather than ISO 8601 strings. Carbon's datetime cast assumes a raw
     * numeric value is in seconds, so passing milliseconds through unconverted
     * lands ~56,000 years in the future. Handle both shapes defensively.
     */
    private function parseRevenueCatTimestamp(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_numeric($value)) {
            return \Carbon\Carbon::createFromTimestampMs((int) $value)->toDateTimeString();
        }

        return \Carbon\Carbon::parse($value)->toDateTimeString();
    }

    /**
     * Toggle premium status for testing/development.
     *
     * POST /api/subscription/toggle-premium
     */
    public function togglePremium(Request $request): JsonResponse
    {
        $user = $request->user();

        // Use a simple flag in the subscriptions table for dev testing
        $subscription = \App\Models\Subscription::where('user_id', $user->id)->first();

        if ($subscription && $subscription->status === 'active') {
            $subscription->update(['status' => 'cancelled']);
            return response()->json([
                'is_premium' => false,
                'message' => 'Premium deactivated (test mode).',
            ]);
        }

        \App\Models\Subscription::updateOrCreate(

        // hardcoded for now, in real app this should be handled via RevenueCat webhook or API
            ['user_id' => $user->id],
            [
                'plan' => 'annual_premium',
                'status' => 'active',
                'expires_at' => now()->addYear(),
            ]
        );

        return response()->json([
            'is_premium' => true,
            'message' => 'Premium activated (test mode).',
        ]);
    }
}
