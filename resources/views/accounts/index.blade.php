@extends('layouts.app')

@section('title', 'Accounts')

@section('page-title', 'My Accounts')

@section('content')
<div x-data="accountsPage()" x-init="init()">
    <!-- Header -->
    <div class="mb-8">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-2xl font-bold text-gray-900">My Accounts</h2>
                <p class="mt-1 text-gray-600">Manage your bank accounts and view balances</p>
            </div>
            <button @click="showCreateModal = true" 
                    class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                New Account
            </button>
        </div>
    </div>

    <!-- Account Summary Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-blue-100 rounded-full">
                    <svg class="h-6 w-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Total Balance</p>
                    <p class="text-2xl font-bold text-gray-900" x-text="formatCurrency(totalBalance)">$0.00</p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-green-100 rounded-full">
                    <svg class="h-6 w-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Available Balance</p>
                    <p class="text-2xl font-bold text-gray-900" x-text="formatCurrency(availableBalance)">$0.00</p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-purple-100 rounded-full">
                    <svg class="h-6 w-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Total Accounts</p>
                    <p class="text-2xl font-bold text-gray-900" x-text="accounts.length">0</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Accounts List -->
    <div class="bg-white shadow rounded-lg">
        <div class="px-4 py-5 sm:p-6">
            <h3 class="text-lg font-medium text-gray-900 mb-4">Account Details</h3>
            
            <div class="space-y-4">
                <template x-for="account in accounts" :key="account.id">
                    <div class="border border-gray-200 rounded-lg p-4 hover:shadow-md transition-shadow">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center">
                                <div class="p-3 bg-gray-100 rounded-full mr-4">
                                    <svg class="h-6 w-6 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="text-lg font-medium text-gray-900" x-text="account.account_name"></h4>
                                    <p class="text-sm text-gray-500">
                                        <span x-text="account.account_number"></span> • 
                                        <span x-text="account.account_type_label"></span> • 
                                        <span x-text="account.currency"></span>
                                    </p>
                                    <div class="mt-1">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium"
                                              :class="getStatusClass(account.status)"
                                              x-text="account.status"></span>
                                    </div>
                                </div>
                            </div>
                            <div class="text-right">
                                <p class="text-lg font-bold text-gray-900" x-text="formatCurrency(account.balance)"></p>
                                <p class="text-sm text-gray-500">Available: <span x-text="formatCurrency(account.available_balance)"></span></p>
                                <div class="mt-2 space-x-2">
                                    <a :href="`/accounts/${account.id}`" 
                                       class="text-blue-600 hover:text-blue-500 text-sm">View Details</a>
                                    <a :href="`/accounts/${account.id}/transfer`" 
                                       class="text-blue-600 hover:text-blue-500 text-sm">Transfer</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <div x-show="accounts.length === 0" class="text-center py-8">
                <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                </svg>
                <p class="mt-2 text-sm text-gray-500">No accounts yet</p>
                <p class="text-sm text-gray-500">Create your first account to get started</p>
            </div>
        </div>
    </div>

    <!-- Create Account Modal -->
    <div x-show="showCreateModal" x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         style="display: none;">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            <div class="fixed inset-0 transition-opacity" @click="showCreateModal = false">
                <div class="absolute inset-0 bg-gray-500 opacity-75"></div>
            </div>

            <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                <form @submit.prevent="createAccount">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
                        <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">Create New Account</h3>
                        
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700">Account Name</label>
                                <input type="text" x-model="form.account_name" required
                                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                                       placeholder="My Savings Account">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Account Type</label>
                                <select x-model="form.account_type" required
                                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                    <option value="">Select Account Type</option>
                                    <option value="savings">Savings Account</option>
                                    <option value="current">Current Account</option>
                                    <option value="business">Business Account</option>
                                    <option value="fixed_deposit">Fixed Deposit</option>
                                    <option value="joint">Joint Account</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Currency</label>
                                <select x-model="form.currency" required
                                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                    <option value="">Select Currency</option>
                                    <option value="USD">USD - US Dollar</option>
                                    <option value="EUR">EUR - Euro</option>
                                    <option value="GBP">GBP - British Pound</option>
                                    <option value="NGN">NGN - Nigerian Naira</option>
                                    <option value="GHS">GHS - Ghanaian Cedi</option>
                                    <option value="KES">KES - Kenyan Shilling</option>
                                    <option value="ZAR">ZAR - South African Rand</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Initial Deposit (Optional)</label>
                                <input type="number" x-model="form.initial_deposit" step="0.01" min="0"
                                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                                       placeholder="0.00">
                            </div>
                        </div>
                    </div>

                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button type="submit" 
                                :disabled="processing"
                                class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:ml-3 sm:w-auto sm:text-sm disabled:opacity-50">
                            <span x-show="!processing">Create Account</span>
                            <span x-show="processing">Creating...</span>
                        </button>
                        <button type="button" @click="showCreateModal = false"
                                class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function accountsPage() {
    return {
        accounts: [],
        totalBalance: 0,
        availableBalance: 0,
        showCreateModal: false,
        processing: false,
        form: {
            account_name: '',
            account_type: '',
            currency: '',
            initial_deposit: ''
        },

        async init() {
            await this.loadAccounts();
        },

        async loadAccounts() {
            try {
                const response = await fetch('/api/accounts', {
                    headers: {
                        'Authorization': 'Bearer ' + this.getApiToken()
                    }
                });
                const data = await response.json();
                
                this.accounts = data.data.accounts;
                this.totalBalance = data.data.total_balance;
                this.availableBalance = data.data.total_available_balance;
            } catch (error) {
                console.error('Error loading accounts:', error);
            }
        },

        async createAccount() {
            this.processing = true;
            
            try {
                const response = await fetch('/api/accounts', {
                    method: 'POST',
                    headers: {
                        'Authorization': 'Bearer ' + this.getApiToken(),
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify(this.form)
                });
                
                const data = await response.json();
                
                if (data.status === 'success') {
                    this.showCreateModal = false;
                    this.form = {
                        account_name: '',
                        account_type: '',
                        currency: '',
                        initial_deposit: ''
                    };
                    await this.loadAccounts();
                    this.showSuccess('Account created successfully');
                } else {
                    this.showError(data.message);
                }
            } catch (error) {
                this.showError('Failed to create account');
            } finally {
                this.processing = false;
            }
        },

        formatCurrency(amount) {
            return new Intl.NumberFormat('en-US', {
                style: 'currency',
                currency: 'USD'
            }).format(amount);
        },

        getStatusClass(status) {
            const classes = {
                'active': 'bg-green-100 text-green-800',
                'inactive': 'bg-gray-100 text-gray-800',
                'frozen': 'bg-red-100 text-red-800',
                'closed': 'bg-gray-100 text-gray-800'
            };
            return classes[status] || 'bg-gray-100 text-gray-800';
        },

        getApiToken() {
            // Get token from meta tag or local storage
            return document.querySelector('meta[name="api-token"]')?.getAttribute('content') || 
                   localStorage.getItem('api_token');
        },

        showSuccess(message) {
            // Show success notification
            console.log(message);
        },

        showError(message) {
            // Show error notification
            console.error(message);
        }
    }
}
</script>
@endsection
