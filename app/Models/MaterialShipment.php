<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Entrega o envío de material físico de un alumno inscrito (tabla `material_shipments`).
 * Modos: pending_choice, classroom, home_shipping, none.
 * Relaciones: user(), enrollment(), scheduledCourse(), deliveryRound(), packagePreset(), deliveredBy(), yucatanUniversity().
 */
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

    public const STATUS_RETURNED_TO_ORIGIN = 'returned_to_origin';

    public const STATUS_AWAITING_RESHIP_PAYMENT = 'awaiting_reship_payment';

    public const STATUS_AWAITING_EXCEPTION_PAYMENT = 'awaiting_exception_payment';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'material_shipments';

    protected $fillable = [
        'user_id',
        'university_name',
        'yucatan_university_id',
        'is_local_exception_shipping',
        'inscripcion_id',
        'curso_programado_id',
        'delivery_round_id',
        'package_preset_id',
        'delivery_mode',
        'status',
        'shipment_number',
        'is_late_cutoff',
        'confirmed_at',
        'disclaimer_accepted_at',
        'address_snapshot',
        'provider',
        'carrier',
        'service_level',
        'external_quotation_id',
        'external_rate_id',
        'external_shipment_id',
        'pickup_id',
        'pickup_scheduled_date',
        'tracking_number',
        'tracking_url',
        'label_url',
        'label_local_path',
        'shipping_cost',
        'reship_base_cost',
        'reship_charge_amount',
        'reship_paid_at',
        'reship_payment_reference',
        'paid_by',
        'payment_settled',
        'tracking_events',
        'incident_notified_at',
        'deadline_reminder_sent_at',
        'delivered_at',
        'delivered_by_user_id',
        'delivery_notes',
    ];

    protected function casts(): array
    {
        return [
            'is_late_cutoff' => 'boolean',
            'is_local_exception_shipping' => 'boolean',
            'payment_settled' => 'boolean',
            'shipment_number' => 'integer',
            'confirmed_at' => 'datetime',
            'disclaimer_accepted_at' => 'datetime',
            'reship_paid_at' => 'datetime',
            'incident_notified_at' => 'datetime',
            'deadline_reminder_sent_at' => 'datetime',
            'pickup_scheduled_date' => 'date:Y-m-d',
            'address_snapshot' => 'array',
            'shipping_cost' => 'float',
            'reship_base_cost' => 'float',
            'reship_charge_amount' => 'float',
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

    public function yucatanUniversity()
    {
        return $this->belongsTo(YucatanDeliveryUniversity::class, 'yucatan_university_id');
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
