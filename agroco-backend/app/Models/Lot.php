<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $uuid identificador público (UUIDv7 en registros nuevos)
 * @property int $tenant_id empresa dueña del registro; nunca cambia
 */
class Lot extends Model
{
    use BelongsToTenant, HasFactory, HasUuids;

    /** El id interno sigue siendo bigint; uuid es el identificador público. */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected $fillable = [
        'user_id',
        'name',
        'farm_name',     // ✅ nombre de la finca
        'owner_name',    // ✅ propietario del lote
        'area_ha',
        'crop',
        'location',
        'sowing_date',   // ✅ agregado para la fecha de siembra
    ];

    protected $casts = [
        'location' => 'array',
        'sowing_date' => 'date',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SoilAnalysis, $this> */
    public function soilAnalyses(): HasMany
    {
        return $this->hasMany(SoilAnalysis::class);
    }

    /** @return HasMany<FertilizerPlan, $this> */
    public function fertilizerPlans(): HasMany
    {
        return $this->hasMany(FertilizerPlan::class);
    }
}
