@extends('layouts.app')

@section('title', 'Persetujuan Izin & Cuti')
@section('header', 'Antrean Persetujuan Izin, Sakit & Cuti')

@section('content')
<div x-data="adminLeaves()" x-init="load()" class="space-y-6">
    <div class="bg-white rounded-xl border border-slate-200 p-4 flex gap-3 items-center">
        <select x-model="statusFilter" @change="load()" class="px-3 py-2 rounded-lg border border-slate-300 text-sm">
            <option value="">Semua Status</option>
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
            <option value="cancelled">Cancelled</option>
        </select>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b text-slate-600">
                <tr>
                    <th class="px-4 py-3">Karyawan</th>
                    <th class="px-4 py-3">Jenis</th>
                    <th class="px-4 py-3">Periode</th>
                    <th class="px-4 py-3">Hari</th>
                    <th class="px-4 py-3">Alasan</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Lampiran</th>
                    <th class="px-4 py-3">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <template x-for="item in items" :key="item.id">
                    <tr>
                        <td class="px-4 py-3 font-medium" x-text="item.employee?.full_name"></td>
                        <td class="px-4 py-3" x-text="item.type"></td>
                        <td class="px-4 py-3" x-text="`${item.start_date} s.d. ${item.end_date}`"></td>
                        <td class="px-4 py-3" x-text="item.effective_days"></td>
                        <td class="px-4 py-3" x-text="item.reason"></td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-xs bg-slate-100" x-text="item.status"></span></td>
                        <td class="px-4 py-3">
                            <a x-show="item.has_attachment" :href="item.attachment_url" class="text-indigo-600 hover:underline text-xs">Unduh</a>
                        </td>
                        <td class="px-4 py-3 space-x-2 text-xs">
                            <button x-show="item.status === 'pending'" @click="approve(item.id)" class="text-emerald-600 hover:underline font-medium">Setujui</button>
                            <button x-show="item.status === 'pending'" @click="reject(item.id)" class="text-rose-600 hover:underline font-medium">Tolak</button>
                            <button x-show="item.status === 'approved'" @click="revoke(item.id)" class="text-amber-600 hover:underline font-medium">Revoke</button>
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
function adminLeaves() {
    return {
        statusFilter: '',
        items: [],
        async load() {
            const res = await window.apiFetch(`/api/v1/admin/leave-requests?status=${this.statusFilter}`);
            this.items = res.data || [];
        },
        async approve(id) {
            const notes = prompt('Catatan persetujuan (opsional):') || '';
            try {
                await window.apiFetch(`/api/v1/admin/leave-requests/${id}/approve`, { method: 'POST', body: JSON.stringify({ approval_notes: notes }) });
                await this.load();
            } catch (e) { alert(e.message); }
        },
        async reject(id) {
            const reason = prompt('Alasan penolakan (wajib, min 5 karakter):');
            if (!reason) return;
            try {
                await window.apiFetch(`/api/v1/admin/leave-requests/${id}/reject`, { method: 'POST', body: JSON.stringify({ rejection_reason: reason }) });
                await this.load();
            } catch (e) { alert(e.message); }
        },
        async revoke(id) {
            const reason = prompt('Alasan pembatalan/revoke cuti (wajib, min 5 karakter):');
            if (!reason) return;
            try {
                await window.apiFetch(`/api/v1/admin/leave-requests/${id}/revoke`, { method: 'POST', body: JSON.stringify({ reason }) });
                await this.load();
            } catch (e) { alert(e.message); }
        }
    };
}
</script>
@endpush
