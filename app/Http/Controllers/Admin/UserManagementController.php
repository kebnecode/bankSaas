<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Account;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class UserManagementController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'admin']);
    }

    public function index(Request $request)
    {
        $query = User::with(['accounts', 'cards']);

        // Apply filters
        if ($request->search) {
            $query->where(function($q) use ($request) {
                $q->where('first_name', 'like', "%{$request->search}%")
                  ->orWhere('last_name', 'like', "%{$request->search}%")
                  ->orWhere('email', 'like', "%{$request->search}%")
                  ->orWhere('phone', 'like', "%{$request->search}%");
            });
        }

        if ($request->status) {
            $query->where('status', $request->status);
        }

        if ($request->kyc_status) {
            $query->where('kyc_status', $request->kyc_status);
        }

        if ($request->date_from) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        if ($request->date_to) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $users = $query->latest()->paginate($request->per_page ?? 20);

        return response()->json([
            'status' => 'success',
            'data' => [
                'users' => $users,
            ]
        ]);
    }

    public function show(Request $request, $id)
    {
        $user = User::with([
            'accounts.transactions' => function($query) {
                $query->latest()->limit(20);
            },
            'cards',
            'beneficiaries',
            'paymentLinks',
            'invoices',
            'auditLogs' => function($query) {
                $query->latest()->limit(50);
            }
        ])->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data' => [
                'user' => $user,
            ]
        ]);
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'sometimes|string|max:255',
            'last_name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|string|max:20|unique:users,phone,' . $id,
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',
            'status' => 'sometimes|in:active,inactive,suspended,blocked',
            'kyc_status' => 'sometimes|in:pending,verified,rejected',
            'two_factor_enabled' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::findOrFail($id);

        try {
            $oldValues = $user->getOriginal();
            $user->update($request->only([
                'first_name',
                'last_name',
                'phone',
                'address',
                'city',
                'state',
                'country',
                'postal_code',
                'status',
                'kyc_status',
                'two_factor_enabled',
            ]));

            // Log the update
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'admin_user_updated',
                'resource_type' => 'user',
                'resource_id' => $user->id,
                'old_values' => $oldValues,
                'new_values' => $user->getAttributes(),
                'description' => "Admin updated user: {$user->full_name}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'medium',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'User updated successfully',
                'data' => [
                    'user' => $user,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update user',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function suspend(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:255',
            'duration_days' => 'nullable|integer|min:1|max:365',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::findOrFail($id);

        if ($user->status === 'suspended') {
            return response()->json([
                'status' => 'error',
                'message' => 'User is already suspended'
            ], 400);
        }

        try {
            DB::beginTransaction();

            $user->update(['status' => 'suspended']);

            // Freeze all user accounts
            $user->accounts()->update(['status' => 'frozen']);

            // Block all user cards
            $user->cards()->update(['status' => 'blocked']);

            // Log the suspension
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'admin_user_suspended',
                'resource_type' => 'user',
                'resource_id' => $user->id,
                'description' => "Admin suspended user: {$user->full_name}. Reason: {$request->reason}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'high',
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'User suspended successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to suspend user',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function unsuspend(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::findOrFail($id);

        if ($user->status !== 'suspended') {
            return response()->json([
                'status' => 'error',
                'message' => 'User is not suspended'
            ], 400);
        }

        try {
            DB::beginTransaction();

            $user->update(['status' => 'active']);

            // Unfreeze all user accounts
            $user->accounts()->update(['status' => 'active']);

            // Unblock all user cards
            $user->cards()->update(['status' => 'active']);

            // Log the unsuspension
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'admin_user_unsuspended',
                'resource_type' => 'user',
                'resource_id' => $user->id,
                'description' => "Admin unsuspended user: {$user->full_name}. Reason: {$request->reason}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'medium',
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'User unsuspended successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to unsuspend user',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function block(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'reason' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::findOrFail($id);

        if ($user->status === 'blocked') {
            return response()->json([
                'status' => 'error',
                'message' => 'User is already blocked'
            ], 400);
        }

        try {
            DB::beginTransaction();

            $user->update(['status' => 'blocked']);

            // Freeze all user accounts
            $user->accounts()->update(['status' => 'frozen']);

            // Block all user cards
            $user->cards()->update(['status' => 'blocked']);

            // Revoke all user tokens
            $user->tokens()->delete();

            // Log the blocking
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'admin_user_blocked',
                'resource_type' => 'user',
                'resource_id' => $user->id,
                'description' => "Admin blocked user: {$user->full_name}. Reason: {$request->reason}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'critical',
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'User blocked successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to block user',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function verifyKyc(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:verified,rejected',
            'notes' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::findOrFail($id);

        try {
            $user->update([
                'kyc_status' => $request->status,
            ]);

            // Log the KYC verification
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'admin_kyc_verified',
                'resource_type' => 'user',
                'resource_id' => $user->id,
                'description' => "Admin {$request->status} KYC for user: {$user->full_name}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'medium',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => "KYC status updated to {$request->status}",
                'data' => [
                    'user' => $user,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update KYC status',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function resetPassword(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'password' => 'required|string|min:8|confirmed|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/',
            'reason' => 'required|string|max:255',
        ], [
            'password.regex' => 'Password must contain at least one uppercase letter, one lowercase letter, one number, and one special character.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::findOrFail($id);

        try {
            $user->update([
                'password' => Hash::make($request->password),
            ]);

            // Revoke all user tokens to force re-login
            $user->tokens()->delete();

            // Log the password reset
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'admin_password_reset',
                'resource_type' => 'user',
                'resource_id' => $user->id,
                'description' => "Admin reset password for user: {$user->full_name}. Reason: {$request->reason}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'high',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => 'Password reset successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to reset password',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function forceTwoFactor(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'enabled' => 'required|boolean',
            'reason' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::findOrFail($id);

        try {
            $user->update([
                'two_factor_enabled' => $request->enabled,
            ]);

            // Log the 2FA change
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'admin_2fa_changed',
                'resource_type' => 'user',
                'resource_id' => $user->id,
                'description' => "Admin " . ($request->enabled ? 'enabled' : 'disabled') . " 2FA for user: {$user->full_name}. Reason: {$request->reason}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'medium',
            ]);

            return response()->json([
                'status' => 'success',
                'message' => "Two-factor authentication " . ($request->enabled ? 'enabled' : 'disabled') . " successfully"
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update 2FA settings',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function delete(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'confirmation' => 'required|accepted',
            'reason' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::findOrFail($id);

        // Prevent deletion of admin users
        if ($user->email === config('app.admin_email')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Cannot delete admin user'
            ], 400);
        }

        try {
            DB::beginTransaction();

            $userName = $user->full_name;
            $userId = $user->id;

            // Delete related records
            $user->auditLogs()->delete();
            $user->notifications()->delete();
            $user->beneficiaries()->delete();
            $user->paymentLinks()->delete();
            $user->invoices()->delete();
            $user->cards()->delete();
            $user->transactions()->delete();
            $user->accounts()->delete();
            
            // Delete the user
            $user->delete();

            // Log the deletion
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => 'admin_user_deleted',
                'resource_type' => 'user',
                'resource_id' => $userId,
                'description' => "Admin deleted user: {$userName}. Reason: {$request->reason}",
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'critical',
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'User deleted successfully'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to delete user',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
