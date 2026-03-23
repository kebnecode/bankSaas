<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        
        $notifications = $user->notifications()
            ->when($request->type, function($query, $type) {
                $query->where('type', $type);
            })
            ->when($request->status, function($query, $status) {
                if ($status === 'read') {
                    $query->whereNotNull('read_at');
                } elseif ($status === 'unread') {
                    $query->whereNull('read_at');
                } else {
                    $query->where('status', $status);
                }
            })
            ->when($request->channel, function($query, $channel) {
                $query->where('channel', $channel);
            })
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
                'notifications' => $notifications,
                'unread_count' => $user->notifications()->whereNull('read_at')->count(),
                'total_count' => $user->notifications()->count(),
            ]
        ]);
    }

    public function show(Request $request, $id)
    {
        $user = $request->user();
        $notification = $user->notifications()->findOrFail($id);

        // Mark as read if not already read
        if (!$notification->read_at) {
            $notification->update([
                'read_at' => now(),
                'status' => 'read',
            ]);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'notification' => $notification,
            ]
        ]);
    }

    public function markRead(Request $request, $id)
    {
        $user = $request->user();
        $notification = $user->notifications()->findOrFail($id);

        $notification->update([
            'read_at' => now(),
            'status' => 'read',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Notification marked as read',
            'data' => [
                'notification' => $notification,
                'unread_count' => $user->notifications()->whereNull('read_at')->count(),
            ]
        ]);
    }

    public function markUnread(Request $request, $id)
    {
        $user = $request->user();
        $notification = $user->notifications()->findOrFail($id);

        $notification->update([
            'read_at' => null,
            'status' => 'sent',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Notification marked as unread',
            'data' => [
                'notification' => $notification,
                'unread_count' => $user->notifications()->whereNull('read_at')->count(),
            ]
        ]);
    }

    public function markAllRead(Request $request)
    {
        $user = $request->user();
        
        $updated = $user->notifications()
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
                'status' => 'read',
            ]);

        return response()->json([
            'status' => 'success',
            'message' => "Marked {$updated} notifications as read",
            'data' => [
                'updated_count' => $updated,
                'unread_count' => 0,
            ]
        ]);
    }

    public function delete(Request $request, $id)
    {
        $user = $request->user();
        $notification = $user->notifications()->findOrFail($id);

        $notification->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Notification deleted',
            'data' => [
                'unread_count' => $user->notifications()->whereNull('read_at')->count(),
            ]
        ]);
    }

    public function settings(Request $request)
    {
        $user = $request->user();
        
        $settings = $user->settings()
            ->where('category', 'notification')
            ->get()
            ->pluck('value', 'key')
            ->toArray();

        // Default settings if none exist
        $defaultSettings = [
            'email_notifications' => true,
            'sms_notifications' => true,
            'push_notifications' => true,
            'transaction_alerts' => true,
            'login_alerts' => true,
            'security_alerts' => true,
            'marketing_emails' => false,
            'weekly_summary' => true,
            'monthly_statement' => true,
        ];

        $settings = array_merge($defaultSettings, $settings);

        return response()->json([
            'status' => 'success',
            'data' => [
                'settings' => $settings,
            ]
        ]);
    }

    public function updateSettings(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email_notifications' => 'boolean',
            'sms_notifications' => 'boolean',
            'push_notifications' => 'boolean',
            'transaction_alerts' => 'boolean',
            'login_alerts' => 'boolean',
            'security_alerts' => 'boolean',
            'marketing_emails' => 'boolean',
            'weekly_summary' => 'boolean',
            'monthly_statement' => 'boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();

        try {
            foreach ($request->all() as $key => $value) {
                $user->settings()->updateOrCreate(
                    ['key' => $key, 'category' => 'notification'],
                    ['value' => $value, 'type' => 'boolean']
                );
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Notification settings updated successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update notification settings',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function sendTest(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'channel' => 'required|in:email,sms,push,in_app',
            'type' => 'required|in:transaction,account,security,system,marketing',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();

        try {
            $notification = $user->notifications()->create([
                'type' => $request->type,
                'title' => 'Test Notification',
                'message' => 'This is a test notification from BankSaaS.',
                'channel' => $request->channel,
                'status' => 'sent',
                'recipient' => $request->channel === 'email' ? $user->email : $user->phone,
                'sent_at' => now(),
            ]);

            // Trigger notification event
            event(new \App\Events\NotificationCreated($notification));

            return response()->json([
                'status' => 'success',
                'message' => 'Test notification sent successfully',
                'data' => [
                    'notification' => $notification,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to send test notification',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function preferences(Request $request)
    {
        $user = $request->user();
        
        $preferences = [
            'transaction_types' => [
                'credit' => $user->settings()->where('key', 'notify_credit')->first()?->value ?? true,
                'debit' => $user->settings()->where('key', 'notify_debit')->first()?->value ?? true,
                'transfer' => $user->settings()->where('key', 'notify_transfer')->first()?->value ?? true,
                'payment' => $user->settings()->where('key', 'notify_payment')->first()?->value ?? true,
                'deposit' => $user->settings()->where('key', 'notify_deposit')->first()?->value ?? true,
                'withdrawal' => $user->settings()->where('key', 'notify_withdrawal')->first()?->value ?? true,
            ],
            'amount_thresholds' => [
                'credit_min' => $user->settings()->where('key', 'credit_threshold_min')->first()?->value ?? 0,
                'debit_min' => $user->settings()->where('key', 'debit_threshold_min')->first()?->value ?? 0,
            ],
            'time_preferences' => [
                'quiet_hours_start' => $user->settings()->where('key', 'quiet_hours_start')->first()?->value ?? '22:00',
                'quiet_hours_end' => $user->settings()->where('key', 'quiet_hours_end')->first()?->value ?? '08:00',
                'timezone' => $user->settings()->where('key', 'notification_timezone')->first()?->value ?? 'UTC',
            ],
        ];

        return response()->json([
            'status' => 'success',
            'data' => [
                'preferences' => $preferences,
            ]
        ]);
    }

    public function updatePreferences(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'transaction_types' => 'array',
            'transaction_types.*' => 'boolean',
            'amount_thresholds' => 'array',
            'amount_thresholds.credit_min' => 'numeric|min:0',
            'amount_thresholds.debit_min' => 'numeric|min:0',
            'time_preferences' => 'array',
            'time_preferences.quiet_hours_start' => 'date_format:H:i',
            'time_preferences.quiet_hours_end' => 'date_format:H:i',
            'time_preferences.timezone' => 'timezone',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = $request->user();

        try {
            // Update transaction type preferences
            if ($request->has('transaction_types')) {
                foreach ($request->transaction_types as $type => $enabled) {
                    $user->settings()->updateOrCreate(
                        ['key' => "notify_{$type}", 'category' => 'notification'],
                        ['value' => $enabled, 'type' => 'boolean']
                    );
                }
            }

            // Update amount thresholds
            if ($request->has('amount_thresholds')) {
                foreach ($request->amount_thresholds as $threshold => $value) {
                    $user->settings()->updateOrCreate(
                        ['key' => "{$threshold}_threshold_min", 'category' => 'notification'],
                        ['value' => $value, 'type' => 'number']
                    );
                }
            }

            // Update time preferences
            if ($request->has('time_preferences')) {
                foreach ($request->time_preferences as $key => $value) {
                    $settingKey = $key === 'timezone' ? 'notification_timezone' : "quiet_hours_{$key}";
                    $user->settings()->updateOrCreate(
                        ['key' => $settingKey, 'category' => 'notification'],
                        ['value' => $value, 'type' => 'string']
                    );
                }
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Notification preferences updated successfully'
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update notification preferences',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function statistics(Request $request)
    {
        $user = $request->user();
        
        $stats = [
            'total_notifications' => $user->notifications()->count(),
            'unread_notifications' => $user->notifications()->whereNull('read_at')->count(),
            'read_notifications' => $user->notifications()->whereNotNull('read_at')->count(),
            'by_type' => $user->notifications()
                ->selectRaw('type, count(*) as count')
                ->groupBy('type')
                ->pluck('count', 'type')
                ->toArray(),
            'by_channel' => $user->notifications()
                ->selectRaw('channel, count(*) as count')
                ->groupBy('channel')
                ->pluck('count', 'channel')
                ->toArray(),
            'by_status' => $user->notifications()
                ->selectRaw('status, count(*) as count')
                ->groupBy('status')
                ->pluck('count', 'status')
                ->toArray(),
            'recent_activity' => $user->notifications()
                ->where('created_at', '>=', now()->subDays(7))
                ->count(),
            'this_month' => $user->notifications()
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->count(),
        ];

        return response()->json([
            'status' => 'success',
            'data' => [
                'statistics' => $stats,
            ]
        ]);
    }
}
