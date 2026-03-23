<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment - {{ $paymentLink->title }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://js.stripe.com/v3/"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="bg-gray-50 min-h-screen flex items-center justify-center px-4">
    <div x-data="paymentForm()" x-init="init()" class="w-full max-w-md">
        <!-- Header -->
        <div class="text-center mb-8">
            <div class="mx-auto h-16 w-16 bg-blue-600 rounded-full flex items-center justify-center mb-4">
                <svg class="h-8 w-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
            </div>
            <h1 class="text-2xl font-bold text-gray-900">{{ $paymentLink->title }}</h1>
            @if($paymentLink->description)
                <p class="mt-2 text-gray-600">{{ $paymentLink->description }}</p>
            @endif
            <div class="mt-4">
                <span class="text-3xl font-bold text-gray-900">
                    {{ $paymentLink->currency_symbol }}{{ number_format($paymentLink->amount, 2) }}
                </span>
                @if(!$paymentLink->fixed_amount)
                    <span class="text-sm text-gray-500">or more</span>
                @endif
            </div>
        </div>

        <!-- Payment Form -->
        <div class="bg-white shadow-lg rounded-lg p-6">
            <form @submit.prevent="processPayment">
                <!-- Amount Input (for flexible payments) -->
                @if(!$paymentLink->fixed_amount)
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Payment Amount</label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-500">
                                {{ $paymentLink->currency_symbol }}
                            </span>
                            <input type="number" 
                                   x-model="form.amount"
                                   min="{{ $paymentLink->min_amount }}"
                                   max="{{ $paymentLink->max_amount }}"
                                   step="0.01"
                                   class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="0.00"
                                   required>
                        </div>
                        @if($paymentLink->min_amount || $paymentLink->max_amount)
                            <p class="mt-1 text-sm text-gray-500">
                                @if($paymentLink->min_amount)Min: {{ $paymentLink->currency_symbol }}{{ number_format($paymentLink->min_amount, 2) }}@endif
                                @if($paymentLink->min_amount && $paymentLink->max_amount) - @endif
                                @if($paymentLink->max_amount)Max: {{ $paymentLink->currency_symbol }}{{ number_format($paymentLink->max_amount, 2) }}@endif
                            </p>
                        @endif
                    </div>
                @else
                    <input type="hidden" x-model="form.amount" :value="{{ $paymentLink->amount }}">
                @endif

                <!-- Customer Details -->
                @if($paymentLink->require_customer_details)
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Full Name</label>
                        <input type="text" 
                               x-model="form.customer_name"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               placeholder="John Doe"
                               required>
                    </div>

                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Email Address</label>
                        <input type="email" 
                               x-model="form.customer_email"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               placeholder="john@example.com"
                               required>
                    </div>

                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Phone Number (Optional)</label>
                        <input type="tel" 
                               x-model="form.customer_phone"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               placeholder="+1234567890">
                    </div>
                @endif

                <!-- Payment Method Selection -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Payment Method</label>
                    <div class="space-y-2">
                        <label class="flex items-center p-3 border border-gray-300 rounded-lg cursor-pointer hover:bg-gray-50">
                            <input type="radio" x-model="form.payment_method" value="card" class="mr-3" required>
                            <svg class="w-5 h-5 mr-2 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                            </svg>
                            <span>Credit/Debit Card</span>
                        </label>
                        
                        <label class="flex items-center p-3 border border-gray-300 rounded-lg cursor-pointer hover:bg-gray-50">
                            <input type="radio" x-model="form.payment_method" value="bank_transfer" class="mr-3">
                            <svg class="w-5 h-5 mr-2 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                            </svg>
                            <span>Bank Transfer</span>
                        </label>
                        
                        <label class="flex items-center p-3 border border-gray-300 rounded-lg cursor-pointer hover:bg-gray-50">
                            <input type="radio" x-model="form.payment_method" value="mobile_money" class="mr-3">
                            <svg class="w-5 h-5 mr-2 text-gray-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                            </svg>
                            <span>Mobile Money</span>
                        </label>
                    </div>
                </div>

                <!-- Card Details (shown when card is selected) -->
                <div x-show="form.payment_method === 'card'" x-transition class="mb-4">
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-2">Card Number</label>
                        <input type="text" 
                               x-model="form.card_number"
                               x-mask="#### #### #### ####"
                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               placeholder="1234 5678 9012 3456"
                               required>
                    </div>

                    <div class="grid grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">Expiry Date</label>
                            <input type="text" 
                                   x-model="form.card_expiry"
                                   x-mask="##/##"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="MM/YY"
                                   required>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">CVV</label>
                            <input type="text" 
                                   x-model="form.card_cvv"
                                   x-mask="###"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                                   placeholder="123"
                                   required>
                        </div>
                    </div>
                </div>

                <!-- Submit Button -->
                <button type="submit" 
                        :disabled="processing"
                        class="w-full bg-blue-600 text-white py-3 px-4 rounded-lg font-medium hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed">
                    <span x-show="!processing">Pay {{ $paymentLink->currency_symbol }}<span x-text="formatAmount(form.amount)"></span></span>
                    <span x-show="processing">Processing...</span>
                </button>

                <!-- Error Message -->
                <div x-show="error" x-transition class="mt-4 p-3 bg-red-100 border border-red-400 text-red-700 rounded-lg">
                    <span x-text="error"></span>
                </div>

                <!-- Success Message -->
                <div x-show="success" x-transition class="mt-4 p-3 bg-green-100 border border-green-400 text-green-700 rounded-lg">
                    <span x-text="success"></span>
                </div>
            </form>
        </div>

        <!-- Security Badge -->
        <div class="mt-6 text-center">
            <div class="inline-flex items-center text-sm text-gray-500">
                <svg class="w-4 h-4 mr-2 text-green-500" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/>
                </svg>
                Secured by BankSaaS
            </div>
        </div>
    </div>

    <script>
        function paymentForm() {
            return {
                form: {
                    amount: {{ $paymentLink->amount }},
                    customer_name: '',
                    customer_email: '',
                    customer_phone: '',
                    payment_method: 'card',
                    card_number: '',
                    card_expiry: '',
                    card_cvv: '',
                },
                processing: false,
                error: null,
                success: null,
                
                init() {
                    // Set default amount for fixed amount links
                    @if($paymentLink->fixed_amount)
                        this.form.amount = {{ $paymentLink->amount }};
                    @endif
                },
                
                async processPayment() {
                    this.processing = true;
                    this.error = null;
                    this.success = null;
                    
                    try {
                        const response = await fetch(`/pay/{{ $paymentLink->link_reference }}/process`, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                            },
                            body: JSON.stringify(this.form)
                        });
                        
                        const data = await response.json();
                        
                        if (data.status === 'success') {
                            this.success = data.message;
                            // Redirect to success page
                            setTimeout(() => {
                                window.location.href = data.data.redirect_url || '/payment/success';
                            }, 2000);
                        } else {
                            this.error = data.message;
                        }
                    } catch (error) {
                        this.error = 'Payment processing failed. Please try again.';
                    } finally {
                        this.processing = false;
                    }
                },
                
                formatAmount(amount) {
                    return parseFloat(amount).toFixed(2);
                }
            }
        }
    </script>
</body>
</html>
