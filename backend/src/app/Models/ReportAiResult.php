<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['work_report_id', 'summary', 'issues', 'improvement_suggestions'])]
class ReportAiResult extends Model
{
    protected function casts(): array
    {
        return [
            'issues' => 'array',
            'improvement_suggestions' => 'array',
        ];
    }

    public function workReport(): BelongsTo
    {
        return $this->belongsTo(WorkReport::class);
    }
}
