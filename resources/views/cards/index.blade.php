@extends('layouts.app')

@section('title', 'Cards')

@section('page-title', 'My Cards')

@section('content')
<div x-data="cardsPage()" x-init="init()">
    <!-- Header -->
    <div class="mb-8">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-2xl font-bold text-gray-900">My Cards</h2>
                <p class="mt-1 text-gray-600">Manage your debit and credit cards</p>
            </div>
            <button @click="showCreateModal = true" 
                    class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 flex items-center">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                New Card
            </button>
        </div>
    </div>

    <!-- Cards Summary -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-blue-100 rounded-full">
                    <svg class="h-6 w-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Total Cards</p>
                    <p class="text-2xl font-bold text-gray-900" x-text="stats.total_cards">0</p>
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
                    <p class="text-sm font-medium text-gray-500">Active Cards</p>
                    <p class="text-2xl font-bold text-gray-900" x-text="stats.active_cards">0</p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-purple-100 rounded-full">
                    <svg class="h-6 w-6 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Virtual Cards</p>
                    <p class="text-2xl font-bold text-gray-900" x-text="stats.virtual_cards">0</p>
                </div>
            </div>
        </div>

        <div class="bg-white p-6 rounded-lg shadow">
            <div class="flex items-center">
                <div class="p-3 bg-red-100 rounded-full">
                    <svg class="h-6 w-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                    </svg>
                </div>
                <div class="ml-4">
                    <p class="text-sm font-medium text-gray-500">Blocked Cards</p>
                    <p class="text-2xl font-bold text-gray-900" x-text="stats.blocked_cards">0</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Cards Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <template x-for="card in cards" :key="card.id">
            <div class="bg-gradient-to-br from-blue-600 to-blue-800 rounded-lg p-6 text-white shadow-lg relative overflow-hidden">
                <!-- Card Background Pattern -->
                <div class="absolute inset-0 opacity-10">
                    <div class="absolute top-0 right-0 w-32 h-32 bg-white rounded-full -mr-16 -mt-16"></div>
                    <div class="absolute bottom-0 left-0 w-24 h-24 bg-white rounded-full -ml-12 -mb-12"></div>
                </div>

                <!-- Card Content -->
                <div class="relative z-10">
                    <!-- Card Brand -->
                    <div class="flex justify-between items-start mb-4">
                        <div>
                            <span class="text-xs font-medium opacity-75" x-text="card.card_brand_label"></span>
                            <p class="text-xs opacity-75 mt-1" x-text="card.card_type_label"></p>
                        </div>
                        <div class="text-right">
                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium"
                                  :class="card.status === 'active' ? 'bg-green-500' : 'bg-red-500'"
                                  x-text="card.status_label"></span>
                            <p class="text-xs opacity-75 mt-1" x-show="card.is_default">Default</p>
                        </div>
                    </div>

                    <!-- Card Number -->
                    <div class="mb-6">
                        <p class="text-lg font-mono tracking-wider" x-text="card.masked_card_number"></p>
                    </div>

                    <!-- Card Details -->
                    <div class="flex justify-between items-end">
                        <div>
                            <p class="text-xs opacity-75 mb-1">Cardholder</p>
                            <p class="text-sm font-medium" x-text="card.cardholder_name"></p>
                        </div>
                        <div class="text-right">
                            <p class="text-xs opacity-75 mb-1">Expires</p>
                            <p class="text-sm font-medium" x-text="card.expiry_date"></p>
                        </div>
                    </div>
                </div>

                <!-- Card Actions -->
                <div class="absolute bottom-4 right-4 opacity-0 hover:opacity-100 transition-opacity">
                    <div class="flex space-x-2">
                        <button @click="viewCardDetails(card)" 
                                class="p-2 bg-white bg-opacity-20 rounded-full hover:bg-opacity-30">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                            </svg>
                        </button>
                        <button x-show="card.status === 'active'" @click="blockCard(card)"
                                class="p-2 bg-red-500 bg-opacity-20 rounded-full hover:bg-opacity-30">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                            </svg>
                        </button>
                        <button x-show="card.status === 'blocked'" @click="unblockCard(card)"
                                class="p-2 bg-green-500 bg-opacity-20 rounded-full hover:bg-opacity-30">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>

    <!-- Empty State -->
    <div x-show="cards.length === 0" class="text-center py-12">
        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
        </svg>
        <h3 class="mt-2 text-sm font-medium text-gray-900">No cards</h3>
        <p class="mt-1 text-sm text-gray-500">Get started by creating a new card.</p>
        <div class="mt-6">
            <button @click="showCreateModal = true" 
                    class="inline-flex items-center px-4 py-2 border border-transparent shadow-sm text-sm font-medium rounded-md text-white bg-blue-600 hover:bg-blue-700">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Create Card
            </button>
        </div>
    </div>

    <!-- Create Card Modal -->
    <div x-show="showCreateModal" x-cloak style="display: none;">
        <div class="fixed inset-0 z-50 overflow-y-auto">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div class="fixed inset-0 transition-opacity" @click="showCreateModal = false">
                    <div class="absolute inset-0 bg-gray-500 opacity-75"></div>
                </div>

                <div class="inline-block align-bottom bg-white rounded-lg text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full">
                    <form @submit.prevent="createCard">
                        <div class="bg-white px-4 pt-5 pb-4 sm:p-6">
                            <h3 class="text-lg leading-6 font-medium text-gray-900 mb-4">Create New Card</h3>
                            
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Account</label>
                                    <select x-model="form.account_id" required
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                        <option value="">Select Account</option>
                                        <template x-for="account in accounts" :key="account.id">
                                            <option :value="account.id" x-text="`${account.account_name} - ${account.account_number}`"></option>
                                        </template>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Card Type</label>
                                    <select x-model="form.card_type" required
                                            class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm">
                                        <option value="">Select Card Type</option>
                                        <option value="debit">Debit Card</option>
                                        <option value="credit">Credit Card</option>
                                        <option value="virtual">Virtual Card</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Cardholder Name</label>
                                    <input type="text" x-model="form.cardholder_name" required
                                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                                           placeholder="John Doe">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700">PIN</label>
                                    <input type="password" x-model="form.pin" required
                                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                                           placeholder="••••">
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Confirm PIN</label>
                                    <input type="password" x-model="form.pin_confirmation" required
                                           class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                                           placeholder="••••">
                                </div>

                                <div class="grid grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700">Daily Limit</label>
                                        <input type="number" x-model="form.daily_spending_limit" step="0.01" min="0"
                                               class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                                               placeholder="1000.00">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700">Monthly Limit</label>
                                        <input type="number" x-model="form.monthly_spending_limit" step="0.01" min="0"
                                               class="mt-1 block w-full px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:ring-blue-500 focus:border-blue-500 sm:text-sm"
                                               placeholder="10000.00">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="bg-gray-50 px-4 py-3 sm:px-6 sm:flex sm:flex-row-reverse">
                            <button type="submit" 
                                    :disabled="processing"
                                    class="w-full inline-flex justify-center rounded-md border border-transparent shadow-sm px-4 py-2 bg-blue-600 text-base font-medium text-white hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 sm:ml-3 sm:w-auto sm:text-sm disabled:opacity-50">
                                <span x-show="!processing">Create Card</span>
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
</div>

<script>
function cardsPage() {
    return {
        cards: [],
        accounts: [],
        stats: {
            total_cards: 0,
            active_cards: 0,
            virtual_cards: 0,
            blocked_cards: 0
        },
        showCreateModal: false,
        processing: false,
        form: {
            account_id: '',
            card_type: '',
            cardholder_name: '',
            pin: '',
            pin_confirmation: '',
            daily_spending_limit: '',
            monthly_spending_limit: ''
        },

        async init() {
            await this.loadAccounts();
            await this.loadCards();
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

        async loadCards() {
            try {
                const response = await fetch('/api/cards', {
                    headers: {
                        'Authorization': 'Bearer ' + this.getApiToken()
                    }
                });
                const data = await response.json();
                
                this.cards = data.data.cards;
                this.calculateStats();
            } catch (error) {
                console.error('Error loading cards:', error);
            }
        },

        calculateStats() {
            this.stats.total_cards = this.cards.length;
            this.stats.active_cards = this.cards.filter(card => card.status === 'active').length;
            this.stats.virtual_cards = this.cards.filter(card => card.is_virtual).length;
            this.stats.blocked_cards = this.cards.filter(card => card.status === 'blocked').length;
        },

        async createCard() {
            if (this.form.pin !== this.form.pin_confirmation) {
                this.showError('PIN confirmation does not match');
                return;
            }

            this.processing = true;
            
            try {
                const response = await fetch('/api/cards', {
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
                        account_id: '',
                        card_type: '',
                        cardholder_name: '',
                        pin: '',
                        pin_confirmation: '',
                        daily_spending_limit: '',
                        monthly_spending_limit: ''
                    };
                    await this.loadCards();
                    this.showSuccess('Card created successfully');
                } else {
                    this.showError(data.message);
                }
            } catch (error) {
                this.showError('Failed to create card');
            } finally {
                this.processing = false;
            }
        },

        async blockCard(card) {
            if (!confirm('Are you sure you want to block this card?')) {
                return;
            }

            try {
                const response = await fetch(`/api/cards/${card.id}/block`, {
                    method: 'POST',
                    headers: {
                        'Authorization': 'Bearer ' + this.getApiToken(),
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    }
                });
                
                const data = await response.json();
                
                if (data.status === 'success') {
                    await this.loadCards();
                    this.showSuccess('Card blocked successfully');
                } else {
                    this.showError(data.message);
                }
            } catch (error) {
                this.showError('Failed to block card');
            }
        },

        async unblockCard(card) {
            try {
                const response = await fetch(`/api/cards/${card.id}/unblock`, {
                    method: 'POST',
                    headers: {
                        'Authorization': 'Bearer ' + this.getApiToken(),
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                    }
                });
                
                const data = await response.json();
                
                if (data.status === 'success') {
                    await this.loadCards();
                    this.showSuccess('Card unblocked successfully');
                } else {
                    this.showError(data.message);
                }
            } catch (error) {
                this.showError('Failed to unblock card');
            }
        },

        viewCardDetails(card) {
            console.log('View card details:', card);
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
