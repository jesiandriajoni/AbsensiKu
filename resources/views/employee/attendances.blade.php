@extends('layouts.app')

@section('title', 'Riwayat Absensi')
@section('header', 'Riwayat Absensi Pribadi')

@section('content')
<div x-data="employeeHistory()" x-init="load()" class="space-y-6">
    <!-- Filter -->
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-end gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Bulan</label>
            <select x-model="month" class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
                @for($m = 1; $m <= 12; $m++)
                    <option value="{{ $m }}">{{ $m }}</option>
                @endfor
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Tahun</label>
            <input type="number" x-model="year" min="2020" max="2100" class="w-24 px-3 py-2 rounded-lg border border-slate-300 text-sm">
        </div>
        <button @click="load()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium hover:bg-indigo-700">Tampilkan</button>
    </div>

    <!-- Summary -->
    <div class="grid grid-cols-2 md:grid-cols-6 gap-3 text-center">
        <div class="bg-white rounded-xl border border-slate-200 p-3"><div class="text-xs text-slate-500">Hadir</div><div class="text-xl font-bold text-emerald-600" x-text="summary.present || 0"></div></div>
        <div class="bg-white rounded-xl border border-slate-200 p-3"><div class="text-xs text-slate-500">Terlambat</div><div class="text-xl font-bold text-amber-600" x-text="summary.late || 0"></div></div>
        <div class="bg-white rounded-xl border border-slate-200 p-3"><div class="text-xs text-slate-500">Cuti</div><div class="text-xl font-bold text-indigo-600" x-text="summary.leave || 0"></div></div>
        <div class="bg-white rounded-xl border border-slate-200 p-3"><div class="text-xs text-slate-500">Sakit</div><div class="text-xl font-bold text-sky-600" x-text="summary.sick || 0"></div></div>
        <div class="bg-white rounded-xl border border-slate-200 p-3"><div class="text-xs text-slate-500">Izin</div><div class="text-xl font-bold text-slate-700" x-text="summary.permit || 0"></div></div>
        <div class="bg-white rounded-xl border border-slate-200 p-3"><div class="text-xs text-slate-500">Alfa</div><div class="text-xl font-bold text-rose-600" x-text="summary.absent || 0"></div></div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                <tr>
                    <th class="px-4 py-3">Tanggal</th>
                    <th class="px-4 py-3">Shift</th>
                    <th class="px-4 py-3">Clock-In</th>
                    <th class="px-4 py-3">Clock-Out</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Telat</th>
                    <th class="px-4 py-3">Foto Selfie</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <template x-if="records.length === 0">
                    <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">Tidak ada data absensi.</td></tr>
                </template>
                <template x-for="r in records" :key="r.id">
                    <tr>
                        <td class="px-4 py-3 font-medium" x-text="r.attendance_date"></td>
                        <td class="px-4 py-3" x-text="r.shift?.name || '-'"></td>
                        <td class="px-4 py-3" x-text="formatTime(r.clock_in_at)"></td>
                        <td class="px-4 py-3" x-text="formatTime(r.clock_out_at)"></td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100" x-text="r.status"></span></td>
                        <td class="px-4 py-3" x-text="r.late_minutes ? r.late_minutes + ' mnt' : '-'"></td>
                        <td class="px-4 py-3 space-x-2">
                            <button x-show="r.clock_in_photo_url" @click="previewUrl = r.clock_in_photo_url" class="text-indigo-600 hover:underline text-xs">In</button>
                            <button x-show="r.clock_out_photo_url" @click="previewUrl = r.clock_out_photo_url" class="text-indigo-600 hover:underline text-xs">Out</button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <!-- Photo Preview Modal -->
    <div x-show="previewUrl" x-cloak class="fixed inset-0 bg-black/60 flex items-center justify-center p-4 z-50" @click.self="previewUrl = ''">
        <div class="bg-white rounded-xl p-4 max-w-lg w-full">
            <div class="flex justify-between items-center mb-3">
                <span class="font-semibold text-sm">Preview Foto Selfie</span>
                <button @click="previewUrl = ''" class="text-slate-500 hover:text-slate-800">&times;</button>
            </div>
            <img :src="previewUrl" alt="Selfie" class="w-full rounded-lg">
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function employeeHistory() {
    const now = new Date();
    return {
        month: now.getMonth() + 1,
        year: now.getFullYear(),
        records: [],
        summary: {},
        previewUrl: '',
        async load() {
            const res = await window.apiFetch(`/api/v1/attendances/history?month=${this.month}&year=${this.year}`);
            this.records = res.data.records || [];
            this.summary = res.data.summary || {};
        },
        formatTime(iso) {
            if (!iso) return '-';
            return new Date(iso).toLocaleTimeString('id-ID', { hour12: false, timeZone: 'Asia/Jakarta' });
        }
    };
}
</script>
@endpush
