<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\User;

class AdminMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthenticated'
            ], 401);
        }

        // Check if user is admin
        if (!$this->isAdmin($user)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized. Admin access required.'
            ], 403);
        }

        // Check if admin account is active
        if ($user->status !== 'active') {
            return response()->json([
                'status' => 'error',
                'message' => 'Admin account is not active'
            ], 403);
        }

        // Log admin access
        \App\Models\AuditLog::create([
            'user_id' => $user->id,
            'action' => 'admin_access',
            'resource_type' => 'admin',
            'description' => 'Admin accessed protected resource',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'risk_level' => 'low',
        ]);

        return $next($request);
    }

    /**
     * Check if user is an admin
     */
    private function isAdmin(User $user): bool
    {
        // Method 1: Check by email domain
        $adminEmails = [
            config('app.admin_email', 'admin@banksaas.com'),
            'superadmin@banksaas.com',
        ];

        if (in_array($user->email, $adminEmails)) {
            return true;
        }

        // Method 2: Check by role (if using spatie/laravel-permission)
        if (class_exists('\Spatie\Permission\Traits\HasRoles')) {
            return $user->hasRole('admin') || $user->hasRole('super_admin');
        }

        // Method 3: Check by user type field (if exists)
        if (isset($user->user_type) && $user->user_type === 'admin') {
            return true;
        }

        // Method 4: Check by custom admin flag (if exists)
        if (isset($user->is_admin) && $user->is_admin) {
            return true;
        }

        // Method 5: Check by ID (for development)
        $adminIds = config('app.admin_ids', [1]);
        if (in_array($user->id, $adminIds)) {
            return true;
        }

        return false;
    }
}
