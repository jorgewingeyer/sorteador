<?php

namespace App\Models;

use App\Enums\ImportStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportLog extends Model
{
    protected $table = 'import_logs';

    protected $fillable = [
        'sorteo_id',
        'status',
        'file_name',
        'file_size',
        'total_rows',
        'imported_rows',
        'skipped_rows',
        'processed_chunks',
        'error_log',
        'user_id',
    ];

    protected $hidden = [
        'processed_chunks',
    ];

    protected $casts = [
        'processed_chunks' => 'array',
        'error_log' => 'array',
        'status' => ImportStatus::class,
    ];

    public function sorteo(): BelongsTo
    {
        return $this->belongsTo(Sorteo::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Marca como fallida una importación en proceso. No modifica las que ya terminaron.
     */
    public function markAsFailed(string $reason): void
    {
        if ($this->status !== ImportStatus::Procesando) {
            return;
        }

        $this->update([
            'status' => ImportStatus::Fallida,
            'error_log' => array_merge($this->error_log ?? [], [
                ['type' => 'exception', 'line' => 0, 'error' => $reason],
            ]),
        ]);
    }
}
