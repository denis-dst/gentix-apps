<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ticket extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'tenant_id', 'event_id', 'transaction_id', 'ticket_category_id', 
        'ticket_code', 'wristband_qr', 'status', 'redeemed_at', 
        'redeemed_by', 'visitor_data', 'redeem_photo'
    ];

    protected $casts = [
        'redeemed_at' => 'datetime',
        'visitor_data' => 'array',
    ];

    protected static function booted()
    {
        static::creating(function ($ticket) {
            if (empty($ticket->ticket_code)) {
                $ticket->ticket_code = static::generateTicketCode();
            }
        });
    }

    /**
     * Generate a unique numeric ticket code (random digits only).
     */
    public static function generateTicketCode(int $length = 10): string
    {
        do {
            $code = (string) random_int(1, 9);
            for ($i = 1; $i < $length; $i++) {
                $code .= (string) random_int(0, 9);
            }
        } while (static::where('ticket_code', $code)->exists());

        return $code;
    }

    public function event()
    {
        return $this->belongsTo(Event::class);
    }

    public function category()
    {
        return $this->belongsTo(TicketCategory::class, 'ticket_category_id');
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function redeemer()
    {
        return $this->belongsTo(User::class, 'redeemed_by');
    }

    public function gateLogs()
    {
        return $this->hasMany(GateLog::class);
    }

    /**
     * Join transactions table and restrict to legitimate sales transactions (replacing slow whereHas subqueries).
     */
    public function scopeFromSalesTransactions($query, ?string $channel = null)
    {
        return $query->join('transactions as sales_tx', 'sales_tx.id', '=', 'tickets.transaction_id')
            ->whereNull('sales_tx.deleted_at')
            ->where(function ($q) {
                $q->whereNull('sales_tx.payment_method')
                  ->orWhereNotIn('sales_tx.payment_method', ['OFFLINE_WRISTBAND', 'OFFLINE STOCK']);
            })
            ->where(function ($q) {
                $q->whereNull('sales_tx.reference_no')
                  ->orWhere(function ($sub) {
                      $sub->where('sales_tx.reference_no', 'not like', 'WB-%')
                          ->where('sales_tx.reference_no', 'not like', 'STOCK-%');
                  });
            })
            ->where(function ($q) {
                $q->whereNull('sales_tx.customer_email')
                  ->orWhere('sales_tx.customer_email', '!=', 'wristband@gentix-apps.com');
            })
            ->where(function ($q) {
                $q->whereNull('sales_tx.customer_name')
                  ->orWhere(function ($sub) {
                      $sub->where('sales_tx.customer_name', 'not like', 'Gelang Fisik %')
                          ->where('sales_tx.customer_name', '!=', 'OFFLINE STOCK');
                  });
            })
            ->when($channel, fn ($q) => $q->where('sales_tx.channel', $channel));
    }

    /**
     * Resolve the attendee's answer for a given custom field ID, with fallback to transaction preferences.
     */
    public function getCustomAnswer(string $fieldId): ?string
    {
        $visitorData = is_array($this->visitor_data) ? $this->visitor_data : [];
        $customAnswers = is_array($visitorData['custom_answers'] ?? null) ? $visitorData['custom_answers'] : [];

        $answer = $fieldId !== '' ? ($customAnswers[$fieldId] ?? null) : null;

        if (($answer === null || trim((string) $answer) === '') && $this->transaction && !empty($this->transaction->payment_reference)) {
            $decoded = json_decode($this->transaction->payment_reference, true);
            if (is_array($decoded) && is_array($decoded['custom_answers'] ?? null)) {
                $answer = $decoded['custom_answers'][$fieldId] ?? null;
            }
        }

        $event = $this->event;
        if (($answer === null || trim((string) $answer) === '') && $event && count($event->getCustomFields()) === 1) {
            $answer = $visitorData['umroh_answer'] ?? ($this->transaction->customer_umroh_answer ?? null);
        }

        $trimmed = trim((string) $answer);
        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * Determine whether this ticket chose "Online" for the "Jenis Kehadiran" custom question.
     */
    public function isOnlineAttendance(): bool
    {
        $event = $this->event;
        if (!$event) {
            return false;
        }

        $attendanceField = $event->findAttendanceCustomField();
        if (!$attendanceField) {
            return false;
        }

        $answer = $this->getCustomAnswer((string) ($attendanceField['id'] ?? ''));
        if ($answer === null) {
            return false;
        }

        return (bool) preg_match('/^online\b/i', $answer);
    }
}
