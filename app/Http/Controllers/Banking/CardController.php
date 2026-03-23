<?php

namespace App\Http\Controllers\Banking;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\Account;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class CardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $cards = $user->cards()->with('account')->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'cards' => $cards,
            ]
        ]);
    }

    public function show(Request $request, $id)
    {
        $user = $request->user();
        $card = $user->cards()->with('account')->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => [
                'card' => $card,
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'account_id' => 'required|exists:accounts,id',
            'card_type' => 'required|in:credit,debit,virtual',
            'cardholder_name' => 'required|string|max:255',
            'pin' => 'required|string|min:4|max:4|confirmed',
            'daily_spending_limit' => 'nullable|numeric|min:0|max:10000',
            'monthly_spending_limit' => 'nullable|numeric|min:0|max:100000',
            'online_payments_enabled' => 'boolean',
            'international_payments_enabled' => 'boolean',
            'contactless_enabled' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $account = $user->accounts()->findOrFail($request->account_id);

        // Check if user has reached card limit
        if ($user->cards()->count() >= 5) {
            return response()->json([
                'status' => 'error',
                'message' => 'You have reached the maximum number of cards allowed'
            ], 400);
        }

        try {
            DB::beginTransaction();

            // Generate card details
            $cardNumber = $this->generateCardNumber();
            $expiryMonth = now()->addYears(3)->format('m');
            $expiryYear = now()->addYears(3)->format('Y');
            $cvv = str_pad(rand(0, 999), 3, '0', STR_PAD_LEFT);

            // Determine card brand based on card number
            $cardBrand = $this->getCardBrand($cardNumber);

            $card = $user->cards()->create([
                'account_id' => $account->id,
                'card_number_last4' => substr($cardNumber, -4),
                'card_brand' => $cardBrand,
                'card_type' => $request->card_type,
                'cardholder_name' => $request->cardholder_name,
                'expiry_month' => $expiryMonth,
                'expiry_year' => $expiryYear,
                'cvv_last4' => $cvv,
                'status' => 'active',
                'is_virtual' => $request->card_type === 'virtual',
                'is_default' => $user->cards()->count() === 0,
                'daily_spending_limit' => $request->daily_spending_limit ?? 1000,
                'monthly_spending_limit' => $request->monthly_spending_limit ?? 10000,
                'online_payments_enabled' => $request->boolean('online_payments_enabled', true),
                'international_payments_enabled' => $request->boolean('international_payments_enabled', true),
                'contactless_enabled' => $request->boolean('contactless_enabled', true),
                'expires_at' => \Carbon\Carbon::createFromDate($expiryYear, $expiryMonth, 1)->endOfMonth(),
            ]);

            // Set PIN
            $card->setPin($request->pin);

            DB::commit();

            // Log card creation
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'card_created',
                'resource_type' => 'card',
                'resource_id' => $card->id,
                'description' => "Created {$request->card_type} card ending in {$card->card_number_last4}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'medium',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Card created successfully',
                'data' => [
                    'card' => $card->load('account'),
                    'full_card_number' => $cardNumber, // Only return once during creation
                    'cvv' => $cvv, // Only return once during creation
                ]
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to create card',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'cardholder_name' => 'sometimes|string|max:255',
            'daily_spending_limit' => 'sometimes|numeric|min:0|max:10000',
            'monthly_spending_limit' => 'sometimes|numeric|min:0|max:100000',
            'online_payments_enabled' => 'boolean',
            'international_payments_enabled' => 'boolean',
            'contactless_enabled' => 'boolean',
            'allowed_countries' => 'array',
            'blocked_merchants' => 'array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $card = $user->cards()->findOrFail($id);

        try {
            $card->update($request->only([
                'cardholder_name',
                'daily_spending_limit',
                'monthly_spending_limit',
                'online_payments_enabled',
                'international_payments_enabled',
                'contactless_enabled',
                'allowed_countries',
                'blocked_merchants',
            ]));

            return response()->json([
                'status' => 'success',
                'message' => 'Card updated successfully',
                'data' => [
                    'card' => $card,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update card',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function block(Request $request, $id)
    {
        $user = $request->user();
        $card = $user->cards()->findOrFail($id);

        if ($card->status === 'blocked') {
            return response()->json([
                'status' => 'error',
                'message' => 'Card is already blocked'
            ], 400);
        }

        $card->block();

        return response()->json([
            'status' => 'success',
            'message' => 'Card blocked successfully'
        ]);
    }

    public function unblock(Request $request, $id)
    {
        $user = $request->user();
        $card = $user->cards()->findOrFail($id);

        if ($card->status !== 'blocked') {
            return response()->json([
                'status' => 'error',
                'message' => 'Card is not blocked'
            ], 400);
        }

        $card->unblock();

        return response()->json([
            'status' => 'success',
            'message' => 'Card unblocked successfully'
        ]);
    }

    public function setPin(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'current_pin' => 'required|string|min:4|max:4',
            'pin' => 'required|string|min:4|max:4|confirmed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $card = $user->cards()->findOrFail($id);

        if (!$card->verifyPin($request->current_pin)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Current PIN is incorrect'
            ], 400);
        }

        $card->setPin($request->pin);

        // Log PIN change
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'card_pin_changed',
            'resource_type' => 'card',
            'resource_id' => $card->id,
            'description' => "PIN changed for card ending in {$card->card_number_last4}",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'risk_level' => 'medium',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'PIN changed successfully'
        ]);
    }

    public function setDefault(Request $request, $id)
    {
        $user = $request->user();
        $card = $user->cards()->findOrFail($id);

        $card->setAsDefault();

        return response()->json([
            'status' => 'success',
            'message' => 'Card set as default successfully'
        ]);
    }

    public function spending(Request $request, $id)
    {
        $user = $request->user();
        $card = $user->cards()->findOrFail($id);

        $dailySpent = $card->getDailySpending();
        $monthlySpent = $card->getMonthlySpending();

        return response()->json([
            'status' => 'success',
            'data' => [
                'card_id' => $card->id,
                'daily_spent' => $dailySpent,
                'daily_limit' => $card->daily_spending_limit,
                'daily_remaining' => max(0, $card->daily_spending_limit - $dailySpent),
                'monthly_spent' => $monthlySpent,
                'monthly_limit' => $card->monthly_spending_limit,
                'monthly_remaining' => max(0, $card->monthly_spending_limit - $monthlySpent),
                'currency' => $card->account->currency,
                'currency_symbol' => $card->account->currency_symbol,
            ]
        ]);
    }

    public function transactions(Request $request, $id)
    {
        $user = $request->user();
        $card = $user->cards()->findOrFail($id);

        $transactions = $card->account->transactions()
            ->where('payment_method', 'card')
            ->when($request->date_from, function($query, $dateFrom) {
                $query->whereDate('created_at', '>=', $dateFrom);
            })
            ->when($request->date_to, function($query, $dateTo) {
                $query->whereDate('created_at', '<=', $dateTo);
            })
            ->latest()
            ->paginate($request->per_page ?? 20);

        return response()->json([
            'status' => 'success',
            'data' => [
                'card' => $card,
                'transactions' => $transactions,
            ]
        ]);
    }

    private function generateCardNumber(): string
    {
        // Generate a realistic card number starting with different prefixes for different brands
        $prefixes = ['4', '5', '3'];
        $prefix = $prefixes[array_rand($prefixes)];
        
        do {
            $cardNumber = $prefix . str_pad(rand(0, 999999999999999), 15, '0', STR_PAD_LEFT);
            
            // Luhn algorithm validation
            if ($this->validateLuhn($cardNumber)) {
                break;
            }
        } while (true);
        
        return $cardNumber;
    }

    private function validateLuhn(string $number): bool
    {
        $sum = 0;
        $alternate = false;
        
        for ($i = strlen($number) - 1; $i >= 0; $i--) {
            $digit = intval($number[$i]);
            
            if ($alternate) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit = ($digit % 10) + 1;
                }
            }
            
            $sum += $digit;
            $alternate = !$alternate;
        }
        
        return ($sum % 10) === 0;
    }

    private function getCardBrand(string $cardNumber): string
    {
        $firstDigit = substr($cardNumber, 0, 1);
        $firstTwoDigits = substr($cardNumber, 0, 2);
        
        switch ($firstDigit) {
            case '4':
                return 'visa';
            case '5':
                return 'mastercard';
            case '3':
                if (in_array($firstTwoDigits, ['34', '37'])) {
                    return 'amex';
                }
                return 'diners_club';
            default:
                return 'visa'; // Default
        }
    }

    public function destroy(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'confirmation' => 'required|accepted',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $card = $user->cards()->findOrFail($id);

        if ($card->status !== 'cancelled') {
            $card->update(['status' => 'cancelled']);
        }

        // Log card cancellation
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'card_cancelled',
            'resource_type' => 'card',
            'resource_id' => $card->id,
            'description' => "Card ending in {$card->card_number_last4} cancelled",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'risk_level' => 'medium',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Card cancelled successfully'
        ]);
    }
}
