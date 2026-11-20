<?php

namespace App\Models;

use App\Enums\AgreementKind;
use App\Enums\TemplateStatus;
use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Agreement template (Spec 06 7.8); text lives in versions per locale.
 *
 * @property AgreementKind $kind
 */
#[Fillable(['code', 'name', 'kind', 'is_active', 'created_by'])]
class AgreementTemplate extends Model
{
    use LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => AgreementKind::class, 'is_active' => 'boolean'];
    }

    /**
     * @return HasMany<AgreementTemplateVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(AgreementTemplateVersion::class, 'template_id')->orderByDesc('version')->orderBy('locale');
    }

    /**
     * Active templates of a kind that have a published text: the choice offered when an agreement is prepared.
     *
     * @return Collection<int, AgreementTemplate>
     */
    public static function choicesFor(AgreementKind $kind): Collection
    {
        return self::query()
            ->where('kind', $kind)
            ->where('is_active', true)
            ->whereHas('versions', fn ($query) => $query->where('status', TemplateStatus::Published))
            ->orderBy('name')
            ->get();
    }

    /** Latest published version for a locale. */
    public function publishedVersion(string $locale): ?AgreementTemplateVersion
    {
        return $this->versions()->where('locale', $locale)->where('status', TemplateStatus::Published)->first();
    }
}
