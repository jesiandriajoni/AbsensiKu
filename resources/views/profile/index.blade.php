@extends('layouts.app')

@section('title', 'Profil & Kata Sandi')
@section('header', 'Profil & Pengaturan Akun')

@section('content')
<div x-data="profilePage()" x-init="load()" class="max-w-3xl space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 p-6">
        <h2 class="text-base font-semibold text-slate-800 mb-4">Informasi Akun & Kepegawaian</h2>
        <template x-if="profile">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div><span class="text-slate-500">Nama:</span> <span class="font-medium" x-text="profile.name"></span></div>
                <div><span class="text-slate-500">Email:</span> <span class="font-medium" x-text="profile.email"></span></div>
                <div><span class="text-slate-500">NIP:</span> <span class="font-medium" x-text="profile.employee?.employee_code || '-'"></span></div>
                <div><span class="text-slate-500">Role:</span> <span class="font-medium" x-text="profile.role"></span></div>
                <div><span class="text-slate-500">Departemen:</span> <span class="font-medium" x-text="profile.employee?.department?.name || '-'"></span></div>
                <div><span class="text-slate-500">Jabatan:</span> <span class="font-medium" x-text="profile.employee?.position?.name || '-'"></span></div>
                <div class="sm:col-span-2"><span class="text-slate-500">Shift Aktif:</span> <span class="font-medium" x-text="profile.employee?.active_shift ? `${profile.employee.active_shift.name} (${profile.employee.active_shift.clock_in_time} - ${profile.employee.active_shift.clock_out_time})` : '-'"></span></div>
            </div>
        </template>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-6">
        <h2 class="text-base font-semibold text-slate-800 mb-4">Ganti Kata Sandi</h2>
        <template x-if="message">
            <div class="mb-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm" x-text="message"></div>
        </template>
        <template x-if="error">
            <div class="mb-4 p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm" x-text="error"></div>
        </template>

        <form @submit.prevent="updatePassword" class="space-y-4 max-w-md">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Kata Sandi Saat Ini</label>
                <input type="password" x-model="form.current_password" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Kata Sandi Baru (min 8 karakter, huruf & angka)</label>
                <input type="password" x-model="form.password" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Konfirmasi Kata Sandi Baru</label>
                <input type="password" x-model="form.password_confirmation" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
            </div>
            <button type="submit" :disabled="saving" class="px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium">
                <span x-show="!saving">Simpan Kata Sandi</span>
                <span x-show="saving" x-cloak>Menyimpan...</span>
            </button>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function profilePage() {
    return {
        profile: null,
        form: { current_password: '', password: '', password_confirmation: '' },
        saving: false,
        message: '',
        error: '',
        async load() {
            const res = await window.apiFetch('/api/v1/auth/me');
            this.profile = res.data;
        },
        async updatePassword() {
            this.saving = true;
            this.message = '';
            this.error = '';
            try {
                const res = await window.apiFetch('/api/v1/auth/password', {
                    method: 'PUT',
                    body: JSON.stringify(this.form),
                });
                this.message = res.message;
                this.form = { current_password: '', password: '', password_confirmation: '' };
            } catch (e) {
                this.error = e.message;
            } finally {
                this.saving = false;
            }
        }
    };
}
</script>
@endpush
