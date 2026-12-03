<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PL-6.2: one script, at one frozen version, inside one brief version. `changed` is true when the script's version differs from the
 * one in the previous brief version (it drives the "updated" mark).
 *
 * @property int $id
 * @property int $version_id
 * @property int $script_id
 * @property int $script_version_id
 * @property int $position
 * @property bool $changed
 */
final class HandoffBriefVersionScript extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['version_id', 'script_id', 'script_version_id', 'position', 'changed'];

    /** @return BelongsTo<WaveScriptVersion, $this> */
    public function scriptVersion(): BelongsTo
    {
        return $this->belongsTo(WaveScriptVersion::class, 'script_version_id');
    }

    /** @return BelongsTo<WaveScript, $this> */
    public function script(): BelongsTo
    {
        return $this->belongsTo(WaveScript::class, 'script_id');
    }

    protected function casts(): array
    {
        return ['changed' => 'boolean'];
    }
}
