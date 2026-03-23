<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\Account;
use App\Models\Transaction;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Create admin user
        $admin = User::create([
            'first_name' => 'Admin',
            'last_name' => 'User',
            'email' => 'admin@banksaas.com',
            'phone' => '+1234567890',
            'password' => Hash::make('password123'),
            'address' => '123 Admin Street',
            'city' => 'New York',
            'state' => 'NY',
            'country' => 'US',
            'postal_code' => '10001',
            'kyc_status' => 'verified',
            'status' => 'active',
            'two_factor_enabled' => false,
        ]);

        // Create test user
        $testUser = User::create([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'email' => 'john@example.com',
            'phone' => '+1234567891',
            'password' => Hash::make('password123'),
            'address' => '456 User Street',
            'city' => 'Los Angeles',
            'state' => 'CA',
            'country' => 'US',
            'postal_code' => '90001',
            'kyc_status' => 'verified',
            'status' => 'active',
            'two_factor_enabled' => false,
        ]);

        // Create accounts for admin
        $adminAccount1 = Account::create([
            'user_id' => $admin->id,
            'account_number' => $admin->generateAccountNumber(),
            'account_name' => 'Admin Savings Account',
            'account_type' => 'savings',
            'currency' => 'USD',
            'balance' => 50000.00,
            'available_balance' => 50000.00,
            'status' => 'active',
            'daily_transaction_limit' => 10000.00,
            'monthly_transaction_limit' => 100000.00,
        ]);

        $adminAccount2 = Account::create([
            'user_id' => $admin->id,
            'account_number' => $admin->generateAccountNumber(),
            'account_name' => 'Admin Business Account',
            'account_type' => 'business',
            'currency' => 'USD',
            'balance' => 100000.00,
            'available_balance' => 100000.00,
            'status' => 'active',
            'daily_transaction_limit' => 25000.00,
            'monthly_transaction_limit' => 250000.00,
        ]);

        // Create accounts for test user
        $userAccount1 = Account::create([
            'user_id' => $testUser->id,
            'account_number' => $testUser->generateAccountNumber(),
            'account_name' => 'John Savings Account',
            'account_type' => 'savings',
            'currency' => 'USD',
            'balance' => 5000.00,
            'available_balance' => 5000.00,
            'status' => 'active',
            'daily_transaction_limit' => 2000.00,
            'monthly_transaction_limit' => 20000.00,
        ]);

        $userAccount2 = Account::create([
            'user_id' => $testUser->id,
            'account_number' => $testUser->generateAccountNumber(),
            'account_name' => 'John Current Account',
            'account_type' => 'current',
            'currency' => 'USD',
            'balance' => 2500.00,
            'available_balance' => 2500.00,
            'status' => 'active',
            'daily_transaction_limit' => 5000.00,
            'monthly_transaction_limit' => 50000.00,
        ]);

        // Create sample transactions
        Transaction::create([
            'transaction_reference' => 'TXN' . strtoupper(substr(md5(uniqid()), 0, 10)),
            'from_account_id' => null,
            'to_account_id' => $adminAccount1->id,
            'user_id' => $admin->id,
            'type' => 'deposit',
            'category' => 'other',
            'amount' => 50000.00,
            'currency' => 'USD',
            'description' => 'Initial deposit',
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        Transaction::create([
            'transaction_reference' => 'TXN' . strtoupper(substr(md5(uniqid()), 0, 10)),
            'from_account_id' => null,
            'to_account_id' => $testUser->id,
            'user_id' => $testUser->id,
            'type' => 'deposit',
            'category' => 'other',
            'amount' => 5000.00,
            'currency' => 'USD',
            'description' => 'Initial deposit',
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        // Create transfer from admin to test user
        Transaction::create([
            'transaction_reference' => 'TXN' . strtoupper(substr(md5(uniqid()), 0, 10)),
            'from_account_id' => $adminAccount1->id,
            'to_account_id' => $userAccount1->id,
            'user_id' => $admin->id,
            'type' => 'transfer',
            'category' => 'transfer',
            'amount' => 1000.00,
            'currency' => 'USD',
            'description' => 'Test transfer from admin',
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        echo "Database seeded successfully!\n";
        echo "Admin login: admin@banksaas.com / password123\n";
        echo "Test user login: john@example.com / password123\n";
    }
}
