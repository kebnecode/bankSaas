<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'BankSaaS') - Authentication</title>
    
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <!-- Custom styles -->
    <style>
        [x-cloak] { display: none !important; }
    </style>
    
    @stack('styles')
</head>
<body class="bg-gray-50">
    <!-- Simple Header -->
    <nav class="bg-white shadow-sm">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between h-16">
                <div class="flex items-center">
                    <a href="{{ route('landing') }}" class="text-2xl font-bold text-blue-600">Nigeria Kogola Banking</a>
                </div>
                <div class="flex items-center space-x-4">
                    @if(request()->routeIs('login'))
                        <a href="{{ route('register') }}" class="text-gray-700 hover:text-blue-600 px-3 py-2 rounded-md text-sm font-medium">
                            Create Account
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="text-gray-700 hover:text-blue-600 px-3 py-2 rounded-md text-sm font-medium">
                            Sign In
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <main class="flex-1">
        @yield('content')
    </main>

    <!-- Simple Footer -->
    <footer class="bg-gray-800 text-white py-8">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center">
                <p class="text-sm">&copy; 2024 Nigeria Kogola Banking. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <!-- Flash Messages -->
    @if(session('flash'))
        <div class="fixed bottom-4 right-4 z-50">
            @foreach(session('flash') as $type => $message)
                <div class="mb-2 p-4 rounded-lg shadow-lg {{ $type === 'success' ? 'bg-green-500' : 'bg-red-500' }} text-white">
                    {{ $message }}
                </div>
            @endforeach
        </div>
    @endif

    <!-- Scripts -->
    @stack('scripts')
    
    <!-- Flash message auto-dismiss -->
    <script>
        setTimeout(function() {
            const flashMessages = document.querySelectorAll('.fixed.bottom-4.right-4 > div');
            flashMessages.forEach(function(message) {
                message.style.transition = 'opacity 0.5s';
                message.style.opacity = '0';
                setTimeout(function() {
                    message.remove();
                }, 500);
            });
        }, 5000);
    </script>
</body>
</html>
