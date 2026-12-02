@php
    $isEdit = isset($event) && $event !== null;
    $initialMonthOnly = (bool) old('date_month_only', $isEdit && $event->isMonthOnlyDate());

    $defaultStart = $isEdit && $event->event_start_date ? $event->event_start_date : now();
    $defaultEnd = $isEdit && $event->event_end_date ? $event->event_end_date : now();

    $oldStartMonth = old('event_start_month');
    $oldEndMonth = old('event_end_month');

    $initStartYear = $oldStartMonth && preg_match('/^(\d{4})-(\d{2})$/', $oldStartMonth, $m) ? $m[1] : $defaultStart->format('Y');
    $initStartMonth = $oldStartMonth && isset($m[2]) ? $m[2] : $defaultStart->format('m');

    $initEndYear = $oldEndMonth && preg_match('/^(\d{4})-(\d{2})$/', $oldEndMonth, $m2) ? $m2[1] : $defaultEnd->format('Y');
    $initEndMonth = $oldEndMonth && isset($m2[2]) ? $m2[2] : $defaultEnd->format('m');

    $startDatetimeValue = old('event_start_date', $isEdit && $event->event_start_date ? $event->event_start_date->format('Y-m-d\TH:i') : '');
    $endDatetimeValue = old('event_end_date', $isEdit && $event->event_end_date ? $event->event_end_date->format('Y-m-d\TH:i') : '');

    $monthsId = [
        '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
        '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
        '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
    ];

    $currentYear = (int) date('Y');
    $years = collect(range($currentYear - 1, $currentYear + 5))
        ->merge([(int) $initStartYear, (int) $initEndYear])
        ->unique()
        ->sort()
        ->values();

    $inputClass = $isEdit
        ? 'w-full rounded-xl border-gray-200 focus:border-purple-500 focus:ring-purple-500 transition'
        : 'w-full rounded-2xl border-slate-200 focus:border-purple-500 focus:ring-purple-500 transition py-3 px-5';

    $labelClass = $isEdit
        ? 'block text-xs font-bold text-gray-400 uppercase tracking-wider mb-1'
        : 'block text-xs font-bold text-slate-400 uppercase tracking-[0.2em] mb-2';
@endphp

<div class="space-y-4" x-data="{
    monthOnly: {{ $initialMonthOnly ? 'true' : 'false' }},
    startMonth: '{{ $initStartMonth }}',
    startYear: '{{ $initStartYear }}',
    endMonth: '{{ $initEndMonth }}',
    endYear: '{{ $initEndYear }}'
}">
    <label class="flex items-center gap-3 p-3.5 rounded-2xl border cursor-pointer transition"
           :class="monthOnly ? 'border-purple-300 bg-purple-50/70' : 'border-slate-200 bg-slate-50/70 hover:border-slate-300'">
        <input type="checkbox" name="date_month_only" value="1" x-model="monthOnly"
               class="w-4 h-4 rounded border-slate-300 text-purple-600 focus:ring-purple-500">
        <div>
            <span class="block text-xs font-bold text-slate-800">Isi Bulan &amp; Tahun Saja (Tanpa detail tanggal &amp; jam)</span>
            <span class="block text-[11px] text-slate-500">Cocok untuk event yang jadwal pastinya belum ditentukan atau berlangsung sepanjang bulan.</span>
        </div>
    </label>

    <!-- Exact Date & Time Inputs -->
    <div x-show="!monthOnly" class="grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-6">
        <div>
            <label class="{{ $labelClass }}">{{ $isEdit ? 'Start Date' : 'Waktu Mulai' }}</label>
            <input type="datetime-local" name="event_start_date"
                   value="{{ $startDatetimeValue }}"
                   :disabled="monthOnly"
                   :required="!monthOnly"
                   class="{{ $inputClass }}">
        </div>
        <div>
            <label class="{{ $labelClass }}">{{ $isEdit ? 'End Date' : 'Waktu Selesai' }}</label>
            <input type="datetime-local" name="event_end_date"
                   value="{{ $endDatetimeValue }}"
                   :disabled="monthOnly"
                   :required="!monthOnly"
                   class="{{ $inputClass }}">
        </div>
    </div>

    <!-- Month & Year Only Inputs -->
    <div x-show="monthOnly" x-cloak class="space-y-3">
        <input type="hidden" name="event_start_month" :value="startYear + '-' + startMonth" :disabled="!monthOnly">
        <input type="hidden" name="event_end_month" :value="endYear + '-' + endMonth" :disabled="!monthOnly">

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-6">
            <div>
                <label class="{{ $labelClass }}">{{ $isEdit ? 'Start Month & Year' : 'Bulan & Tahun Mulai' }}</label>
                <div class="grid grid-cols-2 gap-2">
                    <select x-model="startMonth" :disabled="!monthOnly" class="{{ $inputClass }} text-sm font-bold text-slate-800">
                        @foreach($monthsId as $num => $name)
                            <option value="{{ $num }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    <select x-model="startYear" :disabled="!monthOnly" class="{{ $inputClass }} text-sm font-bold text-slate-800">
                        @foreach($years as $yr)
                            <option value="{{ $yr }}">{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="{{ $labelClass }}">{{ $isEdit ? 'End Month & Year' : 'Bulan & Tahun Selesai' }}</label>
                <div class="grid grid-cols-2 gap-2">
                    <select x-model="endMonth" :disabled="!monthOnly" class="{{ $inputClass }} text-sm font-bold text-slate-800">
                        @foreach($monthsId as $num => $name)
                            <option value="{{ $num }}">{{ $name }}</option>
                        @endforeach
                    </select>
                    <select x-model="endYear" :disabled="!monthOnly" class="{{ $inputClass }} text-sm font-bold text-slate-800">
                        @foreach($years as $yr)
                            <option value="{{ $yr }}">{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>
</div>
