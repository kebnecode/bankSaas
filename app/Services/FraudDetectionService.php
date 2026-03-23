<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Notification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class FraudDetectionService
{
    /**
     * Analyze transaction for fraud indicators
     */
    public function analyzeTransaction(Transaction $transaction): array
    {
        $riskScore = 0;
        $riskFactors = [];
        $recommendations = [];

        // Check amount thresholds
        $amountRisk = $this->checkAmountThresholds($transaction);
        $riskScore += $amountRisk['score'];
        $riskFactors = array_merge($riskFactors, $amountRisk['factors']);

        // Check frequency patterns
        $frequencyRisk = $this->checkTransactionFrequency($transaction);
        $riskScore += $frequencyRisk['score'];
        $riskFactors = array_merge($riskFactors, $frequencyRisk['factors']);

        // Check location patterns
        $locationRisk = $this->checkLocationPatterns($transaction);
        $riskScore += $locationRisk['score'];
        $riskFactors = array_merge($riskFactors, $locationRisk['factors']);

        // Check device patterns
        $deviceRisk = $this->checkDevicePatterns($transaction);
        $riskScore += $deviceRisk['score'];
        $riskFactors = array_merge($riskFactors, $deviceRisk['factors']);

        // Check time patterns
        $timeRisk = $this->checkTimePatterns($transaction);
        $riskScore += $timeRisk['score'];
        $riskFactors = array_merge($riskFactors, $timeRisk['factors']);

        // Check beneficiary patterns
        $beneficiaryRisk = $this->checkBeneficiaryPatterns($transaction);
        $riskScore += $beneficiaryRisk['score'];
        $riskFactors = array_merge($riskFactors, $beneficiaryRisk['factors']);

        // Check account behavior
        $accountRisk = $this->checkAccountBehavior($transaction);
        $riskScore += $accountRisk['score'];
        $riskFactors = array_merge($riskFactors, $accountRisk['factors']);

        // Determine risk level and recommendations
        $riskLevel = $this->determineRiskLevel($riskScore);
        $recommendations = $this->getRecommendations($riskLevel, $riskFactors);

        // Flag transaction if high risk
        if ($riskLevel === 'high' || $riskLevel === 'critical') {
            $this->flagTransaction($transaction, $riskFactors, $riskScore);
        }

        // Log fraud analysis
        $this->logFraudAnalysis($transaction, $riskScore, $riskFactors, $riskLevel);

        return [
            'risk_score' => $riskScore,
            'risk_level' => $riskLevel,
            'risk_factors' => $riskFactors,
            'recommendations' => $recommendations,
            'should_block' => $riskLevel === 'critical',
            'should_review' => in_array($riskLevel, ['high', 'critical']),
        ];
    }

    /**
     * Check amount thresholds
     */
    private function checkAmountThresholds(Transaction $transaction): array
    {
        $score = 0;
        $factors = [];

        $user = $transaction->user;
        $amount = $transaction->amount;

        // Check against user's average transaction amount
        $avgAmount = $user->transactions()
            ->where('status', 'completed')
            ->avg('amount') ?? 0;

        if ($avgAmount > 0 && $amount > $avgAmount * 5) {
            $score += 15;
            $factors[] = 'Transaction amount is 5x higher than user average';
        } elseif ($avgAmount > 0 && $amount > $avgAmount * 3) {
            $score += 10;
            $factors[] = 'Transaction amount is 3x higher than user average';
        }

        // Check against daily limits
        $dailyTotal = $user->transactions()
            ->where('status', 'completed')
            ->whereDate('created_at', today())
            ->sum('amount');

        if ($dailyTotal + $amount > 50000) {
            $score += 20;
            $factors[] = 'Exceeds daily transaction threshold';
        }

        // Check for round numbers (potential money laundering)
        if ($amount >= 1000 && $amount == round($amount, -3)) {
            $score += 5;
            $factors[] = 'Large round number amount';
        }

        return ['score' => $score, 'factors' => $factors];
    }

    /**
     * Check transaction frequency
     */
    private function checkTransactionFrequency(Transaction $transaction): array
    {
        $score = 0;
        $factors = [];

        $user = $transaction->user;

        // Check rapid successive transactions
        $recentTransactions = $user->transactions()
            ->where('status', 'completed')
            ->where('created_at', '>', now()->subMinutes(10))
            ->count();

        if ($recentTransactions > 5) {
            $score += 15;
            $factors[] = 'High frequency transactions in short period';
        } elseif ($recentTransactions > 3) {
            $score += 10;
            $factors[] = 'Multiple transactions in short period';
        }

        // Check transactions per hour
        $hourlyTransactions = $user->transactions()
            ->where('status', 'completed')
            ->where('created_at', '>', now()->subHour())
            ->count();

        if ($hourlyTransactions > 20) {
            $score += 20;
            $factors[] = 'Unusually high transaction frequency';
        }

        return ['score' => $score, 'factors' => $factors];
    }

    /**
     * Check location patterns
     */
    private function checkLocationPatterns(Transaction $transaction): array
    {
        $score = 0;
        $factors = [];

        $user = $transaction->user;
        $currentLocation = $transaction->location;

        if (!$currentLocation) {
            return ['score' => 5, 'factors' => ['Unknown location']];
        }

        // Check for impossible travel (transactions in different locations within short time)
        $recentTransaction = $user->transactions()
            ->where('status', 'completed')
            ->whereNotNull('location')
            ->where('location', '!=', $currentLocation)
            ->latest('created_at')
            ->first();

        if ($recentTransaction) {
            $timeDiff = $transaction->created_at->diffInMinutes($recentTransaction->created_at);
            
            // If transactions are in different countries within 2 hours
            if ($timeDiff < 120 && $this->areDifferentCountries($currentLocation, $recentTransaction->location)) {
                $score += 25;
                $factors[] = 'Impossible travel pattern detected';
            }
        }

        // Check for high-risk countries
        if ($this->isHighRiskCountry($currentLocation)) {
            $score += 15;
            $factors[] = 'Transaction from high-risk country';
        }

        return ['score' => $score, 'factors' => $factors];
    }

    /**
     * Check device patterns
     */
    private function checkDevicePatterns(Transaction $transaction): array
    {
        $score = 0;
        $factors = [];

        $user = $transaction->user;
        $currentDevice = $transaction->device_info;

        if (!$currentDevice) {
            return ['score' => 5, 'factors' => ['Unknown device']];
        }

        // Check for new device
        $knownDevices = $user->transactions()
            ->where('status', 'completed')
            ->whereNotNull('device_info')
            ->distinct('device_info')
            ->pluck('device_info')
            ->toArray();

        if (!in_array($currentDevice, $knownDevices)) {
            $score += 10;
            $factors[] = 'Transaction from new device';
        }

        // Check for multiple devices in short period
        $recentDevices = $user->transactions()
            ->where('status', 'completed')
            ->where('created_at', '>', now()->subHour())
            ->whereNotNull('device_info')
            ->distinct('device_info')
            ->count();

        if ($recentDevices > 3) {
            $score += 15;
            $factors[] = 'Multiple devices used in short period';
        }

        return ['score' => $score, 'factors' => $factors];
    }

    /**
     * Check time patterns
     */
    private function checkTimePatterns(Transaction $transaction): array
    {
        $score = 0;
        $factors = [];

        $hour = $transaction->created_at->hour;

        // Check for unusual transaction hours (2 AM - 5 AM)
        if ($hour >= 2 && $hour <= 5) {
            $score += 10;
            $factors[] = 'Unusual transaction time';
        }

        // Check if this is user's typical transaction time
        $user = $transaction->user;
        $usualHours = $user->transactions()
            ->where('status', 'completed')
            ->selectRaw('HOUR(created_at) as hour, COUNT(*) as count')
            ->groupBy('hour')
            ->orderBy('count', 'desc')
            ->limit(3)
            ->pluck('hour')
            ->toArray();

        if (!empty($usualHours) && !in_array($hour, $usualHours)) {
            $score += 5;
            $factors[] = 'Transaction outside usual hours';
        }

        return ['score' => $score, 'factors' => $factors];
    }

    /**
     * Check beneficiary patterns
     */
    private function checkBeneficiaryPatterns(Transaction $transaction): array
    {
        $score = 0;
        $factors = [];

        $user = $transaction->user;

        // Check for new beneficiary
        if ($transaction->to_account_id) {
            $knownBeneficiaries = $user->transactions()
                ->where('status', 'completed')
                ->whereNotNull('to_account_id')
                ->distinct('to_account_id')
                ->pluck('to_account_id')
                ->toArray();

            if (!in_array($transaction->to_account_id, $knownBeneficiaries)) {
                $score += 8;
                $factors[] = 'Transfer to new beneficiary';
            }
        }

        // Check for multiple new beneficiaries
        $recentNewBeneficiaries = $user->transactions()
            ->where('status', 'completed')
            ->where('created_at', '>', now()->subDay())
            ->whereNotNull('to_account_id')
            ->distinct('to_account_id')
            ->count();

        if ($recentNewBeneficiaries > 3) {
            $score += 15;
            $factors[] = 'Multiple new beneficiaries in short period';
        }

        return ['score' => $score, 'factors' => $factors];
    }

    /**
     * Check account behavior
     */
    private function checkAccountBehavior(Transaction $transaction): array
    {
        $score = 0;
        $factors = [];

        $user = $transaction->user;

        // Check if account is new
        if ($user->created_at->diffInDays(now()) < 7) {
            $score += 20;
            $factors[] = 'Transaction from new account';
        } elseif ($user->created_at->diffInDays(now()) < 30) {
            $score += 10;
            $factors[] = 'Transaction from recently created account';
        }

        // Check for sudden increase in activity
        $recentActivity = $user->transactions()
            ->where('status', 'completed')
            ->where('created_at', '>', now()->subDays(7))
            ->count();

        $historicalActivity = $user->transactions()
            ->where('status', 'completed')
            ->where('created_at', '>', now()->subDays(30))
            ->where('created_at', '<=', now()->subDays(7))
            ->count();

        if ($historicalActivity > 0 && $recentActivity > $historicalActivity * 3) {
            $score += 15;
            $factors[] = 'Sudden increase in account activity';
        }

        // Check KYC status
        if ($user->kyc_status !== 'verified') {
            $score += 15;
            $factors[] = 'Unverified account';
        }

        return ['score' => $score, 'factors' => $factors];
    }

    /**
     * Determine risk level based on score
     */
    private function determineRiskLevel(int $score): string
    {
        if ($score >= 80) {
            return 'critical';
        } elseif ($score >= 50) {
            return 'high';
        } elseif ($score >= 25) {
            return 'medium';
        } elseif ($score >= 10) {
            return 'low';
        } else {
            return 'very_low';
        }
    }

    /**
     * Get recommendations based on risk level
     */
    private function getRecommendations(string $riskLevel, array $riskFactors): array
    {
        $recommendations = [];

        switch ($riskLevel) {
            case 'critical':
                $recommendations[] = 'Block transaction immediately';
                $recommendations[] = 'Freeze user account';
                $recommendations[] = 'Require manual review';
                $recommendations[] = 'Contact user for verification';
                break;
            case 'high':
                $recommendations[] = 'Hold transaction for review';
                $recommendations[] = 'Request additional verification';
                $recommendations[] = 'Monitor account closely';
                break;
            case 'medium':
                $recommendations[] = 'Flag for review';
                $recommendations[] = 'Send security alert to user';
                break;
            case 'low':
                $recommendations[] = 'Monitor for patterns';
                break;
        }

        // Add specific recommendations based on risk factors
        if (in_array('Transaction from new device', $riskFactors)) {
            $recommendations[] = 'Send new device alert';
        }

        if (in_array('Unusual transaction time', $riskFactors)) {
            $recommendations[] = 'Verify time with user';
        }

        return $recommendations;
    }

    /**
     * Flag transaction as suspicious
     */
    private function flagTransaction(Transaction $transaction, array $riskFactors, int $riskScore): void
    {
        $transaction->update([
            'flagged_as_suspicious' => true,
            'fraud_reason' => implode('; ', $riskFactors),
        ]);

        // Send notification to user
        $transaction->user->notifications()->create([
            'type' => 'security',
            'title' => 'Transaction Flagged for Review',
            'message' => "Your transaction of {$transaction->currency_symbol}{$transaction->amount} has been flagged for security review. Please contact support if you don't recognize this transaction.",
            'channel' => 'in_app',
            'status' => 'sent',
            'recipient' => $transaction->user->email,
        ]);

        // Send notification to admins
        $this->notifyAdmins($transaction, $riskFactors, $riskScore);
    }

    /**
     * Log fraud analysis
     */
    private function logFraudAnalysis(Transaction $transaction, int $riskScore, array $riskFactors, string $riskLevel): void
    {
        Log::info('Fraud Analysis', [
            'transaction_id' => $transaction->id,
            'user_id' => $transaction->user_id,
            'amount' => $transaction->amount,
            'risk_score' => $riskScore,
            'risk_level' => $riskLevel,
            'risk_factors' => $riskFactors,
            'timestamp' => now(),
        ]);

        // Create audit log
        AuditLog::create([
            'user_id' => $transaction->user_id,
            'action' => 'fraud_analysis',
            'resource_type' => 'transaction',
            'resource_id' => $transaction->id,
            'description' => "Fraud analysis completed. Risk level: {$riskLevel}, Score: {$riskScore}",
            'risk_level' => $riskLevel === 'critical' ? 'critical' : ($riskLevel === 'high' ? 'high' : 'medium'),
            'ip_address' => $transaction->ip_address,
            'user_agent' => $transaction->device_info,
        ]);
    }

    /**
     * Notify admins about suspicious transaction
     */
    private function notifyAdmins(Transaction $transaction, array $riskFactors, int $riskScore): void
    {
        // Get admin users
        $adminEmails = config('app.admin_emails', ['admin@banksaas.com']);
        
        foreach ($adminEmails as $email) {
            // Create notification for admin
            Notification::create([
                'type' => 'security',
                'title' => 'Suspicious Transaction Alert',
                'message' => "Suspicious transaction detected: {$transaction->transaction_reference} for {$transaction->currency_symbol}{$transaction->amount}. Risk score: {$riskScore}",
                'channel' => 'email',
                'status' => 'pending',
                'recipient' => $email,
            ]);
        }
    }

    /**
     * Check if two locations are in different countries
     */
    private function areDifferentCountries(string $location1, string $location2): bool
    {
        // Simplified check - in real implementation, use geocoding
        return $location1 !== $location2;
    }

    /**
     * Check if country is high-risk
     */
    private function isHighRiskCountry(string $location): bool
    {
        $highRiskCountries = [
            'Afghanistan', 'Iran', 'North Korea', 'Syria', 
            // Add more high-risk countries as needed
        ];

        return in_array($location, $highRiskCountries);
    }
}
