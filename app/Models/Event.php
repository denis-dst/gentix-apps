<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class Event extends Model
{
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        $clearHomepageCache = fn () => Cache::forget('public_homepage_events_v2');
        static::saved($clearHomepageCache);
        static::deleted($clearHomepageCache);
        static::restored($clearHomepageCache);
    }

    protected $fillable = [
        'tenant_id', 'name', 'type', 'slug', 'description', 'terms_conditions', 'venue', 'city', 'google_maps_url',
        'background_image', 'banner_image', 'event_start_date', 
        'event_end_date', 'gate_open_at', 'gate_close_at', 'status', 'meta', 'security_code',
        'is_free', 'max_tickets_per_transaction', 'umroh_question_enabled', 'evoucher_info',
        'purchase_flow', 'thermal_paper_width_mm', 'thermal_paper_height_mm',
        'season_name', 'home_team_name', 'away_team_name', 'home_team_logo', 'away_team_logo',
        'home_score', 'away_score', 'allow_season_pass', 'season_pass_claim_days_before',
        'is_member_priority_sale', 'member_priority_start_at', 'general_sale_start_at',
    ];

    protected $casts = [
        'event_start_date' => 'datetime',
        'event_end_date' => 'datetime',
        'gate_open_at' => 'datetime',
        'gate_close_at' => 'datetime',
        'member_priority_start_at' => 'datetime',
        'general_sale_start_at' => 'datetime',
        'meta' => 'array',
        'is_free' => 'boolean',
        'allow_season_pass' => 'boolean',
        'is_member_priority_sale' => 'boolean',
        'season_pass_claim_days_before' => 'integer',
        'max_tickets_per_transaction' => 'integer',
        'umroh_question_enabled' => 'boolean',
        'thermal_paper_width_mm' => 'integer',
        'thermal_paper_height_mm' => 'integer',
    ];

    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    public function ticketCategories()
    {
        return $this->hasMany(TicketCategory::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    public function gates()
    {
        return $this->hasMany(Gate::class);
    }

    public function seasonPassClaims()
    {
        return $this->hasMany(SeasonPassClaim::class);
    }

    public function matchPredictions()
    {
        return $this->hasMany(MatchPrediction::class);
    }

    public function korwilAllocations()
    {
        return $this->hasMany(KorwilAllocation::class);
    }

    public function wristbandTemplate()
    {
        return $this->hasOne(WristbandTemplate::class)->whereNull('ticket_category_id')->latestOfMany();
    }

    public function getEffectiveWristbandTemplate(): ?WristbandTemplate
    {
        if ($this->relationLoaded('wristbandTemplate') && $this->wristbandTemplate) {
            return $this->wristbandTemplate;
        }

        return $this->wristbandTemplate()->first()
            ?: WristbandTemplate::where('event_id', $this->id)->latest()->first();
    }

    // Current occupancy calculation
    public function getCurrentOccupancyAttribute()
    {
        $in = GateLog::where('event_id', $this->id)->where('type', 'IN')->count();
        $out = GateLog::where('event_id', $this->id)->where('type', 'OUT')->count();
        return $in - $out;
    }

    /**
     * Get the dynamic upload tasks/proofs required for registration.
     */
    public function getRegistrationProofs(): array
    {
        if (isset($this->meta['registration_proofs']) && is_array($this->meta['registration_proofs'])) {
            return $this->meta['registration_proofs'];
        }

        // If custom fields are configured, do not inject legacy default Batik Umrah proofs
        if (!empty($this->meta['custom_fields'])) {
            return [];
        }

        $proofs = [];
        if ($this->meta['proof_ig_required'] ?? true) {
            $proofs[] = [
                'id' => 'proof_ig',
                'label' => 'Bukti follow IG',
                'instruction' => 'Klik untuk follow @batikumrah dan ambil screenshot',
                'link' => 'https://www.instagram.com/batikumrah?igsh=MTFibTFtOHF3dGp4MQ==',
                'is_required' => true,
            ];
        }
        if ($this->meta['proof_review_required'] ?? true) {
            $proofs[] = [
                'id' => 'proof_review',
                'label' => 'Bukti Google Review',
                'instruction' => 'Isi Google Review lalu ambil screenshot',
                'link' => 'https://bit.ly/googlereviewbatik',
                'is_required' => true,
            ];
        }
        return $proofs;
    }

    /**
     * Get maximum tickets allowed per transaction based on tenant or event setting.
     */
    public function getMaxTicketsPerTransaction(): int
    {
        // 1. Cek pengaturan tenant jika ada (organizer/settings/terms -> max_tickets_per_person)
        if (!empty($this->tenant?->meta['max_tickets_per_person'])) {
            return max(1, (int) $this->tenant->meta['max_tickets_per_person']);
        }

        // 2. Cek pengaturan batas tiket pada event
        if (!empty($this->max_tickets_per_transaction)) {
            return max(1, (int) $this->max_tickets_per_transaction);
        }

        return 2;
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'sport' => 'Olahraga & Pertandingan',
            'festival' => 'Festival & Expo',
            'seminar' => 'Seminar & Workshop',
            'other' => 'Lainnya',
            default => 'Konser Musik',
        };
    }

    public function getTypeIconAttribute(): string
    {
        return match ($this->type) {
            'sport' => '⚽',
            'festival' => '🎪',
            'seminar' => '🎓',
            'other' => '✨',
            default => '🎵',
        };
    }

    /**
     * Get formatted location string from venue and city with fallback.
     */
    public function getLocationLabel(string $locale = 'id'): string
    {
        $parts = array_values(array_filter([
            trim((string) $this->venue),
            trim((string) $this->city),
        ]));

        if (!empty($parts)) {
            return implode(', ', $parts);
        }

        return $locale === 'en' ? 'Location to be announced (TBA)' : 'Lokasi akan diumumkan (TBA)';
    }

    /**
     * Accessor for location_label.
     */
    public function getLocationLabelAttribute(): string
    {
        return $this->getLocationLabel('id');
    }

    /**
     * Get the attendee gender setting: 'disabled', 'general', or 'islamic'.
     */
    public function getAttendeeGenderSetting(): string
    {
        if (isset($this->meta['attendee_gender_type'])) {
            return $this->meta['attendee_gender_type'];
        }

        // Backward compatibility: If legacy umroh question was enabled, default to 'islamic'
        if ($this->umroh_question_enabled) {
            return 'islamic';
        }

        return 'general';
    }

    /**
     * Get the custom registration fields for attendees.
     */
    public function getCustomFields(): array
    {
        if (isset($this->meta['custom_fields']) && is_array($this->meta['custom_fields']) && !empty($this->meta['custom_fields'])) {
            return array_map(function ($f) {
                return [
                    'id' => $f['id'] ?? ('cf_' . \Illuminate\Support\Str::random(6)),
                    'label' => $f['label'] ?? '',
                    'type' => $f['type'] ?? 'text',
                    'placeholder' => $f['placeholder'] ?? '',
                    'helper_text' => $f['helper_text'] ?? '',
                    'options' => $f['options'] ?? [],
                    'is_required' => !empty($f['is_required']),
                    'show_in_evoucher' => isset($f['show_in_evoucher']) ? (bool) $f['show_in_evoucher'] : true,
                    'online_instruction' => $f['online_instruction'] ?? '',
                ];
            }, $this->meta['custom_fields']);
        }

        // Backward compatibility: If legacy umroh_question_enabled is true
        if ($this->umroh_question_enabled || !empty($this->meta['custom_question_text'])) {
            $label = $this->meta['custom_question_text'] ?? 'Alumni Grup Keberangkatan Tanggal Berapa?';
            $type = $this->meta['custom_question_type'] ?? 'text';
            $options = $this->meta['custom_question_options'] ?? [];
            $helper = $this->meta['custom_question_helper'] ?? ($label === 'Alumni Grup Keberangkatan Tanggal Berapa?' ? 'Jika lebih dari 1X, Maka bisa diisi keberangkatan paling terakhir' : '');
            $placeholder = $this->meta['custom_question_placeholder'] ?? ($label === 'Alumni Grup Keberangkatan Tanggal Berapa?' ? 'Contoh: 13 Januari 2024' : '');

            return [
                [
                    'id' => 'umroh_answer',
                    'label' => $label,
                    'type' => $type,
                    'placeholder' => $placeholder,
                    'helper_text' => $helper,
                    'options' => $options,
                    'is_required' => false,
                    'show_in_evoucher' => true,
                    'online_instruction' => $this->meta['online_attendance_info'] ?? '',
                ]
            ];
        }

        return [];
    }

    /**
     * Determine whether a custom field definition represents "Jenis Kehadiran".
     */
    public static function isAttendanceCustomField(array $field): bool
    {
        $label = preg_replace('/\s+/', ' ', strtolower(trim((string) ($field['label'] ?? ''))));

        return $label !== '' && str_contains($label, 'jenis kehadiran');
    }

    /**
     * Locate the "Jenis Kehadiran" custom field on this event, if configured.
     */
    public function findAttendanceCustomField(): ?array
    {
        foreach ($this->getCustomFields() as $field) {
            if (static::isAttendanceCustomField($field)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Get the instruction message displayed when an attendee chooses "Online" for "Jenis Kehadiran".
     */
    public function getOnlineAttendanceInstruction(): string
    {
        $attendanceField = $this->findAttendanceCustomField();
        $fieldInstruction = trim((string) ($attendanceField['online_instruction'] ?? ''));
        if ($fieldInstruction !== '') {
            return $fieldInstruction;
        }

        $metaInstruction = trim((string) ($this->meta['online_attendance_info'] ?? ''));
        if ($metaInstruction !== '') {
            return $metaInstruction;
        }

        $evoucherInfo = trim((string) ($this->evoucher_info ?? ''));
        if ($evoucherInfo !== '') {
            return $evoucherInfo;
        }

        return 'Terima kasih telah mendaftar sebagai peserta Online. Anda tidak perlu mencetak E-Voucher. Silakan bergabung ke Grup WhatsApp Peserta atau ikuti informasi pelaksanaan dari penyelenggara.';
    }

    /**
     * Extract the primary actionable URL (e.g. WhatsApp group invite) from the online instruction.
     */
    public function getOnlineInstructionPrimaryUrl(): ?array
    {
        $instruction = $this->getOnlineAttendanceInstruction();
        if (!preg_match('/(https?:\/\/[^\s<>"\'\)]+)/i', $instruction, $matches)) {
            return null;
        }

        $url = rtrim($matches[1], '.,;:!?');
        $lowerUrl = strtolower($url);
        $lowerText = strtolower($instruction);

        $isWhatsapp = str_contains($lowerUrl, 'chat.whatsapp.com')
            || str_contains($lowerUrl, 'wa.me')
            || str_contains($lowerUrl, 'api.whatsapp.com')
            || str_contains($lowerText, 'whatsapp')
            || str_contains($lowerText, 'grup wa');

        return [
            'url' => $url,
            'is_whatsapp' => $isWhatsapp,
            'label' => $isWhatsapp ? 'Gabung Grup WhatsApp' : 'Buka Tautan Peserta Online',
        ];
    }

    /**
     * Render instruction text safely with line breaks and clickable external links.
     */
    public static function formatInstructionHtml(string $text, string $linkClass = 'underline font-bold text-indigo-700 hover:text-indigo-900'): string
    {
        $escaped = e($text);
        $linked = preg_replace_callback(
            '/(https?:\/\/[^\s<>"\'\)]+)/i',
            function ($matches) use ($linkClass) {
                $rawUrl = $matches[1];
                $trimmedUrl = rtrim($rawUrl, '.,;:!?');
                $trailing = substr($rawUrl, strlen($trimmedUrl));

                return '<a href="' . $trimmedUrl . '" target="_blank" rel="noopener noreferrer" class="' . $linkClass . '">' . $trimmedUrl . '</a>' . $trailing;
            },
            $escaped
        );

        return nl2br($linked);
    }

    public function isFinished(): bool
    {
        return $this->status === 'finished';
    }

    public function isRecurring(): bool
    {
        return (bool) ($this->meta['is_recurring'] ?? false);
    }

    /**
     * Get human-readable recurring days label, e.g. "Setiap Sabtu" or "Setiap Minggu".
     */
    public function getRecurringDayLabel(string $locale = 'id'): string
    {
        if (!$this->isRecurring()) {
            return '';
        }

        $dayMapId = [
            'sunday' => 'Minggu',
            'monday' => 'Senin',
            'tuesday' => 'Selasa',
            'wednesday' => 'Rabu',
            'thursday' => 'Kamis',
            'friday' => 'Jumat',
            'saturday' => 'Sabtu',
        ];

        $dayMapEn = [
            'sunday' => 'Sunday',
            'monday' => 'Monday',
            'tuesday' => 'Tuesday',
            'wednesday' => 'Wednesday',
            'thursday' => 'Thursday',
            'friday' => 'Friday',
            'saturday' => 'Saturday',
        ];

        // 1. Check if recurring_day is explicitly set in meta
        if (!empty($this->meta['recurring_day'])) {
            $key = strtolower(trim($this->meta['recurring_day']));
            if ($locale === 'en') {
                return 'Every ' . ($dayMapEn[$key] ?? ucfirst($key));
            }
            return 'Setiap ' . ($dayMapId[$key] ?? ucfirst($key));
        }

        // 2. Check if recurring_days array is set in meta
        if (!empty($this->meta['recurring_days']) && is_array($this->meta['recurring_days'])) {
            $days = [];
            foreach ($this->meta['recurring_days'] as $d) {
                $k = strtolower(trim($d));
                $days[] = $locale === 'en' ? ($dayMapEn[$k] ?? ucfirst($k)) : ($dayMapId[$k] ?? ucfirst($k));
            }
            if (!empty($days)) {
                $prefix = $locale === 'en' ? 'Every ' : 'Setiap ';
                return $prefix . implode(' & ', $days);
            }
        }

        // 3. Fallback to event_start_date day of week
        if ($this->event_start_date) {
            $dayKey = strtolower($this->event_start_date->englishDayOfWeek);
            if ($locale === 'en') {
                return 'Every ' . ($dayMapEn[$dayKey] ?? $this->event_start_date->englishDayOfWeek);
            }
            return 'Setiap ' . ($dayMapId[$dayKey] ?? $this->event_start_date->englishDayOfWeek);
        }

        return $locale === 'en' ? 'Recurring Event' : 'Event Rutin';
    }

    public function isMonthOnlyDate(): bool
    {
        return (bool) ($this->meta['date_month_only'] ?? false);
    }

    public function formatMonthYear(string $which = 'start', string $locale = 'id'): string
    {
        $date = $which === 'end' ? $this->event_end_date : $this->event_start_date;
        if (!$date) {
            return '-';
        }

        if ($locale === 'en') {
            return $date->format('F Y');
        }

        $monthsId = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return ($monthsId[(int) $date->format('n')] ?? $date->format('F')) . ' ' . $date->format('Y');
    }

    public function isSameMonthYear(): bool
    {
        if (!$this->event_start_date || !$this->event_end_date) {
            return true;
        }

        return $this->event_start_date->format('Y-m') === $this->event_end_date->format('Y-m');
    }

    public function isExpired(): bool
    {
        if (in_array($this->status, ['finished', 'cancelled'])) {
            return true;
        }

        if ($this->event_end_date) {
            return now()->gt($this->event_end_date->copy()->endOfDay());
        }

        return false;
    }
}
