<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Password;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Session;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'phone' => 'required|string|max:20|unique:users',
            'password' => 'required|string|min:8|confirmed|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/',
            'date_of_birth' => 'required|date|before:-18 years',
            'address' => 'required|string|max:255',
            'city' => 'required|string|max:100',
            'state' => 'required|string|max:100',
            'country' => 'required|string|max:100',
            'postal_code' => 'required|string|max:20',
        ], [
            'password.regex' => 'Password must contain at least one uppercase letter, one lowercase letter, one number, and one special character.',
            'date_of_birth.before' => 'You must be at least 18 years old to register.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $user = User::create([
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'email' => $request->email,
                'phone' => $request->phone,
                'password' => Hash::make($request->password),
                'date_of_birth' => $request->date_of_birth,
                'address' => $request->address,
                'city' => $request->city,
                'state' => $request->state,
                'country' => $request->country,
                'postal_code' => $request->postal_code,
                'status' => 'active',
            ]);

            event(new Registered($user));

            // Create default account for the user
            $user->accounts()->create([
                'account_number' => $user->generateAccountNumber(),
                'account_name' => $user->full_name,
                'account_type' => 'savings',
                'currency' => 'USD',
                'status' => 'active',
            ]);

            // Generate API token
            $token = $user->createToken('auth_token')->plainTextToken;

            // Send verification emails
            $user->sendEmailVerificationNotification();
            
            // Send SMS verification (if implemented)
            // $user->sendPhoneVerificationNotification();

            return response()->json([
                'status' => 'success',
                'message' => 'Registration successful. Please check your email for verification.',
                'data' => [
                    'user' => $user->load('accounts'),
                    'token' => $token,
                ]
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Registration failed. Please try again.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required_without:phone|string|email',
            'phone' => 'required_without:email|string',
            'password' => 'required|string',
            'remember' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $credentials = [];
        if ($request->filled('email')) {
            $credentials['email'] = $request->email;
        } else {
            $credentials['phone'] = $request->phone;
        }
        $credentials['password'] = $request->password;

        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            // Log failed login attempt
            AuditLog::create([
                'action' => 'login_failed',
                'resource_type' => 'user',
                'description' => 'Failed login attempt',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'risk_level' => 'medium',
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Invalid credentials'
            ], 401);
        }

        $user = Auth::user();

        if (!$user->isActive()) {
            Auth::logout();
            return response()->json([
                'status' => 'error',
                'message' => 'Your account is not active. Please contact support.'
            ], 403);
        }

        // Check if 2FA is enabled
        if ($user->two_factor_enabled) {
            $user->sendTwoFactorCode();
            
            return response()->json([
                'status' => 'success',
                'message' => 'Two-factor authentication code sent to your registered device.',
                'requires_2fa' => true,
            ]);
        }

        // Update login information
        $user->update([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        // Generate API token
        $token = $user->createToken('auth_token')->plainTextToken;

        // Log successful login
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'login_success',
            'resource_type' => 'user',
            'description' => 'Successful login',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'risk_level' => 'low',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Login successful',
            'data' => [
                'user' => $user->load('accounts'),
                'token' => $token,
            ]
        ]);
    }

    public function verifyTwoFactor(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|size:6',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::where('email', session('2fa_user_email'))->first();

        if (!$user || !$user->verifyTwoFactorCode($request->code)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid or expired verification code'
            ], 401);
        }

        Auth::login($user);

        // Update login information
        $user->update([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        // Generate API token
        $token = $user->createToken('auth_token')->plainTextToken;

        // Clear 2FA session
        Session::forget(['two_factor_code', 'two_factor_expires_at', '2fa_user_email']);

        return response()->json([
            'status' => 'success',
            'message' => 'Two-factor authentication successful',
            'data' => [
                'user' => $user->load('accounts'),
                'token' => $token,
            ]
        ]);
    }

    public function logout(Request $request)
    {
        $user = $request->user();

        // Log logout
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'logout',
            'resource_type' => 'user',
            'description' => 'User logged out',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'risk_level' => 'low',
        ]);

        // Revoke the token that was used to authenticate the current request
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Logout successful'
        ]);
    }

    public function logoutAll(Request $request)
    {
        $user = $request->user();

        // Revoke all tokens for the user
        $user->tokens()->delete();

        // Log logout all
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'logout_all',
            'resource_type' => 'user',
            'description' => 'User logged out from all devices',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'risk_level' => 'low',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Logged out from all devices successfully'
        ]);
    }

    public function refresh(Request $request)
    {
        $user = $request->user();

        // Revoke current token
        $request->user()->currentAccessToken()->delete();

        // Create new token
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Token refreshed successfully',
            'data' => [
                'user' => $user,
                'token' => $token,
            ]
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user()->load(['accounts', 'cards', 'notifications' => function($query) {
            $query->where('status', '!=', 'read')->orderBy('created_at', 'desc')->limit(10);
        }]);

        return response()->json([
            'status' => 'success',
            'data' => [
                'user' => $user,
            ]
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required_without:phone|string|email|exists:users,email',
            'phone' => 'required_without:email|string|exists:users,phone',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::where('email', $request->email)
            ->orWhere('phone', $request->phone)
            ->first();

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User not found'
            ], 404);
        }

        $status = Password::sendResetLink(
            $request->only('email')
        );

        if ($status == Password::RESET_LINK_SENT) {
            return response()->json([
                'status' => 'success',
                'message' => 'Password reset link sent successfully'
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Unable to send password reset link'
        ], 500);
    }

    public function resetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'token' => 'required|string',
            'email' => 'required|email|exists:users,email',
            'password' => 'required|string|min:8|confirmed|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/',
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

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password)
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status == Password::PASSWORD_RESET) {
            return response()->json([
                'status' => 'success',
                'message' => 'Password reset successfully'
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Invalid reset token or email'
        ], 400);
    }

    public function changePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed|regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/',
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

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Current password is incorrect'
            ], 400);
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        // Log password change
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'password_changed',
            'resource_type' => 'user',
            'description' => 'User changed password',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'risk_level' => 'medium',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Password changed successfully'
        ]);
    }
}
