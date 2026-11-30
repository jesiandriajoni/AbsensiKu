@extends('layouts.app')

@section('title', 'Master Karyawan')
@section('header', 'Manajemen Data Karyawan')

@section('content')
<div x-data="masterEmployees()" x-init="load()" class="space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap gap-3 justify-between items-center">
        <div class="flex gap-2">
            <input type="text" x-model="search" @keyup.enter="load()" placeholder="Cari NIP / Nama / Email..." class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
            <button @click="load()" class="px-4 py-2 rounded-lg bg-slate-800 text-white text-sm">Cari</button>
        </div>
        <button @click="openCreate()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">+ Tambah Karyawan</button>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                <tr>
                    <th class="px-4 py-3">NIP</th>
                    <th class="px-4 py-3">Nama</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Departemen</th>
                    <th class="px-4 py-3">Jabatan</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <template x-for="emp in employees" :key="emp.id">
                    <tr>
                        <td class="px-4 py-3 font-mono text-xs" x-text="emp.employee_code"></td>
                        <td class="px-4 py-3 font-medium" x-text="emp.full_name"></td>
                        <td class="px-4 py-3" x-text="emp.email"></td>
                        <td class="px-4 py-3" x-text="emp.department?.name || '-'"></td>
                        <td class="px-4 py-3" x-text="emp.position?.name || '-'"></td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-xs font-medium" :class="emp.status === 'active' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'" x-text="emp.status"></span>
                        </td>
                        <td class="px-4 py-3 space-x-2 text-xs">
                            <button @click="openEdit(emp)" class="text-indigo-600 hover:underline">Edit</button>
                            <button @click="toggleStatus(emp)" class="text-amber-600 hover:underline" x-text="emp.status === 'active' ? 'Nonaktifkan' : 'Aktifkan'"></button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <!-- Modal -->
    <div x-show="modalOpen" x-cloak class="fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl max-w-lg w-full p-6 space-y-4">
            <h3 class="font-semibold text-base" x-text="form.id ? 'Edit Karyawan' : 'Tambah Karyawan'"></h3>
            <form @submit.prevent="save" class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                <input type="text" x-model="form.employee_code" placeholder="NIP" required class="px-3 py-2 rounded-lg border border-slate-300">
                <input type="text" x-model="form.full_name" placeholder="Nama Lengkap" required class="px-3 py-2 rounded-lg border border-slate-300">
                <input type="email" x-model="form.email" placeholder="Email" required class="px-3 py-2 rounded-lg border border-slate-300">
                <input type="text" x-model="form.phone" placeholder="No. Telepon" class="px-3 py-2 rounded-lg border border-slate-300">
                <select x-model="form.department_id" required class="px-3 py-2 rounded-lg border border-slate-300">
                    <option value="">Pilih Departemen</option>
                    <template x-for="d in departments" :key="d.id"><option :value="d.id" x-text="d.name"></option></template>
                </select>
                <select x-model="form.position_id" required class="px-3 py-2 rounded-lg border border-slate-300">
                    <option value="">Pilih Jabatan</option>
                    <template x-for="p in positions" :key="p.id"><option :value="p.id" x-text="p.name"></option></template>
                </select>
                <select x-model="form.role" class="px-3 py-2 rounded-lg border border-slate-300">
                    <option value="employee">Employee</option>
                    <option value="admin_hrd">Admin / HRD</option>
                </select>
                <input type="date" x-model="form.join_date" required class="px-3 py-2 rounded-lg border border-slate-300">
                <input type="number" x-model="form.annual_leave_quota" min="0" max="60" placeholder="Kuota Cuti (12)" class="px-3 py-2 rounded-lg border border-slate-300">
                <input x-show="!form.id" type="password" x-model="form.initial_password" :required="!form.id" placeholder="Password Awal (min 8)" class="px-3 py-2 rounded-lg border border-slate-300">
                <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
                    <button type="button" @click="modalOpen = false" class="px-4 py-2 rounded-lg border border-slate-300">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function masterEmployees() {
    return {
        employees: [],
        departments: [],
        positions: [],
        search: '',
        modalOpen: false,
        form: {},
        async load() {
            const [eRes, dRes, pRes] = await Promise.all([
                window.apiFetch(`/api/v1/employees?search=${encodeURIComponent(this.search)}`),
                window.apiFetch('/api/v1/departments'),
                window.apiFetch('/api/v1/positions'),
            ]);
            this.employees = eRes.data || [];
            this.departments = dRes.data || [];
            this.positions = pRes.data || [];
        },
        openCreate() {
            this.form = { id: null, employee_code: '', full_name: '', email: '', phone: '', department_id: '', position_id: '', role: 'employee', join_date: new Date().toISOString().slice(0, 10), annual_leave_quota: 12, initial_password: '' };
            this.modalOpen = true;
        },
        openEdit(emp) {
            this.form = { id: emp.id, employee_code: emp.employee_code, full_name: emp.full_name, email: emp.email, phone: emp.phone || '', department_id: emp.department_id, position_id: emp.position_id, role: emp.user?.role || 'employee', join_date: (emp.join_date || '').slice(0, 10), annual_leave_quota: 12 };
            this.modalOpen = true;
        },
        async save() {
            try {
                if (this.form.id) {
                    await window.apiFetch(`/api/v1/employees/${this.form.id}`, { method: 'PUT', body: JSON.stringify(this.form) });
                } else {
                    await window.apiFetch('/api/v1/employees', { method: 'POST', body: JSON.stringify(this.form) });
                }
                this.modalOpen = false;
                await this.load();
            } catch (e) { alert(e.message); }
        },
        async toggleStatus(emp) {
            const nextStatus = emp.status === 'active' ? 'inactive' : 'active';
            if (!confirm(`Ubah status ${emp.full_name} menjadi ${nextStatus}?`)) return;
            try {
                await window.apiFetch(`/api/v1/employees/${emp.id}/status`, { method: 'PATCH', body: JSON.stringify({ status: nextStatus }) });
                await this.load();
            } catch (e) { alert(e.message); }
        }
    };
}
</script>
@endpush
