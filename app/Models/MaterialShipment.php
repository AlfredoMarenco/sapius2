<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialShipment extends Model
{
    public const MODE_PENDING_CHOICE = 'pending_choice';

    public const MODE_CLASSROOM = 'classroom';

    public const MODE_HOME_SHIPPING = 'home_shipping';

    public const MODE_NONE = 'none';

    public const STATUS_PENDING_STUDENT = 'pending_student';

    public const STATUS_READY_FOR_CLASSROOM = 'ready_for_classroom';

    public const STATUS_READY_TO_QUOTE = 'ready_to_quote';

    public const STATUS_LABEL_CREATED = 'label_created';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'material_shipments';

    protected $fillable = [
        'user_id',
        'inscripcion_id',
        'curso_programado_id',
        'delivery_round_id',
        'package_preset_id',
        'delivery_mode',
        'status',
        'is_late_cutoff',
        'confirmed_at',
        'address_snapshot',
        'provider',
        'carrier',
        'service_level',
        'external_quotation_id',
        'external_rate_id',
        'external_shipment_id',
        'tracking_number',
        'tracking_url',
        'label_url',
        'label_local_path',
        'shipping_cost',
        'paid_by',
        'tracking_events',
        'delivered_at',
        'delivered_by_user_id',
        'delivery_notes',
    ];

    protected function casts(): array
    {
        return [
            'is_late_cutoff' => 'boolean',
            'confirmed_at' => 'datetime',
            'address_snapshot' => 'array',
            'shipping_cost' => 'float',
            'tracking_events' => 'array',
            'delivered_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function enrollment()
    {
        return $this->belongsTo(Enrollment::class, 'inscripcion_id');
    }

    public function scheduledCourse()
    {
        return $this->belongsTo(ScheduledCourse::class, 'curso_programado_id');
    }

    public function deliveryRound()
    {
        return $this->belongsTo(CohortDeliveryRound::class, 'delivery_round_id');
    }

    public function packagePreset()
    {
        return $this->belongsTo(ShippingPackagePreset::class, 'package_preset_id');
    }

    public function deliveredBy()
    {
        return $this->belongsTo(User::class, 'delivered_by_user_id');
    }

    public static function normalizeMode(?string $mode): string
    {
        return match ($mode) {
            'home', self::MODE_HOME_SHIPPING => self::MODE_HOME_SHIPPING,
            self::MODE_CLASSROOM => self::MODE_CLASSROOM,
            self::MODE_NONE => self::MODE_NONE,
            default => self::MODE_PENDING_CHOICE,
        };
    }

    public static function toFrontendMode(?string $mode): string
    {
        return match ($mode) {
            self::MODE_CLASSROOM => self::MODE_CLASSROOM,
            self::MODE_NONE => self::MODE_NONE,
            default => 'home',
        };
    }
}
