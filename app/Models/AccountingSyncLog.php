<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One journal sent (or waiting to be sent) to one accounting product. */
class AccountingSyncLog extends Model
{
    public const MAX_ATTEMPTS = 10;

    protected $table = 'accounting_sync_logs';

    protected $fillable = [
        'provider',
        'journal_id',
        'action',
        'status',
        'external_id',
        'attempts',
        'message',
        'payload',
        'synced_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'synced_at' => 'datetime',
        'attempts' => 'integer',
    ];

    public function journal()
    {
        return $this->belongsTo(AccountingJournal::class, 'journal_id');
    }
}
