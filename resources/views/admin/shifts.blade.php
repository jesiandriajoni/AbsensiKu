@extends('layouts.app')

@section('title', 'Shift, Jadwal & Hari Libur')
@section('header', 'Manajemen Shift, Jadwal Kerja & Hari Libur')

@section('content')
<div x-data="adminShifts()" x-init="load()" class="space-y-6">
    <!-- Shifts -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <h2 class="font-semibold text-slate-800">Template Shift</h2>
        <form @submit.prevent="createShift" class="grid grid-cols-1 md:grid-cols-6 gap-2 text-sm">
            <input type="text" x-model="shiftForm.code" placeholder="Kode" required class="px-3 py-2 rounded-lg border border-slate-300">
            <input type="text" x-model="shiftForm.name" placeholder="Nama Shift" required class="px-3 py-2 rounded-lg border border-slate-300">
            <input type="text" x-model="shiftForm.clock_in_time" placeholder="08:00:00" required class="px-3 py-2 rounded-lg border border-slate-300">
            <input type="text" x-model="shiftForm.clock_out_time" placeholder="17:00:00" required class="px-3 py-2 rounded-lg border border-slate-300">
            <input type="number" x-model="shiftForm.late_tolerance_minutes" placeholder="Toleransi (mnt)" required class="px-3 py-2 rounded-lg border border-slate-300">
            <button type="submit" class="px-3 py-2 rounded-lg bg-indigo-600 text-white font-medium">Tambah Shift</button>
        </form>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 border-b text-slate-600">
                    <tr><th class="px-3 py-2">Kode</th><th class="px-3 py-2">Nama</th><th class="px-3 py-2">Jam Masuk</th><th class="px-3 py-2">Jam Pulang</th><th class="px-3 py-2">Toleransi</th><th class="px-3 py-2">Aksi</th></tr>
                </thead>
                <tbody class="divide-y">
                    <template x-for="s in shifts" :key="s.id">
                        <tr>
                            <td class="px-3 py-2 font-mono text-xs" x-text="s.code"></td>
                            <td class="px-3 py-2 font-medium" x-text="s.name"></td>
                            <td class="px-3 py-2" x-text="s.clock_in_time"></td>
                            <td class="px-3 py-2" x-text="s.clock_out_time"></td>
                            <td class="px-3 py-2" x-text="s.late_tolerance_minutes + ' mnt'"></td>
                            <td class="px-3 py-2"><button @click="deleteShift(s.id)" class="text-xs text-rose-600 hover:underline">Hapus</button></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Assign Shift -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <h2 class="font-semibold text-slate-800">Penetapan Jadwal Shift Karyawan</h2>
        <form @submit.prevent="assignShift" class="grid grid-cols-1 md:grid-cols-4 gap-3 text-sm">
            <select x-model="assignForm.shift_id" required class="px-3 py-2 rounded-lg border border-slate-300">
                <option value="">Pilih Shift</option>
                <template x-for="s in shifts" :key="s.id"><option :value="s.id" x-text="s.name"></option></template>
            </select>
            <select x-model="assignForm.employee_id" required class="px-3 py-2 rounded-lg border border-slate-300">
                <option value="">Pilih Karyawan</option>
                <template x-for="e in employees" :key="e.id"><option :value="e.id" x-text="`${e.employee_code} - ${e.full_name}`"></option></template>
            </select>
            <input type="date" x-model="assignForm.effective_from" required class="px-3 py-2 rounded-lg border border-slate-300">
            <button type="submit" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-medium">Tetapkan Jadwal</button>
        </form>
        <div class="divide-y text-sm">
            <template x-for="a in assignments" :key="a.id">
                <div class="py-2 flex justify-between">
                    <span x-text="`${a.employee?.full_name} — ${a.shift?.name}`"></span>
                    <span class="text-xs text-slate-500" x-text="`${a.effective_from} s.d. ${a.effective_to || 'Seterusnya'}`"></span>
                </div>
            </template>
        </div>
    </div>

    <!-- Holidays -->
    <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
        <h2 class="font-semibold text-slate-800">Kalender Hari Libur Nasional</h2>
        <form @submit.prevent="createHoliday" class="grid grid-cols-1 md:grid-cols-3 gap-2 text-sm">
            <input type="date" x-model="holidayForm.date" required class="px-3 py-2 rounded-lg border border-slate-300">
            <input type="text" x-model="holidayForm.name" placeholder="Nama Hari Libur" required class="px-3 py-2 rounded-lg border border-slate-300">
            <button type="submit" class="px-3 py-2 rounded-lg bg-indigo-600 text-white font-medium">Tambah Hari Libur</button>
        </form>
        <div class="divide-y text-sm">
            <template x-for="h in holidays" :key="h.id">
                <div class="py-2 flex justify-between items-center">
                    <span><strong x-text="h.date"></strong> — <span x-text="h.name"></span></span>
                    <button @click="deleteHoliday(h.id)" class="text-xs text-rose-600 hover:underline">Hapus</button>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function adminShifts() {
    return {
        shifts: [],
        employees: [],
        assignments: [],
        holidays: [],
        shiftForm: { code: '', name: '', clock_in_time: '08:00:00', clock_out_time: '17:00:00', late_tolerance_minutes: 15, work_days: [1,2,3,4,5] },
        assignForm: { shift_id: '', employee_id: '', effective_from: new Date().toISOString().slice(0,10) },
        holidayForm: { date: '', name: '', is_national_holiday: true },
        async load() {
            const [s, e, a, h] = await Promise.all([
                window.apiFetch('/api/v1/shifts'),
                window.apiFetch('/api/v1/employees?per_page=100'),
                window.apiFetch('/api/v1/shift-assignments'),
                window.apiFetch('/api/v1/holidays'),
            ]);
            this.shifts = s.data || [];
            this.employees = e.data || [];
            this.assignments = a.data || [];
            this.holidays = h.data || [];
        },
        async createShift() {
            try {
                await window.apiFetch('/api/v1/shifts', { method: 'POST', body: JSON.stringify(this.shiftForm) });
                this.shiftForm.code = ''; this.shiftForm.name = '';
                await this.load();
            } catch (e) { alert(e.message); }
        },
        async deleteShift(id) {
            if (!confirm('Hapus shift ini?')) return;
            try { await window.apiFetch(`/api/v1/shifts/${id}`, { method: 'DELETE' }); await this.load(); } catch (e) { alert(e.message); }
        },
        async assignShift() {
            try {
                await window.apiFetch('/api/v1/shift-assignments', {
                    method: 'POST',
                    body: JSON.stringify({ shift_id: Number(this.assignForm.shift_id), employee_ids: [Number(this.assignForm.employee_id)], effective_from: this.assignForm.effective_from }),
                });
                await this.load();
            } catch (e) { alert(e.message); }
        },
        async createHoliday() {
            try {
                await window.apiFetch('/api/v1/holidays', { method: 'POST', body: JSON.stringify(this.holidayForm) });
                this.holidayForm.date = ''; this.holidayForm.name = '';
                await this.load();
            } catch (e) { alert(e.message); }
        },
        async deleteHoliday(id) {
            if (!confirm('Hapus hari libur ini?')) return;
            try { await window.apiFetch(`/api/v1/holidays/${id}`, { method: 'DELETE' }); await this.load(); } catch (e) { alert(e.message); }
        }
    };
}
</script>
@endpush
