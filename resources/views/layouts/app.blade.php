<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sistem Absensi Karyawan')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800 antialiased min-h-screen">
@auth
<div x-data="appShell()" x-init="init()" class="min-h-screen flex flex-col md:flex-row">
    <!-- Sidebar -->
    <aside class="w-full md:w-64 bg-slate-900 text-slate-100 flex-shrink-0 flex flex-col">
        <div class="p-4 border-b border-slate-800 flex items-center justify-between">
            <div>
                <div class="font-bold text-lg tracking-tight text-white">AbsensiKu</div>
                <div class="text-xs text-slate-400">{{ auth()->user()->isAdminHrd() ? 'Admin / HRD' : 'Portal Karyawan' }}</div>
            </div>
            <button @click="mobileMenu = !mobileMenu" class="md:hidden text-slate-300 hover:text-white p-1">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>
        </div>

        <nav :class="mobileMenu ? 'block' : 'hidden md:block'" class="flex-1 p-3 space-y-1 text-sm">
            @if(auth()->user()->isAdminHrd())
                <a href="{{ route('admin.dashboard') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('admin.dashboard') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Dashboard Admin</a>
                <a href="{{ route('admin.attendances') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('admin.attendances') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Monitoring & Koreksi Absensi</a>
                <a href="{{ route('admin.leaves') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('admin.leaves') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Persetujuan Izin / Cuti</a>
                <a href="{{ route('admin.departments') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('admin.departments') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Departemen & Jabatan</a>
                <a href="{{ route('admin.employees') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('admin.employees') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Master Karyawan</a>
                <a href="{{ route('admin.shifts') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('admin.shifts') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Shift, Jadwal & Libur</a>
                <a href="{{ route('admin.reports') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('admin.reports') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Laporan & Ekspor</a>
                <div class="pt-3 mt-3 border-t border-slate-800 text-xs uppercase text-slate-500 px-3">Absensi Pribadi</div>
            @endif

            <a href="{{ route('employee.dashboard') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('employee.dashboard') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Clock-In / Out</a>
            <a href="{{ route('employee.attendances') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('employee.attendances') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Riwayat Absensi</a>
            <a href="{{ route('employee.leaves') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('employee.leaves') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Izin, Sakit & Cuti</a>
            <a href="{{ route('profile') }}" class="block px-3 py-2 rounded-lg {{ request()->routeIs('profile') ? 'bg-indigo-600 text-white font-medium' : 'text-slate-300 hover:bg-slate-800' }}">Profil & Kata Sandi</a>
        </nav>

        <div class="p-3 border-t border-slate-800 hidden md:block">
            <div class="text-xs text-slate-400 truncate">{{ auth()->user()->name }}</div>
            <button @click="logout()" class="mt-2 w-full text-left px-3 py-2 text-sm rounded-lg text-rose-300 hover:bg-slate-800">Keluar</button>
        </div>
    </aside>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col min-w-0">
        <!-- Topbar -->
        <header class="bg-white border-b border-slate-200 px-4 md:px-6 py-3 flex items-center justify-between">
            <h1 class="text-lg font-semibold text-slate-800">@yield('header', 'Dashboard')</h1>

            <div class="flex items-center gap-4">
                <!-- Notifications -->
                <div class="relative" @click.outside="notifOpen = false">
                    <button @click="notifOpen = !notifOpen" class="relative p-2 text-slate-600 hover:text-slate-900 rounded-full hover:bg-slate-100">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <span x-show="unreadCount > 0" x-text="unreadCount" x-cloak class="absolute -top-0.5 -right-0.5 bg-rose-600 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full"></span>
                    </button>

                    <div x-show="notifOpen" x-cloak class="absolute right-0 mt-2 w-80 bg-white rounded-xl shadow-lg border border-slate-200 z-50 overflow-hidden">
                        <div class="px-4 py-2.5 border-b border-slate-100 flex items-center justify-between">
                            <span class="font-semibold text-sm">Notifikasi</span>
                            <button @click="markAllRead()" class="text-xs text-indigo-600 hover:underline">Tandai semua dibaca</button>
                        </div>
                        <div class="max-h-72 overflow-y-auto divide-y divide-slate-100">
                            <template x-if="notifications.length === 0">
                                <div class="p-4 text-xs text-slate-500 text-center">Belum ada notifikasi.</div>
                            </template>
                            <template x-for="n in notifications" :key="n.id">
                                <div @click="markRead(n)" :class="n.read_at ? 'bg-white' : 'bg-indigo-50/60'" class="p-3 cursor-pointer hover:bg-slate-50">
                                    <div class="text-xs font-semibold text-slate-800" x-text="n.data.title"></div>
                                    <div class="text-xs text-slate-600 mt-0.5" x-text="n.data.message"></div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <button @click="logout()" class="md:hidden text-sm text-rose-600 font-medium">Keluar</button>
            </div>
        </header>

        <main class="flex-1 p-4 md:p-6">
            @yield('content')
        </main>
    </div>
</div>
@else
    @yield('content')
@endauth

<script>
window.apiFetch = async function (url, options = {}) {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const headers = {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': token || '',
        ...(options.headers || {}),
    };
    if (!(options.body instanceof FormData) && !headers['Content-Type']) {
        headers['Content-Type'] = 'application/json';
    }
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers,
    });
    if (response.status === 401 && !url.includes('/auth/login')) {
        window.location.href = '/login';
        throw new Error('Unauthenticated');
    }
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const msg = data.message || 'Terjadi kesalahan pada server.';
        const err = new Error(msg);
        err.data = data;
        err.status = response.status;
        throw err;
    }
    return data;
};

function appShell() {
    return {
        mobileMenu: false,
        notifOpen: false,
        notifications: [],
        unreadCount: 0,
        init() {
            this.fetchNotifications();
            setInterval(() => this.fetchNotifications(), 60000);
        },
        async fetchNotifications() {
            try {
                const res = await window.apiFetch('/api/v1/notifications');
                this.notifications = res.data.items || [];
                this.unreadCount = res.data.unread_count || 0;
            } catch (e) {}
        },
        async markRead(n) {
            if (!n.read_at) {
                await window.apiFetch(`/api/v1/notifications/${n.id}/read`, { method: 'PATCH' });
                n.read_at = new Date().toISOString();
                this.unreadCount = Math.max(0, this.unreadCount - 1);
            }
        },
        async markAllRead() {
            await window.apiFetch('/api/v1/notifications/read-all', { method: 'POST' });
            this.notifications.forEach(n => n.read_at = new Date().toISOString());
            this.unreadCount = 0;
        },
        async logout() {
            try {
                await window.apiFetch('/api/v1/auth/logout', { method: 'POST' });
            } finally {
                window.location.href = '/login';
            }
        }
    };
}
</script>
@stack('scripts')
</body>
</html>
