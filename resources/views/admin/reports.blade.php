@extends('layouts.app')

@section('title', 'Laporan & Ekspor Absensi')
@section('header', 'Laporan Rekapitulasi & Ekspor Excel / PDF')

@section('content')
<div x-data="adminReports()" x-init="load()" class="space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap gap-3 items-end">
        <div>
            <label class="block text-xs text-slate-600 mb-1">Tanggal Mulai</label>
            <input type="date" x-model="startDate" class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
        </div>
        <div>
            <label class="block text-xs text-slate-600 mb-1">Tanggal Selesai</label>
            <input type="date" x-model="endDate" class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
        </div>
        <div>
            <label class="block text-xs text-slate-600 mb-1">Departemen</label>
            <select x-model="departmentId" class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
                <option value="">Semua Departemen</option>
                <template x-for="d in departments" :key="d.id"><option :value="d.id" x-text="d.name"></option></template>
            </select>
        </div>
        <button @click="load()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium">Tampilkan</button>
        <a :href="exportUrl('xlsx')" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-sm font-medium hover:bg-emerald-700">Unduh Excel (.xlsx)</a>
        <a :href="exportUrl('pdf')" class="px-4 py-2 rounded-lg bg-rose-600 text-white text-sm font-medium hover:bg-rose-700">Unduh PDF (.pdf)</a>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b text-slate-600">
                <tr>
                    <th class="px-3 py-2.5">NIP</th>
                    <th class="px-3 py-2.5">Nama</th>
                    <th class="px-3 py-2.5">Departemen</th>
                    <th class="px-3 py-2.5">Hari Kerja</th>
                    <th class="px-3 py-2.5">Hadir</th>
                    <th class="px-3 py-2.5">Terlambat</th>
                    <th class="px-3 py-2.5">Pulang Cepat</th>
                    <th class="px-3 py-2.5">Izin/Sakit/Cuti</th>
                    <th class="px-3 py-2.5">Alfa</th>
                    <th class="px-3 py-2.5">Jam Kerja</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <template x-for="row in rows" :key="row.employee_id">
                    <tr>
                        <td class="px-3 py-2.5 font-mono text-xs" x-text="row.employee_code"></td>
                        <td class="px-3 py-2.5 font-medium" x-text="row.full_name"></td>
                        <td class="px-3 py-2.5" x-text="row.department"></td>
                        <td class="px-3 py-2.5" x-text="row.effective_work_days"></td>
                        <td class="px-3 py-2.5 text-emerald-600 font-semibold" x-text="row.present_count"></td>
                        <td class="px-3 py-2.5 text-amber-600" x-text="`${row.late_count} (${row.total_late_minutes}m)`"></td>
                        <td class="px-3 py-2.5" x-text="row.early_leave_count"></td>
                        <td class="px-3 py-2.5" x-text="`${row.permit_count}/${row.sick_count}/${row.leave_count}`"></td>
                        <td class="px-3 py-2.5 text-rose-600 font-semibold" x-text="row.absent_count"></td>
                        <td class="px-3 py-2.5" x-text="row.total_work_hours + ' jam'"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
function adminReports() {
    const today = new Date().toISOString().slice(0, 10);
    return {
        startDate: today.slice(0, 8) + '01',
        endDate: today,
        departmentId: '',
        departments: [],
        rows: [],
        async load() {
            const [dRes, rRes] = await Promise.all([
                window.apiFetch('/api/v1/departments'),
                window.apiFetch(`/api/v1/admin/reports/attendances?start_date=${this.startDate}&end_date=${this.endDate}&department_id=${this.departmentId}`),
            ]);
            this.departments = dRes.data || [];
            this.rows = rRes.data || [];
        },
        exportUrl(format) {
            return `/api/v1/admin/reports/attendances/export?format=${format}&start_date=${this.startDate}&end_date=${this.endDate}&department_id=${this.departmentId}`;
        }
    };
}
</script>
@endpush
