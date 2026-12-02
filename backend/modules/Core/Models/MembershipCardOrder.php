<?php

declare(strict_types=1);

namespace Modules\Core\Models;

use App\Support\Concerns\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande de carte de membre faite depuis le site.
 *
 * Cycle : pending_payment → paid (carte générée) → printed (carte physique remise).
 */
class MembershipCardOrder extends Model
{
    use HasUlid;

    public const STATUS_PENDING = 'pending_payment';

    public const STATUS_PAID = 'paid';

    public const STATUS_PRINTED = 'printed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'user_id',
        'status',
        'method',
        'amount_minor',
        'currency',
        'payment_id',
        'profile',
        'paid_at',
        'printed_at',
        'printed_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'profile' => 'array',
            'amount_minor' => 'integer',
            'paid_at' => 'datetime',
            'printed_at' => 'datetime',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::STATUS_PENDING => 'Paiement en attente',
            self::STATUS_PAID => 'Payée — à imprimer',
            self::STATUS_PRINTED => 'Imprimée',
            self::STATUS_CANCELLED => 'Annulée',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function printedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }

    public function isPaid(): bool
    {
        return in_array($this->status, [self::STATUS_PAID, self::STATUS_PRINTED], true);
    }
}
