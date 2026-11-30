@extends('layouts.app')

@section('title', 'Login — Sistem Absensi Karyawan')

@section('content')
<div x-data="loginPage()" class="min-h-screen flex items-center justify-center bg-slate-100 p-4">
    <div class="w-full max-w-md bg-white rounded-2xl shadow-lg border border-slate-200 p-6 md:p-8">
        <div class="text-center mb-6">
            <div class="inline-flex items-center justify-center w-12 h-12 rounded-xl bg-indigo-600 text-white font-bold text-xl mb-3">A</div>
            <h1 class="text-2xl font-bold text-slate-900">Sistem Absensi Karyawan</h1>
            <p class="text-sm text-slate-500 mt-1">Masuk menggunakan Email atau NIP Anda</p>
        </div>

        <template x-if="error">
            <div class="mb-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm" x-text="error"></div>
        </template>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Email atau NIP</label>
                <input type="text" x-model="identifier" required autocomplete="username"
                    class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
                    placeholder="budi.santoso@company.co.id / EMP-2026-001">
            </div>

            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Kata Sandi</label>
                <input type="password" x-model="password" required autocomplete="current-password"
                    class="w-full px-3.5 py-2.5 rounded-lg border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm"
                    placeholder="••••••••">
            </div>

            <button type="submit" :disabled="loading"
                class="w-full py-2.5 px-4 rounded-lg bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 text-white font-medium text-sm transition">
                <span x-show="!loading">Masuk</span>
                <span x-show="loading" x-cloak>Memproses...</span>
            </button>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function loginPage() {
    return {
        identifier: '',
        password: '',
        loading: false,
        error: '',
        async submit() {
            this.loading = true;
            this.error = '';
            try {
                const res = await window.apiFetch('/api/v1/auth/login', {
                    method: 'POST',
                    body: JSON.stringify({ identifier: this.identifier, password: this.password }),
                });
                window.location.href = res.data.redirect_to;
            } catch (e) {
                this.error = e.message || 'Login gagal.';
            } finally {
                this.loading = false;
            }
        }
    };
}
</script>
@endpush
