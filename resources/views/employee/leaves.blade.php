@extends('layouts.app')

@section('title', 'Pengajuan Izin, Sakit & Cuti')
@section('header', 'Izin, Sakit & Cuti')

@section('content')
<div x-data="employeeLeaves()" x-init="load()" class="space-y-6">
    <!-- Quota + Form -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white rounded-xl border border-slate-200 p-6">
            <h2 class="text-base font-semibold text-slate-800 mb-3">Kuota Cuti Tahunan</h2>
            <div class="text-3xl font-bold text-indigo-600" x-text="quota ? `${quota.remaining_days} Hari` : '-'"></div>
            <p class="text-sm text-slate-500 mt-1" x-show="quota" x-text="quota ? `Terpakai ${quota.used_days} dari ${quota.total_days} hari (${quota.year})` : ''"></p>
        </div>

        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-6">
            <h2 class="text-base font-semibold text-slate-800 mb-4">Ajukan Izin / Sakit / Cuti</h2>
            <template x-if="feedback">
                <div class="mb-4 p-3 rounded-lg text-sm" :class="feedbackType === 'error' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'" x-text="feedback"></div>
            </template>

            <form @submit.prevent="submit" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Jenis Pengajuan</label>
                    <select x-model="form.type" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                        <option value="annual_leave">Cuti Tahunan</option>
                        <option value="sick">Sakit</option>
                        <option value="permit">Izin</option>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Lampiran (Opsional, PDF/JPG/PNG maks 5MB)</label>
                    <input type="file" x-ref="attachment" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Tanggal Mulai</label>
                    <input type="date" x-model="form.start_date" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1">Tanggal Selesai</label>
                    <input type="date" x-model="form.end_date" required class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-slate-700 mb-1">Alasan (min 5 karakter)</label>
                    <textarea x-model="form.reason" required rows="2" class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm"></textarea>
                </div>
                <div class="md:col-span-2">
                    <button type="submit" :disabled="submitting" class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium">
                        Kirim Pengajuan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- List -->
    <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-slate-600">
                <tr>
                    <th class="px-4 py-3">Jenis</th>
                    <th class="px-4 py-3">Periode</th>
                    <th class="px-4 py-3">Hari Efektif</th>
                    <th class="px-4 py-3">Alasan</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Lampiran</th>
                    <th class="px-4 py-3">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <template x-if="items.length === 0">
                    <tr><td colspan="7" class="px-4 py-6 text-center text-slate-500">Belum ada pengajuan.</td></tr>
                </template>
                <template x-for="item in items" :key="item.id">
                    <tr>
                        <td class="px-4 py-3 font-medium" x-text="item.type"></td>
                        <td class="px-4 py-3" x-text="`${item.start_date} s.d. ${item.end_date}`"></td>
                        <td class="px-4 py-3" x-text="item.effective_days + ' hari'"></td>
                        <td class="px-4 py-3">
                            <div x-text="item.reason"></div>
                            <div x-show="item.rejection_reason" class="text-xs text-rose-600 mt-0.5" x-text="'Alasan tolak: ' + item.rejection_reason"></div>
                        </td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100" x-text="item.status"></span></td>
                        <td class="px-4 py-3">
                            <a x-show="item.has_attachment" :href="item.attachment_url" class="text-indigo-600 hover:underline text-xs">Unduh</a>
                            <span x-show="!item.has_attachment" class="text-slate-400 text-xs">-</span>
                        </td>
                        <td class="px-4 py-3">
                            <button x-show="item.status === 'pending' || item.status === 'approved'" @click="cancel(item.id)"
                                class="text-xs text-rose-600 hover:underline font-medium">Batalkan</button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script>
function employeeLeaves() {
    return {
        quota: null,
        items: [],
        form: { type: 'annual_leave', start_date: '', end_date: '', reason: '' },
        submitting: false,
        feedback: '',
        feedbackType: 'success',
        async load() {
            const [qRes, lRes] = await Promise.all([
                window.apiFetch('/api/v1/leave-quotas/me'),
                window.apiFetch('/api/v1/leave-requests'),
            ]);
            this.quota = qRes.data;
            this.items = lRes.data || [];
        },
        async submit() {
            this.submitting = true;
            this.feedback = '';
            try {
                const fd = new FormData();
                fd.append('type', this.form.type);
                fd.append('start_date', this.form.start_date);
                fd.append('end_date', this.form.end_date);
                fd.append('reason', this.form.reason);
                if (this.$refs.attachment.files[0]) {
                    fd.append('attachment', this.$refs.attachment.files[0]);
                }
                const res = await window.apiFetch('/api/v1/leave-requests', { method: 'POST', body: fd });
                this.feedbackType = 'success';
                this.feedback = res.message;
                this.form.reason = '';
                this.$refs.attachment.value = '';
                await this.load();
            } catch (e) {
                this.feedbackType = 'error';
                this.feedback = e.message;
            } finally {
                this.submitting = false;
            }
        },
        async cancel(id) {
            if (!confirm('Batalkan pengajuan ini?')) return;
            try {
                const res = await window.apiFetch(`/api/v1/leave-requests/${id}/cancel`, { method: 'POST' });
                this.feedbackType = 'success';
                this.feedback = res.message;
                await this.load();
            } catch (e) {
                this.feedbackType = 'error';
                this.feedback = e.message;
            }
        }
    };
}
</script>
@endpush
