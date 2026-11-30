@extends('layouts.app')

@section('title', 'Departemen & Jabatan')
@section('header', 'Master Departemen & Jabatan')

@section('content')
<div x-data="masterOrg()" x-init="load()" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- Departments -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-slate-800">Daftar Departemen</h2>
        </div>
        <form @submit.prevent="saveDept" class="grid grid-cols-1 sm:grid-cols-3 gap-2">
            <input type="text" x-model="deptForm.code" placeholder="Kode (ENG)" required class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
            <input type="text" x-model="deptForm.name" placeholder="Nama Departemen" required class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
            <button type="submit" class="px-3 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" x-text="deptForm.id ? 'Update' : 'Tambah'"></button>
        </form>
        <div class="divide-y divide-slate-100 text-sm">
            <template x-for="d in departments" :key="d.id">
                <div class="py-2.5 flex justify-between items-center">
                    <div>
                        <span class="font-mono text-xs bg-slate-100 px-1.5 py-0.5 rounded" x-text="d.code"></span>
                        <span class="font-medium ml-1" x-text="d.name"></span>
                        <span class="text-xs text-slate-400 ml-1" x-text="`(${d.employees_count} karyawan)`"></span>
                    </div>
                    <div class="space-x-2 text-xs">
                        <button @click="deptForm = { id: d.id, code: d.code, name: d.name }" class="text-indigo-600 hover:underline">Edit</button>
                        <button @click="deleteDept(d.id)" class="text-rose-600 hover:underline">Hapus</button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- Positions -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <div class="flex justify-between items-center">
            <h2 class="font-semibold text-slate-800">Daftar Jabatan</h2>
        </div>
        <form @submit.prevent="savePos" class="grid grid-cols-1 sm:grid-cols-3 gap-2">
            <input type="text" x-model="posForm.code" placeholder="Kode (BE-DEV)" required class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
            <input type="text" x-model="posForm.name" placeholder="Nama Jabatan" required class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
            <button type="submit" class="px-3 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700" x-text="posForm.id ? 'Update' : 'Tambah'"></button>
        </form>
        <div class="divide-y divide-slate-100 text-sm">
            <template x-for="p in positions" :key="p.id">
                <div class="py-2.5 flex justify-between items-center">
                    <div>
                        <span class="font-mono text-xs bg-slate-100 px-1.5 py-0.5 rounded" x-text="p.code"></span>
                        <span class="font-medium ml-1" x-text="p.name"></span>
                        <span class="text-xs text-slate-400 ml-1" x-text="`(${p.employees_count} karyawan)`"></span>
                    </div>
                    <div class="space-x-2 text-xs">
                        <button @click="posForm = { id: p.id, code: p.code, name: p.name }" class="text-indigo-600 hover:underline">Edit</button>
                        <button @click="deletePos(p.id)" class="text-rose-600 hover:underline">Hapus</button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function masterOrg() {
    return {
        departments: [],
        positions: [],
        deptForm: { id: null, code: '', name: '' },
        posForm: { id: null, code: '', name: '' },
        async load() {
            const [d, p] = await Promise.all([
                window.apiFetch('/api/v1/departments'),
                window.apiFetch('/api/v1/positions'),
            ]);
            this.departments = d.data || [];
            this.positions = p.data || [];
        },
        async saveDept() {
            try {
                if (this.deptForm.id) {
                    await window.apiFetch(`/api/v1/departments/${this.deptForm.id}`, { method: 'PUT', body: JSON.stringify(this.deptForm) });
                } else {
                    await window.apiFetch('/api/v1/departments', { method: 'POST', body: JSON.stringify(this.deptForm) });
                }
                this.deptForm = { id: null, code: '', name: '' };
                await this.load();
            } catch (e) { alert(e.message); }
        },
        async deleteDept(id) {
            if (!confirm('Hapus departemen ini?')) return;
            try {
                await window.apiFetch(`/api/v1/departments/${id}`, { method: 'DELETE' });
                await this.load();
            } catch (e) { alert(e.message); }
        },
        async savePos() {
            try {
                if (this.posForm.id) {
                    await window.apiFetch(`/api/v1/positions/${this.posForm.id}`, { method: 'PUT', body: JSON.stringify(this.posForm) });
                } else {
                    await window.apiFetch('/api/v1/positions', { method: 'POST', body: JSON.stringify(this.posForm) });
                }
                this.posForm = { id: null, code: '', name: '' };
                await this.load();
            } catch (e) { alert(e.message); }
        },
        async deletePos(id) {
            if (!confirm('Hapus jabatan ini?')) return;
            try {
                await window.apiFetch(`/api/v1/positions/${id}`, { method: 'DELETE' });
                await this.load();
            } catch (e) { alert(e.message); }
        }
    };
}
</script>
@endpush
