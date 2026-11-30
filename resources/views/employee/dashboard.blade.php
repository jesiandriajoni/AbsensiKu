@extends('layouts.app')

@section('title', 'Dashboard Karyawan')
@section('header', 'Absensi Harian & Ringkasan')

@section('content')
<div x-data="employeeDashboard()" x-init="init()" class="space-y-6">
    <!-- Top Info Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 uppercase font-medium">Waktu Server (WIB)</div>
            <div class="text-2xl font-bold text-slate-900 mt-1" x-text="clockDisplay"></div>
            <div class="text-xs text-slate-500 mt-1" x-text="todayData?.attendance_date || '-'"></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 uppercase font-medium">Jadwal Shift Hari Ini</div>
            <div class="text-lg font-semibold text-slate-900 mt-1" x-text="todayData?.shift ? todayData.shift.name : 'Tidak ada jadwal shift'"></div>
            <div class="text-xs text-slate-500 mt-1" x-show="todayData?.shift" x-text="todayData?.shift ? `${todayData.shift.clock_in_time} - ${todayData.shift.clock_out_time} (Toleransi ${todayData.shift.late_tolerance_minutes} mnt)` : ''"></div>
            <div class="text-xs text-amber-600 mt-1 font-medium" x-show="todayData?.is_holiday" x-text="'Hari Libur: ' + (todayData?.holiday_name || '')"></div>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
            <div class="text-xs text-slate-500 uppercase font-medium">Sisa Kuota Cuti Tahunan</div>
            <div class="text-2xl font-bold text-indigo-600 mt-1" x-text="quota ? `${quota.remaining_days} Hari` : '-'"></div>
            <div class="text-xs text-slate-500 mt-1" x-show="quota" x-text="quota ? `Terpakai ${quota.used_days} dari ${quota.total_days} hari (${quota.year})` : ''"></div>
        </div>
    </div>

    <!-- WebRTC Camera & Clock-In / Clock-Out -->
    <div class="bg-white rounded-xl border border-slate-200 p-6">
        <div class="flex flex-col md:flex-row gap-6">
            <div class="w-full md:w-1/2">
                <div class="flex items-center justify-between mb-2">
                    <h2 class="text-base font-semibold text-slate-800">Kamera Selfie WebRTC</h2>
                    <button @click="startCamera()" type="button" class="text-xs text-indigo-600 hover:underline font-medium">Muat Ulang Kamera</button>
                </div>

                <div class="relative bg-slate-900 rounded-xl overflow-hidden aspect-video flex items-center justify-center">
                    <video x-ref="video" autoplay playsinline muted class="w-full h-full object-cover" x-show="cameraReady"></video>
                    <canvas x-ref="canvas" class="hidden"></canvas>
                    <div x-show="!cameraReady" class="p-4 text-center text-slate-300 text-sm">
                        <p x-text="cameraError || 'Menginisialisasi kamera...'"></p>
                    </div>
                </div>
            </div>

            <div class="w-full md:w-1/2 flex flex-col justify-between space-y-4">
                <div>
                    <h2 class="text-base font-semibold text-slate-800 mb-3">Status Kehadiran Hari Ini</h2>

                    <template x-if="feedback">
                        <div class="mb-3 p-3 rounded-lg text-sm" :class="feedbackType === 'error' ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'" x-text="feedback"></div>
                    </template>

                    <div class="bg-slate-50 rounded-lg p-4 border border-slate-200 text-sm space-y-2">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Status:</span>
                            <span class="font-semibold uppercase" x-text="todayData?.attendance?.status || 'Belum Absen'"></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Clock-In:</span>
                            <span class="font-medium" x-text="formatTime(todayData?.attendance?.clock_in_at)"></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Clock-Out:</span>
                            <span class="font-medium" x-text="formatTime(todayData?.attendance?.clock_out_at)"></span>
                        </div>
                        <div class="flex justify-between" x-show="todayData?.attendance?.late_minutes > 0">
                            <span class="text-slate-500">Keterlambatan:</span>
                            <span class="font-medium text-amber-600" x-text="`${todayData?.attendance?.late_minutes} menit`"></span>
                        </div>
                    </div>

                    <div class="mt-4">
                        <label class="block text-sm font-medium text-slate-700 mb-1">Catatan (Opsional)</label>
                        <input type="text" x-model="notes" maxlength="255" placeholder="Contoh: WFO Lantai 3"
                            class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm">
                    </div>
                </div>

                <div class="flex gap-3">
                    <button @click="submitClock('clock-in')" :disabled="!todayData?.can_clock_in || !cameraReady || submitting"
                        class="flex-1 py-2.5 px-4 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 text-white font-medium text-sm transition">
                        Ambil Foto & Clock-In
                    </button>
                    <button @click="submitClock('clock-out')" :disabled="!todayData?.can_clock_out || !cameraReady || submitting"
                        class="flex-1 py-2.5 px-4 rounded-lg bg-indigo-600 hover:bg-indigo-700 disabled:opacity-40 text-white font-medium text-sm transition">
                        Ambil Foto & Clock-Out
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function employeeDashboard() {
    return {
        todayData: null,
        quota: null,
        clockDisplay: '--:--:--',
        serverOffsetMs: 0,
        stream: null,
        cameraReady: false,
        cameraError: '',
        notes: '',
        submitting: false,
        feedback: '',
        feedbackType: 'success',
        async init() {
            await this.loadData();
            this.startCamera();
            setInterval(() => this.tickClock(), 1000);
        },
        async loadData() {
            const [todayRes, quotaRes] = await Promise.all([
                window.apiFetch('/api/v1/attendances/today'),
                window.apiFetch('/api/v1/leave-quotas/me'),
            ]);
            this.todayData = todayRes.data;
            this.quota = quotaRes.data;
            if (this.todayData?.server_time) {
                this.serverOffsetMs = new Date(this.todayData.server_time).getTime() - Date.now();
                this.tickClock();
            }
        },
        tickClock() {
            const now = new Date(Date.now() + this.serverOffsetMs);
            this.clockDisplay = now.toLocaleTimeString('id-ID', { hour12: false, timeZone: 'Asia/Jakarta' });
        },
        async startCamera() {
            this.cameraReady = false;
            this.cameraError = '';
            if (this.stream) {
                this.stream.getTracks().forEach(t => t.stop());
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                this.cameraError = 'Browser tidak mendukung kamera WebRTC atau tidak berjalan di HTTPS/localhost.';
                return;
            }
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } },
                    audio: false,
                });
                this.$refs.video.srcObject = this.stream;
                this.cameraReady = true;
            } catch (err) {
                if (err.name === 'NotAllowedError') {
                    this.cameraError = 'Izin kamera ditolak. Aktifkan izin kamera pada pengaturan browser Anda lalu klik Muat Ulang Kamera.';
                } else if (err.name === 'NotFoundError') {
                    this.cameraError = 'Perangkat kamera tidak ditemukan pada perangkat Anda.';
                } else {
                    this.cameraError = 'Gagal mengakses kamera: ' + err.message;
                }
            }
        },
        captureBlob() {
            return new Promise((resolve, reject) => {
                const video = this.$refs.video;
                const canvas = this.$refs.canvas;
                const width = video.videoWidth || 640;
                const height = video.videoHeight || 480;
                canvas.width = width;
                canvas.height = height;
                canvas.getContext('2d').drawImage(video, 0, 0, width, height);
                canvas.toBlob(blob => {
                    if (!blob) reject(new Error('Gagal menangkap gambar dari kamera.'));
                    else resolve(blob);
                }, 'image/jpeg', 0.85);
            });
        },
        async submitClock(action) {
            this.submitting = true;
            this.feedback = '';
            try {
                const blob = await this.captureBlob();
                const fd = new FormData();
                fd.append('photo', blob, 'selfie.jpg');
                if (this.notes.trim()) fd.append('notes', this.notes.trim());
                const res = await window.apiFetch(`/api/v1/attendances/${action}`, {
                    method: 'POST',
                    body: fd,
                });
                this.feedbackType = 'success';
                this.feedback = res.message;
                this.notes = '';
                await this.loadData();
            } catch (e) {
                this.feedbackType = 'error';
                this.feedback = e.message;
            } finally {
                this.submitting = false;
            }
        },
        formatTime(iso) {
            if (!iso) return '-';
            return new Date(iso).toLocaleTimeString('id-ID', { hour12: false, timeZone: 'Asia/Jakarta' }) + ' WIB';
        }
    };
}
</script>
@endpush
