@extends('layouts.app')

@section('title', 'Monitoring & Koreksi Absensi')
@section('header', 'Absensi Seluruh Karyawan & Audit Trail')

@section('content')
<div x-data="adminAttendances()" x-init="load()" class="space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap gap-3 items-end">
        <div>
            <label class="block text-xs text-slate-600 mb-1">Tanggal Mulai</label>
            <input type="date" x-model="startDate" class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
        </div>
        <div>
            <label class="block text-xs text-slate-600 mb-1">Tanggal Selesai</label>
            <input type="date" x-model="endDate" class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
        </div>
        <button @click="load()" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-medium">Filter</button>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b text-slate-600">
                <tr>
                    <th class="px-4 py-3">Tanggal</th>
                    <th class="px-4 py-3">Karyawan</th>
                    <th class="px-4 py-3">Clock-In</th>
                    <th class="px-4 py-3">Clock-Out</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Foto</th>
                    <th class="px-4 py-3">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <template x-for="r in records" :key="r.id">
                    <tr>
                        <td class="px-4 py-3" x-text="r.attendance_date"></td>
                        <td class="px-4 py-3 font-medium" x-text="r.employee?.full_name"></td>
                        <td class="px-4 py-3" x-text="r.clock_in_at ? r.clock_in_at.slice(11,19) : '-'"></td>
                        <td class="px-4 py-3" x-text="r.clock_out_at ? r.clock_out_at.slice(11,19) : '-'"></td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-full text-xs bg-slate-100" x-text="r.status"></span>
                            <span x-show="r.is_corrected" class="text-[10px] text-indigo-600 ml-1">(dikoreksi)</span>
                        </td>
                        <td class="px-4 py-3 space-x-2 text-xs">
                            <button x-show="r.clock_in_photo_url" @click="previewUrl = r.clock_in_photo_url" class="text-indigo-600 hover:underline">In</button>
                            <button x-show="r.clock_out_photo_url" @click="previewUrl = r.clock_out_photo_url" class="text-indigo-600 hover:underline">Out</button>
                        </td>
                        <td class="px-4 py-3 space-x-2 text-xs">
                            <button @click="openCorrect(r)" class="text-amber-600 hover:underline">Koreksi</button>
                            <button @click="openAudits(r.id)" class="text-slate-600 hover:underline">Audit</button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <!-- Correct Modal -->
    <div x-show="correctModal" x-cloak class="fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl max-w-md w-full p-6 space-y-4">
            <h3 class="font-semibold text-base">Koreksi Absensi</h3>
            <form @submit.prevent="submitCorrect" class="space-y-3 text-sm">
                <div>
                    <label class="block text-xs text-slate-600 mb-1">Clock-In (YYYY-MM-DD HH:MM:SS)</label>
                    <input type="text" x-model="correctForm.clock_in_at" class="w-full px-3 py-2 rounded-lg border border-slate-300">
                </div>
                <div>
                    <label class="block text-xs text-slate-600 mb-1">Clock-Out (YYYY-MM-DD HH:MM:SS)</label>
                    <input type="text" x-model="correctForm.clock_out_at" class="w-full px-3 py-2 rounded-lg border border-slate-300">
                </div>
                <div>
                    <label class="block text-xs text-slate-600 mb-1">Status</label>
                    <select x-model="correctForm.status" class="w-full px-3 py-2 rounded-lg border border-slate-300">
                        <option value="present">present</option>
                        <option value="late">late</option>
                        <option value="leave">leave</option>
                        <option value="sick">sick</option>
                        <option value="permit">permit</option>
                        <option value="absent">absent</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs text-slate-600 mb-1">Alasan Koreksi (min 10 karakter)</label>
                    <textarea x-model="correctForm.reason" required minlength="10" rows="2" class="w-full px-3 py-2 rounded-lg border border-slate-300"></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="correctModal = false" class="px-4 py-2 rounded-lg border">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-lg bg-indigo-600 text-white">Simpan Koreksi</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Audits Modal -->
    <div x-show="auditsModal" x-cloak class="fixed inset-0 bg-black/50 flex items-center justify-center p-4 z-50" @click.self="auditsModal = false">
        <div class="bg-white rounded-xl max-w-lg w-full p-6 space-y-3 max-h-[80vh] overflow-y-auto">
            <div class="flex justify-between items-center"><h3 class="font-semibold">Log Audit Koreksi</h3><button @click="auditsModal = false">&times;</button></div>
            <template x-for="a in audits" :key="a.id">
                <div class="border rounded-lg p-3 text-xs space-y-1">
                    <div class="font-semibold" x-text="`${a.actor?.name} (${a.created_at})`"></div>
                    <div class="text-slate-600" x-text="'Alasan: ' + a.reason"></div>
                </div>
            </template>
        </div>
    </div>

    <!-- Photo Preview Modal -->
    <div x-show="previewUrl" x-cloak class="fixed inset-0 bg-black/60 flex items-center justify-center p-4 z-50" @click.self="previewUrl = ''">
        <div class="bg-white rounded-xl p-4 max-w-lg w-full"><img :src="previewUrl" class="w-full rounded-lg"></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function adminAttendances() {
    const today = new Date().toISOString().slice(0, 10);
    return {
        startDate: today.slice(0, 8) + '01',
        endDate: today,
        records: [],
        correctModal: false,
        correctForm: { id: null, clock_in_at: '', clock_out_at: '', status: 'present', reason: '' },
        auditsModal: false,
        audits: [],
        previewUrl: '',
        async load() {
            const res = await window.apiFetch(`/api/v1/attendances/history?start_date=${this.startDate}&end_date=${this.endDate}`);
            this.records = res.data.records || [];
        },
        openCorrect(r) {
            this.correctForm = {
                id: r.id,
                clock_in_at: r.clock_in_at ? r.clock_in_at.slice(0, 19).replace('T', ' ') : '',
                clock_out_at: r.clock_out_at ? r.clock_out_at.slice(0, 19).replace('T', ' ') : '',
                status: r.status,
                reason: '',
            };
            this.correctModal = true;
        },
        async submitCorrect() {
            try {
                await window.apiFetch(`/api/v1/attendances/${this.correctForm.id}/correct`, {
                    method: 'PUT',
                    body: JSON.stringify({
                        clock_in_at: this.correctForm.clock_in_at || null,
                        clock_out_at: this.correctForm.clock_out_at || null,
                        status: this.correctForm.status,
                        reason: this.correctForm.reason,
                    }),
                });
                this.correctModal = false;
                await this.load();
            } catch (e) { alert(e.message); }
        },
        async openAudits(id) {
            const res = await window.apiFetch(`/api/v1/attendances/${id}/audits`);
            this.audits = res.data || [];
            this.auditsModal = true;
        }
    };
}
</script>
@endpush
