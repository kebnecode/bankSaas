@extends('layouts.app')

@section('title', 'Transactions')

@section('page-title', 'Transactions')

@section('content')
<div x-data="transactionsPage()" x-init="init()">
    <!-- Header -->
    <div class="mb-8">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-2xl font-bold text-gray-900">Transactions</h2>
                <p class="mt-1 text-gray-600">View and manage your transaction history</p>
            </div>
            <div class="flex space-x-3">
                <button @click="showTransferModal = true" 
                        class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 flex items-center">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                    </svg>
                    Transfer
                </button>
                <button @click="showDepositModal = true" 
                        class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700 flex items-center">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5m0 0l5 5m-5-5v12"/>
                    </svg>
                    Deposit
                </button>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="bg-white shadow rounded-lg mb-6">
        <div class="p-4">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Search</label>
                    <input type="text" x-model="filters.search" @input="loadTransactions()"
                           class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                           placeholder="Search transactions...">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Type</label>
                    <select x-model="filters.type" @change="loadTransactions()"
                            class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                        <option value="">All Types</option>
                        <option value="credit">Credit</option>
                        <option value="debit">Debit</option>
                        <option value="transfer">Transfer</option>
                        <option value="deposit">Deposit</option>
                        <option value="withdrawal">Withdrawal</option>
                        <option value="payment">Payment</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <select x-model="filters.status" @change="loadTransactions()"
                            class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                        <option value="">All Status</option>
                        <option value="completed">Completed</option>
                        <option value="pending">Pending</option>
                        <option value="failed">Failed</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Date Range</label>
                    <select x-model="filters.dateRange" @change="loadTransactions()"
                            class="block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                        <option value="">All Time</option>
                        <option value="today">Today</option>
                        <option value="week">This Week</option>
                        <option value="month">This Month</option>
                        <option value="year">This Year</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- Transaction Summary -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-green-100 rounded-full">
                    <svg class="h-6 w-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5m0 0l5 5m-5-5v12"/>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Total Credits</p>
                    <p class="text-xl font-bold text-gray-900" x-text="formatCurrency(summary.total_credits)">$0.00</p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-red-100 rounded-full">
                    <svg class="h-6 w-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 13l-5 5m0 0l-5-5m5 5V6"/>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Total Debits</p>
                    <p class="text-xl font-bold text-gray-900" x-text="formatCurrency(summary.total_debits)">$0.00</p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-blue-100 rounded-full">
                    <svg class="h-6 w-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Pending</p>
                    <p class="text-xl font-bold text-gray-900" x-text="summary.pending_transactions">0</p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-purple-100 rounded-full">
                    <svg class="h-6 w-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Net Balance</p>
                    <p class="text-xl font-bold text-gray-900" x-text="formatCurrency(summary.total_credits - summary.total_debits)">$0.00</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Transactions List -->
    <div class="bg-white shadow rounded-lg">
        <div class="px-4 py-5 sm:p-6">
            <h3 class="text-lg font-medium text-gray-900 mb-4">Recent Transactions</h3>
            
            <div class="overflow-hidden">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead>
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Transaction</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <template x-for="transaction in transactions" :key="transaction.id">
                            <tr class="hover:bg-gray-50">
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center">
                                        <div class="flex-shrink-0 h-10 w-10">
                                            <div class="h-10 w-10 rounded-full flex items-center justify-center"
                                                 :class="transaction.type === 'credit' ? 'bg-green-100' : 'bg-red-100'">
                                                <svg class="h-6 w-6" :class="transaction.type === 'credit' ? 'text-green-600' : 'text-red-600'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" 
                                                          :d="transaction.type === 'credit' ? 'M7 11l5-5m0 0l5 5m-5-5v12' : 'M17 13l-5 5m0 0l-5-5m5 5V6'"/>
                                                </svg>
                                            </div>
                                        </div>
                                        <div class="ml-4">
                                            <div class="text-sm font-medium text-gray-900" x-text="transaction.description"></div>
                                            <div class="text-sm text-gray-500" x-text="transaction.transaction_reference"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full"
                                          :class="getTypeClass(transaction.type)"
                                          x-text="transaction.type_label"></span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="text-sm font-medium" 
                                          :class="transaction.type === 'credit' ? 'text-green-600' : 'text-red-600'"
                                          x-text="formatCurrency(transaction.amount)"></span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full"
                                          :class="getStatusClass(transaction.status)"
                                          x-text="transaction.status_label"></span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <div x-text="transaction.date"></div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <button @click="viewTransaction(transaction)" 
                                            class="text-blue-600 hover:text-blue-900 mr-3">View</button>
                                    <button x-show="transaction.can_reverse" @click="reverseTransaction(transaction)" 
                                            class="text-red-600 hover:text-red-900">Reverse</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                
                <div x-show="transactions.length === 0" class="text-center py-8">
                    <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                    </svg>
                    <p class="mt-2 text-sm text-gray-500">No transactions found</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Transfer Modal -->
    <div x-show="showTransferModal" x-cloak style="display: none;">
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 transition-opacity" @click="showTransferModal = false">
                    <div class="absolute inset-0 bg-gray-500 opacity-75"></div>
                </div>

                <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                    <div class="bg-white px-4 pt-5 pb-4 sm:p-6">
                        <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">Make Transfer</h3>
                        
                        <div class="space-y-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700">From Account</label>
                                <select x-model="transferForm.from_account_id" required
                                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                    <option value="">Select Account</option>
                                    <template x-for="account in accounts" :key="account.id">
                                        <option :value="account.id" x-text="`${account.account_name} - ${account.account_number} (${formatCurrency(account.balance)})`"></option>
                                    </template>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">To Account</label>
                                <select x-model="transferForm.to_account_id" required
                                        class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                    <option value="">Select Account</option>
                                    <template x-for="account in accounts" :key="account.id">
                                        <option :value="account.id" x-show="account.id != transferForm.from_account_id" x-text="`${account.account_name} - ${account.account_number}`"></option>
                                    </template>
                                </select>
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Amount</label>
                                <input type="number" x-model="transferForm.amount" step="0.01" min="0.01" required
                                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                                       placeholder="0.00">
                            </div>

                            <div>
                                <label class="block text-sm font-medium text-gray-700">Description</label>
                                <input type="text" x-model="transferForm.description"
                                       class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                                       placeholder="Transfer description">
                            </div>
                        </div>
                    </div>

                    <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                        <button type="button" @click="processTransfer"
                                :disabled="processingTransfer"
                                class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:ml-3 sm:w-auto sm:text-sm disabled:opacity-50">
                            <span x-show="!processingTransfer">Transfer</span>
                            <span x-show="processingTransfer">Processing...</span>
                        </button>
                        <button type="button" @click="showTransferModal = false"
                                class="mt-3 w-full inline-flex justify-center rounded-md border border-gray-300 shadow-sm px-4 py-2 bg-white text-base font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-indigo-500 sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function transactionsPage() {
    return {
        transactions: [],
        accounts: [],
        summary: {
            total_credits: 0,
            total_debits: 0,
            pending_transactions: 0
        },
        filters: {
            search: '',
            type: '',
            status: '',
            dateRange: ''
        },
        showTransferModal: false,
        showDepositModal: false,
        processingTransfer: false,
        transferForm: {
            from_account_id: '',
            to_account_id: '',
            amount: '',
            description: ''
        },

        async init() {
            await this.loadAccounts();
            await this.loadTransactions();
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
            } catch (error) {
                console.error('Error loading accounts:', error);
            }
        },

        async loadTransactions() {
            try {
                const params = new URLSearchParams(this.filters);
                const response = await fetch(`/api/transactions?${params}`, {
                    headers: {
                        'Authorization': 'Bearer ' + this.getApiToken()
                    }
                });
                const data = await response.json();
                
                this.transactions = data.data.transactions.data;
                this.summary = data.data.summary;
            } catch (error) {
                console.error('Error loading transactions:', error);
            }
        },

        async processTransfer() {
            this.processingTransfer = true;
            
            try {
                const response = await fetch('/api/transactions/transfer', {
                    method: 'POST',
                    headers: {
                        'Authorization': 'Bearer ' + this.getApiToken(),
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    },
                    body: JSON.stringify(this.transferForm)
                });
                
                const data = await response.json();
                
                if (data.status === 'success') {
                    this.showTransferModal = false;
                    this.transferForm = {
                        from_account_id: '',
                        to_account_id: '',
                        amount: '',
                        description: ''
                    };
                    await this.loadTransactions();
                    await this.loadAccounts();
                    this.showSuccess('Transfer completed successfully');
                } else {
                    this.showError(data.message);
                }
            } catch (error) {
                this.showError('Transfer failed');
            } finally {
                this.processingTransfer = false;
            }
        },

        viewTransaction(transaction) {
            // View transaction details
            console.log('View transaction:', transaction);
        },

        async reverseTransaction(transaction) {
            if (!confirm('Are you sure you want to reverse this transaction?')) {
                return;
            }

            try {
                const response = await fetch(`/api/transactions/${transaction.id}/reverse`, {
                    method: 'POST',
                    headers: {
                        'Authorization': 'Bearer ' + this.getApiToken(),
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    }
                });
                
                const data = await response.json();
                
                if (data.status === 'success') {
                    await this.loadTransactions();
                    this.showSuccess('Transaction reversed successfully');
                } else {
                    this.showError(data.message);
                }
            } catch (error) {
                this.showError('Failed to reverse transaction');
            }
        },

        formatCurrency(amount) {
            return new Intl.NumberFormat('en-US', {
                style: 'currency',
                currency: 'USD'
            }).format(amount);
        },

        getTypeClass(type) {
            const classes = {
                'credit': 'bg-green-100 text-green-800',
                'debit': 'bg-red-100 text-red-800',
                'transfer': 'bg-blue-100 text-blue-800',
                'deposit': 'bg-green-100 text-green-800',
                'withdrawal': 'bg-red-100 text-red-800',
                'payment': 'bg-purple-100 text-purple-800'
            };
            return classes[type] || 'bg-gray-100 text-gray-800';
        },

        getStatusClass(status) {
            const classes = {
                'completed': 'bg-green-100 text-green-800',
                'pending': 'bg-yellow-100 text-yellow-800',
                'failed': 'bg-red-100 text-red-800',
                'cancelled': 'bg-gray-100 text-gray-800'
            };
            return classes[status] || 'bg-gray-100 text-gray-800';
        },

        getApiToken() {
            return document.querySelector('meta[name="api-token"]')?.getAttribute('content') || 
                   localStorage.getItem('api_token');
        },

        showSuccess(message) {
            console.log(message);
        },

        showError(message) {
            console.error(message);
        }
    }
}
</script>
@endsection
