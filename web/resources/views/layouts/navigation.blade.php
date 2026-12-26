<nav x-data="{ open: false }" class="bg-white border-b sm:border-b-0 sm:border-r border-gray-200 sm:w-60 sm:shrink-0 sm:sticky sm:top-0 sm:h-screen sm:flex sm:flex-col">
    <!-- Logo dan tombol menu (HP) -->
    <div class="flex items-center justify-between h-16 px-4">
        <a href="{{ route('dashboard') }}" class="flex items-center gap-2">
            <x-application-logo class="block h-8 w-auto fill-current text-gray-800" />
            <span class="font-semibold text-gray-800">Chatbot Kantor</span>
        </a>

        <button type="button" @click="open = ! open" class="sm:hidden p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100" aria-label="Menu">
            <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>
    </div>

    <div :class="{ 'hidden': ! open }" class="hidden sm:flex sm:flex-col sm:flex-1">
        <!-- Menu -->
        <div class="py-2 space-y-1">
            <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                Dashboard
            </x-responsive-nav-link>
            @can('view-sales')
                <x-responsive-nav-link :href="route('penjualan')" :active="request()->routeIs('penjualan')">
                    Data Penjualan
                </x-responsive-nav-link>
            @endcan
            @can('use-chat')
                <x-responsive-nav-link :href="route('chat')" :active="request()->routeIs('chat')">
                    Chatbot
                </x-responsive-nav-link>
            @endcan
        </div>

        <!-- Akun, di bagian bawah -->
        <div class="sm:mt-auto py-3 border-t border-gray-200 space-y-1">
            <div class="px-4 pb-1">
                <div class="font-medium text-sm text-gray-800">{{ Auth::user()->name }}</div>
                <div class="text-xs text-gray-500 break-all">{{ Auth::user()->email }}</div>
            </div>

            <x-responsive-nav-link :href="route('profile.edit')" :active="request()->routeIs('profile.edit')">
                Profile
            </x-responsive-nav-link>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-responsive-nav-link :href="route('logout')"
                        onclick="event.preventDefault(); this.closest('form').submit();">
                    Log Out
                </x-responsive-nav-link>
            </form>
        </div>
    </div>
</nav>