@extends('layouts.app')

@section('title', 'Dashboard Admin / HRD')
@section('header', 'Monitoring Kehadiran Real-Time')

@section('content')
<div x-data="adminDashboard()" x-init="load()" class="space-y-6">
    <div class="grid grid-cols-2 md:grid-cols-6 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Karyawan Aktif</div>
            <div class="text-2xl font-bold text-slate-900 mt-1" x-text="summary.total_active_employees ?? '-'"></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Hadir Tepat Waktu</div>
            <div class="text-2xl font-bold text-emerald-600 mt-1" x-text="summary.present_count ?? '-'"></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Terlambat</div>
            <div class="text-2xl font-bold text-amber-600 mt-1" x-text="summary.late_count ?? '-'"></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Izin / Sakit / Cuti</div>
            <div class="text-2xl font-bold text-indigo-600 mt-1" x-text="summary.on_leave_count ?? '-'"></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Belum Absen</div>
            <div class="text-2xl font-bold text-rose-600 mt-1" x-text="summary.not_clocked_in_count ?? '-'"></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
            <div class="text-xs text-slate-500">Pengajuan Pending</div>
            <div class="text-2xl font-bold text-sky-600 mt-1" x-text="summary.pending_leave_requests_count ?? '-'"></div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-semibold text-slate-800 text-sm">Antrean Pengajuan Pending</h2>
                <a href="{{ route('admin.leaves') }}" class="text-xs text-indigo-600 hover:underline">Kelola Semua</a>
            </div>
            <div class="divide-y divide-slate-100 text-sm">
                <template x-if="pendingLeaves.length === 0">
                    <div class="py-4 text-center text-slate-500 text-xs">Tidak ada pengajuan pending.</div>
                </template>
                <template x-for="l in pendingLeaves" :key="l.id">
                    <div class="py-2.5 flex justify-between items-center">
                        <div>
                            <div class="font-medium" x-text="l.employee?.full_name"></div>
                            <div class="text-xs text-slate-500" x-text="`${l.type} (${l.start_date} s.d. ${l.end_date})`"></div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-xs bg-amber-100 text-amber-800">pending</span>
                    </div>
                </template>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="flex items-center justify-between mb-3">
                <h2 class="font-semibold text-slate-800 text-sm">Absensi Hari Ini</h2>
                <a href="{{ route('admin.attendances') }}" class="text-xs text-indigo-600 hover:underline">Lihat Detail</a>
            </div>
            <div class="divide-y divide-slate-100 text-sm">
                <template x-if="todayRecords.length === 0">
                    <div class="py-4 text-center text-slate-500 text-xs">Belum ada catatan absensi hari ini.</div>
                </template>
                <template x-for="r in todayRecords" :key="r.id">
                    <div class="py-2.5 flex justify-between items-center">
                        <div>
                            <div class="font-medium" x-text="r.employee?.full_name"></div>
                            <div class="text-xs text-slate-500" x-text="r.department?.name || '-'"></div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-xs bg-slate-100" x-text="r.status"></span>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function adminDashboard() {
    return {
        summary: {},
        pendingLeaves: [],
        todayRecords: [],
        async load() {
            const today = new Date().toISOString().slice(0, 10);
            const [sRes, lRes, aRes] = await Promise.all([
                window.apiFetch('/api/v1/admin/dashboard/summary'),
                window.apiFetch('/api/v1/admin/leave-requests?status=pending'),
                window.apiFetch(`/api/v1/attendances/history?start_date=${today}&end_date=${today}`),
            ]);
            this.summary = sRes.data || {};
            this.pendingLeaves = (lRes.data || []).slice(0, 5);
            this.todayRecords = (aRes.data?.records || []).slice(0, 8);
        }
    };
}
</script>
@endpush
