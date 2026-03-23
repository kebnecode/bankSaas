<?php

namespace App\Http\Controllers\Banking;

use App\Http\Controllers\Controller;
use App\Models\Beneficiary;
use App\Models\Account;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class BeneficiaryController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        
        $beneficiaries = $user->beneficiaries()
            ->when($request->search, function($query, $search) {
                $query->where(function($q) use ($search) {
                    $q->where('beneficiary_name', 'like', "%{$search}%")
                      ->orWhere('account_number', 'like', "%{$search}%")
                      ->orWhere('bank_name', 'like', "%{$search}%");
                });
            })
            ->when($request->beneficiary_type, function($query, $type) {
                $query->where('beneficiary_type', $type);
            })
            ->when($request->currency, function($query, $currency) {
                $query->where('currency', $currency);
            })
            ->orderBy('is_favorite', 'desc')
            ->orderBy('beneficiary_name')
            ->paginate($request->per_page ?? 20);

        return response()->json([
            'status' => 'success',
            'data' => [
                'beneficiaries' => $beneficiaries,
            ]
        ]);
    }

    public function show(Request $request, $id)
    {
        $user = $request->user();
        $beneficiary = $user->beneficiaries()->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => [
                'beneficiary' => $beneficiary,
            ]
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'beneficiary_name' => 'required|string|max:255',
            'account_number' => 'required|string|max:50',
            'bank_name' => 'required|string|max:255',
            'bank_code' => 'nullable|string|max:50',
            'beneficiary_type' => 'required|in:internal,external,international',
            'routing_number' => 'nullable|required_if:beneficiary_type,external|string|max:50',
            'swift_code' => 'nullable|required_if:beneficiary_type,international|string|max:50',
            'iban' => 'nullable|string|max:50',
            'currency' => 'required|in:USD,EUR,GBP,NGN,GHS,KES,ZAR',
            'beneficiary_email' => 'nullable|email|max:255',
            'beneficiary_phone' => 'nullable|string|max:20',
            'beneficiary_address' => 'nullable|string|max:255',
            'daily_limit' => 'nullable|numeric|min:0|max:100000',
            'monthly_limit' => 'nullable|numeric|min:0|max:1000000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();

        // Check if beneficiary already exists
        $existingBeneficiary = $user->beneficiaries()
            ->where('account_number', $request->account_number)
            ->where('bank_name', $request->bank_name)
            ->first();

        if ($existingBeneficiary) {
            return response()->json([
                'status' => 'error',
                'message' => 'This beneficiary already exists'
            ], 400);
        }

        // Check if it's an internal beneficiary
        if ($request->beneficiary_type === 'internal') {
            $account = Account::where('account_number', $request->account_number)->first();
            if (!$account) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Internal account not found'
                ], 404);
            }
            $request->merge(['bank_name' => $account->bank_name]);
        }

        try {
            $beneficiary = $user->beneficiaries()->create([
                'beneficiary_name' => $request->beneficiary_name,
                'account_number' => $request->account_number,
                'bank_name' => $request->bank_name,
                'bank_code' => $request->bank_code,
                'beneficiary_type' => $request->beneficiary_type,
                'routing_number' => $request->routing_number,
                'swift_code' => $request->swift_code,
                'iban' => $request->iban,
                'currency' => $request->currency,
                'beneficiary_email' => $request->beneficiary_email,
                'beneficiary_phone' => $request->beneficiary_phone,
                'beneficiary_address' => $request->beneficiary_address,
                'daily_limit' => $request->daily_limit,
                'monthly_limit' => $request->monthly_limit,
                'status' => 'active',
            ]);

            // Log beneficiary creation
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'beneficiary_created',
                'resource_type' => 'beneficiary',
                'resource_id' => $beneficiary->id,
                'description' => "Added beneficiary: {$request->beneficiary_name}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'low',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Beneficiary added successfully',
                'data' => [
                    'beneficiary' => $beneficiary,
                ]
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to add beneficiary',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'beneficiary_name' => 'sometimes|string|max:255',
            'beneficiary_email' => 'nullable|email|max:255',
            'beneficiary_phone' => 'nullable|string|max:20',
            'beneficiary_address' => 'nullable|string|max:255',
            'daily_limit' => 'nullable|numeric|min:0|max:100000',
            'monthly_limit' => 'nullable|numeric|min:0|max:1000000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();
        $beneficiary = $user->beneficiaries()->findOrFail($id);

        try {
            $beneficiary->update($request->only([
                'beneficiary_name',
                'beneficiary_email',
                'beneficiary_phone',
                'beneficiary_address',
                'daily_limit',
                'monthly_limit',
            ]));

            return response()->json([
                'status' => 'success',
                'message' => 'Beneficiary updated successfully',
                'data' => [
                    'beneficiary' => $beneficiary,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update beneficiary',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function toggleFavorite(Request $request, $id)
    {
        $user = $request->user();
        $beneficiary = $user->beneficiaries()->findOrFail($id);

        $beneficiary->update([
            'is_favorite' => !$beneficiary->is_favorite
        ]);

        return response()->json([
            'status' => 'success',
            'message' => $beneficiary->is_favorite ? 'Beneficiary added to favorites' : 'Beneficiary removed from favorites',
            'data' => [
                'beneficiary' => $beneficiary,
            ]
        ]);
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
        $beneficiary = $user->beneficiaries()->findOrFail($id);

        try {
            $beneficiaryName = $beneficiary->beneficiary_name;
            $beneficiary->delete();

            // Log beneficiary deletion
            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'beneficiary_deleted',
                'resource_type' => 'beneficiary',
                'resource_id' => $beneficiary->id,
                'description' => "Deleted beneficiary: {$beneficiaryName}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'low',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Beneficiary deleted successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to delete beneficiary',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function validateAccount(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'account_number' => 'required|string|max:50',
            'bank_code' => 'nullable|string|max:50',
            'beneficiary_type' => 'required|in:internal,external,international',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            if ($request->beneficiary_type === 'internal') {
                $account = Account::where('account_number', $request->account_number)->first();
                
                if (!$account) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Account not found'
                    ], 404);
                }

                return response()->json([
                    'status' => 'success',
                    'message' => 'Account validated successfully',
                    'data' => [
                        'account_name' => $account->account_name,
                        'bank_name' => $account->bank_name,
                        'currency' => $account->currency,
                        'is_active' => $account->isActive(),
                    ]
                ]);
            } else {
                // For external beneficiaries, we would integrate with bank verification APIs
                // This is a placeholder for external bank account verification
                return response()->json([
                    'status' => 'success',
                    'message' => 'Account validation initiated. Please wait for confirmation.',
                    'data' => [
                        'validation_id' => 'VAL_' . strtoupper(Str::random(10)),
                        'status' => 'pending',
                    ]
                ]);
            }

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Account validation failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function recent(Request $request)
    {
        $user = $request->user();
        
        $recentBeneficiaries = $user->beneficiaries()
            ->orderBy('updated_at', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'beneficiaries' => $recentBeneficiaries,
            ]
        ]);
    }

    public function favorites(Request $request)
    {
        $user = $request->user();
        
        $favoriteBeneficiaries = $user->beneficiaries()
            ->where('is_favorite', true)
            ->orderBy('beneficiary_name')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'beneficiaries' => $favoriteBeneficiaries,
            ]
        ]);
    }
}
