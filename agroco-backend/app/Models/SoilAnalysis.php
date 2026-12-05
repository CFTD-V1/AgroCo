<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property string $uuid identificador público (UUIDv7 en registros nuevos)
 * @property int $tenant_id empresa dueña del registro; nunca cambia
 */
class SoilAnalysis extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** Un análisis pertenece a la empresa de su lote. */
    public function tenantIdFromParent(): ?int
    {
        if (! $this->lot_id) {
            return null;
        }

        return Lot::withoutGlobalScopes()->whereKey($this->lot_id)->value('tenant_id');
    }

    protected $fillable = [
        'lot_id',
        'sampled_at',
        'yield_target_t_ha',

        // Fisicoquímicas
        'ph',
        'cec_cmol',
        'mo_percent',
        'ec_dS_m',
        'na_cmol',

        // Mayores
        'p_mgkg',
        'k_cmol',
        'ca_cmol',
        'mg_cmol',
        's_mgkg',

        // Menores
        'b_mgkg',
        'fe_mgkg',
        'mn_mgkg',
        'zn_mgkg',
        'cu_mgkg',
    ];

    protected $casts = [
        'sampled_at' => 'date',
    ];

    // Relación con Lote
    /** @return BelongsTo<Lot, $this> */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(Lot::class);
    }

    // Relación 1:1 con FertilizerPlan
    /** @return HasOne<FertilizerPlan, $this> */
    public function plan(): HasOne
    {
        return $this->hasOne(FertilizerPlan::class, 'soil_analysis_id');
    }
}
